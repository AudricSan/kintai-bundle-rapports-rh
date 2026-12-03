<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Kintai\Bundles\RapportsRh\GenererEmbauche;
use Kintai\Contract\Evenements\EmployeCree;

/** Rapport d'embauche généré à la création d'un employé (événement `EmployeCree`). */
final class GenererEmbaucheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 23:30:00', 'UTC'));
        $this->magasin(10, 'Asia/Tokyo');
        $this->magasin(11, 'America/New_York');
        $this->magasin(12);
        $this->utilisateur(1, 'Bob Secret', true, 'bob.secret@example.test', 'CODE-42');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function emettre(int $utilisateurId = 1): void
    {
        (new GenererEmbauche)->handle(new EmployeCree($utilisateurId));
    }

    public function test_un_rapport_par_magasin_avec_la_fiche_disponible(): void
    {
        $this->affecter(1, 10);
        $this->affecter(1, 11);

        $this->emettre();

        $lignes = DB::table('rapports_rh_rapports')->orderBy('store_id')->get();
        $this->assertCount(2, $lignes);
        $this->assertSame([10, 11], $lignes->map(fn (object $l): int => (int) $l->store_id)->all());

        $premier = $lignes[0];
        $this->assertSame('embauche', $premier->type);
        $this->assertSame(1, (int) $premier->user_id);
        $this->assertSame('Bob Secret', $premier->employee_name);
        $this->assertSame('CODE-42', $premier->employee_number);
        $this->assertSame('bob.secret@example.test', $premier->email);
        $this->assertNull($premier->address);
        $this->assertNull($premier->created_by);
    }

    public function test_la_date_d_embauche_est_celle_du_fuseau_du_magasin(): void
    {
        $this->affecter(1, 10);
        $this->affecter(1, 11);
        $this->emettre();

        // 2027-03-10 23:30 UTC : déjà le 11 à Tokyo, encore le 10 à New York.
        $this->assertSame('2027-03-11', DB::table('rapports_rh_rapports')->where('store_id', 10)->value('effective_date'));
        $this->assertSame('2027-03-10', DB::table('rapports_rh_rapports')->where('store_id', 11)->value('effective_date'));
    }

    public function test_un_employe_sans_magasin_n_a_pas_de_rapport(): void
    {
        $this->emettre();

        $this->assertSame(0, DB::table('rapports_rh_rapports')->count());
    }

    public function test_appartenance_inactive_et_magasin_supprime_sont_ignores(): void
    {
        $this->magasin(13, supprimeLe: '2027-01-01 00:00:00');
        $this->affecter(1, 12, false);
        $this->affecter(1, 13);
        $this->affecter(1, 10);

        $this->emettre();

        $this->assertSame([10], DB::table('rapports_rh_rapports')->pluck('store_id')->map(intval(...))->all());
    }

    public function test_un_utilisateur_inconnu_ne_produit_rien(): void
    {
        $this->emettre(999);

        $this->assertSame(0, DB::table('rapports_rh_rapports')->count());
    }

    public function test_un_second_evenement_ne_double_pas_le_rapport(): void
    {
        $this->affecter(1, 10);
        $this->emettre();
        $this->emettre();

        $this->assertSame(1, DB::table('rapports_rh_rapports')->count());

        // Un nouveau magasin ajouté plus tard est complété, l'existant n'est pas doublé.
        $this->affecter(1, 11);
        $this->emettre();
        $this->assertSame(2, DB::table('rapports_rh_rapports')->count());
    }

    public function test_une_embauche_saisie_a_la_main_pour_un_autre_employe_n_empeche_pas_la_generation(): void
    {
        $this->utilisateur(2, 'Autre');
        $this->affecter(1, 10);
        $this->affecter(2, 10);
        DB::table('rapports_rh_rapports')->insert(['store_id' => 10, 'user_id' => 2, 'type' => 'embauche', 'employee_name' => 'Autre']);

        $this->emettre();

        $this->assertSame(2, DB::table('rapports_rh_rapports')->count());
    }

    public function test_un_echec_ne_remonte_pas_et_le_journal_ne_contient_aucune_donnee_personnelle(): void
    {
        $this->affecter(1, 10);
        Schema::drop('rapports_rh_rapports');

        $this->emettre();

        $this->assertTrue($this->journal->hasWarningRecords());
        foreach ($this->journal->getRecords() as $enregistrement) {
            $texte = $enregistrement->message.json_encode($enregistrement->context);
            foreach (['Bob', 'Secret', 'bob.secret', 'CODE-42', 'example.test'] as $sensible) {
                $this->assertStringNotContainsString($sensible, $texte);
            }
            $this->assertStringContainsString('#1', $enregistrement->message);
        }
    }

    public function test_un_magasin_en_echec_n_empeche_pas_les_autres(): void
    {
        $this->affecter(1, 10);
        $this->affecter(1, 11);
        // Magasin 10 : fuseau invalide ; le rapport est tout de même généré (date en UTC).
        DB::table('stores')->where('id', 10)->update(['fuseau' => 'Pas/UnFuseau']);

        $this->emettre();

        $this->assertSame(2, DB::table('rapports_rh_rapports')->count());
        $this->assertSame('2027-03-10', DB::table('rapports_rh_rapports')->where('store_id', 10)->value('effective_date'));
    }

    public function test_aucune_notification_n_est_envoyee(): void
    {
        $this->affecter(1, 10);
        $this->emettre();

        $this->assertSame([], $this->notifications->envois);
    }
}

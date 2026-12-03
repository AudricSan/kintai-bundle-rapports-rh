<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\RapportsRh\Rapports;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règles du modèle « rapport sur un employé » et protection par magasin. Acteurs : 1 Alice (gérante du magasin 10, tous
 * les droits), 2 Bob (employé du 10), 3 Carl (gérant du 11), 4 Gus (droits globaux), 5 Fred (lecture seule, magasin 10),
 * 6 Hana (membre du 10, aucun droit).
 */
final class RapportsTest extends TestCase
{
    private const TOUS = ['rapports_rh.view', 'rapports_rh.create', 'rapports_rh.update', 'rapports_rh.delete'];

    /** Embauche de Bob, magasin 10 */
    private int $r10;

    /** Démission de Dora, magasin 11 */
    private int $r11;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([1 => 'Alice', 2 => 'Bob', 3 => 'Carl', 4 => 'Gus', 5 => 'Fred', 6 => 'Hana', 7 => 'Dora'] as $id => $nom) {
            $this->utilisateur($id, $nom);
        }
        $this->magasin(10);
        $this->magasin(11);

        foreach ([1, 2, 5, 6] as $id) {
            $this->affecter($id, 10);
        }
        $this->affecter(3, 11);
        $this->affecter(7, 11);

        $this->droits(1, self::TOUS, 10);
        $this->droits(3, self::TOUS, 11);
        $this->droits(4, self::TOUS);
        $this->droits(5, ['rapports_rh.view'], 10);

        $this->r10 = Rapports::creer(1, 'embauche', 10, ['employee_name' => 'Bob', 'user_id' => 2, 'address' => '1 rue Secrète']);
        $this->r11 = Rapports::creer(3, 'demission', 11, ['employee_name' => 'Dora', 'user_id' => 7, 'reason' => 'Motif secret', 'effective_date' => '2027-03-31']);
    }

    // --- création -----------------------------------------------------------------------------------------------

    public function test_la_creation_enregistre_les_champs_du_type_et_l_auteur(): void
    {
        $id = Rapports::creer(1, 'demission', 10, [
            'employee_name' => '  Bob  ', 'employee_number' => 'E7', 'user_id' => 2, 'effective_date' => '2027-04-30',
            'reason' => 'Déménagement', 'resignation_notice' => '1 mois', 'person_in_charge' => 'Alice', 'notes' => '',
        ], CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));

        $ligne = $this->ligne($id);
        $this->assertSame('demission', $ligne->type);
        $this->assertSame(10, (int) $ligne->store_id);
        $this->assertSame(2, (int) $ligne->user_id);
        $this->assertSame('Bob', $ligne->employee_name);
        $this->assertSame('E7', $ligne->employee_number);
        $this->assertSame('2027-04-30', $ligne->effective_date);
        $this->assertSame('Déménagement', $ligne->reason);
        $this->assertNull($ligne->notes);
        $this->assertSame(1, (int) $ligne->created_by);
    }

    public function test_les_champs_d_un_autre_type_sont_ignores(): void
    {
        $id = Rapports::creer(1, 'demission', 10, ['employee_name' => 'Bob', 'address' => 'ne doit pas être gardée', 'birth_date' => '2000-01-01', 'id' => 999, 'store_id' => 11, 'created_by' => 4]);

        $ligne = $this->ligne($id);
        $this->assertNull($ligne->address);
        $this->assertNull($ligne->birth_date);
        $this->assertSame(10, (int) $ligne->store_id);
        $this->assertSame(1, (int) $ligne->created_by);
        $this->assertNotSame(999, (int) $ligne->id);
    }

    public function test_creer_sans_droit_dans_ce_magasin_est_refuse(): void
    {
        foreach ([[3, 10], [5, 10], [6, 10], [1, 11]] as [$acteur, $magasin]) {
            try {
                Rapports::creer($acteur, 'embauche', $magasin, ['employee_name' => 'X']);
                $this->fail("acteur {$acteur} magasin {$magasin}");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(2, DB::table('rapports_rh_rapports')->count());
    }

    public function test_un_proprietaire_global_cree_dans_n_importe_quel_magasin(): void
    {
        $id = Rapports::creer(4, 'embauche', 11, ['employee_name' => 'Zoé']);

        $this->assertSame(11, (int) $this->ligne($id)->store_id);
    }

    public function test_validation(): void
    {
        $cas = [
            'type inconnu' => ['autre', 10, ['employee_name' => 'X'], 'type'],
            'nom vide' => ['embauche', 10, ['employee_name' => '  '], 'employee_name'],
            'nom trop long' => ['embauche', 10, ['employee_name' => str_repeat('a', 256)], 'employee_name'],
            'date invalide' => ['demission', 10, ['employee_name' => 'X', 'effective_date' => '2027-02-30'], 'effective_date'],
            'date mal formée' => ['demission', 10, ['employee_name' => 'X', 'effective_date' => '31/03/2027'], 'effective_date'],
            'naissance invalide' => ['embauche', 10, ['employee_name' => 'X', 'birth_date' => 'hier'], 'birth_date'],
            'e-mail invalide' => ['embauche', 10, ['employee_name' => 'X', 'email' => 'pas-un-mail'], 'email'],
            'motif trop long' => ['demission', 10, ['employee_name' => 'X', 'reason' => str_repeat('a', 2001)], 'reason'],
            'employé d\'un autre magasin' => ['embauche', 10, ['employee_name' => 'X', 'user_id' => 7], 'user_id'],
            'employé inconnu' => ['embauche', 10, ['employee_name' => 'X', 'user_id' => 999], 'user_id'],
        ];

        foreach ($cas as $nom => [$type, $magasin, $donnees, $champ]) {
            try {
                Rapports::creer(1, $type, $magasin, $donnees);
                $this->fail($nom);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($champ, $e->errors(), $nom);
            }
        }

        $this->assertSame(2, DB::table('rapports_rh_rapports')->count());
    }

    public function test_un_magasin_supprime_est_refuse(): void
    {
        $this->magasin(12, supprimeLe: '2027-01-01 00:00:00');
        $this->droits(1, self::TOUS, 12);

        $this->expectException(ValidationException::class);
        Rapports::creer(1, 'embauche', 12, ['employee_name' => 'X']);
    }

    // --- lecture --------------------------------------------------------------------------------------------------

    public function test_la_liste_ne_montre_que_les_magasins_du_perimetre_de_lecture(): void
    {
        $this->assertSame([$this->r10], $this->ids(Rapports::lister(1)));
        $this->assertSame([$this->r10], $this->ids(Rapports::lister(5)));
        $this->assertSame([$this->r11], $this->ids(Rapports::lister(3)));
        $this->assertEqualsCanonicalizing([$this->r10, $this->r11], $this->ids(Rapports::lister(4)));
        $this->assertSame([], Rapports::lister(6));
        $this->assertSame([], Rapports::lister(2));
    }

    public function test_un_filtre_sur_un_magasin_hors_perimetre_ne_fuit_rien(): void
    {
        $this->assertSame([], Rapports::lister(1, ['store_id' => 11]));
        $this->assertSame([$this->r11], $this->ids(Rapports::lister(4, ['store_id' => 11])));
    }

    public function test_filtres_type_annee_mois(): void
    {
        $this->assertSame([$this->r11], $this->ids(Rapports::lister(4, ['type' => 'demission'])));
        $this->assertSame([$this->r11], $this->ids(Rapports::lister(4, ['year' => '2027'])));
        $this->assertSame([$this->r11], $this->ids(Rapports::lister(4, ['year' => '2027', 'month' => '3'])));
        $this->assertSame([], Rapports::lister(4, ['year' => '2027', 'month' => '4']));
        $this->assertSame([], Rapports::lister(4, ['year' => '2026']));
    }

    public function test_la_liste_ignore_les_magasins_supprimes(): void
    {
        DB::table('stores')->where('id', 11)->update(['deleted_at' => '2027-01-01 00:00:00']);

        $this->assertSame([], Rapports::lister(4, ['store_id' => 11]));
        $this->assertSame([$this->r10], $this->ids(Rapports::lister(4)));
    }

    public function test_ouvrir_dans_le_perimetre(): void
    {
        $rapport = Rapports::ouvrir(1, $this->r10);

        $this->assertSame('Bob', $rapport->employee_name);
        $this->assertSame('1 rue Secrète', $rapport->address);
        $this->assertSame('Magasin 10', $rapport->magasin);
        $this->assertTrue($rapport->compte_actif);
        $this->assertSame('Motif secret', Rapports::ouvrir(4, $this->r11)->reason);
    }

    public function test_l_etat_du_compte_est_lu_sans_etre_ecrit(): void
    {
        DB::table('users')->where('id', 7)->update(['actif' => false]);

        $this->assertFalse(Rapports::ouvrir(3, $this->r11)->compte_actif);
        $this->assertFalse((bool) DB::table('users')->where('id', 7)->value('actif'));
    }

    public function test_hors_perimetre_ou_inconnu_repond_404_sans_distinction(): void
    {
        foreach ([[1, $this->r11], [3, $this->r10], [6, $this->r10], [2, $this->r10], [1, 9999]] as [$acteur, $id]) {
            try {
                Rapports::ouvrir($acteur, $id);
                $this->fail("acteur {$acteur} rapport {$id}");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // --- modification et suppression --------------------------------------------------------------------------------

    public function test_modifier_met_a_jour_et_garde_magasin_et_type(): void
    {
        Rapports::modifier(1, $this->r10, [
            'employee_name' => 'Robert', 'phone' => '0102', 'store_id' => 11, 'type' => 'demission', 'created_by' => 4, 'reason' => 'ignoré',
        ], CarbonImmutable::parse('2027-03-11 08:00:00', 'UTC'));

        $ligne = $this->ligne($this->r10);
        $this->assertSame('Robert', $ligne->employee_name);
        $this->assertSame('0102', $ligne->phone);
        $this->assertSame(10, (int) $ligne->store_id);
        $this->assertSame('embauche', $ligne->type);
        $this->assertSame(1, (int) $ligne->created_by);
        $this->assertNull($ligne->reason);
        $this->assertSame('1 rue Secrète', $ligne->address, 'une clé absente garde sa valeur');
    }

    public function test_modifier_valide_et_controle_l_employe(): void
    {
        foreach ([['employee_name' => ''], ['user_id' => 7], ['effective_date' => 'x']] as $donnees) {
            try {
                Rapports::modifier(1, $this->r10, $donnees);
                $this->fail(json_encode($donnees));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('Bob', $this->ligne($this->r10)->employee_name);
        Rapports::modifier(1, $this->r10, ['user_id' => null]);
        $this->assertNull($this->ligne($this->r10)->user_id);
    }

    public function test_un_employe_parti_du_magasin_reste_rattache_a_la_modification(): void
    {
        DB::table('store_user')->where('store_id', 10)->where('user_id', 2)->delete();

        Rapports::modifier(1, $this->r10, ['employee_name' => 'Bob renommé', 'user_id' => 2]);

        $this->assertSame(2, (int) $this->ligne($this->r10)->user_id);
        $this->assertSame('Bob renommé', $this->ligne($this->r10)->employee_name);

        // Mais on ne rattache toujours pas un autre non-membre.
        $this->expectException(ValidationException::class);
        Rapports::modifier(1, $this->r10, ['user_id' => 7]);
    }

    public function test_modifier_ou_supprimer_hors_perimetre_est_404_et_ne_touche_rien(): void
    {
        foreach ([[1, $this->r11], [3, $this->r10], [6, $this->r10]] as [$acteur, $id]) {
            try {
                Rapports::modifier($acteur, $id, ['employee_name' => 'Piraté']);
                $this->fail('modifier');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
            try {
                Rapports::supprimer($acteur, $id);
                $this->fail('supprimer');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(['Bob', 'Dora'], DB::table('rapports_rh_rapports')->orderBy('id')->pluck('employee_name')->all());
    }

    public function test_lecture_seule_peut_voir_mais_pas_modifier_ni_supprimer(): void
    {
        $this->assertSame('Bob', Rapports::ouvrir(5, $this->r10)->employee_name);

        $this->expectException(AuthorizationException::class);
        Rapports::modifier(5, $this->r10, ['employee_name' => 'X']);
    }

    public function test_lecture_seule_ne_peut_pas_supprimer(): void
    {
        try {
            Rapports::supprimer(5, $this->r10);
            $this->fail();
        } catch (AuthorizationException) {
            $this->assertSame(2, DB::table('rapports_rh_rapports')->count());
        }
    }

    public function test_supprimer(): void
    {
        Rapports::supprimer(1, $this->r10);
        Rapports::supprimer(4, $this->r11);

        $this->assertSame(0, DB::table('rapports_rh_rapports')->count());
        $this->assertSame(7, DB::table('users')->count(), 'les employés ne sont pas touchés');
    }

    // --- formulaire ---------------------------------------------------------------------------------------------------

    public function test_cibles_ne_listent_que_les_magasins_ou_creer_est_permis(): void
    {
        $this->assertSame([10], array_keys(Rapports::cibles(1)));
        $this->assertSame([11], array_keys(Rapports::cibles(3)));
        $this->assertSame([10, 11], array_keys(Rapports::cibles(4)));
        $this->assertSame([], Rapports::cibles(5));
        $this->assertSame([], Rapports::cibles(6));

        $this->assertSame([1 => 'Alice', 2 => 'Bob', 5 => 'Fred', 6 => 'Hana'], array_map(fn (array $m): string => $m['nom'], Rapports::cibles(1)[10]['membres']));
    }

    private function ligne(int $id): \stdClass
    {
        $ligne = DB::table('rapports_rh_rapports')->where('id', $id)->first();
        $this->assertInstanceOf(\stdClass::class, $ligne);

        return $ligne;
    }

    /**
     * @param  list<\stdClass>  $lignes
     * @return list<int>
     */
    private function ids(array $lignes): array
    {
        return array_map(fn (\stdClass $ligne): int => (int) $ligne->id, $lignes);
    }
}

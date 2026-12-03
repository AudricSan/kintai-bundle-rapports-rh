<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Evenements\EmployeCree;
use stdClass;
use Throwable;

/**
 * Écouteur de `EmployeCree` : génère le rapport d'embauche d'un employé qui vient d'être créé, un par appartenance
 * ACTIVE à un magasin non supprimé (sans magasin : pas de rapport, comme dans l'ancien Kintai). Les appartenances sont déjà
 * enregistrées quand l'événement part (il est émis après la transaction de création).
 *
 * L'événement ne porte que l'identifiant : le rapport reprend ce que la fiche du noyau contient (nom, code employé,
 * e-mail) ; le reste est à saisir. La date d'embauche est le jour courant dans le fuseau du magasin. Idempotent : un
 * rapport d'embauche existant pour ce couple employé/magasin n'est pas doublé.
 *
 * Le noyau journalise le message d'une exception d'écouteur : celle-ci ne sort donc jamais d'ici, et le journal du bundle
 * ne reçoit que des identifiants et le nom de la classe d'erreur (le message d'une exception SQL embarque les valeurs,
 * donc des données personnelles).
 */
final class GenererEmbauche
{
    public function handle(EmployeCree $evenement): void
    {
        $utilisateurId = $evenement->utilisateurId;

        try {
            $utilisateur = DB::table('users')->where('id', $utilisateurId)->first(['id', 'nom', 'email', 'code_employe']);

            if (! $utilisateur instanceof stdClass) {
                return;
            }

            $magasins = DB::table('store_user as su')->join('stores as s', 's.id', '=', 'su.store_id')
                ->where('su.user_id', $utilisateurId)->where('su.actif', true)->whereNull('s.deleted_at')
                ->orderBy('s.id')->get(['s.id', 's.fuseau']);
        } catch (Throwable $e) {
            self::signaler($utilisateurId, null, $e);

            return;
        }

        foreach ($magasins as $magasin) {
            try {
                $this->generer($utilisateur, (int) $magasin->id, (string) $magasin->fuseau);
            } catch (Throwable $e) {
                self::signaler($utilisateurId, (int) $magasin->id, $e);
            }
        }
    }

    private function generer(stdClass $utilisateur, int $magasinId, string $fuseau): void
    {
        $existe = DB::table('rapports_rh_rapports')
            ->where('type', Rapports::EMBAUCHE)->where('user_id', $utilisateur->id)->where('store_id', $magasinId)->exists();

        if ($existe) {
            return;
        }

        $maintenant = CarbonImmutable::now('UTC');
        $jour = $maintenant->setTimezone(in_array($fuseau, timezone_identifiers_list(), true) ? $fuseau : 'UTC')->format('Y-m-d');

        DB::table('rapports_rh_rapports')->insert([
            'store_id' => $magasinId,
            'user_id' => $utilisateur->id,
            'type' => Rapports::EMBAUCHE,
            'employee_number' => $utilisateur->code_employe,
            'employee_name' => $utilisateur->nom,
            'email' => $utilisateur->email,
            'effective_date' => $jour,
            'created_by' => self::acteur(),
            'created_at' => $maintenant,
            'updated_at' => $maintenant,
        ]);
    }

    /** Utilisateur connecté qui crée l'employé (le gérant), s'il existe : l'événement ne le porte pas. */
    private static function acteur(): ?int
    {
        try {
            $id = Auth::id();
        } catch (Throwable) {
            return null;
        }

        return is_scalar($id) && (int) $id > 0 ? (int) $id : null;
    }

    private static function signaler(int $utilisateurId, ?int $magasinId, Throwable $e): void
    {
        $lieu = $magasinId === null ? '' : " magasin #{$magasinId}";

        try {
            Log::warning("rapports-rh : rapport d'embauche non généré (employé #{$utilisateurId}{$lieu}, ".$e::class.').');
        } catch (Throwable) {
            // Le journal lui-même est en panne : rien de plus à faire, l'événement ne doit jamais échouer.
        }
    }
}

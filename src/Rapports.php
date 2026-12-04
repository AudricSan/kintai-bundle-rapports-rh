<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Droits\DroitsMagasin;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règles du « rapport sur un employé » (table `rapports_rh_rapports`), de type `embauche` ou `demission`. Rien venu du
 * client ne prouve un droit : le magasin est toujours celui du rapport lu en base, et chaque action revérifie la
 * permission dans CE magasin (rôle global ou rôle limité au magasin, voir {@see DroitsMagasin}).
 *
 *  - lecture : `rapports_rh.view` dans le magasin du rapport ; hors périmètre, ou rapport inconnu, ou magasin supprimé :
 *    404 identique (aucune fuite sur l'existence) ;
 *  - création : `rapports_rh.create` dans le magasin visé (sinon 403) ; l'employé rattaché doit être membre de ce magasin ;
 *  - modification et suppression : lecture d'abord (404), puis `update` / `delete` (403) ; `store_id`, `type` et
 *    `created_by` ne changent jamais ;
 *  - seuls les champs du type sont écrits (une clé étrangère au type est ignorée).
 * Les rapports contiennent des données personnelles : aucune de ces méthodes n'écrit dans un journal.
 */
final class Rapports
{
    public const EMBAUCHE = 'embauche';

    public const DEMISSION = 'demission';

    public const TYPES = [self::EMBAUCHE, self::DEMISSION];

    public const LIMITE_LISTE = 200;

    /**
     * Champs saisissables : nom de colonne => forme (`texte`, `long`, `date`, `courriel`) et longueur maximale.
     *
     * @var array<string, array{0: string, 1: int}>
     */
    private const COMMUNS = [
        'employee_number' => ['texte', 255],
        'employee_name' => ['texte', 255],
        'effective_date' => ['date', 10],
        'notes' => ['long', 2000],
    ];

    /** @var array<string, array<string, array{0: string, 1: int}>> */
    private const PROPRES = [
        self::EMBAUCHE => [
            'furigana_last_name' => ['texte', 255],
            'furigana_first_name' => ['texte', 255],
            'gender' => ['texte', 32],
            'tax_classification' => ['texte', 64],
            'birth_date' => ['date', 10],
            'education' => ['texte', 255],
            'postal_code' => ['texte', 16],
            'address' => ['long', 2000],
            'phone' => ['texte', 32],
            'mobile_phone' => ['texte', 32],
            'email' => ['courriel', 255],
            'guarantor_name' => ['texte', 255],
            'guarantor_phone' => ['texte', 32],
            'hired_by' => ['texte', 255],
        ],
        self::DEMISSION => [
            'reason' => ['long', 2000],
            'resignation_notice' => ['long', 2000],
            'person_in_charge' => ['texte', 255],
        ],
    ];

    /**
     * Champs saisissables d'un type de rapport.
     *
     * @return list<string>
     */
    public static function champs(string $type): array
    {
        return array_keys(self::COMMUNS + (self::PROPRES[$type] ?? []));
    }

    /**
     * Rapports visibles de l'utilisateur, les plus récents d'abord. Filtres : `store_id`, `type`, `year`, `month` (le
     * mois n'agit qu'avec l'année). Seuls les magasins où il détient `rapports_rh.view` sont interrogés, quel que soit le
     * filtre demandé.
     *
     * @param  array<string, mixed>  $filtres
     * @return list<stdClass>
     */
    public static function lister(int $userId, array $filtres = []): array
    {
        $perimetre = self::perimetre($userId, 'rapports_rh.view');

        if ($perimetre === []) {
            return [];
        }

        $requete = DB::table('rapports_rh_rapports as r')
            ->join('stores as s', 's.id', '=', 'r.store_id')
            ->whereNull('s.deleted_at');

        if ($perimetre !== null) {
            $requete->whereIn('r.store_id', $perimetre);
        }

        $magasin = self::entier($filtres['store_id'] ?? null);
        if ($magasin > 0) {
            $requete->where('r.store_id', $magasin);
        }

        $type = $filtres['type'] ?? null;
        if (is_string($type) && in_array($type, self::TYPES, true)) {
            $requete->where('r.type', $type);
        }

        self::filtrerPeriode($requete, self::entier($filtres['year'] ?? null), self::entier($filtres['month'] ?? null));

        /** @var list<stdClass> $lignes */
        $lignes = $requete
            ->select('r.id', 'r.store_id', 'r.type', 'r.employee_number', 'r.employee_name', 'r.effective_date', 's.nom as magasin')
            ->orderByDesc('r.effective_date')->orderByDesc('r.id')
            ->limit(self::LIMITE_LISTE)
            ->get()->all();

        return $lignes;
    }

    /**
     * Rapport complet, avec `magasin` (nom) et `compte_actif` (état du compte rattaché, lu sans jamais être écrit ; nul
     * sans employé rattaché).
     *
     * @throws NotFoundHttpException
     */
    public static function ouvrir(int $userId, int $id): stdClass
    {
        $rapport = DB::table('rapports_rh_rapports as r')
            ->join('stores as s', 's.id', '=', 'r.store_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->whereNull('s.deleted_at')
            ->where('r.id', $id)
            ->select('r.*', 's.nom as magasin', 'u.actif as compte_actif')
            ->first();

        if (! $rapport instanceof stdClass || ! self::droits()->peut($userId, 'rapports_rh.view', (int) $rapport->store_id)) {
            throw new NotFoundHttpException(__('rapports_rh.error_not_found'));
        }

        $rapport->compte_actif = $rapport->compte_actif === null ? null : (bool) $rapport->compte_actif;

        return $rapport;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return int identifiant du rapport
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function creer(int $userId, string $type, int $storeId, array $donnees, ?CarbonImmutable $maintenant = null): int
    {
        if (! self::droits()->peut($userId, 'rapports_rh.create', $storeId)) {
            throw new AuthorizationException(__('rapports_rh.error_forbidden'));
        }

        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => __('rapports_rh.error_type')]);
        }

        if (! DB::table('stores')->where('id', $storeId)->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['store_id' => __('rapports_rh.error_store')]);
        }

        $ligne = self::valeurs($type, $donnees, true);
        self::verifierEmploye($ligne['user_id'] ?? null, $storeId);

        $maintenant ??= CarbonImmutable::now('UTC');

        return (int) DB::table('rapports_rh_rapports')->insertGetId($ligne + [
            'store_id' => $storeId,
            'type' => $type,
            'created_by' => $userId,
            'created_at' => $maintenant,
            'updated_at' => $maintenant,
        ]);
    }

    /**
     * Les clés absentes de `$donnees` gardent leur valeur.
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function modifier(int $userId, int $id, array $donnees, ?CarbonImmutable $maintenant = null): void
    {
        $rapport = self::ouvrir($userId, $id);

        if (! self::droits()->peut($userId, 'rapports_rh.update', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('rapports_rh.error_forbidden'));
        }

        $ligne = self::valeurs((string) $rapport->type, $donnees, false);
        // Un employé déjà rattaché reste valable même s'il a depuis quitté le magasin (rapport de démission : le cas courant).
        if (($ligne['user_id'] ?? null) !== ($rapport->user_id === null ? null : (int) $rapport->user_id)) {
            self::verifierEmploye($ligne['user_id'] ?? null, (int) $rapport->store_id);
        }

        if ($ligne === []) {
            return;
        }

        DB::table('rapports_rh_rapports')->where('id', $id)->update($ligne + ['updated_at' => $maintenant ?? CarbonImmutable::now('UTC')]);
    }

    /**
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     */
    public static function supprimer(int $userId, int $id): void
    {
        $rapport = self::ouvrir($userId, $id);

        if (! self::droits()->peut($userId, 'rapports_rh.delete', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('rapports_rh.error_forbidden'));
        }

        DB::table('rapports_rh_rapports')->where('id', $id)->delete();
    }

    /**
     * Magasins dont l'utilisateur peut lire les rapports (pour le filtre de la liste) : identifiant => nom.
     *
     * @return array<int, string>
     */
    public static function magasinsLisibles(int $userId): array
    {
        $perimetre = self::perimetre($userId, 'rapports_rh.view');

        if ($perimetre === []) {
            return [];
        }

        $requete = DB::table('stores')->whereNull('deleted_at')->orderBy('nom')->orderBy('id');

        if ($perimetre !== null) {
            $requete->whereIn('id', $perimetre);
        }

        $magasins = [];

        foreach ($requete->get(['id', 'nom']) as $magasin) {
            $magasins[(int) $magasin->id] = (string) $magasin->nom;
        }

        return $magasins;
    }

    /** Rapport ouvert pour le modifier : lecture d'abord (404), puis droit `update` dans son magasin (403). */
    public static function ouvrirPourModification(int $userId, int $id): stdClass
    {
        $rapport = self::ouvrir($userId, $id);

        if (! self::droits()->peut($userId, 'rapports_rh.update', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('rapports_rh.error_forbidden'));
        }

        return $rapport;
    }

    /**
     * Magasins où l'utilisateur peut créer un rapport, avec leurs membres (tout membre, actif ou non : on peut rédiger
     * la démission d'un compte déjà désactivé).
     *
     * @return array<int, array{nom: string, membres: array<int, array{nom: string, code: string|null}>}>
     */
    public static function cibles(int $userId): array
    {
        $perimetre = self::perimetre($userId, 'rapports_rh.create');

        if ($perimetre === []) {
            return [];
        }

        $requete = DB::table('stores')->whereNull('deleted_at')->orderBy('nom')->orderBy('id');

        if ($perimetre !== null) {
            $requete->whereIn('id', $perimetre);
        }

        $cibles = [];

        foreach ($requete->get(['id', 'nom']) as $magasin) {
            $cibles[(int) $magasin->id] = ['nom' => (string) $magasin->nom, 'membres' => self::membres((int) $magasin->id)];
        }

        return $cibles;
    }

    /**
     * Membres d'un magasin (tout membre, actif ou non), par nom : identifiant => nom et code employé.
     *
     * @return array<int, array{nom: string, code: string|null}>
     */
    public static function membres(int $magasinId): array
    {
        $membres = [];

        $lignes = DB::table('store_user as su')->join('users as u', 'u.id', '=', 'su.user_id')
            ->where('su.store_id', $magasinId)->orderBy('u.nom')->orderBy('u.id')->get(['u.id', 'u.nom', 'u.code_employe']);

        foreach ($lignes as $membre) {
            $membres[(int) $membre->id] = ['nom' => (string) $membre->nom, 'code' => $membre->code_employe === null ? null : (string) $membre->code_employe];
        }

        return $membres;
    }

    /** Employé rattaché : membre du magasin du rapport (appartenance `store_user`, active ou non). */
    private static function verifierEmploye(mixed $employeId, int $storeId): void
    {
        if ($employeId === null) {
            return;
        }

        if (! DB::table('store_user')->where('store_id', $storeId)->where('user_id', $employeId)->exists()) {
            throw ValidationException::withMessages(['user_id' => __('rapports_rh.error_user_not_in_store')]);
        }
    }

    /**
     * Valeurs normalisées des seuls champs du type (plus `user_id` si présent). À la création, le nom est obligatoire.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function valeurs(string $type, array $donnees, bool $creation): array
    {
        $ligne = [];
        $erreurs = [];

        foreach (self::COMMUNS + (self::PROPRES[$type] ?? []) as $champ => [$forme, $max]) {
            if (! array_key_exists($champ, $donnees)) {
                if ($creation && $champ === 'employee_name') {
                    $erreurs[$champ] = __('rapports_rh.error_name_required');
                }

                continue;
            }

            $valeur = is_scalar($donnees[$champ]) ? trim((string) $donnees[$champ]) : '';

            if ($valeur === '') {
                if ($champ === 'employee_name') {
                    $erreurs[$champ] = __('rapports_rh.error_name_required');
                } else {
                    $ligne[$champ] = null;
                }

                continue;
            }

            if (mb_strlen($valeur) > $max) {
                $erreurs[$champ] = __('rapports_rh.error_too_long', ['max' => $max]);
            } elseif ($forme === 'date' && ! self::dateValide($valeur)) {
                $erreurs[$champ] = __('rapports_rh.error_date');
            } elseif ($forme === 'courriel' && filter_var($valeur, FILTER_VALIDATE_EMAIL) === false) {
                $erreurs[$champ] = __('rapports_rh.error_email');
            } else {
                $ligne[$champ] = $valeur;
            }
        }

        if (array_key_exists('user_id', $donnees)) {
            $employe = self::entier($donnees['user_id']);
            $ligne['user_id'] = $employe > 0 ? $employe : null;
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $ligne;
    }

    private static function dateValide(string $valeur): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $morceaux) !== 1) {
            return false;
        }

        return checkdate((int) $morceaux[2], (int) $morceaux[3], (int) $morceaux[1]);
    }

    private static function filtrerPeriode(Builder $requete, int $annee, int $mois): void
    {
        if ($annee < 1900 || $annee > 2999) {
            return;
        }

        if ($mois >= 1 && $mois <= 12) {
            $debut = CarbonImmutable::create($annee, $mois, 1)->startOfDay();
            $fin = $debut->endOfMonth();
        } else {
            $debut = CarbonImmutable::create($annee, 1, 1)->startOfDay();
            $fin = $debut->endOfYear();
        }

        $requete->whereBetween('r.effective_date', [$debut->format('Y-m-d'), $fin->format('Y-m-d')]);
    }

    /**
     * Magasins où la permission est détenue : `null` = tous (rôle global), liste vide = aucun.
     *
     * @return list<int>|null
     */
    private static function perimetre(int $userId, string $cle): ?array
    {
        return self::droits()->magasinsPour($userId, $cle);
    }

    /** Service de droits par magasin du contrat (révision 6), résolu par le conteneur. */
    private static function droits(): DroitsMagasin
    {
        return app(DroitsMagasin::class);
    }

    private static function entier(mixed $valeur): int
    {
        return is_scalar($valeur) ? (int) $valeur : 0;
    }
}

<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Http;

use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kintai\Bundles\RapportsRh\Rapports;
use Kintai\Contract\Droits\DroitsMagasin;

/**
 * Pages et actions des rapports RH. Le contrôleur ne décide rien : droits par magasin, 404 hors périmètre et validation
 * sont dans `Rapports` (qui lève 403/404/422, rendus par le noyau). Les pages qui montrent le contenu d'un rapport
 * (données personnelles) ne sont pas mises en cache par le navigateur.
 */
final class RapportsRhController
{
    public function __construct(private readonly Factory $vues, private readonly DroitsMagasin $droits) {}

    public function index(Request $request): Response
    {
        $utilisateur = $this->utilisateur($request);
        $filtres = [];

        foreach (['store_id', 'type', 'year', 'month'] as $cle) {
            $valeur = $request->query($cle);
            $filtres[$cle] = is_scalar($valeur) ? trim((string) $valeur) : '';
        }

        return $this->sensible('index', [
            'rapports' => Rapports::lister($utilisateur, $filtres),
            'magasins' => Rapports::magasinsLisibles($utilisateur),
            'filtres' => $filtres,
            'peut_creer' => $this->droits->magasinsPour($utilisateur, 'rapports_rh.create') !== [],
        ]);
    }

    public function create(Request $request): Response
    {
        $utilisateur = $this->utilisateur($request);
        $type = (string) $request->route('type');
        $cibles = Rapports::cibles($utilisateur);

        // Préremplissage depuis un employé (?user_id=) : seulement s'il est membre d'un magasin où l'on peut créer.
        $prefill = ['store_id' => (int) $this->texte($request, 'store_id', 'query'), 'user_id' => (int) $this->texte($request, 'user_id', 'query')];
        $rapport = [];

        foreach ($cibles as $magasinId => $cible) {
            if (isset($cible['membres'][$prefill['user_id']])) {
                $membre = $cible['membres'][$prefill['user_id']];
                $rapport = ['user_id' => $prefill['user_id'], 'employee_name' => $membre['nom'], 'employee_number' => $membre['code'], 'store_id' => $magasinId];
                break;
            }
        }

        if (! isset($rapport['store_id']) && isset($cibles[$prefill['store_id']])) {
            $rapport['store_id'] = $prefill['store_id'];
        }

        return $this->sensible('formulaire', [
            'mode' => 'create', 'type' => $type, 'cibles' => $cibles, 'rapport' => $rapport, 'champs' => Rapports::champs($type),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = Rapports::creer(
            $this->utilisateur($request),
            $this->texte($request, 'type'),
            (int) $this->texte($request, 'store_id'),
            $request->except(['_token', 'type', 'store_id']),
        );

        return redirect()->route('bundle.rapports-rh.show', $id)->with('statut', __('rapports_rh.created'));
    }

    public function show(Request $request): Response
    {
        $utilisateur = $this->utilisateur($request);
        $rapport = Rapports::ouvrir($utilisateur, (int) $request->route('rapport'));

        return $this->sensible('fiche', [
            'rapport' => $rapport,
            'peut_modifier' => $this->droits->peut($utilisateur, 'rapports_rh.update', (int) $rapport->store_id),
            'peut_supprimer' => $this->droits->peut($utilisateur, 'rapports_rh.delete', (int) $rapport->store_id),
        ]);
    }

    public function edit(Request $request): Response
    {
        $rapport = Rapports::ouvrirPourModification($this->utilisateur($request), (int) $request->route('rapport'));

        return $this->sensible('formulaire', [
            'mode' => 'edit', 'type' => $rapport->type, 'rapport' => (array) $rapport, 'champs' => Rapports::champs((string) $rapport->type),
            'cibles' => [(int) $rapport->store_id => ['nom' => (string) $rapport->magasin, 'membres' => Rapports::membres((int) $rapport->store_id)]],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::modifier($this->utilisateur($request), $id, $request->except(['_token', 'type', 'store_id']));

        return redirect()->route('bundle.rapports-rh.show', $id)->with('statut', __('rapports_rh.updated'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Rapports::supprimer($this->utilisateur($request), (int) $request->route('rapport'));

        return redirect()->route('bundle.rapports-rh.index')->with('statut', __('rapports_rh.deleted'));
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function sensible(string $vue, array $donnees): Response
    {
        return response($this->vues->first(['rapports-rh::'.$vue], $donnees)->render())
            ->header('Cache-Control', 'no-store, private');
    }

    private function utilisateur(Request $request): int
    {
        return (int) $request->user()?->id;
    }

    private function texte(Request $request, string $champ, string $source = 'input'): string
    {
        $valeur = $source === 'query' ? $request->query($champ) : $request->input($champ);

        return is_scalar($valeur) ? (string) $valeur : '';
    }
}

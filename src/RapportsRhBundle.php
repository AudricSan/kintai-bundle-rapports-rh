<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh;

use Kintai\Contract\Bundle;
use Kintai\Contract\Evenements\EmployeCree;
use Kintai\Contract\Navigation;

/**
 * Bundle officiel « rapports RH » : rapports d'embauche (générés à la création d'un employé) et de démission (saisis par
 * un gérant), fusionnés en un seul modèle « rapport sur un employé », avec des droits stricts par magasin (révision 3 du
 * contrat). Il ne dépend que du contrat du noyau (`Kintai\Contract`) et lit les tables `users`, `stores`, `store_user` et
 * les rôles du noyau par requêtes. Il n'écrit jamais dans les comptes : la désactivation d'un démissionnaire reste à faire
 * à la main (voir le README).
 */
final class RapportsRhBundle extends Bundle
{
    public function routes(): string
    {
        return 'routes.php';
    }

    public function vues(): string
    {
        return 'resources/views';
    }

    public function langues(): string
    {
        return 'lang';
    }

    public function migrations(): string
    {
        return 'database/migrations';
    }

    /**
     * `view` : lire les rapports des magasins où le droit est détenu ; `create` : en rédiger ; `update` : les modifier ;
     * `delete` : les supprimer. Chaque droit s'évalue dans le magasin du rapport.
     *
     * @return array<string, list<string>>
     */
    public function permissions(): array
    {
        return ['rapports_rh' => ['view', 'create', 'update', 'delete']];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [new Navigation('rapports_rh.nav', 'index', 'rapports_rh.view', 60)];
    }

    /** @return array<string, list<string>> */
    public function ecouteurs(): array
    {
        return [EmployeCree::class => [GenererEmbauche::class]];
    }
}

<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Tests;

use Kintai\Bundles\RapportsRh\GenererEmbauche;
use Kintai\Bundles\RapportsRh\Rapports;
use Kintai\Bundles\RapportsRh\RapportsRhBundle;
use Kintai\Contract\Bundle;
use Kintai\Contract\Evenements\EmployeCree;
use Kintai\Contract\Manifest;
use PHPUnit\Framework\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Le bundle respecte le contrat : manifeste valide, rien de l'application importé, langues alignées, déclarations conformes. */
final class BundleTest extends BaseTestCase
{
    private const RACINE = __DIR__.'/..';

    public function test_le_manifeste_est_valide_et_compatible(): void
    {
        $manifest = Manifest::fromFile(self::RACINE.'/bundle.json');

        $this->assertSame('rapports-rh', $manifest->slug);
        $this->assertSame('officiel', $manifest->confiance);
        $this->assertSame('0.1.0', $manifest->version);
        $this->assertSame(1, $manifest->contrat);
        $this->assertSame(6, $manifest->contratRevision, 'révision 6 : droits par magasin via DroitsMagasin');
        $this->assertSame(RapportsRhBundle::class, $manifest->classe);
        $this->assertNull($manifest->compatibleAvec('0.0.1'));
    }

    /** @return list<string> */
    private function fichiersPhpEtVues(): array
    {
        $fichiers = [self::RACINE.'/routes.php', ...glob(self::RACINE.'/database/migrations/*.php') ?: [], ...glob(self::RACINE.'/resources/views/*.blade.php') ?: []];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::RACINE.'/src')) as $fichier) {
            if ($fichier->isFile() && $fichier->getExtension() === 'php') {
                $fichiers[] = $fichier->getPathname();
            }
        }

        return $fichiers;
    }

    public function test_le_bundle_ne_depend_que_du_contrat_et_de_la_bibliotheque_illuminate(): void
    {
        foreach ($this->fichiersPhpEtVues() as $fichier) {
            $contenu = (string) file_get_contents($fichier);
            $this->assertDoesNotMatchRegularExpression('/^use App\\\\/m', $contenu, $fichier);
            $this->assertStringNotContainsString('App\\', str_replace('Kintai\\Bundles\\RapportsRh\\', '', $contenu), $fichier);
            $this->assertDoesNotMatchRegularExpression('/style\s*=|onclick\s*=|<script/i', $contenu, $fichier);
        }
    }

    public function test_les_declarations_sont_conformes(): void
    {
        $bundle = new RapportsRhBundle;

        $this->assertSame(['rapports_rh' => ['view', 'create', 'update', 'delete']], $bundle->permissions());

        $cles = array_map(fn (string $action): string => 'rapports_rh.'.$action, $bundle->permissions()['rapports_rh']);
        $this->assertCount(1, $bundle->navigation());
        $this->assertContains($bundle->navigation()[0]->permission, $cles);
        $this->assertArrayHasKey($bundle->navigation()[0]->libelle, $this->langue('fr'));

        $this->assertSame([EmployeCree::class => [GenererEmbauche::class]], $bundle->ecouteurs());

        // Rien d'autre que ce que le bundle apporte, et rien de la révision 4 (notifications, écriture de shifts...).
        $this->assertSame([], $bundle->widgets());
        $this->assertSame([], $bundle->typesDeDemande());
        $this->assertSame([], $bundle->fournisseursAbsences());
        $this->assertSame([], $bundle->fournisseursPointages());
        $this->assertSame([], $bundle->fournisseursVentes());
        $this->assertSame([], $bundle->tachesCron());
        $this->assertSame([], $bundle->sectionsProfil());
        $this->assertSame([], $bundle->fonctionsMagasin());
        $this->assertSame([], $bundle->typesNotification());
        $this->assertSame([], $bundle->evenementsWebhook());
        $this->assertNull($bundle->routesApi());
        $this->assertInstanceOf(Bundle::class, $bundle);
    }

    public function test_les_trois_langues_ont_les_memes_cles_et_les_memes_parametres(): void
    {
        $fr = $this->langue('fr');

        foreach (['en', 'ja'] as $code) {
            $autre = $this->langue($code);
            $this->assertSame(array_keys($fr), array_keys($autre), "clés de {$code}");

            foreach ($fr as $cle => $texte) {
                preg_match_all('/:[a-z]+/', $texte, $attendus);
                preg_match_all('/:[a-z]+/', $autre[$cle], $obtenus);
                $this->assertEqualsCanonicalizing(array_unique($attendus[0]), array_unique($obtenus[0]), "paramètres de {$cle} en {$code}");
                $this->assertNotSame('', trim($autre[$cle]), "{$cle} vide en {$code}");
            }
        }
    }

    public function test_toute_cle_utilisee_existe(): void
    {
        $fr = $this->langue('fr');

        foreach ($this->fichiersPhpEtVues() as $source) {
            preg_match_all("/'(rapports_rh\\.[a-z_]+|permissions\\.category\\.rapports_rh)'/", (string) file_get_contents($source), $trouvees);

            foreach ($trouvees[1] as $cle) {
                // Les permissions (rapports_rh.view...) ne sont pas des clés de langue.
                // Les préfixes de clés composées (`rapports_rh.type_` + type...) sont vérifiés par un test dédié.
                if (in_array($cle, ['rapports_rh.view', 'rapports_rh.create', 'rapports_rh.update', 'rapports_rh.delete'], true) || str_ends_with($cle, '_')) {
                    continue;
                }

                $this->assertArrayHasKey($cle, $fr, "{$cle} utilisée dans ".basename($source));
            }
        }

        $this->assertArrayHasKey('permissions.category.rapports_rh', $fr);
    }

    public function test_les_cles_composees_existent(): void
    {
        $fr = $this->langue('fr');

        foreach (Rapports::TYPES as $type) {
            foreach (['type_', 'show_', 'compose_'] as $prefixe) {
                $this->assertArrayHasKey('rapports_rh.'.$prefixe.$type, $fr);
            }
            $this->assertArrayHasKey('rapports_rh.field_effective_date_'.$type, $fr);

            foreach (Rapports::champs($type) as $champ) {
                $this->assertArrayHasKey($champ === 'effective_date' ? 'rapports_rh.field_effective_date_'.$type : 'rapports_rh.field_'.$champ, $fr);
            }
        }
    }

    /** @return array<string, string> */
    private function langue(string $code): array
    {
        /** @var array<string, string> $textes */
        $textes = json_decode((string) file_get_contents(self::RACINE."/lang/{$code}.json"), true, flags: JSON_THROW_ON_ERROR);

        return $textes;
    }
}

<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Tests;

use Kintai\Contract\Droits\DroitsMagasin;

/** Droits par magasin : le bundle passe par le service `DroitsMagasin` du contrat (ici un faux lié au conteneur). */
final class DroitsTest extends TestCase
{
    public function test_global_par_magasin_et_aucun_droit(): void
    {
        $this->droits(1, ['rapports_rh.view']);
        $this->droits(2, ['rapports_rh.view'], 10);

        $service = app(DroitsMagasin::class);

        $this->assertNull($service->magasinsPour(1, 'rapports_rh.view'));
        $this->assertTrue($service->peut(1, 'rapports_rh.view', 99));
        $this->assertSame([10], $service->magasinsPour(2, 'rapports_rh.view'));
        $this->assertTrue($service->peut(2, 'rapports_rh.view', 10));
        $this->assertFalse($service->peut(2, 'rapports_rh.view', 11));
        $this->assertFalse($service->peut(2, 'rapports_rh.update', 10));
        $this->assertFalse($service->peut(3, 'rapports_rh.view', 10));
    }
}

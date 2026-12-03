<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Tests;

use Kintai\Bundles\RapportsRh\Droits;

final class DroitsTest extends TestCase
{
    public function test_global_par_magasin_et_aucun_droit(): void
    {
        $this->droits(1, ['rapports_rh.view']);
        $this->droits(2, ['rapports_rh.view'], 10);

        $this->assertTrue(Droits::global(1, 'rapports_rh.view'));
        $this->assertTrue(Droits::peut(1, 'rapports_rh.view', 99));
        $this->assertFalse(Droits::global(2, 'rapports_rh.view'));
        $this->assertSame([10], Droits::magasins(2, 'rapports_rh.view'));
        $this->assertTrue(Droits::peut(2, 'rapports_rh.view', 10));
        $this->assertFalse(Droits::peut(2, 'rapports_rh.view', 11));
        $this->assertFalse(Droits::peut(2, 'rapports_rh.update', 10));
        $this->assertFalse(Droits::peut(3, 'rapports_rh.view', 10));
    }
}

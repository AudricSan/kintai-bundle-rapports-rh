<?php

declare(strict_types=1);

namespace Kintai\Bundles\RapportsRh\Tests;

use Illuminate\Support\Facades\Schema;

final class MigrationTest extends TestCase
{
    public function test_la_table_a_les_colonnes_attendues(): void
    {
        $this->assertEqualsCanonicalizing(
            [
                'id', 'store_id', 'user_id', 'type', 'employee_number', 'employee_name', 'effective_date', 'notes', 'created_by',
                'furigana_last_name', 'furigana_first_name', 'gender', 'tax_classification', 'birth_date', 'education', 'postal_code',
                'address', 'phone', 'mobile_phone', 'email', 'guarantor_name', 'guarantor_phone', 'hired_by',
                'reason', 'resignation_notice', 'person_in_charge', 'created_at', 'updated_at',
            ],
            Schema::getColumnListing('rapports_rh_rapports'),
        );
    }

    public function test_les_migrations_sont_prefixees_par_le_slug(): void
    {
        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $fichier) {
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_rapports_rh_.+\.php$/', basename($fichier));
        }
    }

    public function test_la_migration_se_defait(): void
    {
        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $fichier) {
            (require $fichier)->down();
        }

        $this->assertFalse(Schema::hasTable('rapports_rh_rapports'));
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** index() chained after constrained() names the foreign key "1" and creates no index; MySQL then rejects the second one. */
class MigrationIndexesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function indexedForeignKeys(): array
    {
        return [
            'retailer area' => ['retailers', 'area_id'],
            'transfer source' => ['account_transfers', 'from_account_id'],
            'transfer target' => ['account_transfers', 'to_account_id'],
            'purchase supplier' => ['purchases', 'supplier_id'],
            'purchase item purchase' => ['purchase_items', 'purchase_id'],
            'supplier payment supplier' => ['supplier_payments', 'supplier_id'],
            'invoice item invoice' => ['invoice_items', 'invoice_id'],
            'invoice item unit' => ['invoice_items', 'product_unit_id'],
        ];
    }

    #[DataProvider('indexedForeignKeys')]
    public function test_foreign_key_column_keeps_its_named_index_and_constraint(string $table, string $column): void
    {
        $this->assertTrue(Schema::hasIndex($table, "{$table}_{$column}_index"));
        $this->assertContains([$column], array_column(Schema::getForeignKeys($table), 'columns'));
        $this->assertNotContains('1', array_column(Schema::getForeignKeys($table), 'name'));
    }
}

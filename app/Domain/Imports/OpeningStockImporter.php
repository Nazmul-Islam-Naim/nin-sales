<?php

namespace App\Domain\Imports;

use App\Domain\Purchases\PurchaseService;
use App\Domain\Stock\StockWriter;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;

class OpeningStockImporter extends Importer
{
    /** @var array<string, array{id: int, track: bool}> */
    private array $products = [];

    /** @var array<int, string> product id => 'opening' when it already has opening stock, else 'other' */
    private array $moved = [];

    public function __construct(private StockWriter $stock, private PurchaseService $purchases) {}

    public function permission(): string
    {
        return 'stock.adjust';
    }

    public function columns(): array
    {
        return ['sku' => [true, 'P-001'], 'quantity' => [true, '500'], 'unit_cost' => [true, '20'], 'expiry_date' => [false, '2027-06-30']];
    }

    public function blockedBy(): ?string
    {
        return Product::exists() ? null : 'imports.errors.products_first';
    }

    public function lists(): array
    {
        return ['sku' => Product::orderBy('sku')->pluck('sku')->all()];
    }

    protected function load(User $by): void
    {
        $this->products = $this->moved = [];
        foreach (Product::query()->toBase()->get(['id', 'sku', 'track_expiry']) as $p) {
            $this->products[$this->key($p->sku)] = ['id' => (int) $p->id, 'track' => (bool) $p->track_expiry];
        }
        foreach (StockMovement::query()->toBase()->distinct()->get(['product_id', 'type']) as $m) {
            $this->moved[$m->product_id] = $m->type === 'opening' ? 'opening' : ($this->moved[$m->product_id] ?? 'other');
        }
    }

    protected function inspect(RowCheck $c): void
    {
        $sku = $c->text('sku', 50, true);
        $p = $sku === null ? null : ($this->products[$this->key($sku)] ?? null);
        $qty = $c->number('quantity', 11, 3, true, true);
        $cost = $c->number('unit_cost', 10, 4, true);
        $expiry = $c->date('expiry_date');
        if ($this->firstInFile($c, 'sku', $sku) && $sku !== null) {
            if (! $p) {
                $c->fail('sku', 'sku_unknown');
            } elseif (isset($this->moved[$p['id']])) { // stock already in use would make the average cost wrong
                $c->fail('sku', $this->moved[$p['id']] === 'opening' ? 'has_opening' : 'has_stock');
            }
        }
        if ($p && $p['track']) {
            if (($c->raw['expiry_date'] ?? '') === '') {
                $c->fail('expiry_date', 'expiry_required');
            } elseif ($expiry !== null && $expiry < today()->toDateString()) {
                $c->warn('expiry_date', 'expired');
            }
        } elseif ($p && $expiry !== null) {
            $c->warn('expiry_date', 'expiry_ignored');
            $expiry = null;
        }
        $c->data = ['product_id' => $p['id'] ?? null, 'quantity' => $qty, 'unit_cost' => $cost, 'expiry_date' => $expiry];
    }

    public function apply(array $data, User $by, int $logId): void
    {
        $p = Product::lockForUpdate()->findOrFail($data['product_id']);
        if (StockMovement::where('product_id', $p->id)->exists()) { // a sale or purchase saved since the check
            throw new ImportException('imports.reasons.has_stock');
        }
        $this->stock->receive($p, $data['quantity'], $data['expiry_date'], 'opening', null, $data['unit_cost'], __('imports.note', ['id' => $logId]));
        $this->purchases->recomputeCost($p->id);
    }
}

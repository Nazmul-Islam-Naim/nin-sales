<?php

namespace App\Domain\Imports;

use App\Domain\Suppliers\SupplierService;
use App\Models\Supplier;
use App\Models\User;

class SupplierDueImporter extends DueImporter
{
    public function __construct(private SupplierService $suppliers) {}

    public function permission(): string
    {
        return 'supplier.update';
    }

    public function columns(): array
    {
        return ['supplier_name' => [true, 'ABC Company'], 'due_amount' => [true, '80000'], 'as_of_date' => [true, '2026-12-31']];
    }

    public function blockedBy(): ?string
    {
        return Supplier::exists() ? null : 'imports.errors.suppliers_first';
    }

    public function lists(): array
    {
        return ['supplier_name' => Supplier::orderBy('name')->pluck('name')->all()];
    }

    protected function partyColumn(): string
    {
        return 'supplier_name';
    }

    protected function party(RowCheck $c): ?string
    {
        return $c->text('supplier_name', 150, true);
    }

    protected function load(User $by): void
    {
        $this->remember(Supplier::query()->toBase()->get(['id', 'name as k', 'opening_due']));
    }

    public function apply(array $data, User $by, int $logId): void
    {
        $supplier = Supplier::lockForUpdate()->findOrFail($data['id']);
        $this->assertNoDue($supplier);
        $this->suppliers->update($supplier, ['opening_due' => $data['opening_due'], 'opening_date' => $data['opening_date']], __('imports.note', ['id' => $logId]), $by);
    }
}

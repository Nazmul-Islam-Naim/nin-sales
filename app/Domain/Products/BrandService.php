<?php

namespace App\Domain\Products;

use App\Models\Brand;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BrandService
{
    public function __construct(private AuditService $audit) {}

    public function create(array $data, User $by): Brand
    {
        $this->authorize($by);
        $name = $this->validName($data);

        return DB::transaction(function () use ($name) {
            $b = Brand::create(['name' => $name]);
            $this->audit->record(AuditAction::BRAND_CREATED, $b, [], ['name' => $name]);

            return $b;
        });
    }

    public function update(Brand $b, array $data, User $by): Brand
    {
        $this->authorize($by);
        $name = $this->validName($data, $b->id);

        return DB::transaction(function () use ($b, $name) {
            $before = $b->name;
            $b->update(['name' => $name]);
            $this->audit->record(AuditAction::BRAND_UPDATED, $b, ['name' => $before], ['name' => $name]);

            return $b;
        });
    }

    public function delete(Brand $b, User $by): void
    {
        $this->authorize($by);
        if ($b->products()->exists()) {
            throw new ProductRuleException('products.errors.brand_in_use');
        }
        DB::transaction(function () use ($b) {
            $b->delete();
            $this->audit->record(AuditAction::BRAND_DELETED, $b, ['name' => $b->name]);
        });
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('product.update');
    }

    private function validName(array $data, ?int $ignore = null): string
    {
        $name = trim((string) ($data['name'] ?? ''));
        // withTrashed: the DB unique index also covers soft-deleted rows.
        Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:100', Rule::unique('brands', 'name')->ignore($ignore)]])->validate();

        return $name;
    }
}

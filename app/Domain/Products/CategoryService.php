<?php

namespace App\Domain\Products;

use App\Models\Category;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CategoryService
{
    public function __construct(private AuditService $audit) {}

    /** @param array{name_en:string,name_bn?:?string,parent_id?:?int,sort_order?:?int} $data */
    public function create(array $data, User $by): Category
    {
        Gate::forUser($by)->authorize('product.update');
        $v = $this->validated($data);

        return DB::transaction(function () use ($v) {
            $c = Category::create($v);
            $this->audit->record(AuditAction::CATEGORY_CREATED, $c, [], $v);

            return $c;
        });
    }

    public function update(Category $c, array $data, User $by): Category
    {
        Gate::forUser($by)->authorize('product.update');
        $v = $this->validated($data, $c);

        return DB::transaction(function () use ($c, $v) {
            $c->fill($v);
            $before = array_intersect_key($c->getOriginal(), $c->getDirty());
            $after = $c->getDirty();
            $c->save();
            $after && $this->audit->record(AuditAction::CATEGORY_UPDATED, $c, $before, $after);

            return $c;
        });
    }

    public function delete(Category $c, User $by): void
    {
        Gate::forUser($by)->authorize('product.update');
        if ($c->products()->exists() || $c->children()->exists()) {
            throw new ProductRuleException('products.errors.category_in_use');
        }
        DB::transaction(function () use ($c) {
            $c->delete();
            $this->audit->record(AuditAction::CATEGORY_DELETED, $c, ['name_en' => $c->name_en]);
        });
    }

    /** @return list<array{id:int,name_en:string,name_bn:?string,parent_id:?int,sort_order:int,depth:int}> depth-first, siblings by sort_order */
    public function tree(): array
    {
        $by = Category::orderBy('sort_order')->orderBy('name_en')->get()->groupBy(fn ($c) => $c->parent_id ?? 0);
        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $by) {
            foreach ($by->get($parent, []) as $c) {
                $out[] = ['id' => $c->id, 'name_en' => $c->name_en, 'name_bn' => $c->name_bn, 'parent_id' => $c->parent_id, 'sort_order' => $c->sort_order, 'depth' => $depth];
                $walk($c->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    private function validated(array $data, ?Category $c = null): array
    {
        $v = Validator::make($data, [
            'name_en' => ['required', 'string', 'max:100', Rule::unique('categories', 'name_en')->ignore($c?->id)], // also matches soft-deleted rows (DB index)
            'name_bn' => ['nullable', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'sort_order' => ['nullable', 'integer', 'between:-100000,100000'],
        ])->validate();

        $parent = $v['parent_id'] ?? null;
        // Walk the whole ancestor chain of the new parent; reaching $c (or itself) means a cycle.
        for ($id = $parent, $guard = 0; $c && $id && $guard < 1000; $guard++) {
            if ($id === $c->id) {
                throw new ProductRuleException('products.errors.category_cycle');
            }
            $id = Category::withTrashed()->whereKey($id)->value('parent_id');
        }

        return [
            'name_en' => trim($v['name_en']),
            'name_bn' => isset($v['name_bn']) ? (trim($v['name_bn']) ?: null) : null,
            'parent_id' => $parent,
            'sort_order' => (int) ($v['sort_order'] ?? 0),
        ];
    }
}

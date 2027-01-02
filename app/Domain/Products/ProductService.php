<?php

namespace App\Domain\Products;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Models\VatCategory;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductService
{
    private const MAX_UNITS = 3;

    public function __construct(private AuditService $audit, private ProductImageService $images, private ProductUsage $usage) {}

    public function create(array $data, array $units, ?UploadedFile $image, User $by): Product
    {
        Gate::forUser($by)->authorize('product.update');
        $d = $this->validatedData($data);
        $u = $this->validatedUnits($units);
        $d['sku'] = $d['sku'] ?? $this->nextSku();
        $this->assertSkuFree($d['sku']);
        $this->assertBarcodesFree($u, []);

        $newImage = null;
        try {
            return DB::transaction(function () use ($d, $u, $image, &$newImage) {
                $p = Product::create($d); // avg_cost is not fillable, so the DB default 0 applies
                $p->units()->createMany($u);
                if ($image) {
                    $newImage = $this->images->store($p, $image);
                    $p->forceFill(['image_path' => $newImage])->save();
                }
                $this->audit->record(AuditAction::PRODUCT_CREATED, $p, [], ['sku' => $p->sku, 'name_en' => $p->name_en, 'units' => count($u)]);

                return $p->load('units');
            });
        } catch (Throwable $e) {
            $this->images->removePath($newImage);
            throw $e;
        }
    }

    public function update(Product $p, array $data, array $units, ?UploadedFile $image, bool $removeImage, User $by): Product
    {
        Gate::forUser($by)->authorize('product.update');
        $d = $this->validatedData($data, $p->id);
        $u = $this->validatedUnits($units);
        $d['sku'] ??= $p->sku; // empty SKU on edit keeps the current one
        $d['sku'] === $p->sku || $this->assertSkuFree($d['sku'], $p->id);
        $existing = $p->units()->get()->keyBy('id');
        foreach ($u as $row) {
            if (isset($row['id']) && ! $existing->has($row['id'])) {
                throw ValidationException::withMessages(['units' => 'Unknown unit.']);
            }
        }
        $this->assertBarcodesFree($u, $existing->keys()->all());

        $oldPath = $p->image_path;
        $newImage = null;
        try {
            $result = DB::transaction(function () use ($p, $d, $u, $existing, $image, $removeImage, &$newImage) {
                $changed = $this->syncUnits($p, $u, $existing);

                $p->fill($d);
                if ($image) {
                    $newImage = $this->images->store($p, $image);
                    $p->image_path = $newImage;
                } elseif ($removeImage) {
                    $p->image_path = null;
                }
                $after = $p->getDirty();
                $before = array_intersect_key($p->getOriginal(), $after);
                $p->save();
                if (array_key_exists('vat_category_id', $after)) {
                    $name = fn ($id) => $id ? VatCategory::whereKey($id)->value('name') : null;
                    $this->audit->record(AuditAction::VAT_PRODUCT_CATEGORY_CHANGED, $p, ['vat_category' => $name($before['vat_category_id'] ?? null)], ['vat_category' => $name($after['vat_category_id']), 'sku' => $p->sku]);
                    unset($after['vat_category_id'], $before['vat_category_id']);
                }
                if ($after || $changed) {
                    $this->audit->record(AuditAction::PRODUCT_UPDATED, $p, $before, $after + ($changed ? ['units' => 'changed'] : []));
                }

                return $p->load('units');
            });
        } catch (Throwable $e) {
            $this->images->removePath($newImage);
            throw $e;
        }
        if ($oldPath && $oldPath !== $result->image_path) {
            $this->images->removePath($oldPath); // only after the new state is committed
        }

        return $result;
    }

    public function setActive(Product $p, bool $active, User $by): void
    {
        Gate::forUser($by)->authorize('product.update');
        if ($p->is_active === $active) {
            return;
        }
        DB::transaction(function () use ($p, $active) {
            $p->forceFill(['is_active' => $active])->save();
            $this->audit->record($active ? AuditAction::PRODUCT_REACTIVATED : AuditAction::PRODUCT_DEACTIVATED, $p, ['is_active' => ! $active], ['is_active' => $active]);
        });
    }

    public function delete(Product $p, User $by): void
    {
        Gate::forUser($by)->authorize('product.update');
        if ($this->usage->hasTransactions($p)) {
            throw new ProductRuleException('products.errors.product_used');
        }
        DB::transaction(function () use ($p) {
            $p->delete(); // soft delete; units and image stay for history
            $this->audit->record(AuditAction::PRODUCT_DELETED, $p, ['sku' => $p->sku, 'name_en' => $p->name_en]);
        });
    }

    /** Units loaded; avg_cost is not even selected without product.view_cost. */
    public function find(int $id, User $by): Product
    {
        Gate::forUser($by)->authorize('product.view');

        return Product::selectFor($by)->with(['units', 'category', 'brand'])->findOrFail($id);
    }

    /** @return Collection<int, AuditLog> newest first, each with user and a unit_name attribute */
    public function priceHistory(Product $p): Collection
    {
        $names = $p->units()->pluck('unit_name', 'id');
        $unitIds = $names->keys()->all();

        return AuditLog::with('user')->where('action', AuditAction::PRODUCT_PRICE_CHANGED)->where('entity_type', 'product_unit')
            ->whereIn('entity_id', $unitIds)->orderByDesc('id')->get()
            ->each(fn (AuditLog $l) => $l->setAttribute('unit_name', $names[$l->entity_id] ?? null));
    }

    public function costFor(Product $p, User $by): ?string
    {
        if (! Gate::forUser($by)->allows('product.view_cost')) {
            return null;
        }

        return (string) (Product::whereKey($p->id)->value('avg_cost') ?? '0.0000');
    }

    /** Creates, updates and removes units; one price_changed row per unit whose price moved. Returns true if any unit changed. */
    private function syncUnits(Product $p, array $rows, Collection $existing): bool
    {
        $changed = false;
        $keep = collect($rows)->pluck('id')->filter()->all();
        foreach ($existing->except($keep) as $unit) {
            if ($this->usage->unitUsed($unit)) {
                throw new ProductRuleException('products.errors.unit_used');
            }
            $unit->delete();
            $changed = true;
        }
        foreach ($rows as $row) {
            $unit = isset($row['id']) ? $existing[$row['id']] : null;
            unset($row['id']);
            if (! $unit) {
                $p->units()->create($row);
                $changed = true;

                continue;
            }
            if ($this->usage->unitUsed($unit) && bccomp((string) $unit->qty_in_base, $row['qty_in_base'], 3) !== 0) {
                throw new ProductRuleException('products.errors.unit_used');
            }
            $before = ['mrp' => $unit->mrp, 'wholesale_price' => $unit->wholesale_price];
            $unit->fill($row);
            $moved = $unit->isDirty(['mrp', 'wholesale_price']);
            if ($unit->isDirty()) {
                $changed = true;
                $unit->save();
                $moved && $this->audit->record(AuditAction::PRODUCT_PRICE_CHANGED, $unit, $before, ['mrp' => $unit->mrp, 'wholesale_price' => $unit->wholesale_price]);
            }
        }

        return $changed;
    }

    private function validatedData(array $data, ?int $ignore = null): array
    {
        $v = Validator::make($data, [
            'sku' => ['nullable', 'string', 'max:50'],
            'name_en' => ['required', 'string', 'max:150'],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->whereNull('deleted_at')],
            'vat_category_id' => ['nullable', 'integer', Rule::exists('vat_categories', 'id')],
            'min_stock' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'track_expiry' => ['boolean'],
            'show_on_website' => ['boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
        ])->validate();

        $sku = isset($v['sku']) ? trim($v['sku']) : '';

        return [
            'sku' => $sku === '' ? null : $sku,
            'name_en' => trim($v['name_en']),
            'name_bn' => isset($v['name_bn']) ? (trim($v['name_bn']) ?: null) : null,
            'category_id' => $v['category_id'],
            'brand_id' => $v['brand_id'] ?? null,
            'vat_category_id' => $v['vat_category_id'] ?? null,
            'min_stock' => number_format((float) ($v['min_stock'] ?? 0), 3, '.', ''),
            'track_expiry' => (bool) ($v['track_expiry'] ?? false),
            'show_on_website' => (bool) ($v['show_on_website'] ?? true),
            'description' => $v['description'] ?? null,
            'is_active' => (bool) ($v['is_active'] ?? true),
        ];
    }

    /** @return list<array{id?:int,unit_name:string,qty_in_base:string,is_base:bool,mrp:string,wholesale_price:string,barcode:?string}> */
    private function validatedUnits(array $units): array
    {
        $units = array_values($units);
        if (count($units) < 1 || count($units) > self::MAX_UNITS) {
            throw new ProductRuleException('products.errors.unit_count');
        }
        $out = [];
        foreach ($units as $i => $raw) {
            $v = Validator::make($raw, [
                'id' => ['nullable', 'integer'],
                'unit_name' => ['required', 'string', 'max:30'],
                'qty_in_base' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
                'is_base' => ['boolean'],
                'mrp' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
                'wholesale_price' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
                'barcode' => ['nullable', 'string', 'max:50'],
            ], [], ['unit_name' => "units.$i.unit_name"])->validate();
            $barcode = isset($v['barcode']) ? trim($v['barcode']) : '';
            $row = [
                'unit_name' => trim($v['unit_name']),
                'qty_in_base' => number_format((float) $v['qty_in_base'], 3, '.', ''),
                'is_base' => (bool) ($v['is_base'] ?? false),
                'mrp' => number_format((float) $v['mrp'], 2, '.', ''),
                'wholesale_price' => number_format((float) $v['wholesale_price'], 2, '.', ''),
                'barcode' => $barcode === '' ? null : $barcode,
            ];
            if (! empty($v['id'])) {
                $row['id'] = (int) $v['id'];
            }
            $out[] = $row;
        }

        $bases = array_filter($out, fn ($r) => $r['is_base']);
        if (count($bases) !== 1) {
            throw new ProductRuleException('products.errors.base_unit_one');
        }
        foreach ($out as $r) {
            if ($r['is_base'] && bccomp($r['qty_in_base'], '1', 3) !== 0) {
                throw new ProductRuleException('products.errors.base_unit_qty');
            }
            if (! $r['is_base'] && bccomp($r['qty_in_base'], '1', 3) <= 0) {
                throw new ProductRuleException('products.errors.unit_qty');
            }
        }
        if (count(array_unique(array_map(fn ($r) => mb_strtolower($r['unit_name']), $out))) !== count($out)) {
            throw new ProductRuleException('products.errors.unit_name_dup');
        }
        $codes = array_filter(array_column($out, 'barcode'));
        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages(['units' => $this->text('products.errors.barcode_dup', 'Duplicate barcode in this product.')]);
        }

        return $out;
    }

    private function assertSkuFree(string $sku, ?int $ignore = null): void
    {
        $clash = Product::withTrashed()->where('sku', $sku)->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->first(['id', 'name_en', 'name_bn']);
        if ($clash) {
            throw ValidationException::withMessages(['sku' => $this->text('products.errors.sku_taken', 'SKU already used by :name.', ['name' => $clash->name_en])]);
        }
    }

    /** @param list<int> $ownUnitIds units of the product being edited, which may keep their barcodes */
    private function assertBarcodesFree(array $units, array $ownUnitIds): void
    {
        foreach ($units as $i => $row) {
            if (! $row['barcode']) {
                continue;
            }
            $clash = ProductUnit::where('barcode', $row['barcode'])->when($ownUnitIds, fn ($q) => $q->whereNotIn('id', $ownUnitIds))->first();
            if ($clash) {
                $name = Product::withTrashed()->whereKey($clash->product_id)->value('name_en');
                throw ValidationException::withMessages(["units.$i.barcode" => $this->text('products.errors.barcode_taken', 'Barcode already used by :name.', ['name' => $name])]);
            }
        }
    }

    private function nextSku(): string
    {
        $n = (int) Product::withTrashed()->max('id');
        do {
            $sku = sprintf('P%06d', ++$n);
        } while (Product::withTrashed()->where('sku', $sku)->exists());

        return $sku;
    }

    /** Translated message; falls back to English text until the lang key exists. */
    private function text(string $key, string $fallback, array $replace = []): string
    {
        return Lang::has($key) ? __($key, $replace) : strtr($fallback, [':name' => $replace['name'] ?? '']);
    }
}

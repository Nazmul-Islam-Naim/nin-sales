<?php

namespace App\Domain\Imports;

use App\Domain\Retailers\AreaService;
use App\Domain\Retailers\RetailerService;
use App\Models\Area;
use App\Models\Retailer;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class RetailersImporter extends Importer
{
    /** @var array<string, string> phone => shop name, deleted retailers included */
    private array $phones = [];

    /** @var array<string, string> code => shop name */
    private array $codes = [];

    /** @var array<string, int|false> name => id, false when that name belongs to a deleted area */
    private array $areas = [];

    private bool $mayLimit = false;

    public function __construct(private RetailerService $retailers, private AreaService $areaService) {}

    public function permission(): string
    {
        return 'retailer.update';
    }

    public function columns(): array
    {
        return [
            'code' => [false, 'R-001'], 'shop_name' => [true, 'Rahim Store'], 'owner_name' => [false, 'Rahim'], 'phone' => [true, '01711111111'],
            'address' => [false, 'Mirpur 10, Dhaka'], 'area' => [false, 'Mirpur'], 'credit_limit' => [false, '50000'],
        ];
    }

    public function lists(): array
    {
        return ['area' => Area::orderBy('name')->pluck('name')->all()];
    }

    protected function load(User $by): void
    {
        $this->phones = $this->codes = $this->areas = [];
        foreach (Retailer::withTrashed()->toBase()->get(['code', 'phone', 'shop_name']) as $r) {
            $this->phones[$r->phone] = $r->shop_name;
            $this->codes[$this->key($r->code)] = $r->shop_name;
        }
        foreach (Area::withTrashed()->get(['id', 'name', 'deleted_at']) as $a) {
            $this->areas[$this->key($a->name)] = $a->trashed() ? false : $a->id;
        }
        $this->mayLimit = Gate::forUser($by)->allows('retailer.credit_limit');
    }

    protected function inspect(RowCheck $c): void
    {
        $code = $c->text('code', 20);
        if ($this->firstInFile($c, 'code', $code) && $code !== null && isset($this->codes[$this->key($code)])) {
            $c->fail('code', 'taken', ['name' => $this->codes[$this->key($code)]]);
        }
        $phone = $this->phone($c, 'phone', true);
        if ($this->firstInFile($c, 'phone', $phone) && $phone !== null && isset($this->phones[$phone])) {
            $c->fail('phone', 'taken', ['name' => $this->phones[$phone]]);
        }
        $area = $c->text('area', 100);
        if ($area !== null && ($this->areas[$this->key($area)] ?? null) === false) {
            $c->fail('area', 'deleted_name');
        }
        $limit = $c->number('credit_limit', 12, 2) ?? '0.00';
        if (! $this->mayLimit && bccomp($limit, '0', 2) > 0) {
            $c->fail('credit_limit', 'limit_forbidden');
        }
        $c->data = [
            'code' => $code, 'shop_name' => $c->text('shop_name', 150, true), 'owner_name' => $c->text('owner_name', 100), 'phone' => $phone,
            'address' => $c->text('address', 255), 'area' => $area, 'credit_limit' => $limit,
        ];
    }

    public function apply(array $data, User $by, int $logId): void
    {
        $area = $data['area'] === null ? null : $this->areas[$this->key($data['area'])] ??= $this->areaService->create($data['area'], $by)->id;
        $this->retailers->create([
            'shop_name' => $data['shop_name'], 'owner_name' => $data['owner_name'], 'phone' => $data['phone'],
            'address' => $data['address'], 'area_id' => $area, 'credit_limit' => $data['credit_limit'],
        ], $by, $data['code']);
    }
}

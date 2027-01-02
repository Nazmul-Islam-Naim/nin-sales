<?php

namespace App\Domain\Imports;

use App\Domain\Suppliers\SupplierService;
use App\Models\Supplier;
use App\Models\User;

class SuppliersImporter extends Importer
{
    /** @var array<string, string> exact name => name, deleted suppliers included */
    private array $names = [];

    /** @var array<string, string> name without spaces => name, for the near-duplicate warning */
    private array $loose = [];

    /** @var array<string, string> code => name */
    private array $codes = [];

    public function __construct(private SupplierService $suppliers) {}

    public function permission(): string
    {
        return 'supplier.update';
    }

    public function columns(): array
    {
        return ['code' => [false, 'S-001'], 'name' => [true, 'ABC Company'], 'contact_person' => [false, 'Mr. Hasan'], 'phone' => [false, '01911111111'], 'address' => [false, 'Dhaka']];
    }

    protected function load(User $by): void
    {
        $this->names = $this->loose = $this->codes = [];
        foreach (Supplier::withTrashed()->get(['code', 'name', 'deleted_at']) as $s) {
            $this->names[$this->key($s->name)] = $s->name;
            $this->codes[$this->key($s->code)] = $s->name;
            if (! $s->trashed()) {
                $this->loose[$this->squash($s->name)] = $s->name;
            }
        }
    }

    protected function inspect(RowCheck $c): void
    {
        $code = $c->text('code', 20);
        if ($this->firstInFile($c, 'code', $code) && $code !== null && isset($this->codes[$this->key($code)])) {
            $c->fail('code', 'taken', ['name' => $this->codes[$this->key($code)]]);
        }
        $name = $c->text('name', 150, true);
        if ($this->firstInFile($c, 'name', $name) && $name !== null) {
            if (isset($this->names[$this->key($name)])) {
                $c->fail('name', 'taken', ['name' => $this->names[$this->key($name)]]);
            } elseif (isset($this->loose[$this->squash($name)])) {
                $c->warn('name', 'similar', ['name' => $this->loose[$this->squash($name)]]);
            }
            $this->loose[$this->squash($name)] ??= $name; // also warns about a near-duplicate later in the same file
        }
        $c->data = ['code' => $code, 'name' => $name, 'contact_person' => $c->text('contact_person', 100), 'phone' => $this->phone($c, 'phone', false), 'address' => $c->text('address', 255)];
    }

    public function apply(array $data, User $by, int $logId): void
    {
        $code = $data['code'];
        unset($data['code']);
        $this->suppliers->create($data, $by, $code);
    }

    private function squash(string $s): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $s));
    }
}

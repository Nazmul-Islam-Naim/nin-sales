<?php

namespace App\Domain\Shop;

use App\Models\ProductUnit;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

// spec: 029-public-catalog-website
/** The visitor's list, kept in the session as unit id => quantity. Names and prices are always read fresh. */
class RequestList
{
    public const MAX_LINES = 50;

    private const KEY = 'shop.list';

    public function __construct(private Session $session, private CatalogQuery $catalog) {}

    /** Zero removes the line. $add puts the quantity on top of what is already there. */
    public function put(int $unitId, string $qty, bool $add = false): void
    {
        $qty = self::quantity($qty);
        $list = $this->raw();
        if (bccomp($qty, '0', 3) === 0) {
            unset($list[$unitId]);
            $this->session->put(self::KEY, $list);

            return;
        }
        if ($this->catalog->units([$unitId])->isEmpty()) {
            throw ValidationException::withMessages(['qty' => __('shop.errors.gone')]);
        }
        if (! isset($list[$unitId]) && count($list) >= self::MAX_LINES) {
            throw ValidationException::withMessages(['qty' => __('shop.errors.too_many_lines')]);
        }
        $list[$unitId] = $add ? self::quantity(bcadd($list[$unitId] ?? '0', $qty, 3)) : $qty;
        $this->session->put(self::KEY, $list);
    }

    /** @return Collection<int, array{unit:ProductUnit,qty:string}> products hidden since then drop out */
    public function lines(): Collection
    {
        $list = $this->raw();
        $units = $list ? $this->catalog->units(array_keys($list)) : collect();

        return collect($list)->filter(fn ($q, $id) => $units->has($id))->map(fn ($q, $id) => ['unit' => $units[$id], 'qty' => $q]);
    }

    public function count(): int
    {
        return $this->lines()->count();
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    private static function quantity(string $raw): string
    {
        $s = trim(strtr($raw, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
        if (! preg_match('/^\d{1,5}(\.\d{1,3})?$/', $s)) {
            throw ValidationException::withMessages(['qty' => __('shop.errors.qty')]);
        }

        return bcadd($s, '0', 3);
    }

    /** @return array<int, string> */
    private function raw(): array
    {
        return $this->session->get(self::KEY, []);
    }
}

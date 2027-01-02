<?php

namespace App\Domain\Deliveries;

use App\Models\Delivery;
use App\Models\InvoiceItem;
use App\Support\Numeric;
use Illuminate\Support\Collection;

/** What a driver page or trip sheet may read. By construction it holds no price, total, due, cost or courier fee. */
final readonly class DeliveryViewModel
{
    /** @param list<array{name:string, quantity:string, unit:string}> $items */
    private function __construct(
        public int $id,
        public string $invoiceNo,
        public string $method,
        public string $status,
        public string $shopName,
        public string $address,
        public string $phone,
        public string $area,
        public string $note,
        public ?int $tripId,
        public string $tripNo,
        public string $createdAt,
        public ?string $deliveredAt,
        public array $items,
    ) {}

    /**
     * @param  Collection<int, Delivery>  $deliveries
     * @return list<self> same order; a fixed number of queries
     */
    public static function collect(Collection $deliveries): array
    {
        $deliveries = $deliveries->toBase();
        (new \Illuminate\Database\Eloquent\Collection($deliveries->all()))->load([
            'trip:id,trip_no', 'invoice' => fn ($q) => $q->select(['id', 'invoice_no', 'retailer_id']),
            'invoice.retailer' => fn ($q) => $q->withTrashed()->select(['id', 'shop_name', 'address', 'phone', 'area_id']), 'invoice.retailer.area',
        ]);
        $items = InvoiceItem::whereIn('invoice_id', $deliveries->pluck('invoice_id'))->orderBy('id')->select(['id', 'invoice_id', 'product_unit_id', 'quantity'])
            ->with(['unit:id,product_id,unit_name', 'unit.product' => fn ($q) => $q->withTrashed()->select(['id', 'name_bn', 'name_en'])])->get()->groupBy('invoice_id');

        return $deliveries->map(fn (Delivery $d) => self::make($d, $items->get($d->invoice_id, collect())))->values()->all();
    }

    private static function make(Delivery $d, Collection $items): self
    {
        $retailer = $d->invoice->retailer;
        $bn = app()->getLocale() === 'bn';
        $name = fn ($m) => $m ? (string) ($bn ? ($m->name_bn ?: $m->name_en) : ($m->name_en ?: $m->name_bn)) : '';

        return new self(
            $d->id, $d->invoice->invoice_no, $d->method, $d->status, (string) $retailer->shop_name, (string) $retailer->address, (string) $retailer->phone,
            (string) ($retailer->area->name ?? ''), (string) $d->note, $d->trip_id, (string) ($d->trip->trip_no ?? ''), $d->created_at->toDateTimeString(), $d->delivered_at?->toDateTimeString(),
            $items->map(fn (InvoiceItem $i) => [
                'name' => $name($i->unit->product), 'quantity' => rtrim(rtrim((string) $i->quantity, '0'), '.'), 'unit' => (string) $i->unit->unit_name,
            ])->values()->all(),
        );
    }

    /** "Soap 3 Piece, Oil 1 Carton" */
    public function itemsSummary(): string
    {
        return implode(', ', array_map(fn ($i) => $i['name'].' '.Numeric::format($i['quantity']).' '.$i['unit'], $this->items));
    }
}

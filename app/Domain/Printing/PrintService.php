<?php

namespace App\Domain\Printing;

use App\Domain\Retailers\RetailerBalance;
use App\Domain\Settings\SettingService;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PrinterProfile;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Builds cost-free print views. Callers pass documents loaded the way the document services load them for the user
 * (InvoiceService::find / PaymentService::find / CreditNoteService::find); only named, public fields are read here.
 */
class PrintService
{
    public function __construct(
        private AuditService $audit,
        private SettingService $settings,
        private RetailerBalance $balance,
    ) {}

    public function invoiceView(Invoice $i, PrinterProfile $p, User $by, int $copyNo = 1): PrintDocumentView
    {
        Gate::forUser($by)->authorize('invoice.view');
        $lines = [];
        foreach ($i->items as $it) {
            $lines[] = $this->line($it->unit?->product, $it->quantity, $it->unit?->unit_name, $it->mrp, $it->unit_price, $it->line_total, $it->vat_rate, $it->vat_amount);
        }
        $vat = $this->vat($i->vat_mode_snapshot, '6.3', $i->retailer->bin, (bool) $i->prices_include_vat);
        $paid = bcadd((string) $i->paid_amount, '0', 2);
        $due = bcsub((string) $i->total, $paid, 2);
        $totals = [['key' => 'subtotal', 'amount' => $this->m($i->subtotal)]];
        bccomp((string) $i->discount_total, '0', 2) > 0 && $totals[] = ['key' => 'discount', 'amount' => $this->m($i->discount_total)];
        array_push($totals, ...$this->withVat($vat, $i->vat_total, ['key' => 'total', 'amount' => $this->m($i->total)]));
        array_push($totals, ['key' => 'paid', 'amount' => $paid], ['key' => 'due_invoice', 'amount' => $due]);
        if ($p->shows('previous_due')) {
            array_push($totals, ['key' => 'previous_due', 'amount' => $this->m($i->due_before)], ['key' => 'total_due', 'amount' => bcadd($this->m($i->due_before), $due, 2)]);
        }

        return $this->make('invoice', $i->invoice_no, $i->invoice_date->toDateString(), [$i->retailer->shop_name, $i->retailer->phone], $lines, $totals, null, $i->note, $i->status === 'void', $p, $copyNo, $vat);
    }

    public function receiptView(Payment $pay, PrinterProfile $p, User $by, int $copyNo = 1): PrintDocumentView
    {
        Gate::forUser($by)->authorize('payment.view');
        $totals = [['key' => 'amount', 'amount' => $this->m($pay->amount)], ['key' => 'due_after', 'amount' => $this->due($pay->retailer_id)]];

        return $this->make('receipt', $pay->payment_no, $pay->paid_on->toDateString(), [$pay->retailer->shop_name, $pay->retailer->phone], [], $totals, $pay->account?->name.($pay->reference ? ' · '.$pay->reference : ''), $pay->note, $pay->status === 'reversed', $p, $copyNo);
    }

    public function creditNoteView(CreditNote $n, PrinterProfile $p, User $by, int $copyNo = 1): PrintDocumentView
    {
        Gate::forUser($by)->authorize('credit_note.view');
        $lines = [];
        foreach ($n->items as $it) {
            $src = $it->invoiceItem;
            $lines[] = $this->line($src?->unit?->product, $it->quantity, $src?->unit?->unit_name, $src?->mrp, $it->unit_price, $it->line_total, $src?->vat_rate, $it->vat_amount);
        }
        $vat = $this->vat((string) $n->invoice?->vat_mode_snapshot, '6.7', $n->retailer->bin, (bool) $n->invoice?->prices_include_vat);
        $totals = [...$this->withVat($vat, $n->vat_total, ['key' => 'credit_total', 'amount' => $this->m($n->total)]), ['key' => 'due_after', 'amount' => $this->due($n->retailer_id)]];

        return $this->make('credit_note', $n->credit_note_no, $n->note_date->toDateString(), [$n->retailer->shop_name, $n->retailer->phone], $lines, $totals, null, $n->reason, $n->status === 'void', $p, $copyNo, $vat);
    }

    /** Goods sent back to a supplier. Shows purchase prices, so only for those who may see them; nothing is recorded. */
    public function debitNoteView(SupplierReturn $n, PrinterProfile $p, User $by): PrintDocumentView
    {
        Gate::forUser($by)->authorize('purchase.view');
        Gate::forUser($by)->any(['purchase.create', 'product.view_cost']) || Gate::forUser($by)->authorize('product.view_cost');
        $lines = [];
        foreach ($n->items as $it) {
            $rate = bccomp((string) $it->line_total, '0', 2) > 0 ? bcdiv(bcmul((string) $it->vat_amount, '100', 4), (string) $it->line_total, 4) : '0';
            $lines[] = $this->line($it->purchaseItem?->unit?->product, $it->quantity, $it->purchaseItem?->unit?->unit_name, null, $it->unit_cost, $it->line_total, (string) round((float) $rate, 2), $it->vat_amount);
        }
        $vat = $this->vat((string) $n->purchase?->vat_mode_snapshot, '6.8', null, false);

        return $this->make('debit_note', $n->return_no, $n->return_date->toDateString(), [$n->supplier->name, $n->supplier->phone], $lines,
            $this->withVat($vat, $n->vat_total, ['key' => 'total', 'amount' => $this->m($n->total)]), null, $n->reason, $n->status === 'void', $p, 1, $vat);
    }

    /** A price offer (spec 030): no Mushak layout or BIN, because it is not a tax document. Nothing is recorded. */
    public function quotationView(Quotation $q, PrinterProfile $p, User $by): PrintDocumentView
    {
        Gate::forUser($by)->authorize('quotation.view');
        $lines = [];
        foreach ($q->items as $it) {
            $lines[] = $this->line($it->unit?->product, $it->quantity, $it->unit?->unit_name, $it->mrp, $it->unit_price, $it->line_total);
        }
        $totals = [['key' => 'subtotal', 'amount' => $this->m($q->subtotal)]];
        bccomp((string) $q->discount_total, '0', 2) > 0 && $totals[] = ['key' => 'discount', 'amount' => $this->m($q->discount_total)];
        $vat = bccomp((string) $q->vat_total, '0', 2) > 0 ? ['included' => $q->prices_include_vat] : null;
        array_push($totals, ...$this->withVat($vat, $q->vat_total, ['key' => 'total', 'amount' => $this->m($q->total)]));

        return $this->make('quotation', $q->quotation_no, $q->quotation_date->toDateString(), [$q->retailer->shop_name, $q->retailer->phone], $lines, $totals, null, $q->note, $q->status === 'cancelled', $p, 1, null, $q->valid_until->toDateString());
    }

    /** A fixed sample so the profile preview and the test print look like a real, busy document. */
    public function testView(PrinterProfile $p): PrintDocumentView
    {
        $names = ['প্রিমিয়াম সরিষার তেল ৫ লিটার বোতল', 'মিনিকেট চাল সুপার ফাইন ২৫ কেজি বস্তা', 'ডিটারজেন্ট পাউডার ১ কেজি প্যাকেট', 'Sample Biscuit Family Pack', 'লাক্স সাবান ১০০ গ্রাম', 'চা পাতা দানাদার ৪০০ গ্রাম'];
        $lines = [];
        foreach ($names as $k => $name) {
            $qty = (string) ($k + 2);
            $price = (string) (40 + $k * 15).'.00';
            $lines[] = ['name' => $name, 'qty' => $qty.' Piece', 'mrp' => bcadd($price, '5', 2), 'price' => $price, 'total' => bcmul($price, $qty, 2)];
        }
        $subtotal = array_reduce($lines, fn ($c, $l) => bcadd($c, $l['total'], 2), '0.00');
        $total = bcsub($subtotal, '20.00', 2);
        $totals = [['key' => 'subtotal', 'amount' => $subtotal], ['key' => 'discount', 'amount' => '20.00'], ['key' => 'total', 'amount' => $total], ['key' => 'paid', 'amount' => '500.00'], ['key' => 'due_invoice', 'amount' => bcsub($total, '500.00', 2)]];
        if ($p->shows('previous_due')) {
            array_push($totals, ['key' => 'previous_due', 'amount' => '1500.00'], ['key' => 'total_due', 'amount' => bcadd('1500.00', bcsub($total, '500.00', 2), 2)]);
        }

        return $this->make('test', 'TEST-000001', now()->toDateString(), ['নমুনা দোকান (Sample Shop)', '01700000000'], $lines, $totals, null, 'Sample note', false, $p, 1);
    }

    /** One transaction: lock the row, bump print_count, log copy_no. Test prints never call this. */
    public function recordPrint(Invoice|Payment|CreditNote $doc, User $by): array
    {
        $gate = Gate::forUser($by);
        $gate->authorize('invoice.print');
        $gate->authorize(match (true) {
            $doc instanceof Invoice => 'invoice.view',
            $doc instanceof Payment => 'payment.view',
            default => 'credit_note.view',
        });

        return DB::transaction(function () use ($doc) {
            // Raw query: payments and credit_notes are insert-only models; this counter is the one allowed bookkeeping column.
            $row = DB::table($doc->getTable())->where('id', $doc->id)->lockForUpdate();
            $n = (int) $row->value('print_count') + 1;
            DB::table($doc->getTable())->where('id', $doc->id)->update(['print_count' => $n]);
            $doc->setRawAttributes(['print_count' => $n] + $doc->getAttributes(), true);
            $this->audit->record(AuditAction::INVOICE_PRINTED, $doc, [], ['copy_no' => $n, 'is_reprint' => $n > 1]);

            return ['copy_no' => $n, 'is_reprint' => $n > 1];
        });
    }

    /** @param array{0:string, 1:?string} $party shop name, phone */
    private function make(string $kind, string $number, string $date, array $party, array $lines, array $totals, ?string $account, ?string $note, bool $void, PrinterProfile $p, int $copyNo, ?array $vat = null, ?string $validUntil = null): PrintDocumentView
    {
        if (! $p->shows('mrp')) {
            $lines = array_map(fn ($l) => array_merge($l, ['mrp' => null]), $lines);
        }
        $notes = [];
        $void && $notes[] = __('printing.print.void');
        $p->shows('notes') && ($note = trim((string) $note)) !== '' && $notes[] = $note;
        $logo = $this->settings->get('logo_path');

        return new PrintDocumentView(
            $kind, $number, $date,
            [
                'name' => $this->settings->string('company_name'), 'address' => $this->settings->string('company_address'),
                'phone' => $this->settings->string('company_phone'),
                'logo_url' => $p->show_logo && $logo ? asset('storage/'.ltrim((string) $logo, '/')) : null,
            ],
            ['name' => $party[0], 'phone' => (string) $party[1]],
            array_values($lines), $totals, $account, $notes ? implode("\n", $notes) : null,
            ($p->footer_text ?: $this->settings->string('invoice_footer')) ?: null,
            $copyNo, $copyNo > 1, $vat, $validUntil,
        );
    }

    /** VAT and BIN lines belong to documents issued in registered mode only, whatever the mode is today. */
    private function vat(string $mode, string $layout, ?string $partyBin, bool $included): ?array
    {
        return $mode !== 'registered' ? null : ['layout' => $layout, 'seller_bin' => $this->settings->string('bin'), 'party_bin' => (string) $partyBin, 'included' => $included];
    }

    /** VAT goes before the total it was added to, or after the total that already holds it. */
    private function withVat(?array $vat, mixed $amount, array $total): array
    {
        return match (true) {
            $vat === null => [$total],
            $vat['included'] => [$total, ['key' => 'vat_included', 'amount' => $this->m($amount)]],
            default => [['key' => 'vat', 'amount' => $this->m($amount)], $total],
        };
    }

    private function line(?Product $product, mixed $qty, ?string $unit, mixed $mrp, mixed $price, mixed $total, mixed $vatRate = 0, mixed $vat = 0): array
    {
        $bn = app()->getLocale() === 'bn';
        $name = $product ? ($bn ? ($product->name_bn ?: $product->name_en) : ($product->name_en ?: $product->name_bn)) : '';
        $q = str_contains((string) $qty, '.') ? rtrim(rtrim((string) $qty, '0'), '.') : (string) $qty;

        return [
            'name' => (string) $name, 'qty' => trim($q.' '.$unit), 'mrp' => $mrp === null ? null : $this->m($mrp),
            'price' => $this->m($price), 'total' => $this->m($total), 'vat_rate' => $this->m($vatRate), 'vat' => $this->m($vat),
        ];
    }

    private function m(mixed $v): string
    {
        return bcadd((string) $v, '0', 2);
    }

    private function due(int $retailerId): string
    {
        return $this->balance->for([$retailerId])[$retailerId]['due'] ?? '0.00';
    }
}

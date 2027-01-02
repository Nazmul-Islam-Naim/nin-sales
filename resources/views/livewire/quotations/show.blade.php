{{-- spec: 030-inbox-and-quotation --}}
@php
  $money = fn ($v) => \App\Support\Money::format($v);
  $date = fn ($d) => \App\Support\Numeric::format($d, 'date');
  $qty = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
  $state = $q->state();
@endphp
<div>
  <x-page-header :title="$q->quotation_no" :subtitle="$q->retailer->shop_name.' · '.$date($q->quotation_date)">
    <x-button href="/quotations"><x-icon name="chevron-down" class="rotate-90" />{{ __('quotations.back') }}</x-button>
    <x-print-button route="quotations.print" :param="$q->id" />
    @if ($canCreate)<x-button href="/quotations/create?from={{ $q->id }}"><x-icon name="plus" />{{ __('quotations.copy') }}</x-button>@endif
    @if ($canCreate && $q->status === 'open')<x-button variant="danger" wire:click="openCancel">{{ __('quotations.cancel') }}</x-button>@endif
    @if ($canOrder)<x-button variant="primary" href="/orders/create?quotation={{ $q->id }}"><x-icon name="check" />{{ __('quotations.to_order') }}</x-button>@endif
  </x-page-header>

  @if (session('quotation_saved'))<p role="status" class="mb-5 flex items-center gap-2 rounded-md bg-ok-soft px-4 py-3 text-ok"><x-icon name="check" />{{ __('quotations.saved') }}</p>@endif
  @if ($errors->has('form'))<p role="alert" class="mb-5 flex items-start gap-2 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif
  @if ($state === 'expired')<p class="mb-5 flex items-start gap-2 rounded-md bg-warn-soft px-4 py-3 text-warn"><x-icon name="clock" class="mt-0.5 shrink-0" />{{ __('quotations.expired_hint') }}</p>@endif

  <x-card :title="__('quotations.header')" class="mb-5">
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4 text-[14.5px]">
      <div><dt class="text-text-2 text-[13px]">{{ __('quotations.state_label') }}</dt><dd class="mt-0.5"><x-quotation-state :state="$state" /></dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('quotations.valid_until') }}</dt><dd>{{ $date($q->valid_until) }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('quotations.retailer') }}</dt><dd class="break-words">{{ $q->retailer->shop_name }} <span class="tnum text-text-2">{{ $q->retailer->phone }}</span></dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('quotations.created_by') }}</dt><dd>{{ $q->creator->name ?? '—' }}</dd></div>
      @if ($q->invoice)<div><dt class="text-text-2 text-[13px]">{{ __('quotations.invoice') }}</dt><dd class="tnum">@if ($canInvoice)<a href="/invoices/{{ $q->invoice->invoice_no }}" class="text-primary-ink font-semibold hover:underline">{{ $q->invoice->invoice_no }}</a>@else{{ $q->invoice->invoice_no }}@endif @if ($q->invoice->status === 'void')<x-badge status="bad">{{ __('inbox.invoice_void') }}</x-badge>@endif</dd></div>@endif
      @if ($q->request)<div><dt class="text-text-2 text-[13px]">{{ __('quotations.request') }}</dt><dd class="tnum">@if ($canInbox)<a href="/inbox/{{ $q->request->id }}" class="text-primary-ink font-semibold hover:underline">{{ $q->request->reference }}</a>@else{{ $q->request->reference }}@endif</dd></div>@endif
      @if ($q->note)<div class="sm:col-span-2"><dt class="text-text-2 text-[13px]">{{ __('quotations.note') }}</dt><dd class="break-words">{{ $q->note }}</dd></div>@endif
    </dl>
  </x-card>

  <x-card :title="__('invoices.title.items')" flush class="mb-5">
    <x-table :caption="__('invoices.title.items')" class="min-w-[640px]">
      <x-slot:head><tr>
        <x-table.th>{{ __('invoices.fields.product') }}</x-table.th><x-table.th>{{ __('invoices.fields.unit') }}</x-table.th><x-table.th right>{{ __('invoices.fields.quantity') }}</x-table.th>
        <x-table.th right>{{ __('invoices.fields.unit_price') }}</x-table.th><x-table.th right>{{ __('invoices.fields.line_discount') }}</x-table.th><x-table.th right>{{ __('invoices.fields.line_total') }}</x-table.th>
      </tr></x-slot:head>
      @foreach ($q->items as $it)
        <tr wire:key="i-{{ $it->id }}">
          <x-table.td class="break-words font-semibold">{{ \App\Livewire\Products\Names::pick($it->unit?->product?->name_bn, $it->unit?->product?->name_en) }}</x-table.td>
          <x-table.td>{{ $it->unit?->unit_name }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ $qty($it->quantity) }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ $money($it->unit_price) }}@if (bccomp($it->unit_price, $it->list_price, 2) !== 0)<span class="block text-[12.5px] text-text-2">{{ __('quotations.list_price', ['price' => $money($it->list_price)]) }}</span>@endif</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ $money($it->discount_amount) }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ $money($it->line_total) }}</x-table.td>
        </tr>
      @endforeach
    </x-table>
    <dl class="ml-auto max-w-sm border-t border-line p-4 text-[14.5px]">
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.subtotal') }}</dt><dd class="tnum">{{ $money($q->subtotal) }}</dd></div>
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.discount') }}</dt><dd class="tnum">{{ $money($q->discount_total) }}</dd></div>
      @if ((float) $q->vat_total > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($q->prices_include_vat ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum">{{ $money($q->vat_total) }}</dd></div>@endif
      <div class="flex justify-between gap-3 border-t border-line py-1 font-semibold"><dt>{{ __('invoices.fields.total') }}</dt><dd class="tnum">{{ $money($q->total) }}</dd></div>
    </dl>
  </x-card>

  @if ($cancelOpen)
    <x-dialog :title="__('quotations.cancel_title', ['no' => $q->quotation_no])">
      <p class="text-text-2">{{ __('quotations.cancel_text') }}</p>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('quotations.keep') }}</x-button>
        <x-button variant="danger" wire:click="cancel" wire:loading.attr="disabled" wire:target="cancel">{{ __('quotations.cancel') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

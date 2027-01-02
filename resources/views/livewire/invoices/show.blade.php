{{-- contract: 012-order-and-invoice v1 · print: 015-print-and-printer-profiles v1 --}}
@php
  $isVoid = $inv->status === 'void';
  $hasVat = (float) $inv->vat_total > 0;
  $due = bcsub((string) $inv->total, (string) $inv->paid_amount, 2);
  $dueAfter = bcsub(bcadd((string) $inv->due_before, (string) $inv->total, 2), (string) $inv->paid_amount, 2);
  $pname = function ($item) use ($units, $products) {
      $pr = $products[$units[$item->product_unit_id]->product_id ?? 0] ?? null;
      return $pr ? (app()->getLocale() === 'bn' ? ($pr->name_bn ?: $pr->name_en) : ($pr->name_en ?: $pr->name_bn)) : '#'.$item->product_unit_id;
  };
  $qty = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
  $has = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
@endphp
<div>
  <x-page-header :title="$inv->invoice_no" :subtitle="($retailer->shop_name ?? '').' · '.\App\Support\Numeric::format($inv->invoice_date, 'date')">
    <x-button href="/invoices"><x-icon name="chevron-down" class="rotate-90" />{{ __('invoices.actions.back') }}</x-button>
    <x-print-button route="invoices.print" :param="$inv->id" />
    @if (! $isVoid && $has('credit-notes.create'))<x-button href="{{ route('credit-notes.create', ['invoice' => $inv->id]) }}">{{ __('invoices.actions.return') }}</x-button>@endif
    @if ($canDeliver && ! $delivery)<x-button href="{{ route('deliveries.create', ['invoice' => $inv->id]) }}"><x-icon name="truck" />{{ __('invoices.actions.delivery') }}</x-button>@endif
    @if ($canVoid)<x-button variant="danger" wire:click="openVoid">{{ __('invoices.actions.void') }}</x-button>@endif
  </x-page-header>

  @if ($saved && ! $isVoid)
    <p role="status" class="mb-4 rounded-md border border-ok bg-ok-soft text-ok px-4 py-3 flex items-start gap-2"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('invoices.toast.created') }}</p>
  @endif
  @if ($isVoid)
    <div role="status" class="mb-5 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3">
      <p class="flex items-start gap-2 font-semibold"><x-icon name="x-circle" class="mt-0.5 shrink-0" />{{ __('invoices.warnings.voided_banner') }}</p>
      <p class="mt-1 break-words">{{ __('invoices.fields.reason') }}: {{ $inv->void_reason }}</p>
      <p class="text-[13px]">{{ __('invoices.fields.user') }}: {{ $users[$inv->voided_by] ?? __('invoices.fields.none') }} · {{ $inv->voided_at ? \App\Support\Numeric::format($inv->voided_at, 'datetime') : '' }}</p>
    </div>
  @endif
  @if ($inv->over_limit)
    <p class="mb-5 rounded-md border border-warn bg-warn-soft text-warn px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('invoices.warnings.over_limit_note', ['limit' => \App\Support\Money::format($inv->credit_limit_snapshot)]) }}@if ($inv->creditApproval) {{ __('credit.approved_by', ['name' => $inv->creditApproval->decider?->name ?? '—']) }}@endif</p>
  @endif

  <div class="mb-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
    <x-card :title="__('invoices.fields.total')"><p class="text-2xl font-semibold tnum text-right {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($inv->total) }}</p></x-card>
    <x-card :title="__('invoices.fields.paid')"><p class="text-2xl font-semibold tnum text-right {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($inv->paid_amount) }}</p></x-card>
    <x-card :title="__('invoices.fields.due')"><p class="text-2xl font-semibold tnum text-right {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($due) }}</p></x-card>
    <x-card :title="__('invoices.fields.status')">
      @if ($isVoid)<x-badge status="bad">{{ __('invoices.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('invoices.status.active') }}</x-badge>@endif
      @if ($inv->over_limit)<x-badge status="accent" class="ml-1">{{ __('invoices.status.over_limit') }}</x-badge>@endif
      @if ($delivery)
        <p class="mt-3 text-[13px] text-text-2">{{ __('invoices.actions.delivery') }}:
          @if ($canOpenDelivery)<a href="/deliveries/{{ $delivery->id }}" class="hover:underline"><x-delivery-status :status="$delivery->status" /></a>@else<x-delivery-status :status="$delivery->status" />@endif</p>
      @endif
    </x-card>
  </div>

  <x-card :title="__('invoices.title.header')" class="mb-5">
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4 text-[14.5px]">
      <div><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.retailer') }}</dt><dd class="break-words">@if ($retailer)<a href="/retailers/{{ $retailer->id }}" class="text-primary-ink font-semibold hover:underline">{{ $retailer->shop_name }}</a>@endif</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.date') }}</dt><dd>{{ \App\Support\Numeric::format($inv->invoice_date, 'date') }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.created_by') }}</dt><dd>{{ $users[$inv->created_by] ?? __('invoices.fields.none') }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.due_before') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->due_before) }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.due_after') }}</dt><dd class="tnum">{{ \App\Support\Money::format($dueAfter) }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.credit_limit') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->credit_limit_snapshot) }}</dd></div>
      <div class="sm:col-span-2"><dt class="text-text-2 text-[13px]">{{ __('invoices.fields.note') }}</dt><dd class="break-words">{{ $inv->note ?: __('invoices.fields.none') }}</dd></div>
    </dl>
  </x-card>

  <x-card :title="__('invoices.title.items')" flush class="mb-5">
    <x-table :caption="__('invoices.title.items')" class="{{ $showCost ? 'min-w-[1000px]' : 'min-w-[760px]' }}">
      <x-slot:head>
        <tr>
          <x-table.th>{{ __('invoices.fields.product') }}</x-table.th>
          <x-table.th>{{ __('invoices.fields.lot') }}</x-table.th>
          <x-table.th>{{ __('invoices.fields.unit') }}</x-table.th>
          <x-table.th right>{{ __('invoices.fields.quantity') }}</x-table.th>
          <x-table.th right>{{ __('invoices.fields.unit_price') }}</x-table.th>
          <x-table.th right>{{ __('invoices.fields.line_discount') }}</x-table.th>
          <x-table.th right>{{ __('invoices.fields.line_total') }}</x-table.th>
          @if ($hasVat)<x-table.th right>{{ __('vat.fields.vat') }}</x-table.th>@endif
          @if ($showCost)<x-table.th right>{{ __('invoices.fields.cost') }}</x-table.th><x-table.th right>{{ __('invoices.fields.profit') }}</x-table.th>@endif
        </tr>
      </x-slot:head>
      @foreach ($inv->items as $it)
        <tr wire:key="item-{{ $it->id }}">
          <x-table.td class="break-words font-semibold">{{ $pname($it) }}@if ($it->price_source === 'manual')<span class="ml-1 text-[12.5px] font-normal text-warn">({{ __('invoices.fields.price_changed') }})</span>@endif</x-table.td>
          <x-table.td class="whitespace-nowrap tnum">@if ($it->stock_lot_id)#{{ $it->stock_lot_id }}@if ($lots[$it->stock_lot_id]->expiry_date ?? null) · {{ \App\Support\Numeric::format($lots[$it->stock_lot_id]->expiry_date, 'date') }}@endif @else — @endif</x-table.td>
          <x-table.td>{{ $units[$it->product_unit_id]->unit_name ?? '—' }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ $qty($it->quantity) }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->unit_price) }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->discount_amount) }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ \App\Support\Money::format($it->line_total) }}</x-table.td>
          @if ($hasVat)<x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->vat_amount) }} <span class="text-[12.5px] text-text-2">({{ $qty($it->vat_rate) }}%)</span></x-table.td>@endif
          @if ($showCost)
            <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($cost['lines'][$it->id]) }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format(bcsub(bcsub((string) $it->line_total, $inv->prices_include_vat ? (string) $it->vat_amount : '0', 2), $cost['lines'][$it->id], 2)) }}</x-table.td>
          @endif
        </tr>
      @endforeach
    </x-table>
  </x-card>

  <x-card :title="__('invoices.title.totals')" class="mb-5">
    <dl class="ml-auto max-w-sm text-[14.5px]">
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.subtotal') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->subtotal) }}</dd></div>
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.discount') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->discount_total) }}</dd></div>
      @if ((float) $inv->vat_total > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($inv->prices_include_vat ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->vat_total) }}</dd></div>@endif
      <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.total') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->total) }}</dd></div>
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.paid') }}</dt><dd class="tnum">{{ \App\Support\Money::format($inv->paid_amount) }}</dd></div>
      <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.due') }}</dt><dd class="tnum">{{ \App\Support\Money::format($due) }}</dd></div>
      @if ($showCost)
        <div class="flex justify-between gap-3 py-1 mt-2 border-t border-line"><dt class="text-text-2">{{ __('invoices.fields.cost') }}</dt><dd class="tnum">{{ \App\Support\Money::format($cost['total']) }}</dd></div>
        <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('invoices.fields.profit') }}</dt><dd class="tnum">{{ \App\Support\Money::format(bcsub(bcsub((string) $inv->total, (string) $inv->vat_total, 2), $cost['total'], 2)) }}</dd></div>
      @endif
    </dl>
  </x-card>

  @if ($voidOpen)
    <x-dialog :title="__('invoices.title.void', ['no' => $inv->invoice_no])">
      <p class="text-text-2">{{ __('invoices.warnings.void_text') }}</p>
      <x-field :label="__('invoices.fields.reason')" name="voidReason" class="mt-4 !mb-0" required>
        <x-input name="voidReason" wire:model="voidReason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('invoices.actions.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmVoid" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('invoices.actions.confirm_void') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

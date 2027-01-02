{{-- contract: 014-retailer-return-credit-note v1 · print: 015-print-and-printer-profiles v1 --}}
@php
  $isVoid = $cn->status === 'void';
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $qty = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
  $pname = function ($item) use ($src) {
      $pr = $src[$item->invoice_item_id]->unit->product ?? null;
      return $pr ? (app()->getLocale() === 'bn' ? ($pr->name_bn ?: $pr->name_en) : ($pr->name_en ?: $pr->name_bn)) : '#'.$item->invoice_item_id;
  };
  // Cost/loss: the service only returns cost_total on items for product.view_cost users.
  $hasCost = $showCost && $cn->items->contains(fn ($i) => isset($i->cost_total));
@endphp
<div>
  <x-page-header :title="$cn->credit_note_no" :subtitle="($retailer->shop_name ?? '').' · '.\App\Support\Numeric::format($cn->note_date, 'date')">
    <x-button href="/credit-notes"><x-icon name="chevron-down" class="rotate-90" />{{ __('credit_notes.actions.back') }}</x-button>
    <x-print-button route="credit-notes.print" :param="$cn->credit_note_no" />
    @if ($canVoid)<x-button variant="danger" wire:click="openVoid">{{ __('credit_notes.actions.void') }}</x-button>@endif
  </x-page-header>

  @if ($isVoid)
    <div role="status" class="mb-5 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3">
      <p class="flex items-start gap-2 font-semibold"><x-icon name="x-circle" class="mt-0.5 shrink-0" />{{ __('credit_notes.warnings.voided_banner') }}</p>
      <p class="mt-1 break-words">{{ __('credit_notes.fields.reason') }}: {{ $cn->void_reason }}</p>
      <p class="text-[13px]">{{ __('credit_notes.fields.voided_by') }}: {{ $cn->voider->name ?? __('credit_notes.fields.none') }} · {{ $cn->voided_at ? \App\Support\Numeric::format($cn->voided_at, 'datetime') : '' }}</p>
    </div>
  @endif

  <div class="mb-5 grid gap-5 sm:grid-cols-2">
    <x-card :title="__('credit_notes.fields.total')"><p class="text-2xl font-semibold tnum text-right {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($cn->total) }}</p></x-card>
    <x-card :title="__('credit_notes.fields.status')">
      @if ($isVoid)<x-badge status="bad">{{ __('credit_notes.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('credit_notes.status.active') }}</x-badge>@endif
    </x-card>
  </div>

  <x-card :title="__('credit_notes.title.header')" class="mb-5">
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4 text-[14.5px]">
      <div><dt class="text-text-2 text-[13px]">{{ __('credit_notes.fields.retailer') }}</dt><dd class="break-words">@if ($retailer)<a href="/retailers/{{ $retailer->id }}" class="text-primary-ink font-semibold hover:underline">{{ $retailer->shop_name }}</a>@endif</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('credit_notes.fields.invoice_no') }}</dt><dd class="tnum">@if ($invoiceNo)<a href="/invoices/{{ $invoiceNo }}" class="text-primary-ink font-semibold hover:underline">{{ $invoiceNo }}</a>@endif</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('credit_notes.fields.date') }}</dt><dd>{{ \App\Support\Numeric::format($cn->note_date, 'date') }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('credit_notes.fields.user') }}</dt><dd>{{ $cn->creator->name ?? __('credit_notes.fields.none') }}</dd></div>
      <div class="sm:col-span-2 lg:col-span-4"><dt class="text-text-2 text-[13px]">{{ __('credit_notes.fields.reason') }}</dt><dd class="break-words">{{ $cn->reason ?: __('credit_notes.fields.none') }}</dd></div>
    </dl>
  </x-card>

  <x-card :title="__('credit_notes.title.items')" flush class="mb-5">
    <x-table :caption="__('credit_notes.title.items')" class="{{ $hasCost ? 'min-w-[900px]' : 'min-w-[720px]' }}">
      <x-slot:head>
        <tr>
          <x-table.th>{{ __('credit_notes.fields.product') }}</x-table.th>
          <x-table.th>{{ __('credit_notes.fields.unit') }}</x-table.th>
          <x-table.th right>{{ __('credit_notes.fields.quantity') }}</x-table.th>
          <x-table.th right>{{ __('credit_notes.fields.unit_price') }}</x-table.th>
          <x-table.th>{{ __('credit_notes.fields.mode') }}</x-table.th>
          <x-table.th right>{{ __('credit_notes.fields.line_total') }}</x-table.th>
          @if ($hasCost)<x-table.th right>{{ __('credit_notes.fields.cost') }}</x-table.th>@endif
        </tr>
      </x-slot:head>
      @foreach ($cn->items as $it)
        <tr wire:key="item-{{ $it->id }}">
          <x-table.td class="break-words font-semibold">{{ $pname($it) }}</x-table.td>
          <x-table.td>{{ $src[$it->invoice_item_id]->unit->unit_name ?? '—' }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ $qty($it->quantity) }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->unit_price) }}</x-table.td>
          <x-table.td>
            @if ($it->restock === 'damage')<x-badge status="warn">{{ __('credit_notes.fields.damage') }}</x-badge>@else<x-badge status="info">{{ __('credit_notes.fields.restock') }}</x-badge>@endif
          </x-table.td>
          <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ \App\Support\Money::format($it->line_total) }}</x-table.td>
          @if ($hasCost)<x-table.td right class="tnum whitespace-nowrap">{{ isset($it->cost_total) ? \App\Support\Money::format($it->cost_total) : '—' }}</x-table.td>@endif
        </tr>
      @endforeach
    </x-table>
  </x-card>

  <x-card :title="__('credit_notes.title.totals')" class="mb-5">
    <dl class="ml-auto max-w-sm text-[14.5px]">
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('credit_notes.fields.subtotal') }}</dt><dd class="tnum">{{ \App\Support\Money::format($cn->subtotal) }}</dd></div>
      @if ((float) $cn->vat_total > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($cn->invoice?->prices_include_vat ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum">{{ \App\Support\Money::format($cn->vat_total) }}</dd></div>@endif
      <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('credit_notes.fields.total') }}</dt><dd class="tnum">{{ \App\Support\Money::format($cn->total) }}</dd></div>
      @if ($dueNow !== null)
        <div class="flex justify-between gap-3 py-1 mt-2 border-t border-line"><dt class="text-text-2">{{ (float) $dueNow < 0 ? __('credit_notes.fields.advance') : __('credit_notes.fields.due_now') }}</dt><dd class="tnum">{{ $money($dueNow) }}</dd></div>
      @endif
    </dl>
  </x-card>

  @if ($voidOpen)
    <x-dialog :title="__('credit_notes.title.void', ['no' => $cn->credit_note_no])" close="closeDialog">
      <p class="text-text-2">{{ __('credit_notes.warnings.void_text') }}</p>
      <x-field :label="__('credit_notes.fields.reason')" name="voidReason" class="mt-4 !mb-0" required>
        <x-input name="voidReason" wire:model="voidReason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('credit_notes.actions.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmVoid" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('credit_notes.actions.confirm_void') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

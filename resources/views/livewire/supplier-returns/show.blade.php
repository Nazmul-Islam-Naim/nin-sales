{{-- spec: 018-supplier-return-debit-note --}}
@php
  $isVoid = $note->status === 'void';
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $qty = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
  $pname = function ($item) {
      $pr = $item->purchaseItem->unit->product ?? null;
      return $pr ? (app()->getLocale() === 'bn' ? ($pr->name_bn ?: $pr->name_en) : ($pr->name_en ?: $pr->name_bn)) : '#'.$item->purchase_item_id;
  };
@endphp
<div>
  <x-page-header :title="$note->return_no" :subtitle="($note->supplier->name ?? '').' · '.\App\Support\Numeric::format($note->return_date, 'date')">
    <x-button href="/supplier-returns"><x-icon name="chevron-down" class="rotate-90" />{{ __('supplier_returns.actions.back') }}</x-button>
    @if ($showCost)<x-button href="{{ route('supplier-returns.print', $note->id) }}" target="_blank"><x-icon name="doc" />{{ __('printing.buttons.print') }}</x-button>@endif
    @if ($canVoid)<x-button variant="danger" wire:click="openVoid">{{ __('supplier_returns.actions.void') }}</x-button>@endif
  </x-page-header>

  @if ($isVoid)
    <div role="status" class="mb-5 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3">
      <p class="flex items-start gap-2 font-semibold"><x-icon name="x-circle" class="mt-0.5 shrink-0" />{{ __('supplier_returns.warnings.voided_banner') }}</p>
      <p class="mt-1 break-words">{{ __('supplier_returns.fields.reason') }}: {{ $note->void_reason }}</p>
      <p class="text-[13px]">{{ __('supplier_returns.fields.voided_by') }}: {{ $note->voider->name ?? __('supplier_returns.fields.none') }} · {{ $note->voided_at ? \App\Support\Numeric::format($note->voided_at, 'datetime') : '' }}</p>
    </div>
  @endif

  <div class="mb-5 grid gap-5 sm:grid-cols-2">
    <x-card :title="__('supplier_returns.fields.total')"><p class="text-2xl font-semibold tnum text-right {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($note->total) }}</p></x-card>
    <x-card :title="__('supplier_returns.fields.status')">
      @if ($isVoid)<x-badge status="bad">{{ __('supplier_returns.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('supplier_returns.status.active') }}</x-badge>@endif
    </x-card>
  </div>

  <x-card :title="__('supplier_returns.title.header')" class="mb-5">
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4 text-[14.5px]">
      <div><dt class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.supplier') }}</dt><dd class="break-words">@if ($note->supplier)<a href="/suppliers/{{ $note->supplier_id }}" class="text-primary-ink font-semibold hover:underline">{{ $note->supplier->name }}</a>@endif</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.purchase_no') }}</dt><dd class="tnum">@if ($note->purchase)<a href="/purchases/{{ $note->purchase_id }}" class="text-primary-ink font-semibold hover:underline">{{ $note->purchase->purchase_no }}</a>@endif</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.date') }}</dt><dd>{{ \App\Support\Numeric::format($note->return_date, 'date') }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.user') }}</dt><dd>{{ $note->creator->name ?? __('supplier_returns.fields.none') }}</dd></div>
      <div class="sm:col-span-2 lg:col-span-4"><dt class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.reason') }}</dt><dd class="break-words">{{ $note->reason ?: __('supplier_returns.fields.none') }}</dd></div>
    </dl>
  </x-card>

  <x-card :title="__('supplier_returns.title.items')" flush class="mb-5">
    <x-table :caption="__('supplier_returns.title.items')" class="min-w-[640px]">
      <x-slot:head>
        <tr>
          <x-table.th>{{ __('supplier_returns.fields.product') }}</x-table.th>
          <x-table.th>{{ __('supplier_returns.fields.unit') }}</x-table.th>
          <x-table.th right>{{ __('supplier_returns.fields.quantity') }}</x-table.th>
          @if ($showCost)<x-table.th right>{{ __('supplier_returns.fields.unit_cost') }}</x-table.th><x-table.th right>{{ __('supplier_returns.fields.line_total') }}</x-table.th>@endif
        </tr>
      </x-slot:head>
      @foreach ($note->items as $it)
        <tr wire:key="item-{{ $it->id }}">
          <x-table.td class="break-words font-semibold">{{ $pname($it) }}</x-table.td>
          <x-table.td>{{ $it->purchaseItem->unit->unit_name ?? '—' }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ $qty($it->quantity) }}</x-table.td>
          @if ($showCost)
            <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->unit_cost) }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ \App\Support\Money::format($it->line_total) }}</x-table.td>
          @endif
        </tr>
      @endforeach
    </x-table>
  </x-card>

  <x-card :title="__('supplier_returns.title.totals')" class="mb-5">
    <dl class="ml-auto max-w-sm text-[14.5px]">
      @if ((float) $note->vat_total > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('vat.fields.vat') }}</dt><dd class="tnum">{{ \App\Support\Money::format($note->vat_total) }}</dd></div>@endif
      <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('supplier_returns.fields.total') }}</dt><dd class="tnum">{{ \App\Support\Money::format($note->total) }}</dd></div>
      @if ($dueWithout !== null)<div class="flex justify-between gap-3 py-1 mt-2 border-t border-line"><dt class="text-text-2">{{ __('supplier_returns.fields.due_without') }}</dt><dd class="tnum">{{ $money($dueWithout) }}</dd></div>@endif
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ (float) $dueNow < 0 ? __('supplier_returns.fields.advance') : __('supplier_returns.fields.due_now') }}</dt><dd class="tnum">{{ $money($dueNow) }}</dd></div>
    </dl>
  </x-card>

  @if ($voidOpen)
    <x-dialog :title="__('supplier_returns.title.void', ['no' => $note->return_no])" close="closeDialog">
      <p class="text-text-2">{{ __('supplier_returns.warnings.void_text') }}</p>
      <x-field :label="__('supplier_returns.fields.reason')" name="voidReason" class="mt-4 !mb-0" required>
        <x-input name="voidReason" wire:model="voidReason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('supplier_returns.actions.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmVoid" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('supplier_returns.actions.confirm_void') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

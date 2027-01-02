{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@php
  $isVoid = $p->status === 'void';
  $due = bcsub((string) $p->total, (string) $p->paid_amount, 2);
  $pname = function ($item) use ($units, $products) {
      $pr = $products[$units[$item->product_unit_id]->product_id ?? 0] ?? null;
      return $pr ? (app()->getLocale() === 'bn' ? ($pr->name_bn ?: $pr->name_en) : ($pr->name_en ?: $pr->name_bn)) : '#'.$item->product_unit_id;
  };
@endphp
<div>
  <x-page-header :title="$p->purchase_no" :subtitle="($supplier->name ?? '').' · '.\App\Support\Numeric::format($p->purchase_date, 'date')">
    <x-button href="/purchases"><x-icon name="chevron-down" class="rotate-90" />{{ __('purchases.actions.back') }}</x-button>
    @if ($canReturn)<x-button href="{{ route('supplier-returns.create', ['purchase' => $p->id]) }}"><x-icon name="truck" />{{ __('purchases.actions.return') }}</x-button>@endif
    @if ($canVoid)<x-button variant="danger" wire:click="openVoid">{{ __('purchases.actions.void') }}</x-button>@endif
  </x-page-header>

  @if ($saved && ! $isVoid)
    <p role="status" class="mb-4 rounded-md border border-ok bg-ok-soft text-ok px-4 py-3 flex items-start gap-2"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('purchases.toast.created') }}</p>
  @endif
  @if ($isVoid)
    <div role="status" class="mb-5 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3">
      <p class="flex items-start gap-2 font-semibold"><x-icon name="x-circle" class="mt-0.5 shrink-0" />{{ __('purchases.warnings.voided_banner') }}</p>
      <p class="mt-1 break-words">{{ __('purchases.fields.reason') }}: {{ $p->void_reason }}</p>
      <p class="text-[13px]">{{ __('purchases.fields.user') }}: {{ $users[$p->voided_by] ?? __('purchases.fields.none') }} · {{ $p->voided_at ? \App\Support\Numeric::format($p->voided_at, 'datetime') : '' }}</p>
    </div>
  @endif

  <div class="mb-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
    <x-card :title="__('purchases.fields.total')"><p class="text-2xl font-semibold tnum {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($p->total) }}</p></x-card>
    <x-card :title="__('purchases.fields.paid')"><p class="text-2xl font-semibold tnum {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($p->paid_amount) }}</p></x-card>
    <x-card :title="__('purchases.fields.due')"><p class="text-2xl font-semibold tnum {{ $isVoid ? 'line-through text-muted' : '' }}">{{ \App\Support\Money::format($due) }}</p></x-card>
    <x-card :title="__('purchases.fields.status')">
      @if ($isVoid)<x-badge status="bad">{{ __('purchases.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('purchases.status.active') }}</x-badge>@endif
    </x-card>
  </div>

  <x-card :title="__('purchases.title.header')" class="mb-5">
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4 text-[14.5px]">
      <div><dt class="text-text-2 text-[13px]">{{ __('purchases.fields.supplier') }}</dt><dd class="break-words">@if ($supplier)<a href="/suppliers/{{ $supplier->id }}" class="text-primary-ink font-semibold hover:underline">{{ $supplier->name }}</a>@endif</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('purchases.fields.date') }}</dt><dd>{{ \App\Support\Numeric::format($p->purchase_date, 'date') }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('purchases.fields.supplier_invoice_no') }}</dt><dd class="tnum break-words">{{ $p->supplier_invoice_no ?: __('purchases.fields.none') }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('purchases.fields.created_by') }}</dt><dd>{{ $users[$p->created_by] ?? __('purchases.fields.none') }}</dd></div>
      <div class="sm:col-span-2 lg:col-span-4"><dt class="text-text-2 text-[13px]">{{ __('purchases.fields.note') }}</dt><dd class="break-words">{{ $p->note ?: __('purchases.fields.none') }}</dd></div>
    </dl>
  </x-card>

  <x-card :title="__('purchases.title.items')" flush class="mb-5">
    <x-table :caption="__('purchases.title.items')" class="min-w-[640px]">
      <x-slot:head>
        <tr>
          <x-table.th>{{ __('purchases.fields.product') }}</x-table.th>
          <x-table.th>{{ __('purchases.fields.unit') }}</x-table.th>
          <x-table.th right>{{ __('purchases.fields.quantity') }}</x-table.th>
          @if ($showCost)<x-table.th right>{{ __('purchases.fields.unit_cost') }}</x-table.th>@endif
          <x-table.th>{{ __('purchases.fields.expiry') }}</x-table.th>
          @if ($showCost)<x-table.th right>{{ __('purchases.fields.line_total') }}</x-table.th>@endif
          @if ($showCost && (float) $p->vat_total > 0)<x-table.th right>{{ __('vat.fields.vat') }}</x-table.th>@endif
        </tr>
      </x-slot:head>
      @foreach ($p->items as $it)
        <tr wire:key="item-{{ $it->id }}">
          <x-table.td class="break-words font-semibold">{{ $pname($it) }}</x-table.td>
          <x-table.td>{{ $units[$it->product_unit_id]->unit_name ?? '—' }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Numeric::format(rtrim(rtrim((string) $it->quantity, '0'), '.') ?: '0') }}</x-table.td>
          @if ($showCost)<x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->unit_cost) }}</x-table.td>@endif
          <x-table.td class="whitespace-nowrap">{{ $it->expiry_date ? \App\Support\Numeric::format($it->expiry_date, 'date') : __('purchases.fields.none') }}</x-table.td>
          @if ($showCost)<x-table.td right class="tnum whitespace-nowrap font-semibold">{{ \App\Support\Money::format($it->line_total) }}</x-table.td>@endif
          @if ($showCost && (float) $p->vat_total > 0)<x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->vat_amount) }}</x-table.td>@endif
        </tr>
      @endforeach
    </x-table>
  </x-card>

  <x-card :title="__('purchases.title.history')" flush>
    @if ($p->payments->isEmpty())
      <p class="p-5 text-text-2">{{ __('purchases.empty.history') }}</p>
    @else
      <x-table :caption="__('purchases.title.history')" class="min-w-[560px]">
        <x-slot:head>
          <tr>
            <x-table.th>{{ __('purchases.fields.payment_no') }}</x-table.th>
            <x-table.th>{{ __('purchases.fields.date') }}</x-table.th>
            <x-table.th right>{{ __('purchases.fields.amount') }}</x-table.th>
            <x-table.th>{{ __('purchases.fields.status') }}</x-table.th>
          </tr>
        </x-slot:head>
        @foreach ($p->payments as $pay)
          <tr wire:key="pay-{{ $pay->id }}" @class(['text-muted' => $pay->status === 'reversed'])>
            <x-table.td class="tnum whitespace-nowrap">{{ $pay->payment_no }}</x-table.td>
            <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($pay->paid_on, 'date') }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap {{ $pay->status === 'reversed' ? 'line-through' : '' }}">{{ \App\Support\Money::format($pay->amount) }}</x-table.td>
            <x-table.td>@if ($pay->status === 'reversed')<x-badge status="bad">{{ __('purchases.status.reversed') }}</x-badge>@else<x-badge status="ok">{{ __('purchases.status.active') }}</x-badge>@endif</x-table.td>
          </tr>
        @endforeach
      </x-table>
    @endif
  </x-card>

  @if ($voidOpen)
    <x-dialog :title="__('purchases.title.void', ['no' => $p->purchase_no])">
      <p class="text-text-2">{{ __('purchases.warnings.void_text') }}</p>
      <x-field :label="__('purchases.fields.reason')" name="voidReason" class="mt-4 !mb-0" required>
        <x-input name="voidReason" wire:model="voidReason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('purchases.actions.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmVoid" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('purchases.actions.confirm_void') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

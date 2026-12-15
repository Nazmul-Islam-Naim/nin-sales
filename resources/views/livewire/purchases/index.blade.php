{{-- contract: 010-purchase-and-supplier-payment v1 --}}
<div>
  <x-page-header :title="__('purchases.title.index')" :subtitle="__('purchases.subtitle.index')">
    @if ($canCreate)<x-button variant="primary" href="/purchases/create"><x-icon name="plus" />{{ __('purchases.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,.8fr)_minmax(0,.8fr)_minmax(0,.8fr)]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <label for="p-search" class="sr-only">{{ __('purchases.fields.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="p-search" wire:model.live.debounce.300ms="search" :placeholder="__('purchases.fields.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="p-supplier" class="sr-only">{{ __('purchases.fields.supplier') }}</label>
        <x-select name="p-supplier" wire:model.live="supplier">
          <option value="">{{ __('purchases.fields.all_suppliers') }}</option>
          @foreach ($names as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="p-from" class="sr-only">{{ __('purchases.fields.from') }}</label>
        <x-input type="date" name="p-from" wire:model.live="dateFrom" :title="__('purchases.fields.from')" />
      </div>
      <div>
        <label for="p-to" class="sr-only">{{ __('purchases.fields.to') }}</label>
        <x-input type="date" name="p-to" wire:model.live="dateTo" :title="__('purchases.fields.to')" />
      </div>
      <div>
        <label for="p-status" class="sr-only">{{ __('purchases.fields.status') }}</label>
        <x-select name="p-status" wire:model.live="status">
          <option value="">{{ __('purchases.fields.all_status') }}</option>
          <option value="active">{{ __('purchases.status.active') }}</option>
          <option value="void">{{ __('purchases.status.void') }}</option>
        </x-select>
      </div>
    </div>

    @if ($purchases->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('purchases.empty.purchases_filtered')" />
      @else
        <x-empty-state icon="rows" :title="__('purchases.empty.purchases')" :text="__('purchases.empty.purchases_text')">
          @if ($canCreate)<x-button variant="primary" href="/purchases/create"><x-icon name="plus" />{{ __('purchases.actions.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,supplier,dateFrom,dateTo,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('purchases.title.index')" class="min-w-[920px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('purchases.fields.number') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.supplier') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.date') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.supplier_invoice_no') }}</x-table.th>
              <x-table.th right>{{ __('purchases.fields.total') }}</x-table.th>
              <x-table.th right>{{ __('purchases.fields.paid') }}</x-table.th>
              <x-table.th right>{{ __('purchases.fields.due') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($purchases as $p)
            @php($isVoid = $p->status === 'void')
            <tr wire:key="purchase-{{ $p->id }}" @class(['hover:bg-surface-2', 'text-muted' => $isVoid])>
              <x-table.td class="tnum whitespace-nowrap"><a href="/purchases/{{ $p->purchase_no }}" class="font-semibold text-primary-ink hover:underline">{{ $p->purchase_no }}</a></x-table.td>
              <x-table.td class="break-words">{{ $names[$p->supplier_id] ?? '#'.$p->supplier_id }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($p->purchase_date, 'date') }}</x-table.td>
              <x-table.td class="tnum break-words">{{ $p->supplier_invoice_no ?: __('purchases.fields.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format($p->total) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format($p->paid_amount) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format(bcsub((string) $p->total, (string) $p->paid_amount, 2)) }}</x-table.td>
              <x-table.td>@if ($isVoid)<x-badge status="bad">{{ __('purchases.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('purchases.status.active') }}</x-badge>@endif</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($purchases->hasPages())<div class="p-4 border-t border-line">{{ $purchases->links() }}</div>@endif
    @endif
  </x-card>
</div>

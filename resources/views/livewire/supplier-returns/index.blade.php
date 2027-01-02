{{-- spec: 018-supplier-return-debit-note --}}
<div>
  <x-page-header :title="__('supplier_returns.title.index')" :subtitle="__('supplier_returns.subtitle.index')">
    @if ($canCreate)<x-button variant="primary" href="/supplier-returns/create"><x-icon name="plus" />{{ __('supplier_returns.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-5">
      <div>
        <label for="sr-q" class="sr-only">{{ __('supplier_returns.fields.search') }}</label>
        <x-input name="sr-q" wire:model.live.debounce.300ms="q" :placeholder="__('supplier_returns.fields.search')" autocomplete="off" />
      </div>
      <div>
        <label for="sr-supplier" class="sr-only">{{ __('supplier_returns.fields.supplier') }}</label>
        <x-select name="sr-supplier" wire:model.live="supplier">
          <option value="">{{ __('supplier_returns.fields.all_suppliers') }}</option>
          @foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="sr-from" class="sr-only">{{ __('supplier_returns.fields.from') }}</label>
        <x-input type="date" name="sr-from" wire:model.live="dateFrom" :title="__('supplier_returns.fields.from')" />
      </div>
      <div>
        <label for="sr-to" class="sr-only">{{ __('supplier_returns.fields.to') }}</label>
        <x-input type="date" name="sr-to" wire:model.live="dateTo" :title="__('supplier_returns.fields.to')" />
      </div>
      <div>
        <label for="sr-status" class="sr-only">{{ __('supplier_returns.fields.status') }}</label>
        <x-select name="sr-status" wire:model.live="status">
          <option value="">{{ __('supplier_returns.fields.all_status') }}</option>
          <option value="active">{{ __('supplier_returns.status.active') }}</option>
          <option value="void">{{ __('supplier_returns.status.void') }}</option>
        </x-select>
      </div>
    </div>

    @if ($notes->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('supplier_returns.empty.filtered')" />
      @else
        <x-empty-state icon="rows" :title="__('supplier_returns.empty.index')">
          @if ($canCreate)<x-button variant="primary" href="/supplier-returns/create"><x-icon name="plus" />{{ __('supplier_returns.actions.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="q,supplier,dateFrom,dateTo,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('supplier_returns.title.index')" class="min-w-[760px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('supplier_returns.fields.return_no') }}</x-table.th>
              <x-table.th>{{ __('supplier_returns.fields.date') }}</x-table.th>
              <x-table.th>{{ __('supplier_returns.fields.supplier') }}</x-table.th>
              <x-table.th>{{ __('supplier_returns.fields.purchase_no') }}</x-table.th>
              <x-table.th right>{{ __('supplier_returns.fields.total') }}</x-table.th>
              <x-table.th>{{ __('supplier_returns.fields.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($notes as $n)
            @php($void = $n->status === 'void')
            <tr wire:key="sr-{{ $n->id }}" @class(['hover:bg-surface-2', 'text-muted' => $void])>
              <x-table.td class="tnum whitespace-nowrap"><a href="/supplier-returns/{{ $n->return_no }}" class="text-primary-ink font-semibold hover:underline">{{ $n->return_no }}</a></x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($n->return_date, 'date') }}</x-table.td>
              <x-table.td class="break-words"><a href="/suppliers/{{ $n->supplier_id }}" class="text-primary-ink hover:underline">{{ $suppliers[$n->supplier_id] ?? '#'.$n->supplier_id }}</a></x-table.td>
              <x-table.td class="whitespace-nowrap tnum"><a href="/purchases/{{ $n->purchase_id }}" class="text-primary-ink hover:underline">{{ $n->purchase->purchase_no }}</a></x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $void ? 'line-through' : '' }}">{{ \App\Support\Money::format($n->total) }}</x-table.td>
              <x-table.td>@if ($void)<x-badge status="bad">{{ __('supplier_returns.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('supplier_returns.status.active') }}</x-badge>@endif</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($notes->hasPages())<div class="p-4 border-t border-line">{{ $notes->links() }}</div>@endif
    @endif
  </x-card>
</div>

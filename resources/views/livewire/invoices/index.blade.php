{{-- contract: 012-order-and-invoice v1 --}}
<div>
  <x-page-header :title="__('invoices.title.index')" :subtitle="__('invoices.subtitle.index')">
    @if ($canCreate)<x-button variant="primary" href="/orders/create"><x-icon name="plus" />{{ __('invoices.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,.8fr)_minmax(0,.8fr)_minmax(0,.8fr)_auto]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <label for="i-search" class="sr-only">{{ __('invoices.fields.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="i-search" wire:model.live.debounce.300ms="search" :placeholder="__('invoices.fields.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="i-retailer" class="sr-only">{{ __('invoices.fields.retailer') }}</label>
        <x-select name="i-retailer" wire:model.live="retailer">
          <option value="">{{ __('invoices.fields.all_retailers') }}</option>
          @foreach ($names as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="i-from" class="sr-only">{{ __('invoices.fields.from') }}</label>
        <x-input type="date" name="i-from" wire:model.live="dateFrom" :title="__('invoices.fields.from')" />
      </div>
      <div>
        <label for="i-to" class="sr-only">{{ __('invoices.fields.to') }}</label>
        <x-input type="date" name="i-to" wire:model.live="dateTo" :title="__('invoices.fields.to')" />
      </div>
      <div>
        <label for="i-status" class="sr-only">{{ __('invoices.fields.status') }}</label>
        <x-select name="i-status" wire:model.live="status">
          <option value="">{{ __('invoices.fields.all_status') }}</option>
          <option value="active">{{ __('invoices.status.active') }}</option>
          <option value="void">{{ __('invoices.status.void') }}</option>
        </x-select>
      </div>
      <label class="flex items-center gap-2 min-h-[var(--inputh)] text-[14px] cursor-pointer"><input type="checkbox" wire:model.live="overLimit" class="size-4 accent-[var(--primary)]">{{ __('invoices.fields.over_limit_only') }}</label>
    </div>

    @if ($invoices->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('invoices.empty.invoices_filtered')" />
      @else
        <x-empty-state icon="rows" :title="__('invoices.empty.invoices')" :text="__('invoices.empty.invoices_text')">
          @if ($canCreate)<x-button variant="primary" href="/orders/create"><x-icon name="plus" />{{ __('invoices.actions.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,retailer,dateFrom,dateTo,status,overLimit,gotoPage,nextPage,previousPage">
        <x-table :caption="__('invoices.title.index')" class="min-w-[960px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('invoices.fields.number') }}</x-table.th>
              <x-table.th>{{ __('invoices.fields.retailer') }}</x-table.th>
              <x-table.th>{{ __('invoices.fields.date') }}</x-table.th>
              <x-table.th right>{{ __('invoices.fields.total') }}</x-table.th>
              <x-table.th right>{{ __('invoices.fields.paid') }}</x-table.th>
              <x-table.th right>{{ __('invoices.fields.due') }}</x-table.th>
              <x-table.th>{{ __('invoices.fields.status') }}</x-table.th>
              <x-table.th>{{ __('invoices.fields.credit_flag') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($invoices as $inv)
            @php($isVoid = $inv->status === 'void')
            <tr wire:key="invoice-{{ $inv->id }}" @class(['hover:bg-surface-2', 'text-muted' => $isVoid])>
              <x-table.td class="tnum whitespace-nowrap"><a href="/invoices/{{ $inv->invoice_no }}" class="font-semibold text-primary-ink hover:underline">{{ $inv->invoice_no }}</a></x-table.td>
              <x-table.td class="break-words">{{ $names[$inv->retailer_id] ?? '#'.$inv->retailer_id }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($inv->invoice_date, 'date') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format($inv->total) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format($inv->paid_amount) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format(bcsub((string) $inv->total, (string) $inv->paid_amount, 2)) }}</x-table.td>
              <x-table.td>@if ($isVoid)<x-badge status="bad">{{ __('invoices.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('invoices.status.active') }}</x-badge>@endif</x-table.td>
              <x-table.td>@if ($inv->over_limit)<x-badge status="accent">{{ __('invoices.status.over_limit') }}</x-badge>@else<span class="text-muted">—</span>@endif</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($invoices->hasPages())<div class="p-4 border-t border-line">{{ $invoices->links() }}</div>@endif
    @endif
  </x-card>
</div>

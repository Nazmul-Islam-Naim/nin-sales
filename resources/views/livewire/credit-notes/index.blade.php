{{-- contract: 014-retailer-return-credit-note v1 --}}
<div>
  <x-page-header :title="__('credit_notes.title.index')" :subtitle="__('credit_notes.subtitle.index')">
    @if ($canCreate)<x-button variant="primary" href="/credit-notes/create"><x-icon name="plus" />{{ __('credit_notes.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-5">
      <div>
        <label for="cn-q" class="sr-only">{{ __('credit_notes.fields.search') }}</label>
        <x-input name="cn-q" wire:model.live.debounce.300ms="q" :placeholder="__('credit_notes.fields.search')" autocomplete="off" />
      </div>
      <div>
        <label for="cn-retailer" class="sr-only">{{ __('credit_notes.fields.retailer') }}</label>
        <x-select name="cn-retailer" wire:model.live="retailer">
          <option value="">{{ __('credit_notes.fields.all_retailers') }}</option>
          @foreach ($retailers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="cn-from" class="sr-only">{{ __('credit_notes.fields.from') }}</label>
        <x-input type="date" name="cn-from" wire:model.live="dateFrom" :title="__('credit_notes.fields.from')" />
      </div>
      <div>
        <label for="cn-to" class="sr-only">{{ __('credit_notes.fields.to') }}</label>
        <x-input type="date" name="cn-to" wire:model.live="dateTo" :title="__('credit_notes.fields.to')" />
      </div>
      <div>
        <label for="cn-status" class="sr-only">{{ __('credit_notes.fields.status') }}</label>
        <x-select name="cn-status" wire:model.live="status">
          <option value="">{{ __('credit_notes.fields.all_status') }}</option>
          <option value="active">{{ __('credit_notes.status.active') }}</option>
          <option value="void">{{ __('credit_notes.status.void') }}</option>
        </x-select>
      </div>
    </div>

    @if ($notes->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('credit_notes.empty.filtered')" />
      @else
        <x-empty-state icon="rows" :title="__('credit_notes.empty.index')">
          @if ($canCreate)<x-button variant="primary" href="/credit-notes/create"><x-icon name="plus" />{{ __('credit_notes.actions.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="q,retailer,dateFrom,dateTo,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('credit_notes.title.index')" class="min-w-[760px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('credit_notes.fields.credit_note_no') }}</x-table.th>
              <x-table.th>{{ __('credit_notes.fields.date') }}</x-table.th>
              <x-table.th>{{ __('credit_notes.fields.retailer') }}</x-table.th>
              <x-table.th>{{ __('credit_notes.fields.invoice_no') }}</x-table.th>
              <x-table.th right>{{ __('credit_notes.fields.total') }}</x-table.th>
              <x-table.th>{{ __('credit_notes.fields.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($notes as $n)
            @php($void = $n->status === 'void')
            <tr wire:key="cn-{{ $n->id }}" @class(['hover:bg-surface-2', 'text-muted' => $void])>
              <x-table.td class="tnum whitespace-nowrap"><a href="/credit-notes/{{ $n->credit_note_no }}" class="text-primary-ink font-semibold hover:underline">{{ $n->credit_note_no }}</a></x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($n->note_date, 'date') }}</x-table.td>
              <x-table.td class="break-words"><a href="/retailers/{{ $n->retailer_id }}" class="text-primary-ink hover:underline">{{ $retailers[$n->retailer_id] ?? '#'.$n->retailer_id }}</a></x-table.td>
              <x-table.td class="whitespace-nowrap tnum">@if (isset($invoiceNos[$n->invoice_id]))<a href="/invoices/{{ $invoiceNos[$n->invoice_id] }}" class="text-primary-ink hover:underline">{{ $invoiceNos[$n->invoice_id] }}</a>@endif</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $void ? 'line-through' : '' }}">{{ \App\Support\Money::format($n->total) }}</x-table.td>
              <x-table.td>@if ($void)<x-badge status="bad">{{ __('credit_notes.status.void') }}</x-badge>@else<x-badge status="ok">{{ __('credit_notes.status.active') }}</x-badge>@endif</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($notes->hasPages())<div class="p-4 border-t border-line">{{ $notes->links() }}</div>@endif
    @endif
  </x-card>
</div>

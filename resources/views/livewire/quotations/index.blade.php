{{-- spec: 030-inbox-and-quotation --}}
@php($date = fn ($d) => \App\Support\Numeric::format($d, 'date'))
<div>
  <x-page-header :title="__('quotations.title')" :subtitle="__('quotations.subtitle')">
    @if ($canCreate)<x-button variant="primary" href="/quotations/create"><x-icon name="plus" />{{ __('quotations.create') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div><label for="q-q" class="sr-only">{{ __('quotations.search') }}</label><x-input name="q-q" wire:model.live.debounce.300ms="search" :placeholder="__('quotations.search')" autocomplete="off" /></div>
      <div><label for="state" class="sr-only">{{ __('quotations.state_label') }}</label>
        <x-select name="state" wire:model.live="state"><option value="">{{ __('quotations.all_states') }}</option>@foreach (\App\Livewire\Quotations\Index::STATES as $s)<option value="{{ $s }}">{{ __('quotations.state.'.$s) }}</option>@endforeach</x-select></div>
    </div>

    @if ($quotations->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'doc'" :title="__($filtered ? 'quotations.no_match' : 'quotations.empty')" :text="$filtered ? null : __('quotations.empty_text')" />
    @else
      <ul class="sm:hidden divide-y divide-line">
        @foreach ($quotations as $q)
          <li wire:key="c-{{ $q->id }}"><a href="/quotations/{{ $q->id }}" class="block p-4 hover:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <span class="flex items-start justify-between gap-3"><span class="font-semibold break-words min-w-0">{{ $q->retailer->shop_name }}</span><x-quotation-state :state="$q->state()" /></span>
            <span class="mt-1 flex justify-between gap-3 text-[14px]"><span class="text-text-2 tnum">{{ $q->quotation_no }}</span><span class="tnum font-semibold">{{ \App\Support\Money::format($q->total) }}</span></span>
            <span class="block text-muted text-[13px]">{{ __('quotations.valid_until') }}: {{ $date($q->valid_until) }}</span>
          </a></li>
        @endforeach
      </ul>
      <div class="hidden sm:block" wire:loading.class="opacity-60">
        <x-table :caption="__('quotations.title')" class="min-w-[760px]">
          <x-slot:head><tr>
            <x-table.th>{{ __('quotations.number') }}</x-table.th><x-table.th>{{ __('quotations.retailer') }}</x-table.th><x-table.th>{{ __('quotations.date') }}</x-table.th>
            <x-table.th>{{ __('quotations.valid_until') }}</x-table.th><x-table.th>{{ __('quotations.state_label') }}</x-table.th><x-table.th right>{{ __('quotations.total') }}</x-table.th>
          </tr></x-slot:head>
          @foreach ($quotations as $q)
            <tr wire:key="q-{{ $q->id }}" class="hover:bg-surface-2">
              <x-table.td class="tnum whitespace-nowrap"><a href="/quotations/{{ $q->id }}" class="text-primary-ink font-semibold hover:underline">{{ $q->quotation_no }}</a></x-table.td>
              <x-table.td class="break-words">{{ $q->retailer->shop_name }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ $date($q->quotation_date) }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ $date($q->valid_until) }}</x-table.td>
              <x-table.td><x-quotation-state :state="$q->state()" />@if ($q->invoice) <span class="tnum text-[13px] text-text-2">{{ $q->invoice->invoice_no }}</span>@endif</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ \App\Support\Money::format($q->total) }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($quotations->hasPages())<div class="p-4 border-t border-line">{{ $quotations->links() }}</div>@endif
    @endif
  </x-card>
</div>

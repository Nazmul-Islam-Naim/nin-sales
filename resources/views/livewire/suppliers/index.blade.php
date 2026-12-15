@php
  $arrow = fn ($col) => $sort === $col ? ($dir === 'asc' ? '▲' : '▼') : '';
  $aria = fn ($col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
  $btn = 'uppercase font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]';
@endphp
<div>
  <x-page-header :title="__('suppliers.title')" :subtitle="__('suppliers.subtitle')">
    @if ($canUpdate)
      <x-button variant="primary" href="/suppliers/create"><x-icon name="plus" />{{ __('suppliers.add') }}</x-button>
    @endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_auto]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <label for="s-search" class="sr-only">{{ __('suppliers.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="s-search" wire:model.live.debounce.300ms="search" :placeholder="__('suppliers.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="s-status" class="sr-only">{{ __('suppliers.filter_status') }}</label>
        <x-select name="s-status" wire:model.live="status">
          <option value="">{{ __('suppliers.all_status') }}</option>
          <option value="active">{{ __('suppliers.active') }}</option>
          <option value="inactive">{{ __('suppliers.inactive') }}</option>
        </x-select>
      </div>
      <label class="flex items-center gap-3 min-h-10 cursor-pointer">
        <input type="checkbox" wire:model.live="hasDue" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <span class="text-[14px]">{{ __('suppliers.has_due') }}</span>
      </label>
    </div>

    @if ($suppliers->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('suppliers.no_match')" />
      @else
        <x-empty-state icon="store" :title="__('suppliers.empty')" :text="__('suppliers.empty_text')">
          @if ($canUpdate)<x-button variant="primary" href="/suppliers/create"><x-icon name="plus" />{{ __('suppliers.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,status,hasDue,sortBy,gotoPage,nextPage,previousPage">
        <x-table :caption="__('suppliers.title')" class="min-w-[880px]">
          <x-slot:head>
            <tr>
              <x-table.th aria-sort="{{ $aria('code') }}"><button type="button" wire:click="sortBy('code')" class="{{ $btn }}">{{ __('suppliers.code') }} {{ $arrow('code') }}</button></x-table.th>
              <x-table.th aria-sort="{{ $aria('name') }}"><button type="button" wire:click="sortBy('name')" class="{{ $btn }}">{{ __('suppliers.name') }} {{ $arrow('name') }}</button></x-table.th>
              <x-table.th>{{ __('suppliers.contact_person') }}</x-table.th>
              <x-table.th>{{ __('suppliers.phone') }}</x-table.th>
              <x-table.th right aria-sort="{{ $aria('due') }}"><button type="button" wire:click="sortBy('due')" class="{{ $btn }}">{{ __('suppliers.due') }} {{ $arrow('due') }}</button></x-table.th>
              <x-table.th>{{ __('suppliers.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($suppliers as $s)
            @php($due = $s->balance['due'] ?? '0.00')
            @php($advance = (float) $due < 0)
            @php($payable = (float) $due > 0)
            <tr wire:key="supplier-{{ $s->id }}" class="hover:bg-surface-2">
              <x-table.td class="tnum whitespace-nowrap text-text-2">{{ $s->code }}</x-table.td>
              <x-table.td><a href="/suppliers/{{ $s->id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $s->name }}</a></x-table.td>
              <x-table.td>{{ $s->contact_person ?: __('suppliers.none') }}</x-table.td>
              <x-table.td class="tnum whitespace-nowrap">{{ $s->phone ? \App\Support\Numeric::format($s->phone) : __('suppliers.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">
                <span class="font-semibold tnum {{ $advance ? 'text-ok' : '' }}">{{ \App\Support\Money::format(ltrim($due, '-')) }}</span>
                @if ($advance)
                  <span class="flex items-center justify-end gap-1 text-xs font-semibold text-ok"><x-icon name="check" sm />{{ __('suppliers.advance') }}</span>
                @elseif ($payable)
                  <span class="flex items-center justify-end gap-1 text-xs font-semibold text-text-2"><x-icon name="in" sm />{{ __('suppliers.payable') }}</span>
                @endif
              </x-table.td>
              <x-table.td>
                @if ($s->is_active)<x-badge status="ok">{{ __('suppliers.active') }}</x-badge>@else<x-badge status="neutral">{{ __('suppliers.inactive') }}</x-badge>@endif
              </x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($suppliers->hasPages())<div class="p-4 border-t border-line">{{ $suppliers->links() }}</div>@endif
    @endif
  </x-card>
</div>

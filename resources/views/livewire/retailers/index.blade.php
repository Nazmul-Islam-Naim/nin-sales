@php
  $arrow = fn ($col) => $sort === $col ? ($dir === 'asc' ? '▲' : '▼') : '';
  $aria = fn ($col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
@endphp
<div>
  <x-page-header :title="__('retailers.title')" :subtitle="__('retailers.subtitle')">
    @if ($canUpdate)
      <x-button type="button" x-data x-on:click="$dispatch('open-areas')"><x-icon name="rows" />{{ __('retailers.manage_areas') }}</x-button>
      <x-button variant="primary" href="/retailers/create"><x-icon name="plus" />{{ __('retailers.add') }}</x-button>
    @endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.6fr)_repeat(2,minmax(0,1fr))]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <label for="r-search" class="sr-only">{{ __('retailers.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="r-search" wire:model.live.debounce.300ms="search" :placeholder="__('retailers.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="r-area" class="sr-only">{{ __('retailers.filter_area') }}</label>
        <x-select name="r-area" wire:model.live="areaId">
          <option value="">{{ __('retailers.all_areas') }}</option>
          @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="r-status" class="sr-only">{{ __('retailers.filter_status') }}</label>
        <x-select name="r-status" wire:model.live="status">
          <option value="">{{ __('retailers.all_status') }}</option>
          <option value="active">{{ __('retailers.active') }}</option>
          <option value="inactive">{{ __('retailers.inactive') }}</option>
        </x-select>
      </div>
      <div class="flex flex-wrap gap-x-6 sm:col-span-2 lg:col-span-3">
        <label class="flex items-center gap-3 min-h-10 cursor-pointer">
          <input type="checkbox" wire:model.live="hasDue" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
          <span class="text-[14px]">{{ __('retailers.has_due') }}</span>
        </label>
        <label class="flex items-center gap-3 min-h-10 cursor-pointer">
          <input type="checkbox" wire:model.live="overLimit" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
          <span class="text-[14px]">{{ __('retailers.over_limit_only') }}</span>
        </label>
      </div>
    </div>

    @if ($retailers->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('retailers.no_match')" />
      @else
        <x-empty-state icon="store" :title="__('retailers.empty')" :text="__('retailers.empty_text')">
          @if ($canUpdate)<x-button variant="primary" href="/retailers/create"><x-icon name="plus" />{{ __('retailers.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,areaId,status,hasDue,overLimit,sortBy,gotoPage,nextPage,previousPage">
        <x-table :caption="__('retailers.title')" class="min-w-[960px]">
          <x-slot:head>
            <tr>
              <x-table.th aria-sort="{{ $aria('code') }}"><button type="button" wire:click="sortBy('code')" class="uppercase font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('retailers.code') }} {{ $arrow('code') }}</button></x-table.th>
              <x-table.th aria-sort="{{ $aria('shop_name') }}"><button type="button" wire:click="sortBy('shop_name')" class="uppercase font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('retailers.shop_name') }} {{ $arrow('shop_name') }}</button></x-table.th>
              <x-table.th>{{ __('retailers.owner_name') }}</x-table.th>
              <x-table.th>{{ __('retailers.phone') }}</x-table.th>
              <x-table.th>{{ __('retailers.area') }}</x-table.th>
              <x-table.th right aria-sort="{{ $aria('due') }}"><button type="button" wire:click="sortBy('due')" class="uppercase font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('retailers.due') }} {{ $arrow('due') }}</button></x-table.th>
              <x-table.th right>{{ __('retailers.credit_limit') }}</x-table.th>
              <x-table.th>{{ __('retailers.credit_state') }}</x-table.th>
              <x-table.th>{{ __('retailers.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($retailers as $r)
            @php($b = $r->balance ?? null)
            @php($due = $b['due'] ?? '0.00')
            @php($advance = (float) $due < 0)
            <tr wire:key="retailer-{{ $r->id }}" class="hover:bg-surface-2">
              <x-table.td class="tnum whitespace-nowrap text-text-2">{{ $r->code }}</x-table.td>
              <x-table.td><a href="/retailers/{{ $r->id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $r->shop_name }}</a></x-table.td>
              <x-table.td>{{ $r->owner_name ?: __('retailers.none') }}</x-table.td>
              <x-table.td class="tnum whitespace-nowrap">{{ \App\Support\Numeric::format($r->phone) }}</x-table.td>
              <x-table.td>{{ $r->area?->name ?? __('retailers.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">
                <span class="font-semibold {{ $advance ? 'text-ok' : '' }}">{{ \App\Support\Money::format(ltrim($due, '-')) }}</span>
                @if ($advance)<span class="block text-xs font-semibold text-ok">{{ __('retailers.advance') }}</span>@endif
              </x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ \App\Support\Money::format($r->credit_limit) }}</x-table.td>
              <x-table.td>
                @if ($b['over_limit'] ?? false)<x-badge status="bad">{{ __('retailers.over_limit') }}</x-badge>@endif
              </x-table.td>
              <x-table.td>
                @if ($r->is_active)<x-badge status="ok">{{ __('retailers.active') }}</x-badge>@else<x-badge status="neutral">{{ __('retailers.inactive') }}</x-badge>@endif
              </x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($retailers->hasPages())<div class="p-4 border-t border-line">{{ $retailers->links() }}</div>@endif
    @endif
  </x-card>

  @if ($canUpdate)<livewire:retailers.area-modal />@endif
</div>

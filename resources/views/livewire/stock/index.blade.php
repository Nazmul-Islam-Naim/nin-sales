{{-- contract: 011-stock v1 --}}
@php
  $nm = fn ($bn, $en) => \App\Livewire\Products\Names::pick($bn, $en);
  $today = now()->toDateString();
  $soon = now()->addDays($warnDays)->toDateString();
@endphp
<div>
  <x-page-header :title="__('stock.title.index')" :subtitle="__('stock.subtitle.index')">
    @if ($value !== null)
      <div class="rounded-md border border-line bg-surface px-4 py-2 text-right">
        <p class="text-[12.5px] text-text-2">{{ __('stock.fields.stock_value') }}</p>
        <p class="text-lg font-semibold tnum">{{ \App\Support\Money::format($value) }}</p>
      </div>
    @endif
  </x-page-header>

  @include('livewire.stock._tabs', ['active' => 'index'])

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <label for="s-search" class="sr-only">{{ __('stock.fields.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="s-search" wire:model.live.debounce.300ms="search" :placeholder="__('stock.fields.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="s-cat" class="sr-only">{{ __('stock.fields.category') }}</label>
        <x-select name="s-cat" wire:model.live="categoryId">
          <option value="">{{ __('stock.fields.all_categories') }}</option>
          @foreach ($categories as $c)<option value="{{ $c['id'] }}">{{ str_repeat('— ', $c['depth']) }}{{ $c['label'] }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="s-status" class="sr-only">{{ __('stock.fields.status') }}</label>
        <x-select name="s-status" wire:model.live="status">
          <option value="">{{ __('stock.fields.all_status') }}</option>
          @foreach (['low', 'out', 'expiring', 'expired'] as $s)<option value="{{ $s }}">{{ __('stock.status.'.$s) }}</option>@endforeach
        </x-select>
      </div>
    </div>

    @if ($rows->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('stock.empty.stock_filtered')" />
      @else
        <x-empty-state icon="box" :title="__('stock.empty.stock')" :text="__('stock.empty.stock_text')" />
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,categoryId,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('stock.title.index')" class="min-w-[860px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('stock.fields.product') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.category') }}</x-table.th>
              <x-table.th right>{{ __('stock.fields.stock') }}</x-table.th>
              <x-table.th right>{{ __('stock.fields.min_stock') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.status') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.nearest_expiry') }}</x-table.th>
              <x-table.th right>{{ __('stock.fields.lots') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($rows as $r)
            @php($p = $r['p'])
            @php($exp = $p->nearest_expiry ? \Carbon\Carbon::parse($p->nearest_expiry)->toDateString() : null)
            <tr wire:key="stock-{{ $p->id }}" class="hover:bg-surface-2">
              <x-table.td>
                <a href="/products/{{ $p->id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $nm($p->name_bn, $p->name_en) }}</a>
                <span class="block text-xs text-muted tnum">{{ $p->sku }}</span>
              </x-table.td>
              <x-table.td class="break-words">{{ $p->category ? $nm($p->category->name_bn, $p->category->name_en) : __('stock.fields.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">
                <span class="font-semibold">{{ \App\Livewire\Stock\Fmt::qty($p->stock_qty) }}</span>
                @if (count($r['breakdown']) > 1)
                  <span class="block text-xs font-normal text-text-2">{{ collect($r['breakdown'])->map(fn ($b) => \App\Livewire\Stock\Fmt::qty($b['qty']).' '.$b['unit_name'])->implode(' ') }}</span>
                @endif
              </x-table.td>
              <x-table.td right class="whitespace-nowrap text-text-2">{{ \App\Livewire\Stock\Fmt::qty($p->min_stock) }}</x-table.td>
              <x-table.td>@include('livewire.stock._chip', ['s' => $r['status']])</x-table.td>
              <x-table.td class="whitespace-nowrap">
                @if ($exp)
                  {{ \App\Livewire\Stock\Fmt::date($exp) }}
                  @if ($exp < $today)<x-badge status="bad" class="ml-1">{{ __('stock.status.expired') }}</x-badge>
                  @elseif ($exp <= $soon)<x-badge status="warn" class="ml-1">{{ __('stock.status.expiring') }}</x-badge>@endif
                @else
                  <span class="text-muted">{{ __('stock.fields.none') }}</span>
                @endif
              </x-table.td>
              <x-table.td right>{{ \App\Support\Numeric::format((int) $p->lot_count) }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($page->hasPages())<div class="p-4 border-t border-line">{{ $page->links() }}</div>@endif
    @endif
  </x-card>
</div>

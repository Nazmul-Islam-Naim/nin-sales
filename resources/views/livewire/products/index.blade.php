{{-- stock column: contract: 011-stock v1 --}}
@php
  $nm = fn ($bn, $en) => \App\Livewire\Products\Names::pick($bn, $en);
@endphp
<div>
  <x-page-header :title="__('products.title')" :subtitle="__('products.subtitle')">
    @if ($canUpdate)
      <x-button href="/products/categories"><x-icon name="rows" />{{ __('products.manage_taxonomy') }}</x-button>
      <x-button variant="primary" href="/products/create"><x-icon name="plus" />{{ __('products.add') }}</x-button>
    @endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_repeat(3,minmax(0,1fr))]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <label for="p-search" class="sr-only">{{ __('products.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="p-search" wire:model.live.debounce.300ms="search" :placeholder="__('products.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="p-cat" class="sr-only">{{ __('products.filter_category') }}</label>
        <x-select name="p-cat" wire:model.live="categoryId">
          <option value="">{{ __('products.all_categories') }}</option>
          @foreach ($categories as $c)<option value="{{ $c['id'] }}">{{ str_repeat('— ', $c['depth']) }}{{ $c['label'] }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="p-brand" class="sr-only">{{ __('products.filter_brand') }}</label>
        <x-select name="p-brand" wire:model.live="brandId">
          <option value="">{{ __('products.all_brands') }}</option>
          @foreach ($brands as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="p-status" class="sr-only">{{ __('products.filter_status') }}</label>
        <x-select name="p-status" wire:model.live="status">
          <option value="">{{ __('products.all_status') }}</option>
          <option value="active">{{ __('products.active') }}</option>
          <option value="inactive">{{ __('products.inactive') }}</option>
        </x-select>
      </div>
      <label class="flex items-center gap-3 min-h-10 cursor-pointer sm:col-span-2 lg:col-span-4">
        <input type="checkbox" wire:model.live="expiryOnly" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <span class="text-[14px]">{{ __('products.expiry_only') }}</span>
      </label>
    </div>

    @if ($products->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('products.no_match')" />
      @else
        <x-empty-state icon="box" :title="__('products.empty')" :text="__('products.empty_text')">
          @if ($canUpdate)<x-button variant="primary" href="/products/create"><x-icon name="plus" />{{ __('products.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,categoryId,brandId,status,expiryOnly,gotoPage,nextPage,previousPage">
        <x-table :caption="__('products.title')" class="min-w-[900px]">
          <x-slot:head>
            <tr>
              <x-table.th><span class="sr-only">{{ __('products.image') }}</span></x-table.th>
              <x-table.th>{{ __('products.sku') }}</x-table.th>
              <x-table.th>{{ __('products.name') }}</x-table.th>
              <x-table.th>{{ __('products.category') }}</x-table.th>
              <x-table.th>{{ __('products.brand') }}</x-table.th>
              <x-table.th>{{ __('products.base_unit') }}</x-table.th>
              <x-table.th right>{{ __('products.wholesale') }}</x-table.th>
              <x-table.th right>{{ __('products.mrp') }}</x-table.th>
              @if ($showCost)<x-table.th right>{{ __('products.avg_cost') }}</x-table.th>@endif
              @if ($showStock)<x-table.th right>{{ __('products.stock') }}</x-table.th>@endif
              <x-table.th>{{ __('products.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($products as $p)
            @php($base = $p->units->firstWhere('is_base', true) ?? $p->units->first())
            <tr wire:key="product-{{ $p->id }}" class="hover:bg-surface-2">
              <x-table.td class="w-14">
                @if ($p->image_path)
                  <img src="{{ $p->thumbUrl() }}" alt="" loading="lazy" width="40" height="40" class="size-10 rounded-md object-cover border border-line">
                @else
                  <span class="grid size-10 place-items-center rounded-md bg-surface-2 text-muted" aria-hidden="true"><x-icon name="box" /></span>
                @endif
              </x-table.td>
              <x-table.td class="tnum whitespace-nowrap text-text-2">{{ $p->sku }}</x-table.td>
              <x-table.td>
                <a href="/products/{{ $p->id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $nm($p->name_bn, $p->name_en) }}</a>
                @if ($p->track_expiry)<span class="block text-xs text-muted">{{ __('products.expiry_tracked') }}</span>@endif
              </x-table.td>
              <x-table.td>{{ $p->category ? $nm($p->category->name_bn, $p->category->name_en) : __('products.none') }}</x-table.td>
              <x-table.td>{{ $p->brand?->name ?? __('products.none') }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ $base?->unit_name ?? __('products.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ $base ? \App\Support\Money::format($base->wholesale_price) : __('products.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ $base ? \App\Support\Money::format($base->mrp) : __('products.none') }}</x-table.td>
              @if ($showCost)
                <x-table.td right class="whitespace-nowrap">{{ ($costs[$p->id] ?? null) !== null ? \App\Support\Numeric::format('৳ '.number_format((float) $costs[$p->id], 4)) : __('products.none') }}</x-table.td>
              @endif
              @if ($showStock)
                @php($t = $totals[$p->id] ?? null)
                <x-table.td right class="whitespace-nowrap">
                  @if ($t)
                    <span class="font-semibold">{{ \App\Livewire\Stock\Fmt::qty($t['qty']) }}</span> <span class="text-xs text-text-2">{{ $base?->unit_name }}</span>
                    <span class="mt-0.5 block">@include('livewire.stock._chip', ['s' => $stockStatus[$p->id] ?? 'ok'])</span>
                  @else
                    <span class="text-muted">{{ __('products.stock_placeholder') }}</span>
                  @endif
                </x-table.td>
              @endif
              <x-table.td>
                @if ($p->is_active)<x-badge status="ok">{{ __('products.active') }}</x-badge>@else<x-badge status="bad">{{ __('products.inactive') }}</x-badge>@endif
              </x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($products->hasPages())<div class="p-4 border-t border-line">{{ $products->links() }}</div>@endif
    @endif
  </x-card>
</div>

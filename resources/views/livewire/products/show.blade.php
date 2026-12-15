{{-- stock sections: contract: 011-stock v1 --}}
@php
  $nm = fn ($bn, $en) => \App\Livewire\Products\Names::pick($bn, $en);
  $qty = fn ($v) => \App\Support\Numeric::format(rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'));
@endphp
<div>
  <x-page-header :title="$nm($p->name_bn, $p->name_en)" :subtitle="$p->sku">
    <x-button href="/products"><x-icon name="chevron-down" class="rotate-90" />{{ __('products.back') }}</x-button>
    @if ($canUpdate)
      <x-button href="/products/{{ $p->id }}/edit"><x-icon name="edit" />{{ __('products.edit') }}</x-button>
      @if ($p->is_active)
        <x-button variant="danger" wire:click="open('deactivate')">{{ __('products.deactivate') }}</x-button>
      @else
        <x-button wire:click="setActive(true)" wire:loading.attr="disabled" wire:target="setActive">{{ __('products.reactivate') }}</x-button>
      @endif
      <x-button variant="danger" wire:click="open('delete')">{{ __('products.delete') }}</x-button>
    @endif
  </x-page-header>

  @if ($dialogError && $dialog === '')
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $dialogError }}</p>
  @endif

  <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
      <x-card :title="__('products.info')">
        <div class="flex flex-wrap gap-5">
          <div class="grid size-28 shrink-0 place-items-center overflow-hidden rounded-md border border-line bg-surface-2">
            @if ($p->image_path)
              <img src="{{ $p->imageUrl() }}" alt="{{ $nm($p->name_bn, $p->name_en) }}" class="size-full object-cover">
            @else
              <span class="px-2 text-center text-[12px] text-muted">{{ __('products.no_image') }}</span>
            @endif
          </div>
          <dl class="grid flex-1 min-w-[220px] gap-x-6 gap-y-3 sm:grid-cols-2 text-[14.5px]">
            <div><dt class="text-[13px] text-text-2">{{ __('products.name_en') }}</dt><dd class="font-medium break-words">{{ $p->name_en }}</dd></div>
            <div><dt class="text-[13px] text-text-2">{{ __('products.name_bn') }}</dt><dd class="font-medium break-words">{{ $p->name_bn ?: __('products.none') }}</dd></div>
            <div><dt class="text-[13px] text-text-2">{{ __('products.category') }}</dt><dd>{{ $p->category ? $nm($p->category->name_bn, $p->category->name_en) : __('products.none') }}</dd></div>
            <div><dt class="text-[13px] text-text-2">{{ __('products.brand') }}</dt><dd>{{ $p->brand?->name ?? __('products.none') }}</dd></div>
            <div><dt class="text-[13px] text-text-2">{{ __('products.status') }}</dt><dd>@if ($p->is_active)<x-badge status="ok">{{ __('products.active') }}</x-badge>@else<x-badge status="bad">{{ __('products.inactive') }}</x-badge>@endif</dd></div>
            @if ($showStock)<div><dt class="text-[13px] text-text-2">{{ __('products.stock') }}</dt><dd><span class="tnum font-semibold">{{ \App\Livewire\Stock\Fmt::qty($stockTotal) }}</span> <span class="text-text-2 text-[13px]">{{ $baseUnit }}</span> @include('livewire.stock._chip', ['s' => $stockStatus])</dd></div>@endif
            <div><dt class="text-[13px] text-text-2">{{ __('products.min_stock') }}</dt><dd class="tnum">{{ $qty($p->min_stock) }}</dd></div>
            <div><dt class="text-[13px] text-text-2">{{ __('products.tracks_expiry') }}</dt><dd>{{ $p->track_expiry ? __('products.yes') : __('products.no') }}</dd></div>
            <div><dt class="text-[13px] text-text-2">{{ __('products.website') }}</dt><dd>{{ $p->show_on_website ? __('products.yes') : __('products.no') }}</dd></div>
          </dl>
        </div>
        <p class="mt-4 text-text-2 whitespace-pre-line break-words">{{ $p->description ?: __('products.description_none') }}</p>
      </x-card>

      <x-card :title="__('products.units_prices')" flush>
        <x-table :caption="__('products.units_prices')" class="min-w-[560px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('products.unit') }}</x-table.th>
              <x-table.th right>{{ __('products.qty_in_base') }}</x-table.th>
              <x-table.th right>{{ __('products.wholesale') }}</x-table.th>
              <x-table.th right>{{ __('products.mrp') }}</x-table.th>
              <x-table.th>{{ __('products.barcode') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($units as $u)
            <tr wire:key="unit-{{ $u->id }}">
              <x-table.td class="font-semibold">{{ $u->unit_name }}@if ($u->is_base) <span class="ml-1 text-xs font-medium text-primary-ink">({{ __('products.is_base') }})</span>@endif</x-table.td>
              <x-table.td right>{{ $qty($u->qty_in_base) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ \App\Support\Money::format($u->wholesale_price) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ \App\Support\Money::format($u->mrp) }}</x-table.td>
              <x-table.td class="tnum break-all">{{ $u->barcode ?: __('products.none') }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </x-card>

      @if ($showStock)
        <x-card :title="__('stock.title.lots')" flush>
          @if ($lots->isEmpty())
            <p class="p-5 text-text-2">{{ __('stock.empty.lots') }}</p>
          @else
            <x-table :caption="__('stock.title.lots')" class="min-w-[420px]">
              <x-slot:head>
                <tr>
                  <x-table.th>{{ __('stock.fields.expiry') }}</x-table.th>
                  <x-table.th right>{{ __('stock.fields.quantity') }}</x-table.th>
                  @if ($showCost)<x-table.th right>{{ __('stock.fields.unit_cost') }}</x-table.th>@endif
                </tr>
              </x-slot:head>
              @foreach ($lots as $l)
                @php($exp = $l->expiry_date ? \Carbon\Carbon::parse($l->expiry_date)->toDateString() : null)
                <tr wire:key="lot-{{ $l->id }}">
                  <x-table.td class="whitespace-nowrap">{{ $exp ? \App\Livewire\Stock\Fmt::date($exp) : __('stock.fields.no_expiry') }}@if ($exp && $exp < now()->toDateString()) <x-badge status="bad" class="ml-1">{{ __('stock.status.expired') }}</x-badge>@endif</x-table.td>
                  <x-table.td right class="whitespace-nowrap font-semibold {{ (float) $l->quantity < 0 ? 'text-bad' : '' }}">{{ \App\Livewire\Stock\Fmt::qty($l->quantity) }}</x-table.td>
                  @if ($showCost)<x-table.td right class="whitespace-nowrap">{{ \App\Support\Numeric::format('৳ '.number_format((float) $l->unit_cost, 4)) }}</x-table.td>@endif
                </tr>
              @endforeach
            </x-table>
          @endif
        </x-card>

        <x-card :title="__('stock.title.recent')" flush>
          @if ($recent->isEmpty())
            <p class="p-5 text-text-2">{{ __('stock.empty.recent') }}</p>
          @else
            <x-table :caption="__('stock.title.recent')" class="min-w-[560px]">
              <x-slot:head>
                <tr>
                  <x-table.th>{{ __('stock.fields.time') }}</x-table.th>
                  <x-table.th>{{ __('stock.fields.type') }}</x-table.th>
                  <x-table.th right>{{ __('stock.fields.quantity') }}</x-table.th>
                  <x-table.th>{{ __('stock.fields.user') }}</x-table.th>
                </tr>
              </x-slot:head>
              @foreach ($recent as $m)
                <tr wire:key="mv-{{ $m->id }}">
                  <x-table.td class="whitespace-nowrap text-text-2">{{ \App\Support\Numeric::format($m->created_at, 'datetime') }}</x-table.td>
                  <x-table.td class="whitespace-nowrap">{{ \Illuminate\Support\Facades\Lang::has('stock.types.'.$m->type) ? __('stock.types.'.$m->type) : $m->type }}</x-table.td>
                  <x-table.td right class="whitespace-nowrap font-semibold {{ (float) $m->quantity < 0 ? 'text-bad' : 'text-ok' }}">{{ \App\Livewire\Stock\Fmt::signed($m->quantity) }}</x-table.td>
                  <x-table.td class="break-words">{{ $moveUsers[$m->created_by] ?? '#'.$m->created_by }}</x-table.td>
                </tr>
              @endforeach
            </x-table>
            <p class="px-4 py-3 border-t border-line"><a href="/stock/movements?productId={{ $p->id }}" class="font-semibold text-primary-ink hover:underline">{{ __('stock.actions.view') }}</a></p>
          @endif
        </x-card>
      @endif

      <x-card :title="__('products.price_history')" flush>
        @if ($history->isEmpty())
          <p class="p-5 text-text-2">{{ __('products.no_history') }}</p>
        @else
          <x-table :caption="__('products.price_history')" class="min-w-[640px]">
            <x-slot:head>
              <tr>
                <x-table.th>{{ __('products.when') }}</x-table.th>
                <x-table.th>{{ __('products.who') }}</x-table.th>
                <x-table.th>{{ __('products.unit') }}</x-table.th>
                <x-table.th right>{{ __('products.old_price') }}</x-table.th>
                <x-table.th right>{{ __('products.new_price') }}</x-table.th>
              </tr>
            </x-slot:head>
            @foreach ($history as $h)
              @php($o = (array) ($h->old_values ?? []))
              @php($n = (array) ($h->new_values ?? []))
              <tr wire:key="hist-{{ $h->id }}" class="align-top">
                <x-table.td class="whitespace-nowrap text-text-2">{{ \App\Support\Numeric::format($h->created_at, 'datetime') }}</x-table.td>
                <x-table.td>{{ $h->user?->name ?? __('products.system') }}</x-table.td>
                <x-table.td>{{ $h->unit_name ?? __('products.none') }}</x-table.td>
                @foreach ([$o, $n] as $set)
                  <x-table.td right class="whitespace-nowrap">
                    <span class="block">{{ __('products.mrp') }}: {{ isset($set['mrp']) ? \App\Support\Money::format($set['mrp']) : __('products.none') }}</span>
                    <span class="block text-text-2 text-[13px]">{{ __('products.wholesale') }}: {{ isset($set['wholesale_price']) ? \App\Support\Money::format($set['wholesale_price']) : __('products.none') }}</span>
                  </x-table.td>
                @endforeach
              </tr>
            @endforeach
          </x-table>
        @endif
      </x-card>
    </div>

    @if ($showCost)
      <div class="content-start">
        <x-card :title="__('products.cost_block')">
          <p class="text-2xl font-semibold tnum">{{ $cost !== null ? \App\Support\Numeric::format('৳ '.number_format((float) $cost, 4)) : __('products.none') }}</p>
          <p class="mt-1 text-[13px] text-muted">{{ __('products.cost_hint') }}</p>
        </x-card>
      </div>
    @endif
  </div>

  @if ($dialog === 'deactivate')
    <x-dialog :title="__('products.deactivate_title', ['name' => $nm($p->name_bn, $p->name_en)])">
      <p class="text-text-2">{{ __('products.deactivate_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="setActive(false)" wire:loading.attr="disabled" wire:target="setActive">{{ __('products.deactivate') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'delete')
    <x-dialog :title="__('products.delete_title', ['name' => $nm($p->name_bn, $p->name_en)])">
      <p class="text-text-2">{{ __('products.delete_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('products.delete') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

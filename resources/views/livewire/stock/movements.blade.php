{{-- contract: 011-stock v1 --}}
@php($nm = fn ($bn, $en) => \App\Livewire\Products\Names::pick($bn, $en))
<div>
  <x-page-header :title="__('stock.title.movements')" :subtitle="__('stock.subtitle.movements')" />

  @include('livewire.stock._tabs', ['active' => 'movements'])

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,.8fr)_minmax(0,.8fr)]">
      <div class="sm:col-span-2 lg:col-span-1">
        @if ($productId !== '')
          <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
            <span class="font-semibold break-words min-w-0">{{ $productName }}</span>
            <button type="button" wire:click="clearProduct" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('stock.actions.clear') }}</button>
          </div>
        @else
          <div class="relative">
            <label for="m-product" class="sr-only">{{ __('stock.fields.product_search') }}</label>
            <x-input name="m-product" wire:model.live.debounce.250ms="productSearch" :placeholder="__('stock.fields.product_search')" autocomplete="off" />
            @if (trim($productSearch) !== '')
              <ul class="absolute z-20 mt-1 w-full max-h-64 overflow-auto rounded-md border border-line bg-surface shadow-lg">
                @forelse ($suggest as $f)
                  <li><button type="button" wire:click="pickProduct({{ $f->product->id }})" class="w-full text-left px-3 py-2 hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none"><span class="font-semibold break-words">{{ $nm($f->product->name_bn, $f->product->name_en) }}</span> <span class="text-[13px] text-text-2 tnum">{{ $f->product->sku }}</span></button></li>
                @empty
                  <li class="px-3 py-2 text-text-2">{{ __('stock.empty.products') }}</li>
                @endforelse
              </ul>
            @endif
          </div>
        @endif
      </div>
      <div>
        <label for="m-type" class="sr-only">{{ __('stock.fields.type') }}</label>
        <x-select name="m-type" wire:model.live="type">
          <option value="">{{ __('stock.fields.all_types') }}</option>
          @foreach (\App\Livewire\Stock\Movements::TYPES as $t)<option value="{{ $t }}">{{ __('stock.types.'.$t) }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="m-source" class="sr-only">{{ __('stock.fields.source') }}</label>
        <x-select name="m-source" wire:model.live="source">
          <option value="">{{ __('stock.fields.all_sources') }}</option>
          @foreach (\App\Livewire\Stock\Movements::SOURCES as $t)<option value="{{ $t }}">{{ __('stock.sources.'.$t) }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="m-from" class="sr-only">{{ __('stock.fields.from') }}</label>
        <x-input type="date" name="m-from" wire:model.live="dateFrom" :title="__('stock.fields.from')" />
      </div>
      <div>
        <label for="m-to" class="sr-only">{{ __('stock.fields.to') }}</label>
        <x-input type="date" name="m-to" wire:model.live="dateTo" :title="__('stock.fields.to')" />
      </div>
    </div>

    @if ($page->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'rows'" :title="$filtered ? __('stock.empty.movements_filtered') : __('stock.empty.movements')" />
    @else
      <div wire:loading.class="opacity-60" wire:target="type,source,dateFrom,dateTo,clearProduct,pickProduct,gotoPage,nextPage,previousPage">
        <x-table :caption="__('stock.title.movements')" class="min-w-[900px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('stock.fields.time') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.product') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.type') }}</x-table.th>
              <x-table.th right>{{ __('stock.fields.quantity') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.source') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.user') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.note') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($page as $m)
            @php($p = $products[$m->product_id] ?? null)
            @php($neg = (float) $m->quantity < 0)
            <tr wire:key="mv-{{ $m->id }}" class="hover:bg-surface-2 align-top">
              <x-table.td class="whitespace-nowrap text-text-2">{{ \App\Support\Numeric::format($m->created_at, 'datetime') }}</x-table.td>
              <x-table.td>
                <a href="/products/{{ $m->product_id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $p ? $nm($p->name_bn, $p->name_en) : '#'.$m->product_id }}</a>
                @if ($p)<span class="block text-xs text-muted tnum">{{ $p->sku }}</span>@endif
              </x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \Illuminate\Support\Facades\Lang::has('stock.types.'.$m->type) ? __('stock.types.'.$m->type) : $m->type }}</x-table.td>
              <x-table.td right class="whitespace-nowrap font-semibold {{ $neg ? 'text-bad' : 'text-ok' }}">{{ \App\Livewire\Stock\Fmt::signed($m->quantity) }}</x-table.td>
              <x-table.td class="whitespace-nowrap">
                @php($label = \Illuminate\Support\Facades\Lang::has('stock.sources.'.$m->ref_type) ? __('stock.sources.'.$m->ref_type) : ($m->ref_type ? $m->ref_type : null))
                @if ($m->ref_type === 'purchase' && $canPurchase && isset($purchaseNos[$m->ref_id]))
                  <a href="/purchases/{{ $purchaseNos[$m->ref_id] }}" class="font-semibold text-primary-ink hover:underline">{{ $label }} <span class="tnum">{{ $purchaseNos[$m->ref_id] }}</span></a>
                @elseif ($m->ref_type === 'invoice' && $canInvoice && isset($invoiceNos[$m->ref_id]))
                  <a href="/invoices/{{ $invoiceNos[$m->ref_id] }}" class="font-semibold text-primary-ink hover:underline">{{ $label }} <span class="tnum">{{ $invoiceNos[$m->ref_id] }}</span></a>
                @elseif ($m->ref_type === 'supplier_return' && $canPurchase && isset($returnNos[$m->ref_id]))
                  <a href="/supplier-returns/{{ $returnNos[$m->ref_id] }}" class="font-semibold text-primary-ink hover:underline">{{ $label }} <span class="tnum">{{ $returnNos[$m->ref_id] }}</span></a>
                @elseif ($m->ref_type === 'stock_count' && $canCount && isset($countDates[$m->ref_id]))
                  <a href="/stock/counts?date={{ \Carbon\Carbon::parse($countDates[$m->ref_id])->toDateString() }}" class="font-semibold text-primary-ink hover:underline">{{ $label }}</a>
                @elseif ($m->ref_type === 'damage' && $canDamage)
                  <a href="/stock/damages" class="font-semibold text-primary-ink hover:underline">{{ $label }}</a>
                @elseif ($label)
                  {{ $label }}
                @else
                  <span class="text-muted">{{ __('stock.fields.none') }}</span>
                @endif
              </x-table.td>
              <x-table.td class="break-words">{{ $users[$m->created_by] ?? '#'.$m->created_by }}</x-table.td>
              <x-table.td class="break-words text-text-2">{{ $m->note ?: __('stock.fields.none') }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($page->hasPages())<div class="p-4 border-t border-line">{{ $page->links() }}</div>@endif
    @endif
  </x-card>
</div>

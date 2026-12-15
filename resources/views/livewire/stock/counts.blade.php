{{-- contract: 011-stock v1 --}}
@php($nm = fn ($bn, $en) => \App\Livewire\Products\Names::pick($bn, $en))
<div>
  <x-page-header :title="__('stock.title.counts')" :subtitle="__('stock.subtitle.counts')">
    @if ($pending->isNotEmpty())
      <x-button variant="primary" wire:click="open('all')"><x-icon name="check" />{{ __('stock.actions.adjust_all') }}</x-button>
    @endif
  </x-page-header>

  @include('livewire.stock._tabs', ['active' => 'counts'])

  @if ($errors->has('form'))
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
  @endif

  <x-card :title="__('stock.title.new_row')" class="mb-5">
    <form wire:submit.prevent="addRow" novalidate class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
      <x-field :label="__('stock.fields.count_date')" name="date" :error="$errors->first('date')">
        <x-input type="date" name="date" wire:model.live="date" :error="$errors->first('date')" />
      </x-field>
      <div class="sm:col-span-2 lg:col-span-3 mb-4">
        <span class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('stock.fields.product') }}<span class="text-bad" aria-hidden="true"> *</span></span>
        @if ($productId !== '')
          <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
            <span class="font-semibold break-words min-w-0">{{ $productName }}</span>
            <button type="button" wire:click="clearProduct" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('stock.actions.clear') }}</button>
          </div>
        @else
          <div class="relative">
            <label for="productSearch" class="sr-only">{{ __('stock.fields.product_search') }}</label>
            <x-input name="productSearch" wire:model.live.debounce.250ms="productSearch" :placeholder="__('stock.fields.product_search')" autocomplete="off" :error="$errors->first('productId')" />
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
        @if ($errors->has('productId'))<p role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('productId') }}</p>@endif
      </div>
      <x-field :label="__('stock.fields.counted_qty')" name="countedQty" :error="$errors->first('countedQty')" required>
        <x-input name="countedQty" wire:model="countedQty" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('countedQty')" />
      </x-field>
      <x-field :label="__('stock.fields.reason')" name="reason" :error="$errors->first('reason')" class="sm:col-span-2">
        <x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" :error="$errors->first('reason')" />
      </x-field>
      <div class="mb-4 flex items-end">
        <x-button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled" wire:target="addRow"><x-icon name="plus" />{{ __('stock.actions.add_row') }}</x-button>
      </div>
    </form>
    <p class="text-[13px] text-muted">{{ __('stock.warnings.count_hint') }}</p>
  </x-card>

  <x-card :title="__('stock.fields.rows')" flush>
    @if ($rows->isEmpty())
      <x-empty-state icon="rows" :title="__('stock.empty.counts')" :text="__('stock.empty.counts_text')" />
    @else
      <x-table :caption="__('stock.title.counts')" class="min-w-[820px]">
        <x-slot:head>
          <tr>
            <x-table.th>{{ __('stock.fields.product') }}</x-table.th>
            <x-table.th right>{{ __('stock.fields.system_qty') }}</x-table.th>
            <x-table.th right>{{ __('stock.fields.counted_qty') }}</x-table.th>
            <x-table.th right>{{ __('stock.fields.difference') }}</x-table.th>
            <x-table.th>{{ __('stock.fields.reason') }}</x-table.th>
            <x-table.th>{{ __('stock.fields.status') }}</x-table.th>
          </tr>
        </x-slot:head>
        @foreach ($rows as $r)
          @php($p = $products[$r->product_id] ?? null)
          @php($d = (float) $r->difference)
          <tr wire:key="count-{{ $r->id }}" class="hover:bg-surface-2">
            <x-table.td>
              <span class="font-semibold break-words">{{ $p ? $nm($p->name_bn, $p->name_en) : '#'.$r->product_id }}</span>
              @if ($p)<span class="block text-xs text-muted tnum">{{ $p->sku }}</span>@endif
            </x-table.td>
            <x-table.td right class="whitespace-nowrap">{{ \App\Livewire\Stock\Fmt::qty($r->system_qty) }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">{{ \App\Livewire\Stock\Fmt::qty($r->counted_qty) }}</x-table.td>
            <x-table.td right class="whitespace-nowrap font-semibold {{ $d > 0 ? 'text-ok' : ($d < 0 ? 'text-bad' : 'text-text-2') }}">
              {{ \App\Livewire\Stock\Fmt::signed($r->difference) }}
              <span class="block text-xs font-normal">{{ $d > 0 ? __('stock.status.more') : ($d < 0 ? __('stock.status.less') : __('stock.status.same')) }}</span>
            </x-table.td>
            <x-table.td class="break-words text-text-2">{{ $r->reason ?: __('stock.fields.none') }}</x-table.td>
            <x-table.td>
              @if ($r->adjusted)
                <x-badge status="ok">{{ __('stock.status.adjusted') }}</x-badge>
              @elseif ($d != 0)
                <x-button wire:click="open('one', {{ $r->id }})">{{ __('stock.actions.adjust') }}</x-button>
              @else
                <span class="text-muted">{{ __('stock.fields.none') }}</span>
              @endif
            </x-table.td>
          </tr>
        @endforeach
      </x-table>
    @endif
  </x-card>

  @if ($dialog !== '')
    @php($targets = $dialog === 'all' ? $pending : $pending->where('id', $dialogRow))
    <x-dialog :title="$dialog === 'all' ? __('stock.title.adjust_all') : __('stock.title.adjust_one')">
      <p class="text-text-2 mb-3">{{ $dialog === 'all' ? __('stock.warnings.adjust_all_text') : __('stock.warnings.adjust_text') }}</p>
      @if ($targets->isEmpty())
        <p class="text-text-2">{{ __('stock.errors.no_differences') }}</p>
      @else
        <ul class="max-h-72 overflow-auto divide-y divide-line rounded-md border border-line">
          @foreach ($targets as $r)
            @php($p = $products[$r->product_id] ?? null)
            @php($up = (float) $r->difference > 0)
            <li class="flex flex-wrap items-baseline justify-between gap-x-3 px-3 py-2">
              <span class="font-semibold break-words min-w-0">{{ $p ? $nm($p->name_bn, $p->name_en) : '#'.$r->product_id }}</span>
              <span class="tnum font-semibold {{ $up ? 'text-ok' : 'text-bad' }}">{{ \App\Livewire\Stock\Fmt::signed($r->difference) }} <span class="font-normal text-[13px]">({{ __($up ? 'stock.warnings.effect_up' : 'stock.warnings.effect_down', ['qty' => \App\Livewire\Stock\Fmt::qty(abs((float) $r->difference))]) }})</span></span>
            </li>
          @endforeach
        </ul>
      @endif
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('stock.actions.cancel') }}</x-button>
        @if ($targets->isNotEmpty())<x-button variant="primary" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm"><x-icon name="check" />{{ __('stock.actions.confirm') }}</x-button>@endif
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

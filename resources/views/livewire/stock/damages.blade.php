{{-- contract: 011-stock v1 --}}
@php($nm = fn ($bn, $en) => \App\Livewire\Products\Names::pick($bn, $en))
<div>
  <x-page-header :title="__('stock.title.damages')" :subtitle="__('stock.subtitle.damages')">
    <x-button variant="primary" wire:click="toggleForm" aria-expanded="{{ $formOpen ? 'true' : 'false' }}"><x-icon name="{{ $formOpen ? 'x' : 'plus' }}" />{{ $formOpen ? __('stock.actions.cancel') : __('stock.actions.new_damage') }}</x-button>
  </x-page-header>

  @include('livewire.stock._tabs', ['active' => 'damages'])

  @if ($formOpen)
    <x-card :title="__('stock.title.new_damage')" class="mb-5">
      <form wire:submit.prevent="save" novalidate class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3">
        @if ($errors->has('form'))
          <p role="alert" class="mb-4 sm:col-span-2 lg:col-span-3 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
        @endif
        <div class="sm:col-span-2 lg:col-span-2 mb-4">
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
        <x-field :label="__('stock.fields.date')" name="date" :error="$errors->first('date')">
          <x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" />
        </x-field>
        <x-field :label="__('stock.fields.lot')" name="lotId" :error="$errors->first('lotId')" class="sm:col-span-2">
          <x-select name="lotId" wire:model.live="lotId" :error="$errors->first('lotId')" :disabled="$productId === ''">
            <option value="">{{ __('stock.fields.auto_lot') }}</option>
            @foreach ($lots as $l)
              @php($ex = $l->expiry_date ? \App\Livewire\Stock\Fmt::date($l->expiry_date) : __('stock.fields.no_expiry'))
              <option value="{{ $l->id }}">{{ __('stock.fields.lot_option', ['expiry' => $ex, 'qty' => \App\Livewire\Stock\Fmt::qty($l->quantity)]) }}@if ($l->expiry_date && \Carbon\Carbon::parse($l->expiry_date)->toDateString() < now()->toDateString()) — {{ __('stock.status.expired') }}@endif</option>
            @endforeach
          </x-select>
        </x-field>
        <x-field :label="__('stock.fields.quantity').($baseUnit ? ' ('.__('stock.fields.in_base_unit', ['unit' => $baseUnit]).')' : '')" name="quantity" :error="$errors->first('quantity')" required>
          <x-input name="quantity" wire:model.live.debounce.300ms="quantity" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('quantity')" />
        </x-field>
        <x-field :label="__('stock.fields.reason')" name="reasonCode" :error="$errors->first('reasonCode')" required>
          <x-select name="reasonCode" wire:model="reasonCode" :error="$errors->first('reasonCode')">
            <option value="">{{ __('stock.fields.choose_reason') }}</option>
            @foreach (\App\Livewire\Stock\Damages::REASONS as $r)<option value="{{ $r }}">{{ __('stock.reasons.'.$r) }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('stock.fields.note')" name="note" class="sm:col-span-2 lg:col-span-3">
          <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
        </x-field>
        <div class="sm:col-span-2 lg:col-span-3 flex flex-wrap items-center gap-3">
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('stock.actions.save_damage') }}</x-button>
          @if ($preview !== null)<span class="text-[14px] font-semibold tnum text-bad">{{ __('stock.warnings.loss_preview', ['value' => \App\Support\Money::format(number_format((float) $preview, 2, '.', ''))]) }}</span>@endif
        </div>
        <p class="mt-3 sm:col-span-2 lg:col-span-3 text-[13px] text-muted">{{ __('stock.warnings.damage_hint') }}</p>
      </form>
    </x-card>
  @endif

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-3">
      <div>
        <label for="d-reason" class="sr-only">{{ __('stock.fields.reason') }}</label>
        <x-select name="d-reason" wire:model.live="fReason">
          <option value="">{{ __('stock.fields.all_reasons') }}</option>
          @foreach (\App\Livewire\Stock\Damages::REASONS as $r)<option value="{{ $r }}">{{ __('stock.reasons.'.$r) }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="d-from" class="sr-only">{{ __('stock.fields.from') }}</label>
        <x-input type="date" name="d-from" wire:model.live="dateFrom" :title="__('stock.fields.from')" />
      </div>
      <div>
        <label for="d-to" class="sr-only">{{ __('stock.fields.to') }}</label>
        <x-input type="date" name="d-to" wire:model.live="dateTo" :title="__('stock.fields.to')" />
      </div>
    </div>

    @if ($page->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'rows'" :title="$filtered ? __('stock.empty.damages_filtered') : __('stock.empty.damages')" />
    @else
      <div wire:loading.class="opacity-60" wire:target="fReason,dateFrom,dateTo,gotoPage,nextPage,previousPage">
        <x-table :caption="__('stock.title.damages')" class="min-w-[820px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('stock.fields.date') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.product') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.expiry') }}</x-table.th>
              <x-table.th right>{{ __('stock.fields.quantity') }}</x-table.th>
              <x-table.th>{{ __('stock.fields.reason') }}</x-table.th>
              @if ($showCost)<x-table.th right>{{ __('stock.fields.loss') }}</x-table.th>@endif
              <x-table.th>{{ __('stock.fields.note') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($page as $d)
            @php($p = $products[$d->product_id] ?? null)
            @php($lot = $d->stock_lot_id ? ($lotsById[$d->stock_lot_id] ?? null) : null)
            <tr wire:key="damage-{{ $d->id }}" class="hover:bg-surface-2 align-top">
              <x-table.td class="whitespace-nowrap">{{ \App\Livewire\Stock\Fmt::date($d->damage_date) }}</x-table.td>
              <x-table.td>
                <a href="/products/{{ $d->product_id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $p ? $nm($p->name_bn, $p->name_en) : '#'.$d->product_id }}</a>
              </x-table.td>
              <x-table.td class="whitespace-nowrap">{{ $lot?->expiry_date ? \App\Livewire\Stock\Fmt::date($lot->expiry_date) : __('stock.fields.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap font-semibold text-bad">{{ \App\Livewire\Stock\Fmt::signed(-1 * (float) $d->quantity) }}</x-table.td>
              <x-table.td>
                <x-badge status="{{ $d->voided_at ? 'neutral' : 'accent' }}">{{ \Illuminate\Support\Facades\Lang::has('stock.reasons.'.$d->reason) ? __('stock.reasons.'.$d->reason) : $d->reason }}</x-badge>
                @if ($d->voided_at)<x-badge status="neutral">{{ __('stock.fields.void') }}</x-badge>@endif
              </x-table.td>
              @if ($showCost)<x-table.td right class="whitespace-nowrap font-semibold {{ $d->voided_at ? 'line-through text-text-2' : '' }}">{{ \App\Support\Money::format(number_format((float) bcmul((string) $d->quantity, (string) $d->unit_cost, 4), 2, '.', '')) }}</x-table.td>@endif
              <x-table.td class="break-words text-text-2">{{ $d->note ?: __('stock.fields.none') }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($page->hasPages())<div class="p-4 border-t border-line">{{ $page->links() }}</div>@endif
    @endif
  </x-card>
</div>

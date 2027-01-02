{{-- shared by the order form (012) and the quotation form (030) --}}
    <x-card :title="__('invoices.title.items')" class="mb-5">
      <div class="relative mb-4">
        <label for="psearch" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('invoices.fields.product_search') }}</label>
        <x-input name="psearch" id="psearch" wire:model.live.debounce.200ms="productSearch" wire:keydown.enter.prevent="addFirst" autocomplete="off" enterkeyhint="search" />
        @if (trim($productSearch) !== '')
          <ul class="absolute z-20 mt-1 w-full max-h-72 overflow-auto rounded-md border border-line bg-surface shadow-lg">
            @forelse ($found as $f)
              <li><button type="button" wire:click="addProduct({{ $f->unit->id }})" class="w-full text-left px-3 py-2 hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none">
                <span class="font-semibold break-words">{{ app()->getLocale() === 'bn' ? ($f->product->name_bn ?: $f->product->name_en) : ($f->product->name_en ?: $f->product->name_bn) }}</span>
                <span class="text-[13px] text-text-2"> · {{ $f->unit->unit_name }} · <span class="tnum">{{ $f->product->sku }}</span> · <span class="tnum">{{ \App\Support\Money::format($f->wholesale_price) }}</span></span></button></li>
            @empty
              <li class="px-3 py-2 text-text-2">{{ __('invoices.empty.products') }}</li>
            @endforelse
          </ul>
        @endif
      </div>
      @if ($errors->has('items'))<p role="alert" class="mb-3 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('items') }}</p>@endif

      @if (count($rows) === 0)
        <p class="py-6 text-center text-text-2">{{ __('invoices.empty.items') }}</p>
      @else
        <div class="hidden md:grid {{ $grid }} px-1 pb-2 text-[12px] uppercase font-semibold text-text-2 border-b border-line">
          <span>{{ __('invoices.fields.product') }}</span><span>{{ __('invoices.fields.unit') }}</span><span class="text-right">{{ __('invoices.fields.quantity') }}</span>
          <span class="text-right">{{ __('invoices.fields.unit_price') }}</span><span class="text-right">{{ __('invoices.fields.line_discount') }}</span><span class="text-right">{{ __('invoices.fields.line_total') }}</span><span></span>
        </div>
        @foreach ($rows as $i => $r)
          @php($pr = $preview?->rows[$i] ?? null)
          <div wire:key="row-{{ $i }}-{{ $r['unit_id'] }}" data-row class="{{ $grid }} py-3 border-b border-line">
            <div class="col-span-2 md:col-span-1 min-w-0">
              <p class="font-semibold break-words">{{ $r['name'] }}</p>
              <p class="text-[12.5px] text-text-2 tnum">{{ $r['sku'] }}</p>
              @if ($pr)
                <p class="mt-1">
                  @if (! empty($pr['short']))
                    <x-badge status="bad">{{ __('invoices.fields.stock_short') }}: {{ __('invoices.fields.available') }} <span class="tnum">{{ $pn($pr['available']) }}</span></x-badge>
                  @else
                    <x-badge status="ok">{{ __('invoices.fields.in_stock') }}: <span class="tnum">{{ $pn($pr['available']) }}</span></x-badge>
                  @endif
                </p>
              @endif
            </div>
            <div class="min-w-0">
              <label for="unit-{{ $i }}" class="{{ $lbl }}">{{ __('invoices.fields.unit') }}</label>
              <x-select name="unit-{{ $i }}" wire:model.live="rows.{{ $i }}.unit_id" :error="$errors->first('rows.'.$i.'.unit_id')">
                @foreach ($r['units'] as $u)<option value="{{ $u['id'] }}">{{ $u['name'] }}@if ($u['qty'] !== '1') ({{ \App\Support\Numeric::format($u['qty']) }})@endif</option>@endforeach
              </x-select>
              @if ($errors->has("rows.$i.unit_id"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.unit_id") }}</p>@endif
            </div>
            <div class="min-w-0">
              <label for="qty-{{ $i }}" class="{{ $lbl }}">{{ __('invoices.fields.quantity') }}</label>
              <x-input name="qty-{{ $i }}" data-qty="{{ $i }}" wire:model.live.debounce.300ms="rows.{{ $i }}.quantity" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('rows.'.$i.'.quantity')" />
              @if ($errors->has("rows.$i.quantity"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.quantity") }}</p>@endif
            </div>
            <div class="min-w-0">
              <label for="price-{{ $i }}" class="{{ $lbl }}">{{ __('invoices.fields.unit_price') }}</label>
              @if ($canChangePrice)
                <x-input name="price-{{ $i }}" wire:model.live.debounce.300ms="rows.{{ $i }}.unit_price" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('rows.'.$i.'.unit_price')" />
              @else
                <output id="price-{{ $i }}" class="block min-h-[var(--inputh)] pt-2 tnum text-right">{{ \App\Support\Money::format($r['unit_price']) }}</output>
              @endif
              @if ($pr && ! empty($pr['price_changed']))<p class="mt-1 text-[12.5px] text-warn flex items-center justify-end gap-1"><x-icon name="info" sm />{{ __('invoices.fields.price_changed') }}</p>@endif
              @if ($errors->has("rows.$i.unit_price"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.unit_price") }}</p>@endif
            </div>
            <div class="min-w-0">
              <label for="disc-{{ $i }}" class="{{ $lbl }}">{{ __('invoices.fields.line_discount') }}</label>
              <x-input name="disc-{{ $i }}" wire:model.live.debounce.300ms="rows.{{ $i }}.discount" inputmode="decimal" class="tnum text-right" autocomplete="off" placeholder="0" :error="$errors->first('rows.'.$i.'.discount')"
                x-on:keydown.enter.prevent="document.getElementById('psearch').focus()" />
              @if ($errors->has("rows.$i.discount"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.discount") }}</p>@endif
            </div>
            <div class="md:text-right pt-1 md:pt-2 min-w-0">
              <span class="{{ $lbl }} md:hidden">{{ __('invoices.fields.line_total') }}</span>
              <span class="block font-semibold tnum whitespace-nowrap text-right">{{ \App\Support\Money::format($lines[$i] ?? '0') }}</span>
            </div>
            <div class="flex justify-end">
              <button type="button" wire:click="removeRow({{ $i }})" aria-label="{{ __('invoices.actions.remove_row') }}" class="grid place-items-center size-10 rounded-md text-text-2 hover:bg-surface-2 hover:text-bad focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><x-icon name="x" /></button>
            </div>
          </div>
        @endforeach
      @endif
      <p class="mt-3 text-[13px] text-muted">{{ __('invoices.warnings.shortcuts') }}</p>
    </x-card>

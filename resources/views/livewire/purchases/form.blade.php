{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $grid = 'grid grid-cols-2 gap-x-3 gap-y-2 md:items-start '.($taxOn
      ? 'md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.1fr)_minmax(0,1.3fr)_minmax(0,1.1fr)_minmax(0,1fr)_2.5rem]'
      : 'md:grid-cols-[minmax(0,2.4fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.1fr)_minmax(0,1.3fr)_minmax(0,1.1fr)_2.5rem]');
  $lbl = 'text-[12.5px] text-text-2 md:sr-only';
@endphp
<div x-data="{ busy: false, go() { if (this.busy) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }"
     x-on:focus-field.window="setTimeout(() => document.querySelector($event.detail.selector)?.focus(), 60)">
  <x-page-header :title="__('purchases.title.create')" :subtitle="__('purchases.subtitle.create')">
    <x-button href="/purchases"><x-icon name="chevron-down" class="rotate-90" />{{ __('purchases.actions.back') }}</x-button>
  </x-page-header>

  <form x-on:submit.prevent="go()" novalidate>
    <input type="hidden" name="token" wire:model="token">
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <x-card :title="__('purchases.title.header')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sm:col-span-2 mb-4">
          <span class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('purchases.fields.supplier') }}<span class="text-bad" aria-hidden="true"> *</span></span>
          @if ($supplierId !== '')
            <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
              <span class="font-semibold break-words min-w-0">{{ $supplierName }}</span>
              @if ($supplierDue !== null)<span class="text-[13px] text-text-2">{{ __('purchases.fields.current_due') }}: <span class="tnum font-semibold">{{ $money($supplierDue) }}</span></span>@endif
              <button type="button" wire:click="clearSupplier" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('purchases.actions.clear') }}</button>
            </div>
          @else
            <div class="relative">
              <label for="supplierSearch" class="sr-only">{{ __('purchases.fields.supplier_search') }}</label>
              <x-input name="supplierSearch" wire:model.live.debounce.250ms="supplierSearch" :placeholder="__('purchases.fields.supplier_search')" autocomplete="off" :error="$errors->first('supplierId')" />
              @if ($suppliers->isNotEmpty())
                <ul class="absolute z-20 mt-1 w-full max-h-64 overflow-auto rounded-md border border-line bg-surface shadow-lg">
                  @foreach ($suppliers as $s)
                    <li><button type="button" wire:click="pickSupplier({{ $s->id }})" class="w-full text-left px-3 py-2 hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none"><span class="font-semibold">{{ $s->name }}</span> <span class="text-[13px] text-text-2 tnum">{{ $s->code }}</span></button></li>
                  @endforeach
                </ul>
              @endif
            </div>
          @endif
          @if ($errors->has('supplierId'))<p role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('supplierId') }}</p>@endif
        </div>
        <x-field :label="__('purchases.fields.date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" />
        </x-field>
        <x-field :label="__('purchases.fields.supplier_invoice_no')" name="invoiceNo" :error="$errors->first('invoiceNo')">
          <x-input name="invoiceNo" wire:model="invoiceNo" maxlength="50" autocomplete="off" />
        </x-field>
        <x-field :label="__('purchases.fields.note')" name="note" class="sm:col-span-2 lg:col-span-4 !mb-0">
          <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
        </x-field>
      </div>
    </x-card>

    <x-card :title="__('purchases.title.items')" class="mb-5">
      <div class="relative mb-4">
        <label for="psearch" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('purchases.fields.product_search') }}</label>
        <x-input name="psearch" id="psearch" wire:model.live.debounce.200ms="productSearch" wire:keydown.enter.prevent="addFirst" autocomplete="off" enterkeyhint="search" />
        @if (trim($productSearch) !== '')
          <ul class="absolute z-20 mt-1 w-full max-h-72 overflow-auto rounded-md border border-line bg-surface shadow-lg">
            @forelse ($found as $f)
              <li><button type="button" wire:click="addProduct({{ $f->unit->id }})" class="w-full text-left px-3 py-2 hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none">
                <span class="font-semibold break-words">{{ app()->getLocale() === 'bn' ? ($f->product->name_bn ?: $f->product->name_en) : ($f->product->name_en ?: $f->product->name_bn) }}</span>
                <span class="text-[13px] text-text-2"> · {{ $f->unit->unit_name }} · <span class="tnum">{{ $f->product->sku }}</span></span></button></li>
            @empty
              <li class="px-3 py-2 text-text-2">{{ __('purchases.empty.products') }}</li>
            @endforelse
          </ul>
        @endif
      </div>
      @if ($errors->has('items'))<p role="alert" class="mb-3 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('items') }}</p>@endif

      @if (count($rows) === 0)
        <p class="py-6 text-center text-text-2">{{ __('purchases.empty.items') }}</p>
      @else
        <div class="hidden md:grid {{ $grid }} px-1 pb-2 text-[12px] uppercase font-semibold text-text-2 border-b border-line">
          <span>{{ __('purchases.fields.product') }}</span><span>{{ __('purchases.fields.unit') }}</span><span class="text-right">{{ __('purchases.fields.quantity') }}</span>
          <span class="text-right">{{ __('purchases.fields.unit_cost') }}</span><span>{{ __('purchases.fields.expiry') }}</span><span class="text-right">{{ __('purchases.fields.line_total') }}</span>@if ($taxOn)<span class="text-right">{{ __('vat.fields.vat') }}</span>@endif<span></span>
        </div>
        @foreach ($rows as $i => $r)
          <div wire:key="row-{{ $i }}-{{ $r['unit_id'] }}" data-row class="{{ $grid }} py-3 border-b border-line">
            <div class="col-span-2 md:col-span-1 min-w-0">
              <p class="font-semibold break-words">{{ $r['name'] }}</p>
              <p class="text-[12.5px] text-text-2 tnum">{{ $r['sku'] }}</p>
            </div>
            <div class="min-w-0">
              <label for="unit-{{ $i }}" class="{{ $lbl }}">{{ __('purchases.fields.unit') }}</label>
              <x-select name="unit-{{ $i }}" wire:model.live="rows.{{ $i }}.unit_id" :error="$errors->first('rows.'.$i.'.unit_id')">
                @foreach ($r['units'] as $u)<option value="{{ $u['id'] }}">{{ $u['name'] }}@if ($u['qty'] !== '1') ({{ \App\Support\Numeric::format($u['qty']) }})@endif</option>@endforeach
              </x-select>
              @if ($errors->has("rows.$i.unit_id"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.unit_id") }}</p>@endif
            </div>
            <div class="min-w-0">
              <label for="qty-{{ $i }}" class="{{ $lbl }}">{{ __('purchases.fields.quantity') }}</label>
              <x-input name="qty-{{ $i }}" data-qty="{{ $i }}" wire:model.live.debounce.300ms="rows.{{ $i }}.quantity" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('rows.'.$i.'.quantity')" />
              @if ($errors->has("rows.$i.quantity"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.quantity") }}</p>@endif
            </div>
            <div class="min-w-0">
              <label for="cost-{{ $i }}" class="{{ $lbl }}">{{ __('purchases.fields.unit_cost') }}</label>
              <x-input name="cost-{{ $i }}" wire:model.live.debounce.300ms="rows.{{ $i }}.unit_cost" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('rows.'.$i.'.unit_cost')"
                x-on:keydown.enter.prevent="($el.closest('[data-row]').querySelector('[data-expiry]') || document.getElementById('psearch')).focus()" />
              @if ($errors->has("rows.$i.unit_cost"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.unit_cost") }}</p>@endif
            </div>
            <div class="min-w-0">
              @if ($r['track_expiry'])
                <label for="exp-{{ $i }}" class="{{ $lbl }}">{{ __('purchases.fields.expiry') }}</label>
                <x-input type="date" name="exp-{{ $i }}" data-expiry wire:model="rows.{{ $i }}.expiry" :error="$errors->first('rows.'.$i.'.expiry')" x-on:keydown.enter.prevent="document.getElementById('psearch').focus()" />
                @if ($errors->has("rows.$i.expiry"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.expiry") }}</p>@endif
              @else
                <span class="hidden md:block pt-2 text-muted">—</span>
              @endif
            </div>
            <div class="md:text-right pt-1 md:pt-2 min-w-0">
              <span class="{{ $lbl }} md:hidden">{{ __('purchases.fields.line_total') }}</span>
              <span class="block font-semibold tnum whitespace-nowrap text-right">{{ \App\Support\Money::format($lines[$i] ?? '0') }}</span>
            </div>
            @if ($taxOn)
              <div class="min-w-0">
                <label for="vat-{{ $i }}" class="{{ $lbl }}">{{ __('vat.fields.vat') }}</label>
                <x-input name="vat-{{ $i }}" :value="$vats[$i]" wire:change="setVat({{ $i }}, $event.target.value)" wire:key="vat-{{ $i }}-{{ $vats[$i] }}" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('rows.'.$i.'.vat_amount')" />
                @if ($errors->has("rows.$i.vat_amount"))<p role="alert" class="mt-1 text-[12.5px] text-bad">{{ $errors->first("rows.$i.vat_amount") }}</p>@endif
              </div>
            @endif
            <div class="flex justify-end">
              <button type="button" wire:click="removeRow({{ $i }})" aria-label="{{ __('purchases.actions.remove_row') }}" class="grid place-items-center size-10 rounded-md text-text-2 hover:bg-surface-2 hover:text-bad focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><x-icon name="x" /></button>
            </div>
          </div>
        @endforeach
      @endif
      <p class="mt-3 text-[13px] text-muted">{{ __('purchases.warnings.shortcuts') }}</p>
    </x-card>

    <x-card :title="__('purchases.title.totals')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2">
        <div>
          <x-field :label="__('purchases.fields.paid_now')" name="paidNow" :error="$errors->first('paidNow')">
            <x-input name="paidNow" wire:model.live.debounce.300ms="paidNow" inputmode="decimal" class="tnum text-right" autocomplete="off" placeholder="0" :error="$errors->first('paidNow')" />
          </x-field>
          <x-field :label="__('purchases.fields.account')" name="accountId" :error="$errors->first('accountId')">
            <x-select name="accountId" wire:model="accountId" :error="$errors->first('accountId')">
              @foreach ($accountList as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ $money($a->balance['balance'] ?? '0') }}</option>@endforeach
            </x-select>
          </x-field>
        </div>
        <dl class="mb-4 self-start rounded-md border border-line bg-surface-2 px-4 py-3 text-[14.5px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('purchases.fields.subtotal') }}</dt><dd class="tnum">{{ $money($subtotal) }}</dd></div>
          @if ($taxOn)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('vat.fields.vat') }}</dt><dd class="tnum">{{ $money($vatTotal) }}</dd></div>@endif
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('purchases.fields.total') }}</dt><dd class="tnum">{{ $money($total) }}</dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('purchases.fields.paid_now') }}</dt><dd class="tnum">{{ $money($paidShown) }}</dd></div>
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('purchases.fields.due_after') }}</dt><dd class="tnum {{ (float) $dueAfter < 0 ? 'text-bad' : '' }}">{{ $money($dueAfter) }}</dd></div>
        </dl>
      </div>
    </x-card>

    <div class="flex flex-wrap items-center gap-3">
      <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" /><span x-text="busy ? @js(__('purchases.actions.saving')) : @js(__('purchases.actions.save'))">{{ __('purchases.actions.save') }}</span></x-button>
      <x-button href="/purchases">{{ __('purchases.actions.cancel') }}</x-button>
    </div>
  </form>
</div>

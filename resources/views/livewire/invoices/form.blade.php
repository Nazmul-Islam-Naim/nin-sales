{{-- contract: 012-order-and-invoice v1 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $grid = 'grid grid-cols-2 gap-x-3 gap-y-2 md:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)_minmax(0,.9fr)_minmax(0,1.1fr)_minmax(0,.9fr)_minmax(0,1.2fr)_2.5rem] md:items-start';
  $lbl = 'text-[12.5px] text-text-2 md:sr-only';
  $pn = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
@endphp
<div x-data="{ busy: false, go() { if (this.busy || $wire.confirmOpen || $wire.leaveOpen) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }
       else if (event.key === 'Escape' && !document.querySelector('[role=dialog]')) { $wire.askLeave() }"
     x-on:focus-field.window="setTimeout(() => document.querySelector($event.detail.selector)?.focus(), 60)">
  <x-page-header :title="__('invoices.title.create')" :subtitle="__('invoices.subtitle.create')">
    <x-button href="/invoices"><x-icon name="chevron-down" class="rotate-90" />{{ __('invoices.actions.back') }}</x-button>
  </x-page-header>

  <form x-on:submit.prevent="go()" novalidate>
    <input type="hidden" name="token" wire:model="token">
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <x-card :title="__('invoices.title.header')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sm:col-span-2 mb-4">
          <span class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('invoices.fields.retailer') }}<span class="text-bad" aria-hidden="true"> *</span></span>
          @if ($retailerId !== '')
            <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
              <span class="font-semibold break-words min-w-0">{{ $retailerName }}</span>
              <button type="button" wire:click="clearRetailer" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('invoices.actions.clear') }}</button>
            </div>
          @else
            <div class="relative">
              <label for="retailerSearch" class="sr-only">{{ __('invoices.fields.retailer_search') }}</label>
              <x-input name="retailerSearch" wire:model.live.debounce.250ms="retailerSearch" :placeholder="__('invoices.fields.retailer_search')" autocomplete="off" :error="$errors->first('retailerId')" />
              @if ($retailers->isNotEmpty())
                <ul class="absolute z-20 mt-1 w-full max-h-64 overflow-auto rounded-md border border-line bg-surface shadow-lg">
                  @foreach ($retailers as $r)
                    <li><button type="button" wire:click="pickRetailer({{ $r->id }})" class="w-full text-left px-3 py-2 hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none"><span class="font-semibold">{{ $r->shop_name }}</span> <span class="text-[13px] text-text-2 tnum">{{ $r->code }} · {{ $r->phone }}</span></button></li>
                  @endforeach
                </ul>
              @endif
            </div>
          @endif
          @if ($errors->has('retailerId'))<p role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('retailerId') }}</p>@endif
        </div>
        <x-field :label="__('invoices.fields.date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" />
        </x-field>
        <x-field :label="__('invoices.fields.note')" name="note" :error="$errors->first('note')">
          <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
        </x-field>
      </div>

      @if ($bal)
        <dl class="grid gap-3 sm:grid-cols-3" aria-live="polite">
          <div class="rounded-md border border-line bg-surface-2 px-4 py-3"><dt class="text-[13px] text-text-2">{{ __('invoices.fields.current_due') }}</dt><dd class="text-lg font-semibold tnum text-right">{{ $money($bal['due']) }}</dd></div>
          <div class="rounded-md border border-line bg-surface-2 px-4 py-3"><dt class="text-[13px] text-text-2">{{ __('invoices.fields.credit_limit') }}</dt><dd class="text-lg font-semibold tnum text-right">{{ $money($bal['credit_limit']) }}</dd></div>
          <div @class(['rounded-md border px-4 py-3', 'border-bad bg-bad-soft text-bad' => $overLimit, 'border-line bg-surface-2' => ! $overLimit])><dt class="text-[13px] {{ $overLimit ? '' : 'text-text-2' }}">{{ __('invoices.fields.available_credit') }}</dt><dd class="text-lg font-semibold tnum text-right">{{ $money($bal['available_credit']) }}</dd></div>
        </dl>
        @if ($overLimit)
          <p role="alert" class="mt-3 flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('invoices.warnings.over_limit') }}</p>
        @endif
      @endif
    </x-card>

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

    @if ($preview && is_array($preview->belowCost) && count($preview->belowCost))
      <p role="alert" class="mb-5 rounded-md border border-warn bg-warn-soft text-warn px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('invoices.warnings.below_cost', ['products' => implode(', ', $preview->belowCost)]) }}</p>
    @endif

    <x-card :title="__('invoices.title.totals')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2">
        <div>
          <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] gap-x-3">
            <x-field :label="__('invoices.fields.discount_type')" name="discountType">
              <x-select name="discountType" wire:model.live="discountType">
                <option value="amount">{{ __('invoices.fields.discount_amount') }}</option>
                <option value="percent">{{ __('invoices.fields.discount_percent') }}</option>
              </x-select>
            </x-field>
            <x-field :label="__('invoices.fields.invoice_discount')" name="discountValue" :error="$errors->first('discountValue')">
              <x-input name="discountValue" wire:model.live.debounce.300ms="discountValue" inputmode="decimal" class="tnum text-right" autocomplete="off" placeholder="0" :error="$errors->first('discountValue')" />
            </x-field>
          </div>
          @if ($canPay)
            <x-field :label="__('invoices.fields.paid_now')" name="paidNow" :error="$errors->first('paidNow')">
              <x-input name="paidNow" wire:model.live.debounce.300ms="paidNow" inputmode="decimal" class="tnum text-right" autocomplete="off" placeholder="0" :error="$errors->first('paidNow')" />
            </x-field>
            <x-field :label="__('invoices.fields.account')" name="accountId" :error="$errors->first('accountId')">
              <x-select name="accountId" wire:model="accountId" :error="$errors->first('accountId')">
                @foreach ($accountList as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ $money($a->balance['balance'] ?? '0') }}</option>@endforeach
              </x-select>
            </x-field>
          @endif
        </div>
        <dl class="mb-4 self-start rounded-md border border-line bg-surface-2 px-4 py-3 text-[14.5px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.subtotal') }}</dt><dd class="tnum">{{ $money($subtotal) }}</dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.discount') }}</dt><dd class="tnum">{{ $money($discountTotal) }}</dd></div>
          @if ((float) $vatTotal > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($vatIncluded ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum">{{ $money($vatTotal) }}</dd></div>@endif
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.total') }}</dt><dd class="tnum">{{ $money($total) }}</dd></div>
          @if ($canPay)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.paid_now') }}</dt><dd class="tnum">{{ $money($paidShown) }}</dd></div>@endif
          @if ($dueAfter !== null)<div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.due_after') }}</dt><dd class="tnum {{ $overLimit ? 'text-bad' : '' }}">{{ $money($dueAfter) }}</dd></div>@endif
        </dl>
      </div>
    </x-card>

    @if ($anyShort)<p role="alert" class="mb-3 text-[13.5px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ __('invoices.warnings.save_blocked_short') }}</p>@endif
    <div class="flex flex-wrap items-center gap-3">
      <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy || {{ $anyShort ? 'true' : 'false' }}" wire:loading.attr="disabled" wire:target="save,confirmAndSave"><x-icon name="check" /><span x-text="busy ? @js(__('invoices.actions.saving')) : @js(__('invoices.actions.save'))">{{ __('invoices.actions.save') }}</span></x-button>
      <x-button href="/invoices">{{ __('invoices.actions.cancel') }}</x-button>
    </div>
  </form>

  @if ($confirmOpen)
    <x-dialog :title="__('invoices.title.over_limit')" close="closeConfirm">
      <p class="flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('invoices.warnings.over_limit') }}</p>
      @if ($preview)
        <dl class="mt-4 text-[14.5px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.credit_limit') }}</dt><dd class="tnum">{{ $money($preview->creditLimit) }}</dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.current_due') }}</dt><dd class="tnum">{{ $money($preview->dueBefore) }}</dd></div>
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.due_after') }}</dt><dd class="tnum text-bad">{{ $money($preview->dueAfter) }}</dd></div>
        </dl>
      @endif
      <x-slot:footer>
        <x-button wire:click="closeConfirm">{{ __('invoices.actions.go_back') }}</x-button>
        <x-button variant="danger" wire:click="confirmAndSave" wire:loading.attr="disabled" wire:target="confirmAndSave">{{ __('invoices.actions.confirm_save') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif

  @if ($leaveOpen)
    <x-dialog :title="__('invoices.title.leave')" close="closeLeave">
      <p class="text-text-2">{{ __('invoices.warnings.leave_text') }}</p>
      <x-slot:footer>
        <x-button wire:click="closeLeave">{{ __('invoices.actions.stay') }}</x-button>
        <x-button variant="danger" wire:click="leave">{{ __('invoices.actions.leave') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

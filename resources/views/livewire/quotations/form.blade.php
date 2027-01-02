{{-- spec: 030-inbox-and-quotation: the order form without payment, due or stock blocking --}}
@php
  $money = fn ($v) => \App\Support\Money::format($v);
  $grid = 'grid grid-cols-2 gap-x-3 gap-y-2 md:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)_minmax(0,.9fr)_minmax(0,1.1fr)_minmax(0,.9fr)_minmax(0,1.2fr)_2.5rem] md:items-start';
  $lbl = 'text-[12.5px] text-text-2 md:sr-only';
  $pn = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
@endphp
<div x-data="{ busy: false, go() { if (this.busy || $wire.leaveOpen) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }
       else if (event.key === 'Escape' && !document.querySelector('[role=dialog]')) { $wire.askLeave() }"
     x-on:focus-field.window="setTimeout(() => document.querySelector($event.detail.selector)?.focus(), 60)">
  <x-page-header :title="__('quotations.create')" :subtitle="__('quotations.create_subtitle')">
    <x-button href="/quotations"><x-icon name="chevron-down" class="rotate-90" />{{ __('quotations.back') }}</x-button>
  </x-page-header>

  <form x-on:submit.prevent="go()" novalidate>
    <input type="hidden" name="token" wire:model="token">
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    @include('livewire.invoices._source')
    <x-card :title="__('quotations.header')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
        @include('livewire.invoices._retailer')
        <x-field :label="__('quotations.date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" />
        </x-field>
        <x-field :label="__('quotations.valid_until')" name="validUntil" :error="$errors->first('validUntil')" required>
          <x-input type="date" name="validUntil" wire:model="validUntil" :error="$errors->first('validUntil')" />
        </x-field>
        <x-field :label="__('quotations.note')" name="note" :error="$errors->first('note')" class="sm:col-span-2 lg:col-span-4 !mb-0">
          <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
        </x-field>
      </div>
    </x-card>

    @include('livewire.invoices._items')

    @if ($preview && is_array($preview->belowCost) && count($preview->belowCost))
      <p role="alert" class="mb-5 rounded-md border border-warn bg-warn-soft text-warn px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('invoices.warnings.below_cost', ['products' => implode(', ', $preview->belowCost)]) }}</p>
    @endif

    <x-card :title="__('invoices.title.totals')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2">
        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] gap-x-3 self-start">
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
        <dl class="mb-4 self-start rounded-md border border-line bg-surface-2 px-4 py-3 text-[14.5px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.subtotal') }}</dt><dd class="tnum">{{ $money($subtotal) }}</dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.discount') }}</dt><dd class="tnum">{{ $money($discountTotal) }}</dd></div>
          @if ((float) $vatTotal > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($vatIncluded ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum">{{ $money($vatTotal) }}</dd></div>@endif
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.total') }}</dt><dd class="tnum">{{ $money($total) }}</dd></div>
        </dl>
      </div>
    </x-card>

    <div class="flex flex-wrap items-center gap-3">
      <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('quotations.save') }}</x-button>
      <x-button href="/quotations">{{ __('invoices.actions.cancel') }}</x-button>
    </div>
  </form>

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

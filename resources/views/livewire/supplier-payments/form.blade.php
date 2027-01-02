{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div x-data="{ busy: false, go() { if (this.busy) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); go() }">
  <x-page-header :title="__('purchases.title.payment_create')" :subtitle="__('purchases.subtitle.payment_create')">
    <x-button href="/supplier-payments"><x-icon name="chevron-down" class="rotate-90" />{{ __('purchases.actions.back_payments') }}</x-button>
  </x-page-header>

  <x-card>
    <form x-on:submit.prevent="go()" novalidate>
      @if ($errors->has('form'))
        <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
      @endif

      <div class="mb-4">
        <span class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('purchases.fields.supplier') }}<span class="text-bad" aria-hidden="true"> *</span></span>
        @if ($supplierId !== '')
          <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
            <span class="font-semibold break-words min-w-0">{{ $supplierName }}</span>
            @if ($due !== null)<span class="text-[13px] text-text-2">{{ __('purchases.fields.current_due') }}: <span class="tnum font-semibold">{{ $money($due) }}</span></span>@endif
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

      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('purchases.fields.amount')" name="amount" :error="$errors->first('amount')" required>
          <x-input name="amount" wire:model.live.debounce.300ms="amount" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('amount')" />
          @if ($warning)<p role="status" class="mt-2 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[13px] font-semibold"><x-icon name="alert" sm />{{ __($warning) }}</p>@endif
        </x-field>
        <x-field :label="__('purchases.fields.date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" />
        </x-field>
        <x-field :label="__('purchases.fields.account')" name="accountId" :error="$errors->first('accountId')" required>
          <x-select name="accountId" wire:model="accountId" :error="$errors->first('accountId')">
            @foreach ($accountList as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ $money($a->balance['balance'] ?? '0') }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('accounts.reference')" name="reference" :error="$errors->first('reference')" :helper="__('accounts.reference_hint')">
          <x-input name="reference" wire:model="reference" maxlength="60" autocomplete="off" class="uppercase" :error="$errors->first('reference')" :described="true" />
        </x-field>
        <x-field :label="__('purchases.fields.purchase')" name="purchaseId" :error="$errors->first('purchaseId')">
          <x-select name="purchaseId" wire:model="purchaseId" :error="$errors->first('purchaseId')" :disabled="$supplierId === ''">
            <option value="">{{ __('purchases.fields.no_purchase') }}</option>
            @foreach ($purchaseList as $pu)<option value="{{ $pu->id }}">{{ $pu->purchase_no }} · {{ \App\Support\Money::format($pu->total) }}</option>@endforeach
          </x-select>
        </x-field>
      </div>
      <x-field :label="__('purchases.fields.note')" name="note">
        <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
      </x-field>

      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" /><span x-text="busy ? @js(__('purchases.actions.saving')) : @js(__('purchases.actions.save_payment'))">{{ __('purchases.actions.save_payment') }}</span></x-button>
        <x-button href="/supplier-payments">{{ __('purchases.actions.cancel') }}</x-button>
        <p class="text-[13px] text-muted">{{ __('purchases.warnings.payment_hint') }}</p>
        <a href="{{ route('cheques.create', array_filter(['direction' => 'issued', 'supplier' => $supplierId])) }}" class="text-[14px] font-semibold text-primary-ink hover:underline">{{ __('cheques.gave_cheque') }}</a>
      </div>
    </form>
  </x-card>
</div>

{{-- contract: 013-payment-collection v1 · print: 015-print-and-printer-profiles v1 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div x-data="{ busy: false, go() { if (this.busy || $wire.confirmOpen || $wire.savedNo !== '') return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }">
  <x-page-header :title="__('payments.title.create')" :subtitle="__('payments.subtitle.create')">
    <x-button href="/payments"><x-icon name="chevron-down" class="rotate-90" />{{ __('payments.actions.back') }}</x-button>
  </x-page-header>

  @if ($savedNo !== '')
    <x-card>
      <p role="status" class="flex items-start gap-2 text-ok font-semibold"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('payments.title.done') }}: <span class="tnum">{{ $savedNo }}</span></p>
      <div class="mt-4 flex flex-wrap gap-3">
        <x-button variant="primary" wire:click="newCollection"><x-icon name="plus" />{{ __('payments.actions.new_collection') }}</x-button>
        @if ($canPrint)<x-print-button route="payments.receipt" :param="$savedNo" :label="__('payments.actions.print_receipt')" />@endif
        <x-button href="/payments">{{ __('payments.actions.back') }}</x-button>
      </div>
    </x-card>
  @else
  <x-card>
    <form x-on:submit.prevent="go()" novalidate>
      @if ($errors->has('form'))
        <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
      @endif

      <div class="mb-4">
        <span class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('payments.fields.retailer') }}<span class="text-bad" aria-hidden="true"> *</span></span>
        @if ($retailerId !== '')
          <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
            <span class="font-semibold break-words min-w-0">{{ $retailerName }}</span>
            <button type="button" wire:click="clearRetailer" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('payments.actions.clear') }}</button>
          </div>
        @else
          <div class="relative">
            <label for="retailerSearch" class="sr-only">{{ __('payments.fields.retailer_search') }}</label>
            <x-input name="retailerSearch" wire:model.live.debounce.250ms="retailerSearch" :placeholder="__('payments.fields.retailer_search')" autocomplete="off" :error="$errors->first('retailerId')" />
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

      @if ($bal)
        <dl class="mb-4 grid grid-cols-1 gap-2 rounded-md border border-line bg-surface-2 p-3 text-[14.5px] sm:grid-cols-3">
          <div class="flex justify-between gap-3 sm:block"><dt class="text-text-2 text-[13px]">{{ (float) $bal['due'] < 0 ? __('payments.fields.advance') : __('payments.fields.current_due') }}</dt><dd class="tnum font-semibold">{{ $money($bal['due']) }}</dd></div>
          <div class="flex justify-between gap-3 sm:block"><dt class="text-text-2 text-[13px]">{{ __('payments.fields.credit_limit') }}</dt><dd class="tnum">{{ $money($bal['credit_limit']) }}</dd></div>
          <div class="flex justify-between gap-3 sm:block"><dt class="text-text-2 text-[13px]">{{ __('payments.fields.available') }}</dt><dd class="tnum">{{ $money($bal['available_credit']) }}</dd></div>
        </dl>
      @endif

      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('payments.fields.amount')" name="amount" :error="$errors->first('amount')" required>
          <div class="flex gap-2">
            <x-input name="amount" wire:model.live.debounce.300ms="amount" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('amount')" />
            @if ($bal && (float) $bal['due'] > 0)<x-button type="button" wire:click="fillDue" class="shrink-0">{{ __('payments.actions.all_due') }}</x-button>@endif
          </div>
        </x-field>
        <x-field :label="__('payments.fields.date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model.live="date" max="{{ now()->toDateString() }}" :error="$errors->first('date')" />
        </x-field>
        <x-field :label="__('payments.fields.account')" name="accountId" :error="$errors->first('accountId')" required>
          <x-select name="accountId" wire:model.live="accountId" :error="$errors->first('accountId')">
            @foreach ($accountList as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ $money($a->balance['balance'] ?? '0') }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('accounts.reference')" name="reference" :error="$errors->first('reference')" :helper="__('accounts.reference_hint')">
          <x-input name="reference" wire:model="reference" maxlength="60" autocomplete="off" class="uppercase" :error="$errors->first('reference')" :described="true" />
        </x-field>
        <x-field :label="__('payments.fields.note')" name="note" :error="$errors->first('note')">
          <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
        </x-field>
      </div>

      @if ($preview)
        <div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-2" aria-live="polite">
          <p class="text-[14.5px]">{{ __('payments.fields.due_after') }}: <span class="tnum font-semibold">{{ $money($preview['due_after']) }}</span></p>
          @if (isset($preview['account_balance_after']))<p class="text-[13px] text-text-2">{{ __('payments.fields.account_after') }}: <span class="tnum">{{ $money($preview['account_balance_after']) }}</span></p>@endif
          @if ($preview['exceeds_due'])<span role="status" class="inline-flex items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[13px] font-semibold"><x-icon name="alert" sm />{{ __('payments.warnings.advance') }}</span>@endif
          @if ($preview['old_date'])<span role="status" class="inline-flex items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[13px] font-semibold"><x-icon name="alert" sm />{{ __('payments.warnings.old_date') }}</span>@endif
        </div>
      @endif

      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save,confirmAndSave"><x-icon name="check" /><span x-text="busy ? @js(__('payments.actions.saving')) : @js(__('payments.actions.save'))">{{ __('payments.actions.save') }}</span></x-button>
        <x-button href="/payments">{{ __('payments.actions.cancel') }}</x-button>
        <p class="text-[13px] text-muted">{{ __('payments.warnings.shortcuts') }}</p>
        <a href="{{ route('cheques.create', array_filter(['retailer' => $retailerId])) }}" class="text-[14px] font-semibold text-primary-ink hover:underline">{{ __('cheques.got_cheque') }}</a>
      </div>
    </form>
  </x-card>
  @endif

  @if ($confirmOpen)
    <x-dialog :title="__('payments.title.advance')" close="closeConfirm">
      <p class="flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('payments.warnings.advance_text') }}</p>
      @if ($preview)
        <dl class="mt-4 text-[14.5px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('payments.fields.current_due') }}</dt><dd class="tnum">{{ $money($preview['due_before']) }}</dd></div>
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('payments.fields.due_after') }}</dt><dd class="tnum text-bad">{{ $money($preview['due_after']) }}</dd></div>
        </dl>
      @endif
      <x-slot:footer>
        <x-button wire:click="closeConfirm">{{ __('payments.actions.go_back') }}</x-button>
        <x-button variant="danger" wire:click="confirmAndSave" wire:loading.attr="disabled" wire:target="confirmAndSave">{{ __('payments.actions.confirm_save') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

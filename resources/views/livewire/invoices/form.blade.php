{{-- contract: 012-order-and-invoice v1 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $grid = 'grid grid-cols-2 gap-x-3 gap-y-2 md:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)_minmax(0,.9fr)_minmax(0,1.1fr)_minmax(0,.9fr)_minmax(0,1.2fr)_2.5rem] md:items-start';
  $lbl = 'text-[12.5px] text-text-2 md:sr-only';
  $pn = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
@endphp
<div x-data="{ busy: false, go() { if (this.busy || $wire.confirmOpen || $wire.leaveOpen || $wire.approvalOpen) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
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

    @include('livewire.invoices._source')
    <x-card :title="__('invoices.title.header')" class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
        @include('livewire.invoices._retailer')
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
          <p role="alert" class="mt-3 flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __($preview && in_array($preview->creditRule, ['approval', 'approved', 'block'], true) ? 'credit.hint.'.$preview->creditRule : 'invoices.warnings.over_limit') }}</p>
        @endif
      @endif
    </x-card>

    @include('livewire.invoices._items')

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

    @if ($approval)
      {{-- keeps asking only while there is an answer to wait for --}}
      <div @if ($approval->state() === 'pending') wire:poll.5s @endif class="mb-4" data-approval="{{ $approval->state() }}"><x-credit-approval-note :approval="$approval" /></div>
    @endif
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

  @if ($approvalOpen)
    <x-dialog :title="__('credit.ask_title')" close="closeApproval">
      <p class="flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('credit.needed') }}</p>
      @if ($preview)
        <dl class="mt-4 text-[14.5px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.credit_limit') }}</dt><dd class="tnum">{{ $money($preview->creditLimit) }}</dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('credit.credit_amount') }}</dt><dd class="tnum">{{ $money($preview->creditAmount()) }}</dd></div>
          <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('invoices.fields.due_after') }}</dt><dd class="tnum text-bad">{{ $money($preview->dueAfter) }}</dd></div>
        </dl>
      @endif
      <x-field :label="__('credit.note')" name="approvalNote" :error="$errors->first('approvalNote')" :helper="__('credit.note_hint')" class="mt-4 !mb-0">
        <x-input name="approvalNote" wire:model="approvalNote" maxlength="255" autocomplete="off" :error="$errors->first('approvalNote')" />
      </x-field>
      <x-slot:footer>
        <x-button wire:click="closeApproval">{{ __('invoices.actions.go_back') }}</x-button>
        <x-button variant="primary" wire:click="askApproval" wire:loading.attr="disabled" wire:target="askApproval">{{ __('credit.ask') }}</x-button>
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

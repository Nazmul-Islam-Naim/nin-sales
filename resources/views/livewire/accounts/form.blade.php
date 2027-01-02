<div x-data x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); $wire.save() }">
  <x-page-header :title="$accountId ? __('accounts.edit_title') : __('accounts.create_title')" :subtitle="$accountId ? $name : __('accounts.form_subtitle')">
    <x-button href="{{ $accountId ? '/accounts/'.$accountId : '/accounts' }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('accounts.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card :title="__('accounts.basic')">
          <x-field :label="__('accounts.name')" name="name" :error="$errors->first('name')" required>
            <x-input name="name" wire:model.blur="name" maxlength="80" :error="$errors->first('name')" autocomplete="off" />
          </x-field>
          @if ($accountId)
            <x-field :label="__('accounts.type')" name="type" :helper="__('accounts.type_locked')">
              <x-input name="type" value="{{ __('accounts.type_'.$type) }}" readonly :described="true" />
            </x-field>
          @else
            <x-field :label="__('accounts.type')" name="newType">
              <x-select name="newType" wire:model.live="newType">
                <option value="bank">{{ __('accounts.type_bank') }}</option>
                <option value="mobile">{{ __('accounts.type_mobile') }}</option>
              </x-select>
            </x-field>
          @endif
          @if ($type !== 'cash')
            <div class="grid gap-x-4 sm:grid-cols-2">
              <x-field :label="__($type === 'mobile' ? 'accounts.service_name' : 'accounts.bank_name')" name="bankName" :error="$errors->first('bankName')" class="!mb-0">
                <x-input name="bankName" wire:model="bankName" maxlength="100" :error="$errors->first('bankName')" autocomplete="off" />
              </x-field>
              <x-field :label="__($type === 'mobile' ? 'accounts.wallet_no' : 'accounts.account_no')" name="accountNo" :error="$errors->first('accountNo')" class="!mb-0">
                <x-input name="accountNo" wire:model="accountNo" maxlength="40" inputmode="numeric" :error="$errors->first('accountNo')" autocomplete="off" />
              </x-field>
            </div>
          @endif
        </x-card>

        <x-card :title="__('accounts.opening_card')">
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('accounts.opening_balance')" name="openingBalance" :error="$errors->first('openingBalance')" :helper="__('accounts.opening_balance_hint')" required>
              <x-input name="openingBalance" wire:model.live.debounce.400ms="openingBalance" inputmode="decimal" :error="$errors->first('openingBalance')" :described="true" autocomplete="off" class="tnum" />
            </x-field>
            <x-field :label="__('accounts.opening_date')" name="openingDate" :error="$errors->first('openingDate')">
              <x-input type="date" name="openingDate" wire:model.live="openingDate" :error="$errors->first('openingDate')" />
            </x-field>
          </div>
          @if ($needReason)
            <x-field :label="__('accounts.reason')" name="reason" :error="$errors->first('reason')" :helper="__('accounts.reason_hint')" required class="!mb-0">
              <x-input name="reason" wire:model="reason" maxlength="255" :error="$errors->first('reason')" :described="true" autocomplete="off" />
            </x-field>
          @endif
        </x-card>
      </div>

      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card>
          @if ($type === 'cash')
            <p class="flex items-start gap-2 text-text-2"><x-icon name="info" sm class="mt-0.5 shrink-0" />{{ __('accounts.cash_always_active') }}</p>
          @else
            <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model.live="isActive" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><span>{{ __('accounts.is_active') }}</span></label>
            @if ($warnInactive)
              <p role="status" class="mt-3 flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('accounts.inactive_warn', ['balance' => \App\Support\Money::format(ltrim($current, '-'))]) }}</p>
            @endif
          @endif
        </x-card>
        <div class="flex flex-wrap items-center gap-3">
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('common.save') }}</x-button>
          <x-button href="{{ $accountId ? '/accounts/'.$accountId : '/accounts' }}">{{ __('common.cancel') }}</x-button>
          @if ($accountId && $type !== 'cash' && ! $isDefault)
            <x-button type="button" variant="danger" wire:click="open" class="ml-auto">{{ __('accounts.delete') }}</x-button>
          @endif
          <p class="w-full text-[13px] text-muted">{{ __('accounts.save_hint') }}</p>
        </div>
      </div>
    </div>
  </form>

  @if ($dialog === 'delete')
    <x-dialog :title="__('accounts.delete_title', ['name' => $name])">
      <p class="text-text-2">{{ __('accounts.delete_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('accounts.delete') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

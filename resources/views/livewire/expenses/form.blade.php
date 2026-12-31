{{-- contract: 017-expense v2 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $catName = fn ($c) => app()->getLocale() === 'bn' && $c->name_bn ? $c->name_bn : $c->name_en;
@endphp
<div x-data="{ busy: false, uploading: false, go() { if (this.busy || this.uploading || $wire.savedNo !== '') return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }">
  <x-page-header :title="__('expenses.title.create')" :subtitle="__('expenses.subtitle.create')">
    <x-button href="/expenses"><x-icon name="chevron-down" class="rotate-90" />{{ __('expenses.actions.back') }}</x-button>
  </x-page-header>

  @if ($savedNo !== '')
    <x-card>
      <p role="status" class="flex items-start gap-2 text-ok font-semibold"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('expenses.title.done') }}: <span class="tnum">{{ $savedNo }}</span></p>
      @if ($savedLowBalance)<p role="alert" class="mt-3 flex items-start gap-1.5 rounded-md bg-bad-soft text-bad px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('expenses.warnings.low_balance_saved') }}</p>@endif
      @if ($savedOldDate)<p role="status" class="mt-3 flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('expenses.warnings.old_date') }}</p>@endif
      <div class="mt-4 flex flex-wrap gap-3">
        <x-button variant="primary" wire:click="addAnother"><x-icon name="plus" />{{ __('expenses.actions.add_another') }}</x-button>
        <x-button href="/expenses/{{ $savedNo }}">{{ __('expenses.actions.view') }}</x-button>
        <x-button href="/expenses">{{ __('expenses.actions.back') }}</x-button>
      </div>
    </x-card>
  @else
  <x-card>
    <form x-on:submit.prevent="go()" novalidate>
      @if ($errors->has('form'))
        <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
      @endif

      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('expenses.fields.category')" name="categoryId" :error="$errors->first('categoryId')" required>
          <div class="grid gap-2">
            <x-input type="search" name="categorySearch" wire:model.live.debounce.250ms="categorySearch" x-on:keydown.enter.prevent="" :placeholder="__('expenses.fields.category_search')" :aria-label="__('expenses.fields.category_search')" autocomplete="off" />
            <x-select name="categoryId" wire:model="categoryId" :error="$errors->first('categoryId')">
              <option value="">{{ __('expenses.fields.choose') }}</option>
              @foreach ($categories as $c)<option wire:key="cat-{{ $c->id }}" value="{{ $c->id }}">{{ $catName($c) }}</option>@endforeach
            </x-select>
          </div>
        </x-field>
        <x-field :label="__('expenses.fields.account')" name="accountId" :error="$errors->first('accountId')" :helper="$warnings['balance'] !== null ? __('expenses.fields.balance', ['balance' => $money($warnings['balance'])]) : null" required>
          <x-select name="accountId" wire:model.live="accountId" :error="$errors->first('accountId')">
            <option value="">{{ __('expenses.fields.choose') }}</option>
            @foreach ($accountList as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ $money($a->balance['balance'] ?? '0') }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('expenses.fields.amount')" name="amount" :error="$errors->first('amount')" required>
          <x-input name="amount" wire:model.live.debounce.300ms="amount" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('amount')" />
        </x-field>
        <x-field :label="__('expenses.fields.date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model.live="date" max="{{ now()->toDateString() }}" :error="$errors->first('date')" />
        </x-field>
      </div>

      <div aria-live="polite">
        @if ($warnings['low_balance'])<p class="mb-4 flex items-start gap-1.5 rounded-md bg-bad-soft text-bad px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('expenses.warnings.low_balance') }}</p>@endif
        @if ($warnings['old_date'])<p class="mb-4 flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('expenses.warnings.old_date') }}</p>@endif
      </div>

      <div class="mb-4"
           x-on:livewire-upload-start="uploading = true" x-on:livewire-upload-finish="uploading = false"
           x-on:livewire-upload-error="uploading = false" x-on:livewire-upload-cancel="uploading = false">
        <label for="receipt" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('expenses.fields.receipt') }}</label>
        <input id="receipt" x-ref="file" type="file" wire:model="receipt" wire:key="receipt-{{ $token }}" accept="image/jpeg,image/png,image/webp,application/pdf" @if ($errors->has('receipt')) aria-invalid="true" @endif aria-describedby="receipt-msg"
          class="block w-full text-[13px] text-text-2 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-line-strong file:bg-surface file:px-4 file:py-2 file:font-medium file:text-text hover:file:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <p id="receipt-msg" @class(['mt-1.5 text-[13px]', 'text-bad' => $errors->has('receipt'), 'text-muted' => ! $errors->has('receipt')]) @if ($errors->has('receipt')) role="alert" @endif>{{ $errors->first('receipt') ?: __('expenses.receipt.hint') }}</p>
        <p wire:loading wire:target="receipt" class="mt-1.5 text-[13px] text-muted">{{ __('common.loading') }}</p>
        @if ($preview)<img src="{{ $preview }}" alt="{{ __('expenses.receipt.preview') }}" class="mt-3 max-h-56 max-w-full rounded-md border border-line">@endif
        @if ($receipt)<x-button type="button" variant="ghost" class="mt-2 !text-bad" wire:click="removeReceipt" x-on:click="$refs.file.value = ''"><x-icon name="x" />{{ __('expenses.actions.remove_receipt') }}</x-button>@endif
      </div>

      <x-field :label="__('expenses.fields.note')" name="note" :error="$errors->first('note')">
        <x-input name="note" wire:model="note" maxlength="255" :error="$errors->first('note')" autocomplete="off" />
      </x-field>

      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy || uploading" wire:loading.attr="disabled" wire:target="save,receipt"><x-icon name="check" /><span x-text="busy ? @js(__('expenses.actions.saving')) : @js(__('expenses.actions.save'))">{{ __('expenses.actions.save') }}</span></x-button>
        <x-button href="/expenses">{{ __('common.cancel') }}</x-button>
        <p class="text-[13px] text-muted">{{ __('expenses.warnings.shortcuts') }}</p>
      </div>
    </form>
  </x-card>
  @endif
</div>

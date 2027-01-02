{{-- spec: 033-mobile-banking-and-cheques --}}
<div x-data="{ busy: false, go() { if (this.busy) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); go() }">
  <x-page-header :title="__('cheques.create')" :subtitle="__('cheques.create_subtitle')">
    @can('see-cheques')<x-button href="{{ route('cheques.index') }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('cheques.back') }}</x-button>@endcan
  </x-page-header>
  <x-card>
    <form x-on:submit.prevent="go()" novalidate>
      @if (count($directions) > 1)
        <fieldset class="mb-4 flex flex-wrap gap-x-6 gap-y-1">
          <legend class="mb-1.5 text-[13px] font-medium text-text-2">{{ __('cheques.direction_label') }}</legend>
          @foreach ($directions as $d)
            <label class="flex min-h-11 cursor-pointer items-center gap-2"><input type="radio" name="direction" value="{{ $d }}" wire:model.live="direction" class="size-5 accent-[var(--primary)]">{{ __('cheques.direction.'.$d) }}</label>
          @endforeach
        </fieldset>
      @endif
      <p class="mb-4 flex items-start gap-2 rounded-md bg-surface-2 px-4 py-3 text-[14px] text-text-2"><x-icon name="info" sm class="mt-0.5 shrink-0" />{{ __('cheques.hint_'.$direction) }}</p>

      <div class="mb-4">
        <span class="mb-1.5 block text-[13px] font-medium text-text-2">{{ __('cheques.party.'.$direction) }}<span class="text-bad" aria-hidden="true"> *</span></span>
        @if ($partyId)
          <div class="flex min-h-[var(--inputh)] flex-wrap items-center gap-2 rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
            <span class="min-w-0 break-words font-semibold">{{ $partyName }}</span>
            <button type="button" wire:click="clearParty" class="ml-auto text-[13px] font-semibold text-primary-ink hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('payments.actions.clear') }}</button>
          </div>
        @else
          <div class="relative">
            <label for="partySearch" class="sr-only">{{ __('cheques.party_search') }}</label>
            <x-input name="partySearch" wire:model.live.debounce.250ms="partySearch" :placeholder="__('cheques.party_search')" autocomplete="off" :error="$errors->first('partyId')" />
            @if ($found->isNotEmpty())
              <ul class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-md border border-line bg-surface shadow-lg">
                @foreach ($found as $p)
                  <li><button type="button" wire:click="pick({{ $p->id }})" class="w-full px-3 py-2 text-left hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none"><span class="font-semibold">{{ $p->shop_name ?? $p->name }}</span> <span class="tnum text-[13px] text-text-2">{{ $p->code }}</span></button></li>
                @endforeach
              </ul>
            @endif
          </div>
        @endif
        @if ($errors->has('partyId'))<p role="alert" class="mt-1.5 flex items-center gap-1.5 text-[13px] text-bad"><x-icon name="alert" sm />{{ $errors->first('partyId') }}</p>@endif
      </div>

      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('payments.fields.amount')" name="amount" :error="$errors->first('amount')" required>
          <x-input name="amount" wire:model="amount" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('amount')" />
        </x-field>
        <x-field :label="__('cheques.cheque_no')" name="chequeNo" :error="$errors->first('chequeNo')" required>
          <x-input name="chequeNo" wire:model="chequeNo" maxlength="40" class="tnum" autocomplete="off" :error="$errors->first('chequeNo')" />
        </x-field>
        @if ($direction === 'received')
          <x-field :label="__('cheques.bank_name')" name="bankName" :error="$errors->first('bankName')" required>
            <x-input name="bankName" wire:model="bankName" maxlength="100" autocomplete="off" :error="$errors->first('bankName')" />
          </x-field>
        @else
          <x-field :label="__('cheques.our_account')" name="accountId" :error="$errors->first('accountId')" required>
            <x-select name="accountId" wire:model="accountId" :error="$errors->first('accountId')">
              <option value="">{{ __('cheques.pick_bank') }}</option>
              @foreach ($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
            </x-select>
          </x-field>
        @endif
        <x-field :label="__('cheques.cheque_date')" name="chequeDate" :error="$errors->first('chequeDate')" required>
          <x-input type="date" name="chequeDate" wire:model="chequeDate" :error="$errors->first('chequeDate')" />
        </x-field>
      </div>
      <x-field :label="__('cheques.note')" name="note" :error="$errors->first('note')">
        <x-input name="note" wire:model="note" maxlength="255" autocomplete="off" />
      </x-field>
      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" x-bind:disabled="busy"><x-icon name="check" />{{ __('cheques.save') }}</x-button>
        @can('see-cheques')<x-button href="{{ route('cheques.index') }}">{{ __('common.cancel') }}</x-button>@endcan
      </div>
    </form>
  </x-card>
</div>

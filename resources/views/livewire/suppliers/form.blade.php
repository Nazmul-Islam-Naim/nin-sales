<div x-data x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); $wire.save() }">
  <x-page-header :title="$supplierId ? __('suppliers.edit_title') : __('suppliers.create_title')" :subtitle="$supplierId ? $code : __('suppliers.form_subtitle')">
    <x-button href="{{ $supplierId ? '/suppliers/'.$supplierId : '/suppliers' }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('suppliers.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card :title="__('suppliers.basic')">
          <x-field :label="__('suppliers.name')" name="name" :error="$errors->first('name')" required class="{{ $similar ? '!mb-2' : '' }}">
            <x-input name="name" wire:model.blur="name" maxlength="150" :error="$errors->first('name')" autocomplete="off" />
          </x-field>
          @if ($similar && ! $errors->has('name'))
            <p role="status" class="mb-4 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[12.5px] font-semibold"><x-icon name="alert" sm />{{ __('suppliers.similar_hint', ['name' => $similar->name, 'code' => $similar->code]) }}</p>
          @endif
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('suppliers.contact_person')" name="contactPerson" :error="$errors->first('contactPerson')">
              <x-input name="contactPerson" wire:model="contactPerson" maxlength="100" :error="$errors->first('contactPerson')" autocomplete="off" />
            </x-field>
            <x-field :label="__('suppliers.phone')" name="phone" :error="$errors->first('phone')" :helper="__('suppliers.phone_hint')">
              <x-input name="phone" type="tel" wire:model.blur="phone" maxlength="20" inputmode="tel" :error="$errors->first('phone')" :described="true" autocomplete="off" />
            </x-field>
          </div>
          <x-field :label="__('suppliers.address')" name="address" :error="$errors->first('address')" class="!mb-0">
            <x-input name="address" wire:model="address" maxlength="255" :error="$errors->first('address')" autocomplete="off" />
          </x-field>
        </x-card>

        <x-card :title="__('suppliers.opening_card')">
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('suppliers.opening_due')" name="openingDue" :error="$errors->first('openingDue')" :helper="__('suppliers.opening_due_hint')" required>
              <x-input name="openingDue" wire:model.live.debounce.400ms="openingDue" inputmode="decimal" :error="$errors->first('openingDue')" :described="true" autocomplete="off" class="tnum" />
            </x-field>
            <x-field :label="__('suppliers.opening_date')" name="openingDate" :error="$errors->first('openingDate')">
              <x-input type="date" name="openingDate" wire:model="openingDate" :error="$errors->first('openingDate')" />
            </x-field>
          </div>
          @if ($needReason)
            <x-field :label="__('suppliers.reason')" name="reason" :error="$errors->first('reason')" :helper="__('suppliers.reason_hint')" required class="!mb-0">
              <x-input name="reason" wire:model="reason" maxlength="255" :error="$errors->first('reason')" :described="true" autocomplete="off" />
            </x-field>
          @endif
        </x-card>
      </div>

      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card>
          <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model="isActive" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><span>{{ __('suppliers.is_active') }}</span></label>
        </x-card>
        <div class="flex flex-wrap items-center gap-3">
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('common.save') }}</x-button>
          <x-button href="{{ $supplierId ? '/suppliers/'.$supplierId : '/suppliers' }}">{{ __('common.cancel') }}</x-button>
          <p class="w-full text-[13px] text-muted">{{ __('suppliers.save_hint') }}</p>
        </div>
      </div>
    </div>
  </form>
</div>

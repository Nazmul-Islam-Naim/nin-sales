@php
  $box = 'size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]';
@endphp
<div x-data x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); $wire.save() }">
  <x-page-header :title="$retailerId ? __('retailers.edit_title') : __('retailers.create_title')" :subtitle="$retailerId ? $code : __('retailers.form_subtitle')">
    <x-button href="{{ $retailerId ? '/retailers/'.$retailerId : '/retailers' }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('retailers.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card :title="__('retailers.basic')">
          <x-field :label="__('retailers.shop_name')" name="shopName" :error="$errors->first('shopName')" required class="{{ $dup ? '!mb-2' : '' }}">
            <x-input name="shopName" wire:model.blur="shopName" maxlength="150" :error="$errors->first('shopName')" autocomplete="off" />
          </x-field>
          @if ($dup)
            <p role="status" class="mb-4 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[12.5px] font-semibold"><x-icon name="alert" sm />{{ __('retailers.duplicate_hint', ['name' => $dup->shop_name, 'code' => $dup->code]) }}</p>
          @endif
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('retailers.owner_name')" name="ownerName" :error="$errors->first('ownerName')">
              <x-input name="ownerName" wire:model="ownerName" maxlength="100" :error="$errors->first('ownerName')" autocomplete="off" />
            </x-field>
            <x-field :label="__('retailers.phone')" name="phone" :error="$errors->first('phone')" :helper="__('retailers.phone_hint')" required>
              <x-input name="phone" type="tel" wire:model.blur="phone" maxlength="20" inputmode="tel" :error="$errors->first('phone')" :described="true" autocomplete="off" />
            </x-field>
          </div>
          <x-field :label="__('retailers.address')" name="address" :error="$errors->first('address')">
            <x-input name="address" wire:model="address" maxlength="255" :error="$errors->first('address')" autocomplete="off" />
          </x-field>
          @if ($showBin)
            <x-field :label="__('vat.fields.retailer_bin')" name="bin" :error="$errors->first('bin')" :helper="__('settings.company.bin_hint')">
              <x-input name="bin" wire:model="bin" inputmode="numeric" maxlength="13" :error="$errors->first('bin')" :described="true" autocomplete="off" class="tnum" />
            </x-field>
          @endif
          <x-field :label="__('retailers.area')" name="areaId" :error="$errors->first('areaId')" class="!mb-0">
            <div class="flex flex-wrap gap-2">
              <div class="min-w-[200px] flex-1">
                <x-select name="areaId" wire:model.live="areaId" :error="$errors->first('areaId')">
                  <option value="">{{ __('retailers.no_area') }}</option>
                  @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </x-select>
              </div>
              <x-button type="button" x-on:click="$dispatch('open-areas')"><x-icon name="plus" />{{ __('retailers.area_add_inline') }}</x-button>
            </div>
          </x-field>
        </x-card>

        <x-card :title="__('retailers.credit_card')">
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('retailers.credit_limit')" name="creditLimit" :error="$errors->first('creditLimit')" :helper="$canLimit ? __('retailers.limit_hint') : __('retailers.limit_readonly')" required>
              <x-input name="creditLimit" wire:model.blur="creditLimit" inputmode="decimal" :error="$errors->first('creditLimit')" :described="true" autocomplete="off" :readonly="! $canLimit" class="tnum" />
            </x-field>
            <x-field :label="__('retailers.opening_due')" name="openingDue" :error="$errors->first('openingDue')" :helper="__('retailers.opening_due_hint')" required>
              <x-input name="openingDue" wire:model.live.debounce.400ms="openingDue" inputmode="decimal" :error="$errors->first('openingDue')" :described="true" autocomplete="off" class="tnum" />
            </x-field>
          </div>
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('retailers.opening_date')" name="openingDate" :error="$errors->first('openingDate')" class="!mb-0">
              <x-input type="date" name="openingDate" wire:model="openingDate" :error="$errors->first('openingDate')" />
            </x-field>
            @if ($needReason)
              <x-field :label="__('retailers.reason')" name="reason" :error="$errors->first('reason')" :helper="__('retailers.reason_hint')" required class="!mb-0">
                <x-input name="reason" wire:model="reason" maxlength="255" :error="$errors->first('reason')" :described="true" autocomplete="off" />
              </x-field>
            @endif
          </div>
        </x-card>
      </div>

      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card>
          <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model="isActive" class="{{ $box }}"><span>{{ __('retailers.is_active') }}</span></label>
        </x-card>
        <div class="flex flex-wrap items-center gap-3">
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('common.save') }}</x-button>
          <x-button href="{{ $retailerId ? '/retailers/'.$retailerId : '/retailers' }}">{{ __('common.cancel') }}</x-button>
          <p class="w-full text-[13px] text-muted">{{ __('retailers.save_hint') }}</p>
        </div>
      </div>
    </div>
  </form>

  <livewire:retailers.area-modal />
</div>

{{-- spec: 024-vat-and-tax-mode (K2) --}}
<div>
  <x-page-header :title="__('vat.title')" :subtitle="__('vat.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
    <x-button href="{{ route('settings.vat.categories') }}">{{ __('vat.categories.title') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate class="max-w-[720px]">
    <x-card :title="__('vat.mode')" class="mb-5">
      <fieldset class="grid gap-3">
        <legend class="sr-only">{{ __('vat.mode') }}</legend>
        @foreach (['off', 'registered', 'turnover'] as $m)
          <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-line p-3 hover:bg-surface-2 has-checked:border-primary has-checked:bg-primary-soft">
            <input type="radio" name="mode" value="{{ $m }}" wire:model.live="mode" class="mt-1 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <span class="min-w-0"><span class="block font-semibold">{{ __("settings.tax_modes.$m") }}</span><span class="block text-[13.5px] text-text-2">{{ __("vat.modes.$m") }}</span></span>
          </label>
        @endforeach
      </fieldset>
      @if ($errors->has('mode'))<p role="alert" class="mt-3 text-[13px] text-bad">{{ $errors->first('mode') }}</p>@endif
    </x-card>

    @if ($mode !== 'off')
      <x-card class="mb-5">
        <x-field :label="__('vat.fields.bin')" name="bin" :error="$errors->first('bin')" :helper="__('settings.company.bin_hint')" :required="$mode === 'registered'">
          <x-input name="bin" wire:model="bin" inputmode="numeric" maxlength="13" :error="$errors->first('bin')" :described="true" autocomplete="off" class="tnum" />
        </x-field>
        @if ($mode === 'registered')
          <label class="flex min-h-11 cursor-pointer items-start gap-3">
            <input type="checkbox" wire:model="includeVat" class="mt-1 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <span><span class="block font-medium">{{ __('vat.fields.include') }}</span><span class="block text-[13px] text-text-2">{{ __('vat.fields.include_hint') }}</span></span>
          </label>
        @else
          <x-field :label="__('vat.fields.turnover_rate')" name="turnoverRate" :error="$errors->first('turnoverRate')" required class="!mb-0">
            <div class="w-32"><x-input name="turnoverRate" wire:model="turnoverRate" inputmode="decimal" maxlength="5" :error="$errors->first('turnoverRate')" autocomplete="off" class="tnum" /></div>
          </x-field>
        @endif
      </x-card>
    @endif

    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
  </form>

  @if ($confirming)
    <x-dialog :title="__('vat.confirm.title', ['mode' => __('settings.tax_modes.'.$mode)])">
      <p>{{ __('vat.confirm.text') }}</p>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="primary" wire:click="confirmSave" wire:loading.attr="disabled" wire:target="confirmSave">{{ __('vat.confirm.yes') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

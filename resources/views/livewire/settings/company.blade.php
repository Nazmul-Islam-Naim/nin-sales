<div>
  <x-page-header :title="__('settings.company.title')" :subtitle="__('settings.company.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 max-w-[720px] rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <x-card :title="__('settings.company.details')" class="mb-5 max-w-[720px]">
      <x-field :label="__('settings.company.f_company_name')" name="companyName" :error="$errors->first('companyName')" required>
        <x-input name="companyName" wire:model="companyName" maxlength="150" :error="$errors->first('companyName')" autocomplete="organization" />
      </x-field>
      <x-field :label="__('settings.company.f_company_address')" name="companyAddress" :error="$errors->first('companyAddress')">
        <x-textarea name="companyAddress" wire:model="companyAddress" rows="2" maxlength="300" :error="$errors->first('companyAddress')" />
      </x-field>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('settings.company.f_company_phone')" name="companyPhone" :error="$errors->first('companyPhone')">
          <x-input type="tel" name="companyPhone" wire:model="companyPhone" maxlength="30" :error="$errors->first('companyPhone')" autocomplete="tel" />
        </x-field>
        <x-field :label="__('settings.company.f_currency_symbol')" name="currencySymbol" :error="$errors->first('currencySymbol')" required>
          <x-input name="currencySymbol" wire:model="currencySymbol" maxlength="5" :error="$errors->first('currencySymbol')" autocomplete="off" />
        </x-field>
      </div>
      @if ($showBin)
        <x-field :label="__('settings.company.f_bin')" name="bin" :error="$errors->first('bin')" :helper="__('settings.company.bin_hint')" class="!mb-0">
          <x-input name="bin" wire:model="bin" inputmode="numeric" maxlength="13" :error="$errors->first('bin')" :described="true" autocomplete="off" />
        </x-field>
      @endif
    </x-card>

    <x-card :title="__('settings.company.logo')" class="mb-5 max-w-[720px]">
      <div class="flex flex-wrap items-center gap-4">
        <div class="grid size-24 place-items-center overflow-hidden rounded-md border border-line bg-surface-2">
          @if ($preview)
            <img src="{{ $preview }}" alt="{{ __('settings.company.logo_preview') }}" class="max-h-full max-w-full object-contain">
          @elseif ($logoUrl && ! $removeLogo)
            <img src="{{ $logoUrl }}" alt="{{ __('settings.company.logo_current') }}" class="max-h-full max-w-full object-contain">
          @else
            <span class="px-2 text-center text-[12px] text-muted">{{ __('settings.company.no_logo') }}</span>
          @endif
        </div>
        <div class="min-w-0 flex-1">
          <label for="logo" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('settings.company.logo_file') }}</label>
          <input id="logo" type="file" wire:model="logo" accept="image/jpeg,image/png,image/webp" @if ($errors->has('logo')) aria-invalid="true" @endif aria-describedby="logo-msg"
            class="block w-full max-w-sm text-[13px] text-text-2 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-line-strong file:bg-surface file:px-4 file:py-2 file:font-medium file:text-text hover:file:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
          <p id="logo-msg" @class(['mt-1.5 text-[13px]', 'text-bad' => $errors->has('logo'), 'text-muted' => ! $errors->has('logo')]) @if ($errors->has('logo')) role="alert" @endif>{{ $errors->first('logo') ?: __('settings.company.logo_hint') }}</p>
          <p wire:loading wire:target="logo" class="mt-1.5 text-[13px] text-muted">{{ __('common.loading') }}</p>
          @if ($preview || ($logoUrl && ! $removeLogo))
            <x-button type="button" variant="ghost" class="mt-2 !text-bad" wire:click="clearLogo"><x-icon name="x" />{{ __('settings.company.remove_logo') }}</x-button>
          @elseif ($removeLogo)
            <p class="mt-2 text-[13px] text-warn">{{ __('settings.company.will_remove') }}
              <button type="button" wire:click="undoRemove" class="underline font-medium text-primary-ink">{{ __('settings.company.undo') }}</button></p>
          @endif
        </div>
      </div>
    </x-card>

    <x-card :title="__('settings.company.invoice')" class="mb-5 max-w-[720px]">
      <x-field :label="__('settings.company.f_invoice_footer')" name="invoiceFooter" :error="$errors->first('invoiceFooter')">
        <x-textarea name="invoiceFooter" wire:model="invoiceFooter" rows="3" maxlength="500" :error="$errors->first('invoiceFooter')" />
      </x-field>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('settings.company.f_invoice_language')" name="invoiceLanguage" :error="$errors->first('invoiceLanguage')" class="!mb-0">
          <x-select name="invoiceLanguage" wire:model="invoiceLanguage" :error="$errors->first('invoiceLanguage')">
            @foreach (['bn', 'en'] as $l)<option value="{{ $l }}">{{ __("common.$l") }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('settings.company.f_default_language')" name="defaultLanguage" :error="$errors->first('defaultLanguage')" class="!mb-0">
          <x-select name="defaultLanguage" wire:model="defaultLanguage" :error="$errors->first('defaultLanguage')">
            @foreach (['bn', 'en'] as $l)<option value="{{ $l }}">{{ __("common.$l") }}</option>@endforeach
          </x-select>
        </x-field>
      </div>
    </x-card>

    <div class="max-w-[720px] flex flex-wrap gap-2">
      <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save,logo">{{ __('common.save') }}</x-button>
    </div>
  </form>
</div>

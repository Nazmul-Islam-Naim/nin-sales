{{-- spec: 031-credit-approval --}}
<div>
  <x-page-header :title="__('settings.credit.title')" :subtitle="__('settings.credit.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    <x-card class="mb-5 max-w-[720px]">
      <fieldset class="grid gap-3">
        <legend class="mb-3 font-semibold">{{ __('settings.credit.legend') }}</legend>
        @foreach ($modes as $m)
          <label class="flex cursor-pointer items-start gap-3 rounded-md border border-line-strong p-4 has-checked:border-primary has-checked:bg-primary-soft">
            <input type="radio" name="mode" value="{{ $m }}" wire:model="mode" class="mt-0.5 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <span><span class="block font-medium">{{ __("settings.credit.modes.$m") }}</span><span class="block text-[13.5px] text-text-2">{{ __("settings.credit.hints.$m") }}</span></span>
          </label>
        @endforeach
      </fieldset>
      @if ($errors->any())<p role="alert" class="mt-3 text-[13px] text-bad">{{ $errors->first() }}</p>@endif
      <p class="mt-4 text-[13px] text-muted">{{ __('settings.credit.note') }}</p>
    </x-card>
    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
  </form>
</div>

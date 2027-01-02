{{-- spec: 032-due-reminders --}}
@php($num = fn ($n) => \App\Support\Numeric::format((string) $n))
<div>
  <x-page-header :title="__('settings.reminders.title')" :subtitle="__('settings.reminders.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate class="max-w-[820px]">
    <x-card :title="__('settings.reminders.message_title')" class="mb-5">
      <x-field :label="__('settings.reminders.template')" name="template" :error="$errors->first('template')" :helper="__('settings.reminders.template_hint', ['list' => implode(' ', $placeholders)])">
        <x-textarea name="template" wire:model.live.debounce.400ms="template" rows="4" maxlength="500" :error="$errors->first('template')" described />
      </x-field>
      <p class="text-[13px] text-text-2">{{ __('settings.reminders.preview') }}</p>
      <p data-preview class="mt-1 whitespace-pre-line break-words rounded-md bg-surface-2 px-3 py-2 text-[14.5px]">{{ $preview }}</p>
      <p class="mt-2 text-[13px] text-muted">{{ __('settings.reminders.parts', ['n' => $num($parts)]) }}</p>
    </x-card>

    <x-card :title="__('settings.reminders.sms_title')" class="mb-5">
      <p class="mb-4 text-[14px] text-text-2">{{ __('settings.reminders.sms_hint') }}</p>
      <label class="mb-5 flex cursor-pointer items-center gap-3"><input type="checkbox" name="enabled" wire:model="enabled" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><span class="font-medium">{{ __('settings.reminders.enabled') }}</span></label>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('settings.reminders.url')" name="url" :error="$errors->first('url')" class="sm:col-span-2"><x-input name="url" wire:model="url" inputmode="url" placeholder="https://" maxlength="300" autocomplete="off" :error="$errors->first('url')" /></x-field>
        <x-field :label="__('settings.reminders.method')" name="method"><x-select name="method" wire:model="method"><option value="post">POST</option><option value="get">GET</option></x-select></x-field>
        <x-field :label="__('settings.reminders.prefix')" name="prefix"><x-select name="prefix" wire:model="prefix"><option value="0">01XXXXXXXXX</option><option value="88">8801XXXXXXXXX</option></x-select></x-field>
        <x-field :label="__('settings.reminders.phone_field')" name="phoneField" :error="$errors->first('phoneField')"><x-input name="phoneField" wire:model="phoneField" maxlength="50" autocomplete="off" :error="$errors->first('phoneField')" /></x-field>
        <x-field :label="__('settings.reminders.text_field')" name="textField" :error="$errors->first('textField')"><x-input name="textField" wire:model="textField" maxlength="50" autocomplete="off" :error="$errors->first('textField')" /></x-field>
        <x-field :label="__('settings.reminders.params')" name="params" :error="$errors->first('params')" :helper="$savedParams ? __('settings.reminders.params_saved', ['list' => implode(', ', $savedParams)]) : __('settings.reminders.params_hint')" class="sm:col-span-2"><x-textarea name="params" wire:model="params" rows="3" maxlength="1000" autocomplete="off" spellcheck="false" :error="$errors->first('params')" described /></x-field>
        <x-field :label="__('settings.reminders.success')" name="success" :error="$errors->first('success')" :helper="__('settings.reminders.success_hint')" class="sm:col-span-2 !mb-0"><x-input name="success" wire:model="success" maxlength="100" autocomplete="off" :error="$errors->first('success')" /></x-field>
      </div>
    </x-card>
    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
  </form>

  @if ($configured)
    <x-card :title="__('settings.reminders.test_title')" class="mt-6 max-w-[820px]">
      <p class="mb-4 text-[14px] text-text-2">{{ __('settings.reminders.test_hint') }}</p>
      <form wire:submit="test" novalidate>
        <x-field :label="__('settings.reminders.test_phone')" name="testPhone" :error="$errors->first('testPhone')" class="max-w-xs"><x-input name="testPhone" wire:model="testPhone" inputmode="tel" autocomplete="off" :error="$errors->first('testPhone')" /></x-field>
        <x-button type="submit" wire:loading.attr="disabled" wire:target="test">{{ __('settings.reminders.test') }}</x-button>
      </form>
    </x-card>
  @endif
</div>

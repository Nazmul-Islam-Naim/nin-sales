{{-- spec: 029-public-catalog-website --}}
<div>
  <x-page-header :title="__('settings.website.title')" :subtitle="__('settings.website.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
    <x-button :href="$url" target="_blank"><x-icon name="eye" />{{ __('settings.website.preview') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    <x-card class="mb-5 max-w-[720px]">
      <p class="mb-5 flex gap-2 rounded-md bg-warn-soft px-4 py-3 text-[14px] text-warn"><x-icon name="alert" />{{ __('settings.website.inbox_note') }}</p>
      <label class="flex cursor-pointer items-start gap-3">
        <input type="checkbox" wire:model="enabled" class="mt-0.5 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <span><span class="block font-medium">{{ __('settings.website.enabled') }}</span><span class="block text-[13px] text-muted">{{ __('settings.website.enabled_hint') }}</span></span>
      </label>
      <dl class="mt-5 grid gap-4 border-t border-line pt-5 sm:grid-cols-2">
        <div><dt class="text-[13px] text-text-2">{{ __('settings.website.address') }}</dt><dd class="break-all">{{ $url }}</dd></div>
        <div><dt class="text-[13px] text-text-2">{{ __('settings.website.products') }}</dt><dd>{{ __('settings.website.products_count', ['n' => \App\Support\Numeric::format($count)]) }}</dd></div>
      </dl>
      <p class="mt-3 text-[13px] text-muted">{{ __('settings.website.products_hint') }}</p>
    </x-card>
    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
  </form>
</div>

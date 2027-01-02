<div role="alert" class="bg-surface border border-bad rounded-md p-[var(--cardpad)]">
  <p class="flex items-center gap-2 font-semibold text-bad"><x-icon name="alert" class="shrink-0" />{{ __('dashboard.failed', ['name' => __('dashboard.sections.'.$this->name)]) }}</p>
  <x-button class="mt-3" wire:click="$refresh" wire:loading.attr="disabled">{{ __('dashboard.retry') }}</x-button>
</div>

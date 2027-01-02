<div>
  @if ($name !== 'backup')
    <div class="bg-surface border border-line rounded-md p-[var(--cardpad)]" aria-busy="true">
      <span class="sr-only">{{ __('common.loading') }}</span>
      <div class="h-4 w-1/3 rounded bg-surface-2 animate-pulse"></div>
      <div class="mt-3 h-7 w-2/3 rounded bg-surface-2 animate-pulse"></div>
    </div>
  @endif
</div>

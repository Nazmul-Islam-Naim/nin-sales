<div>
  <x-page-header :title="__('settings.title')" :subtitle="__('settings.subtitle')" />

  <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    @foreach ($cards as [$key, $icon, $href, $perm, $status])
      <li wire:key="card-{{ $key }}">
        @if ($href)
          <a href="{{ $href }}" class="group flex h-full gap-4 rounded-md border border-line bg-surface p-[var(--cardpad)] shadow-[var(--shadow)] transition-colors hover:border-primary focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <span class="grid size-11 shrink-0 place-items-center rounded-md bg-primary-soft text-primary-ink"><x-icon :name="$icon" /></span>
            <span class="min-w-0">
              <span class="block text-[15px] font-semibold group-hover:text-primary-ink">{{ __("settings.hub.$key") }}</span>
              <span class="block text-[13px] text-text-2 mt-0.5">{{ __("settings.hub.{$key}_text") }}</span>
              @if ($status)<span class="block text-[13px] text-muted mt-2 break-words">{{ $status }}</span>@endif
            </span>
          </a>
        @else
          <div class="flex h-full gap-4 rounded-md border border-dashed border-line bg-surface-2 p-[var(--cardpad)]" aria-disabled="true">
            <span class="grid size-11 shrink-0 place-items-center rounded-md bg-surface text-muted"><x-icon :name="$icon" /></span>
            <span class="min-w-0">
              <span class="flex flex-wrap items-center gap-2 text-[15px] font-semibold text-text-2">{{ __("settings.hub.$key") }} <x-badge>{{ __('settings.hub.soon') }}</x-badge></span>
              <span class="block text-[13px] text-muted mt-0.5">{{ __("settings.hub.{$key}_text") }}</span>
            </span>
          </div>
        @endif
      </li>
    @endforeach
  </ul>
</div>

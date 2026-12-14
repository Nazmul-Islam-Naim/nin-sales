<div>
  <x-page-header :title="__('settings.backup.title')" :subtitle="__('settings.backup.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
    <x-button type="button" variant="primary" wire:click="run" wire:loading.attr="disabled" wire:target="run">
      <span wire:loading.remove wire:target="run" class="inline-flex items-center gap-2"><x-icon name="box" />{{ __('settings.backup.run') }}</span>
      <span wire:loading wire:target="run" class="inline-flex items-center gap-2" role="status"><svg class="i animate-spin" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>{{ __('settings.backup.running') }}</span>
    </x-button>
  </x-page-header>

  @if ($failed)
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('settings.backup.failed_banner') }}</p>
  @endif
  @if ($resultMessage !== '')
    <p role="status" @class(['mb-4 rounded-md border px-4 py-3 flex items-start gap-2', 'border-ok bg-ok-soft text-ok' => $resultOk, 'border-bad bg-bad-soft text-bad' => ! $resultOk])><x-icon :name="$resultOk ? 'check' : 'alert'" class="mt-0.5 shrink-0" />{{ $resultMessage }}</p>
  @endif

  <x-card :title="__('settings.backup.facts')" class="mb-5">
    <dl class="grid gap-4 sm:grid-cols-3">
      <div><dt class="text-[13px] text-muted">{{ __('settings.backup.schedule') }}</dt><dd class="font-medium">{{ __('settings.backup.schedule_value') }}</dd></div>
      <div><dt class="text-[13px] text-muted">{{ __('settings.backup.retention') }}</dt><dd class="font-medium">{{ __('settings.backup.retention_value') }}</dd></div>
      <div><dt class="text-[13px] text-muted">{{ __('settings.backup.folder') }}</dt><dd class="font-medium break-all"><code>storage/backups/</code></dd></div>
    </dl>
    <p class="mt-4 text-[13px] text-muted">{{ __('settings.backup.warning') }}</p>
  </x-card>

  <x-card flush :title="__('settings.backup.list')">
    @if (count($files) === 0)
      <x-empty-state icon="box" :title="__('settings.backup.empty')" :text="__('settings.backup.empty_text')" />
    @else
      <x-table :caption="__('settings.backup.list')" class="min-w-[560px]">
        <x-slot:head>
          <tr>
            <x-table.th>{{ __('settings.backup.file') }}</x-table.th>
            <x-table.th>{{ __('settings.backup.type') }}</x-table.th>
            <x-table.th>{{ __('settings.backup.time') }}</x-table.th>
            <x-table.th>{{ __('settings.backup.size') }}</x-table.th>
            <x-table.th><span class="sr-only">{{ __('settings.backup.actions') }}</span></x-table.th>
          </tr>
        </x-slot:head>
        @foreach ($files as $f)
          <tr wire:key="b-{{ $f['name'] }}" class="hover:bg-surface-2">
            <x-table.td class="break-all">{{ $f['name'] }}</x-table.td>
            <x-table.td><x-badge status="info">{{ __('settings.backup.type_'.$f['type']) }}</x-badge></x-table.td>
            <x-table.td class="whitespace-nowrap tnum">{{ $f['time'] }}</x-table.td>
            <x-table.td class="whitespace-nowrap tnum">{{ $f['size'] }}</x-table.td>
            <x-table.td class="text-right"><a href="{{ $f['url'] }}" class="inline-flex min-h-10 items-center font-medium text-primary-ink underline focus-visible:outline-none focus-visible:shadow-[var(--ring)] rounded" aria-label="{{ __('settings.backup.download') }}: {{ $f['name'] }}">{{ __('settings.backup.download') }}</a></x-table.td>
          </tr>
        @endforeach
      </x-table>
    @endif
  </x-card>
</div>

{{-- spec: 026-excel-import (K8) --}}
@php($n = fn ($v) => \App\Support\Numeric::format((int) $v, 'int'))
<div>
  <x-page-header :title="__('imports.title.history')" :subtitle="__('imports.subtitle.history')">
    @can('import.run')<x-button href="/imports" variant="primary"><x-icon name="plus" />{{ __('imports.title.index') }}</x-button>@endcan
  </x-page-header>
  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 max-w-2xl">
      <div><label for="im-type" class="sr-only">{{ __('imports.fields.type') }}</label><x-select name="im-type" wire:model.live="type"><option value="">{{ __('imports.fields.all_types') }}</option>@foreach (array_keys(\App\Domain\Imports\ImportService::TYPES) as $t)<option value="{{ $t }}">{{ __('imports.types.'.$t) }}</option>@endforeach</x-select></div>
      <div><label for="im-status" class="sr-only">{{ __('imports.fields.status') }}</label><x-select name="im-status" wire:model.live="status"><option value="">{{ __('imports.fields.all_status') }}</option>@foreach (['completed', 'previewed', 'failed'] as $s)<option value="{{ $s }}">{{ __('imports.status.'.$s) }}</option>@endforeach</x-select></div>
    </div>
    @if ($logs->isEmpty())
      <x-empty-state icon="doc" :title="__($type || $status ? 'imports.empty.filtered' : 'imports.empty.history')" />
    @else
      <x-table :caption="__('imports.title.history')" class="min-w-[980px]">
        <x-slot:head><tr><x-table.th>{{ __('imports.fields.time') }}</x-table.th><x-table.th>{{ __('imports.fields.type') }}</x-table.th><x-table.th>{{ __('imports.fields.file') }}</x-table.th><x-table.th right>{{ __('imports.fields.total') }}</x-table.th><x-table.th right>{{ __('imports.fields.success') }}</x-table.th><x-table.th right>{{ __('imports.fields.failed') }}</x-table.th><x-table.th>{{ __('imports.fields.status') }}</x-table.th><x-table.th>{{ __('imports.fields.user') }}</x-table.th><x-table.th>{{ __('imports.fields.report') }}</x-table.th></tr></x-slot:head>
        @foreach ($logs as $l)
          <tr wire:key="im-{{ $l->id }}" class="hover:bg-surface-2">
            <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($l->created_at, 'datetime') }}</x-table.td>
            <x-table.td>{{ __('imports.types.'.$l->import_type) }}</x-table.td>
            <x-table.td class="break-all">{{ $l->file_name }}</x-table.td>
            <x-table.td right class="tnum">{{ $n($l->total_rows) }}</x-table.td>
            <x-table.td right class="tnum">{{ $l->status === 'previewed' ? '—' : $n($l->success_rows) }}</x-table.td>
            <x-table.td right class="tnum">{{ $n($l->failed_rows) }}</x-table.td>
            <x-table.td><x-badge :status="['completed' => 'ok', 'previewed' => 'neutral', 'failed' => 'bad'][$l->status]">{{ __('imports.status.'.$l->status) }}</x-badge></x-table.td>
            <x-table.td class="break-words">{{ $l->user?->name ?? '—' }}</x-table.td>
            <x-table.td>@if ($l->error_file_path)<a href="/imports/{{ $l->id }}/errors" class="text-primary-ink underline underline-offset-2 whitespace-nowrap">{{ __('imports.actions.download') }}</a>@else—@endif</x-table.td>
          </tr>
        @endforeach
      </x-table>
      @if ($logs->hasPages())<div class="p-4 border-t border-line">{{ $logs->links() }}</div>@endif
    @endif
  </x-card>
</div>

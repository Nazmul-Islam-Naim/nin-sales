{{-- spec: 026-excel-import (K7) --}}
@php
  $n = fn ($v) => \App\Support\Numeric::format((int) $v, 'int');
  $state = ['ok' => ['ok', 'valid'], 'warn' => ['accent', 'warning'], 'bad' => ['bad', 'rejected']];
  $blocked = $types[$type] ?? null;
@endphp
<div>
  <x-page-header :title="__('imports.title.index')" :subtitle="__('imports.subtitle.index')">
    @can('import.view')<x-button href="/imports/history"><x-icon name="clock" />{{ __('imports.title.history') }}</x-button>@endcan
  </x-page-header>

  <ol class="mb-5 flex flex-wrap gap-x-6 gap-y-2 text-[13px]" aria-label="{{ __('imports.title.index') }}">
    @foreach (['choose', 'upload', 'preview', 'done'] as $i => $s)
      @php($no = $i + 1)
      <li @class(['flex items-center gap-2', 'font-semibold text-primary-ink' => $no === $step || ($step === 1 && $no === 2), 'text-muted' => ! ($no === $step || ($step === 1 && $no === 2))]) @if ($no === $step) aria-current="step" @endif>
        <span @class(['grid size-6 place-items-center rounded-full border text-xs', 'border-primary bg-primary-soft' => $no <= $step, 'border-line-strong' => $no > $step])>@if ($no < $step)<x-icon name="check" sm />@else{{ $n($no) }}@endif</span>{{ __('imports.steps.'.$s) }}
      </li>
    @endforeach
  </ol>

  @if ($errors->has('file') && ! $preview)<p role="alert" id="file-msg" class="mb-4 max-w-4xl rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" /><span class="break-words min-w-0">{{ $errors->first('file') }}</span></p>@endif

  @if ($types === [])
    <x-card><x-empty-state icon="doc" :title="__('imports.empty.types')" /></x-card>
  @elseif ($result)
    <x-card class="max-w-3xl">
      <div role="status">
        <p class="flex items-center gap-2 text-lg font-semibold text-ok"><x-icon name="check" />{{ __('imports.done.title', ['type' => __('imports.types.'.$result['type'])]) }}</p>
        <p class="mt-2">{{ __('imports.done.text', ['success' => $n($result['success']), 'failed' => $n($result['failed'])]) }}</p>
      </div>
      <div class="mt-5 flex flex-wrap gap-3">
        <x-button variant="primary" wire:click="cancel"><x-icon name="plus" />{{ __('imports.actions.another') }}</x-button>
        @can('import.view')
          @if ($result['errors'])<x-button href="/imports/{{ $result['id'] }}/errors"><x-icon name="doc" />{{ __('imports.actions.error_report') }}</x-button>@endif
          <x-button href="/imports/history"><x-icon name="clock" />{{ __('imports.title.history') }}</x-button>
        @endcan
      </div>
    </x-card>
  @elseif ($preview)
    <x-card flush :title="__('imports.preview.title', ['type' => __('imports.types.'.$type)])">
      <p class="px-4 pt-3 text-[13px] text-text-2 break-words">{{ $preview['file'] }}</p>
      <dl class="grid grid-cols-2 gap-4 p-4 border-b border-line sm:grid-cols-4">
        @foreach (['total' => '', 'valid' => 'text-ok', 'rejected' => 'text-bad', 'warned' => 'text-warn'] as $k => $tone)
          <div><dt class="text-[13px] text-text-2">{{ __('imports.preview.'.$k) }}</dt><dd class="text-2xl font-semibold tnum {{ $preview[$k] ? $tone : '' }}">{{ $n($preview[$k]) }}</dd></div>
        @endforeach
      </dl>
      <div class="flex flex-wrap items-center gap-3 p-4 border-b border-line">
        <x-button variant="primary" wire:click="apply" wire:loading.attr="disabled" wire:target="apply, cancel" :disabled="$preview['valid'] === 0"><x-icon name="check" />{{ __('imports.actions.apply', ['n' => $n($preview['valid'])]) }}</x-button>
        @if ($preview['errors'])@can('import.view')<x-button href="/imports/{{ $logId }}/errors"><x-icon name="doc" />{{ __('imports.actions.error_report') }}</x-button>@endcan @endif
        <x-button variant="ghost" wire:click="cancel" wire:loading.attr="disabled" wire:target="apply, cancel">{{ __('imports.actions.cancel') }}</x-button>
        <p class="text-[13px] text-muted basis-full"><span wire:loading.remove wire:target="apply">{{ __('imports.preview.no_undo') }}</span><span wire:loading wire:target="apply" role="status">{{ __('imports.preview.working') }}</span></p>
      </div>
      <x-table :caption="__('imports.preview.caption')" class="min-w-[720px]">
        <x-slot:head><tr><x-table.th right>{{ __('imports.fields.row') }}</x-table.th><x-table.th>{{ __('imports.fields.state') }}</x-table.th><x-table.th>{{ __('imports.fields.data') }}</x-table.th><x-table.th>{{ __('imports.fields.reason') }}</x-table.th></tr></x-slot:head>
        @foreach ($preview['rows'] as $r)
          @php([$tone, $word] = $state[$r['state']])
          <tr wire:key="r-{{ $r['row'] }}" @class(['bg-bad-soft/40' => $r['state'] === 'bad'])>
            <x-table.td right class="tnum">{{ $n($r['row']) }}</x-table.td>
            <x-table.td><x-badge :status="$tone">{{ __('imports.states.'.$word) }}</x-badge></x-table.td>
            <x-table.td class="break-words">{{ $r['text'] }}</x-table.td>
            <x-table.td @class(['break-words', 'text-bad' => $r['state'] === 'bad', 'text-text-2' => $r['state'] !== 'bad'])>@foreach ($r['reasons'] as $reason)<span class="block">{{ $reason }}</span>@endforeach</x-table.td>
          </tr>
        @endforeach
      </x-table>
      @if ($preview['total'] > count($preview['rows']))<p class="p-4 border-t border-line text-[13px] text-muted">{{ __('imports.preview.first', ['shown' => $n(count($preview['rows'])), 'total' => $n($preview['total'])]) }}</p>@endif
    </x-card>
  @else
    <x-card class="max-w-4xl">
      <fieldset>
        <legend class="mb-1 font-semibold">{{ __('imports.steps.choose') }}</legend>
        <p class="mb-3 text-[13px] text-text-2">{{ __('imports.hints.order') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          @foreach ($types as $key => $why)
            <label wire:key="t-{{ $key }}" @class(['flex items-start gap-3 rounded-md border px-4 py-3 cursor-pointer focus-within:shadow-[var(--ring)]', 'border-primary bg-primary-soft' => $type === $key, 'border-line-strong hover:bg-surface-2' => $type !== $key])>
              <input type="radio" name="type" value="{{ $key }}" wire:model.live="type" class="mt-1 accent-[var(--primary)]">
              <span class="min-w-0"><span class="block font-medium">{{ __('imports.types.'.$key) }}</span><span class="block text-[13px] text-text-2">{{ __('imports.type_hints.'.$key) }}</span>
                @if ($why)<span class="mt-1 flex items-center gap-1 text-[13px] text-warn"><x-icon name="alert" sm class="shrink-0" />{{ __($why) }}</span>@endif</span>
            </label>
          @endforeach
        </div>
      </fieldset>

      @if ($blocked)
        <p role="status" class="mt-6 rounded-md bg-warn-soft text-warn px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __($blocked) }}</p>
      @else
        <div class="mt-6 border-t border-line pt-5">
          <p class="font-semibold">{{ __('imports.hints.template_title') }}</p>
          <p class="mt-1 mb-3 text-[13px] text-text-2">{{ __('imports.hints.template') }}</p>
          <x-button href="/imports/templates/{{ $type }}" download><x-icon name="in" />{{ __('imports.actions.template', ['type' => __('imports.types.'.$type)]) }}</x-button>
        </div>
        <form wire:submit="check" class="mt-6 border-t border-line pt-5" x-data="{ up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false; $refs.file.value = ''" x-on:livewire-upload-cancel="up = false">
          <label for="file" class="block font-semibold mb-1.5">{{ __('imports.steps.upload') }}</label>
          <input id="file" x-ref="file" type="file" wire:model="file" wire:key="file-{{ $type }}" accept=".xlsx,.csv" @if ($errors->has('file')) aria-invalid="true" aria-describedby="file-msg file-hint" @else aria-describedby="file-hint" @endif
            class="block w-full text-[13px] text-text-2 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-line-strong file:bg-surface file:px-4 file:py-2 file:font-medium file:text-text hover:file:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
          <p id="file-hint" class="mt-1.5 mb-4 text-[13px] text-muted">{{ __('imports.hints.file', ['mb' => $n($maxMb)]) }}</p>
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="check, file" x-bind:disabled="up"><x-icon name="search" />{{ __('imports.actions.check') }}</x-button>
          <span wire:loading wire:target="check, file" role="status" class="ml-3 text-[13px] text-muted">{{ __('common.loading') }}</span>
          <p class="mt-3 text-[13px] text-muted">{{ __('imports.hints.safe') }}</p>
        </form>
      @endif
    </x-card>
  @endif
</div>

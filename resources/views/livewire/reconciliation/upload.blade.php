{{-- spec: 034-bank-reconciliation --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $day = fn ($v) => \App\Support\Numeric::format($v, 'date');
  $n = fn ($v) => \App\Support\Numeric::format($v);
@endphp
<div>
  <x-page-header :title="__('reconciliation.upload_title')" :subtitle="__('reconciliation.upload_subtitle')">
    <x-button href="{{ route('reconciliation.index') }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('reconciliation.back') }}</x-button>
  </x-page-header>

  @if ($accounts->isEmpty())
    <x-card><x-empty-state icon="cash" :title="__('reconciliation.no_accounts')" /></x-card>
  @else
  <x-card class="mb-5">
    <x-field :label="__('reconciliation.account')" name="accountId" class="max-w-md">
      <x-select name="accountId" wire:model.live="accountId">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</x-select>
    </x-field>

    @if (! $data)
      <form wire:submit="read" x-data="{ up: false, failed: false }" x-on:livewire-upload-start="up = true; failed = false" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false; failed = true; $refs.file.value = ''">
        <label for="file" class="mb-1.5 block font-semibold">{{ __('reconciliation.file') }}</label>
        <input id="file" x-ref="file" type="file" wire:model="file" accept=".xlsx,.csv" aria-describedby="file-hint"
          class="block w-full text-[13px] text-text-2 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-line-strong file:bg-surface file:px-4 file:py-2 file:font-medium file:text-text hover:file:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <p id="file-hint" class="mt-1.5 mb-4 text-[13px] text-text-2">{{ __('reconciliation.file_hint', ['mb' => $maxMb]) }}</p>
        @if ($errors->has('file'))<p role="alert" x-show="! failed" class="mb-4 flex items-start gap-2 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('file') }}</p>@endif
        <p role="alert" x-show="failed" x-cloak class="mb-4 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad">{{ __('reconciliation.errors.upload_failed', ['mb' => $maxMb]) }}</p>
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="read, file" x-bind:disabled="up"><x-icon name="search" />{{ __('reconciliation.read') }}</x-button>
      </form>
    @else
      <p class="break-words text-[14px] text-text-2">{{ $data['name'] }}</p>
      @if ($remembered)<p role="status" class="mt-2 flex items-center gap-2 text-[14px] font-semibold text-ok"><x-icon name="check" sm />{{ __('reconciliation.remembered') }}</p>@endif
    @endif
  </x-card>

  @if ($data)
    <x-card flush :title="__('reconciliation.columns_title')" class="mb-5">
      <div class="grid gap-4 p-4 sm:grid-cols-2">
        <p class="text-[14px] text-text-2 sm:col-span-2">{{ __('reconciliation.columns_text') }}</p>
        <x-field :label="__('reconciliation.header')" name="header" :helper="__('reconciliation.header_hint')" class="!mb-0">
          <x-select name="header" wire:model.live="header" :described="true">
            <option value="0">{{ __('reconciliation.no_header') }}</option>
            @foreach (array_slice($data['rows'], 0, 60, true) as $no => $cells)<option value="{{ $no }}">{{ $n($no) }}: {{ \Illuminate\Support\Str::limit(implode(' · ', array_filter($cells, fn ($c) => $c !== '')), 70) }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('reconciliation.order')" name="order" class="!mb-0">
          <x-select name="order" wire:model.live="order"><option value="dmy">{{ __('reconciliation.order_dmy') }}</option><option value="mdy">{{ __('reconciliation.order_mdy') }}</option></x-select>
        </x-field>
      </div>
      <div class="relative overflow-x-auto border-t border-line">
        <table class="w-full min-w-[720px] text-[13px]">
          <caption class="sr-only">{{ __('reconciliation.columns_title') }}</caption>
          <thead><tr>
            @foreach ($roles as $i => $r)
              <th scope="col" class="min-w-[150px] border-b border-line p-2 text-left font-normal"><label for="role-{{ $i }}" class="sr-only">{{ __('reconciliation.column', ['n' => $n($i + 1)]) }}</label>
                <x-select name="roles.{{ $i }}" id="role-{{ $i }}" wire:model.live="roles.{{ $i }}"><option value="">{{ __('reconciliation.role.none') }}</option>@foreach (\App\Domain\Reconciliation\StatementParser::ROLES as $role)<option value="{{ $role }}">{{ __('reconciliation.role.'.$role) }}</option>@endforeach</x-select></th>
            @endforeach
          </tr></thead>
          <tbody>
            @foreach ($sample as $no => $cells)
              <tr wire:key="s-{{ $no }}" @class(['font-semibold bg-surface-2' => $no === $header])>@foreach ($roles as $i => $r)<td @class(['border-b border-line px-3 py-2 break-words', 'text-muted' => $r === ''])>{{ \Illuminate\Support\Str::limit($cells[$i] ?? '', 60) }}</td>@endforeach</tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </x-card>

    <x-card flush :title="__('reconciliation.preview_title')" class="mb-5">
      @if ($errors->has('form'))<p role="alert" class="m-4 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad">{{ $errors->first('form') }}</p>@endif
      @if ($missing)
        <p role="status" class="flex items-start gap-2 p-4 text-warn"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __($missing) }}</p>
      @elseif ($parsed['lines'] === [])
        <p role="status" class="flex items-start gap-2 p-4 text-warn"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('reconciliation.errors.no_lines') }}</p>
      @else
        @php($sum = fn ($k) => array_reduce($parsed['lines'], fn ($t, $l) => bcadd($t, $l[$k], 2), '0.00'))
        <dl class="grid grid-cols-2 gap-4 p-4 sm:grid-cols-4">
          @foreach ([['lines', $n(count($parsed['lines']))], ['new', $n(count($parsed['lines']) - $known)], ['total_in', $money($sum('in'))], ['total_out', $money($sum('out'))]] as [$k, $v])
            <div data-preview="{{ $k }}"><dt class="text-[13px] text-text-2">{{ __('reconciliation.'.$k) }}</dt><dd class="tnum text-lg font-semibold">{{ $v }}</dd></div>
          @endforeach
        </dl>
        @if ($parsed['balance'] === 'wrong')<p role="alert" class="mx-4 mb-4 flex items-start gap-2 rounded-md bg-warn-soft px-4 py-3 text-[14px] font-semibold text-warn"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('reconciliation.balance_wrong') }}</p>@elseif ($parsed['balance'] === 'ok')<p class="mx-4 mb-4 flex items-center gap-2 text-[14px] text-ok"><x-icon name="check" sm />{{ __('reconciliation.balance_ok') }}</p>@endif
        @if ($parsed['skipped'])<p role="alert" class="mx-4 mb-4 break-words rounded-md bg-warn-soft px-4 py-3 text-[14px] text-warn">{{ __('reconciliation.skipped', ['n' => $n(count($parsed['skipped'])), 'rows' => implode(', ', array_map($n, array_slice($parsed['skipped'], 0, 15))).(count($parsed['skipped']) > 15 ? '…' : '')]) }}</p>@endif
        <x-table :caption="__('reconciliation.preview_title')" class="min-w-[640px]">
          <x-slot:head><tr><x-table.th>{{ __('reconciliation.role.date') }}</x-table.th><x-table.th>{{ __('reconciliation.role.description') }}</x-table.th><x-table.th right>{{ __('reconciliation.in') }}</x-table.th><x-table.th right>{{ __('reconciliation.out') }}</x-table.th></tr></x-slot:head>
          @foreach (array_slice($parsed['lines'], 0, 8) as $k => $l)
            <tr wire:key="p-{{ $k }}"><x-table.td class="whitespace-nowrap">{{ $day($l['date']) }}</x-table.td><x-table.td class="break-words">{{ $l['description'] ?: '—' }} <span class="text-text-2">{{ $l['reference'] }}</span></x-table.td><x-table.td right>{{ (float) $l['in'] ? $money($l['in']) : '' }}</x-table.td><x-table.td right>{{ (float) $l['out'] ? $money($l['out']) : '' }}</x-table.td></tr>
          @endforeach
        </x-table>
      @endif
      <div class="flex flex-wrap items-center gap-3 border-t border-line p-4">
        <x-button variant="primary" wire:click="save" wire:loading.attr="disabled" :disabled="! $parsed || $parsed['lines'] === []"><x-icon name="check" />{{ __('reconciliation.save') }}</x-button>
        <x-button wire:click="cancel">{{ __('reconciliation.other_file') }}</x-button>
        <p class="text-[13px] text-text-2">{{ __('reconciliation.save_hint') }}</p>
      </div>
    </x-card>
  @endif
  @endif

  @if ($statements->isNotEmpty())
    <x-card flush :title="__('reconciliation.earlier')">
      <ul class="divide-y divide-line">
        @foreach ($statements as $s)
          <li wire:key="st-{{ $s->id }}" class="flex flex-wrap items-center justify-between gap-3 p-4" data-statement="{{ $s->id }}">
            <div class="min-w-0"><p class="break-all font-semibold">{{ $s->file_name }}</p><p class="text-[13px] text-text-2">{{ $s->account->name }} · {{ $day($s->from_date) }} – {{ $day($s->to_date) }} · {{ __('reconciliation.line_count', ['n' => $n($s->line_count)]) }} · {{ $s->creator->name ?? '' }}</p></div>
            <x-button wire:click="askDelete({{ $s->id }})">{{ __('reconciliation.delete') }}</x-button>
          </li>
        @endforeach
      </ul>
    </x-card>
  @endif

  @if ($doomed)
    <x-dialog :title="__('reconciliation.delete_title')">
      <p class="break-all font-semibold">{{ $doomed->file_name }}</p><p class="mt-2 text-text-2">{{ __('reconciliation.delete_text') }}</p>
      <x-slot:footer><x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button><x-button variant="danger" wire:click="delete" wire:loading.attr="disabled">{{ __('reconciliation.delete') }}</x-button></x-slot:footer>
    </x-dialog>
  @endif
</div>

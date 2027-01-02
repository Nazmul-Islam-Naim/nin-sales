{{-- spec: 027-reports (J1 to J15) --}}
<div>
  <x-page-header :title="__('reports.names.'.$report)" :subtitle="__('reports.about.'.$report)">
    @if ($hub)<x-button href="/reports"><x-icon name="chart" />{{ __('reports.all') }}</x-button>@endif
    @if ($printUrl)<x-button :href="$printUrl" target="_blank" rel="noopener"><x-icon name="doc" />{{ __('reports.print') }}</x-button>@endif
  </x-page-header>

  @if ($type->dated() || $type->filters())
    <x-card class="mb-5">
      @if ($type->dated())
        <div class="flex flex-wrap gap-2 mb-4" role="group" aria-label="{{ __('reports.period') }}">
          @foreach ($presets as $name => $p)
            <button type="button" wire:click="preset('{{ $name }}')" aria-pressed="{{ $from === $p->from && $to === $p->to ? 'true' : 'false' }}" @class(['min-h-11 px-3.5 rounded-md border text-[14px] font-medium focus-visible:outline-none focus-visible:shadow-[var(--ring)]', $from === $p->from && $to === $p->to ? 'border-primary bg-primary-soft text-primary-ink' : 'border-line-strong bg-surface hover:bg-surface-2'])>{{ __('reports.presets.'.$name) }}</button>
          @endforeach
        </div>
      @endif
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
        @if ($type->dated())
          <div><label for="r-from" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('reports.from') }}</label><x-input type="date" name="r-from" wire:model.live="from" /></div>
          <div><label for="r-to" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('reports.to') }}</label><x-input type="date" name="r-to" wire:model.live="to" /></div>
        @endif
        @foreach ($type->filters() as $key => $options)
          @continue($key === 'unit' && ($f['of'] ?? '') === 'retailer')
          <div><label for="r-{{ $key }}" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('reports.filters.'.$key) }}</label>
            @if ($options === null)
              <x-input name="r-{{ $key }}" wire:model.live.debounce.400ms="f.{{ $key }}" inputmode="decimal" class="tnum" autocomplete="off" />
            @else
              <x-select name="r-{{ $key }}" wire:model.live="f.{{ $key }}">@foreach ($options as $v => $label)<option value="{{ $v }}">{{ $label }}</option>@endforeach</x-select>
            @endif
          </div>
        @endforeach
      </div>
      @if (! $result)<p role="alert" class="mt-3 text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ __('reports.bad_range') }}</p>@endif
    </x-card>
  @endif

  <div wire:loading.class="opacity-60" class="transition-opacity duration-150">
    @foreach ($result->tables ?? [] as $t)
      <x-card :title="$t->title" class="mb-5" flush>
        @if ($pagers[$t->key]->isEmpty())
          <x-empty-state icon="chart" :title="__('reports.empty')" />
        @else
          <x-table :caption="$t->title ?? __('reports.names.'.$report)">
            <x-slot:head><tr>
              @foreach ($t->columns as $c)
                @php $dir = str_starts_with($sort, "{$t->key}:{$c->key}:") ? (str_ends_with($sort, ':asc') ? 'ascending' : 'descending') : null; @endphp
                <x-table.th :right="$c->right()" :aria-sort="$dir">
                  @if ($t->sortable)<button type="button" wire:click="sortBy('{{ $t->key }}', '{{ $c->key }}')" class="inline-flex items-center gap-1 min-h-6 uppercase font-semibold hover:text-text focus-visible:outline-none focus-visible:shadow-[var(--ring)] rounded">{{ $c->label }}@if ($dir)<span aria-hidden="true">{{ $dir === 'ascending' ? '▲' : '▼' }}</span>@endif</button>@else{{ $c->label }}@endif
                </x-table.th>
              @endforeach
            </tr></x-slot:head>
            @foreach ($pagers[$t->key] as $i => $row)
              <tr wire:key="r-{{ $t->key }}-{{ $pagers[$t->key]->currentPage() }}-{{ $i }}" @class(['hover:bg-surface-2', 'font-semibold bg-surface-2' => $row['_strong'] ?? false, 'text-text-2 text-[13.5px]' => $row['_sub'] ?? false])>
                @foreach ($t->columns as $c)
                  @php $cell = $row[$c->key] ?? null; $raw = \App\Domain\Reports\Column::raw($cell); @endphp
                  <x-table.td :right="$c->right()" @class(['whitespace-nowrap' => $c->type !== 'text', 'break-words' => $c->type === 'text', 'text-bad' => $c->type === 'money' && (float) $raw < 0 && ! ($row['_sub'] ?? false), 'pl-8' => ($row['_sub'] ?? false) && $loop->first])>
                    @if ($c->type === 'badge')<x-badge :status="$cell['tone']">{{ $c->text($cell) }}</x-badge>
                    @elseif (is_array($cell) && ! empty($cell['url']))<a href="{{ $cell['url'] }}" class="text-primary-ink font-medium underline-offset-2 hover:underline">{{ $c->text($cell) }}</a>
                    @else{{ $c->text($cell) }}@endif
                  </x-table.td>
                @endforeach
              </tr>
            @endforeach
            @if ($t->totals)
              <tr class="font-semibold bg-surface-2">
                @foreach ($t->columns as $c)
                  <x-table.td :right="$c->right()" class="whitespace-nowrap">@if ($loop->first){{ __('reports.total') }}@elseif (isset($t->totals[$c->key])){{ $c->text($t->totals[$c->key]) }}@endif</x-table.td>
                @endforeach
              </tr>
            @endif
          </x-table>
          @if ($pagers[$t->key]->hasPages())
            @php $pg = $pagers[$t->key]; $n = fn ($v) => \App\Support\Numeric::format($v); @endphp
            <nav class="flex flex-wrap items-center gap-3 p-4 border-t border-line" aria-label="{{ __('reports.pages') }}">
              <span class="text-[13px] text-text-2">{{ __('reports.showing', ['from' => $n($pg->firstItem()), 'to' => $n($pg->lastItem()), 'total' => $n($pg->total())]) }}</span>
              <span class="ml-auto flex gap-2">
                <x-button type="button" wire:click="goTo('{{ $t->key }}', {{ $pg->currentPage() - 1 }})" :disabled="$pg->onFirstPage()">{{ __('reports.previous') }}</x-button>
                <x-button type="button" wire:click="goTo('{{ $t->key }}', {{ $pg->currentPage() + 1 }})" :disabled="! $pg->hasMorePages()">{{ __('reports.next') }}</x-button>
              </span>
            </nav>
          @endif
        @endif
      </x-card>
    @endforeach
    @foreach ($result->notes ?? [] as $note)<p class="text-[13px] text-text-2 mb-1.5 flex items-start gap-1.5"><x-icon name="info" sm class="mt-0.5 shrink-0" />{{ $note }}</p>@endforeach
  </div>
</div>

{{-- spec: 034-bank-reconciliation --}}
@php
  use App\Domain\Reconciliation\ReconciliationService as R;
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $signed = fn (bool $in, $v) => ($in ? '+' : '−').\App\Support\Money::format($v);
  $day = fn ($v) => \App\Support\Numeric::format($v, 'date');
  $n = fn ($v) => \App\Support\Numeric::format($v);
@endphp
<div>
  <x-page-header :title="__('reconciliation.title')" :subtitle="__('reconciliation.subtitle')">
    <x-button variant="primary" href="{{ route('reconciliation.upload', ['account' => $accountId]) }}"><x-icon name="plus" />{{ __('reconciliation.upload_title') }}</x-button>
  </x-page-header>
  @if ($errors->has('form'))<p role="alert" class="mb-4 flex items-start gap-2 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif

  <x-card class="mb-5">
    <div class="grid gap-4 sm:grid-cols-3">
      <x-field :label="__('reconciliation.account')" name="accountId" class="!mb-0"><x-select name="accountId" wire:model.live="accountId">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</x-select></x-field>
      <x-field :label="__('accounts.from')" name="from" class="!mb-0"><x-input type="date" name="from" wire:model.live="from" /></x-field>
      <x-field :label="__('accounts.to')" name="to" class="!mb-0"><x-input type="date" name="to" wire:model.live="to" /></x-field>
    </div>
    @if ($rangeBad)<p role="alert" class="mt-3 text-[14px] text-bad">{{ __('reconciliation.errors.range') }}</p>@endif
  </x-card>

  @if ($accounts->isEmpty())
    <x-card><x-empty-state icon="cash" :title="__('reconciliation.no_accounts')" /></x-card>
  @elseif ($o && ! $hasLines)
    <x-card><x-empty-state icon="doc" :title="__('reconciliation.no_statement')"><x-button variant="primary" href="{{ route('reconciliation.upload', ['account' => $accountId]) }}"><x-icon name="plus" />{{ __('reconciliation.upload_title') }}</x-button></x-empty-state></x-card>
  @elseif ($o)
    <div wire:loading.class="opacity-60" wire:target="accountId,from,to">
    @if ($o['bank'] !== null)
      @php($diff = bcsub($o['bank'], $o['book'], 2))
      <p class="mb-2 text-[13px] text-text-2">{{ __('reconciliation.balances_on', ['date' => $day($o['bank_date'])]) }}</p>
      <dl class="mb-5 grid gap-4 sm:grid-cols-3">
        @foreach ([['bank_says', $o['bank'], ''], ['book_says', $o['book'], ''], ['difference', $diff, (float) $diff == 0 ? 'text-ok' : 'text-bad']] as [$k, $v, $cls])
          <div class="rounded-md border border-line bg-surface p-4" data-balance="{{ $k }}"><dt class="text-[13px] text-text-2">{{ __('reconciliation.'.$k) }}</dt><dd class="tnum mt-1 text-xl font-semibold {{ $cls }}">{{ $money($v) }}</dd></div>
        @endforeach
      </dl>
    @endif

    @php($shownPairs = array_slice($o['suggestions'], 0, $shown))
    @php($sure = array_values(array_map(fn ($s) => [$s['line']->id, $s['key']], array_filter($shownPairs, fn ($s) => $s['sure']))))
    <x-card flush class="mb-5" data-list="suggestions">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4">
        <div><h2 class="font-semibold">{{ __('reconciliation.suggestions') }} ({{ $n(count($o['suggestions'])) }})</h2><p class="text-[13px] text-text-2">{{ __('reconciliation.suggestions_text') }}</p></div>
        @if (count($sure) > 1)<x-button variant="primary" wire:click="confirmAll({{ json_encode($sure) }})" wire:loading.attr="disabled"><x-icon name="check" />{{ __('reconciliation.confirm_all', ['n' => $n(count($sure))]) }}</x-button>@endif
      </div>
      @forelse ($shownPairs as $s)
        <div wire:key="sg-{{ $s['line']->id }}-{{ $s['key'] }}" class="grid items-center gap-3 border-b border-line p-4 last:border-b-0 lg:grid-cols-[1fr_1fr_auto]" data-pair="{{ $s['line']->id }}">
          <div class="min-w-0"><p class="text-[12.5px] text-text-2">{{ __('reconciliation.in_bank') }} · {{ $day($s['line']->line_date) }}</p><p class="break-words">{{ $s['line']->description ?: '—' }} <span class="text-text-2">{{ $s['line']->reference }}</span></p><p class="tnum font-semibold">{{ $signed($s['line']->isIn(), $s['line']->amount()) }}</p></div>
          <div class="min-w-0"><p class="text-[12.5px] text-text-2">{{ __('reconciliation.in_book') }} · {{ $day($s['entry']->date) }}</p><p class="break-words">{{ $s['entry']->description }}</p><p class="tnum font-semibold">{{ $signed(R::isIn($s['entry']), R::amount($s['entry'])) }}</p></div>
          <div class="flex flex-wrap items-center gap-2">
            @unless ($s['sure'])<x-badge status="warn">{{ __('reconciliation.not_sure') }}</x-badge>@endunless
            <x-button wire:click="confirm({{ $s['line']->id }}, '{{ $s['key'] }}')" wire:loading.attr="disabled"><x-icon name="check" />{{ __('reconciliation.confirm') }}</x-button>
            <x-button variant="ghost" wire:click="pick({{ $s['line']->id }})">{{ __('reconciliation.choose') }}</x-button>
          </div>
        </div>
      @empty
        <p class="p-4 text-[14px] text-text-2">{{ __('reconciliation.no_suggestions') }}</p>
      @endforelse
      @if (count($o['suggestions']) > $shown)<p class="border-t border-line p-4 text-[13px] text-text-2">{{ __('reconciliation.more', ['n' => $n(count($o['suggestions']) - $shown)]) }}</p>@endif
    </x-card>

    <div class="mb-5 grid items-start gap-5 xl:grid-cols-2">
      <x-card flush data-list="bank-only">
        <div class="border-b border-line p-4"><h2 class="font-semibold">{{ __('reconciliation.bank_only') }} ({{ $n($o['lines']->count()) }})</h2><p class="text-[13px] text-text-2">{{ __('reconciliation.bank_only_text') }} @can('expense.create')<a href="/expenses/create" class="font-semibold text-primary-ink hover:underline">{{ __('reconciliation.add_expense') }}</a>@endcan</p></div>
        @forelse ($o['lines']->take($shown) as $l)
          <div wire:key="bl-{{ $l->id }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4 last:border-b-0" data-line="{{ $l->id }}">
            <div class="min-w-0"><p class="text-[12.5px] text-text-2">{{ $day($l->line_date) }}</p><p class="break-words">{{ $l->description ?: '—' }} <span class="text-text-2">{{ $l->reference }}</span></p><p class="tnum font-semibold">{{ $signed($l->isIn(), $l->amount()) }}</p>
              @if ($l->matches->isNotEmpty())<p class="mt-1 text-[13px] font-semibold text-warn">{{ __('reconciliation.broken') }}</p>@endif</div>
            @if ($l->matches->isNotEmpty())<x-button wire:click="unmatch({{ $l->id }})" wire:loading.attr="disabled">{{ __('reconciliation.unmatch') }}</x-button>@else<x-button wire:click="pick({{ $l->id }})">{{ __('reconciliation.choose') }}</x-button>@endif
          </div>
        @empty
          <p class="flex items-center gap-2 p-4 text-[14px] text-ok"><x-icon name="check" sm />{{ __('reconciliation.nothing') }}</p>
        @endforelse
        @if ($o['lines']->count() > $shown)<p class="border-t border-line p-4 text-[13px] text-text-2">{{ __('reconciliation.more', ['n' => $n($o['lines']->count() - $shown)]) }}</p>@endif
      </x-card>

      <x-card flush data-list="book-only">
        <div class="border-b border-line p-4"><h2 class="font-semibold">{{ __('reconciliation.book_only') }} ({{ $n(count($o['entries'])) }})</h2><p class="text-[13px] text-text-2">{{ __('reconciliation.book_only_text') }}</p></div>
        @forelse (array_slice($o['entries'], 0, $shown, true) as $key => $e)
          <div wire:key="be-{{ $key }}" class="border-b border-line p-4 last:border-b-0" data-entry="{{ $key }}"><p class="text-[12.5px] text-text-2">{{ $day($e->date) }}</p>
            <p class="break-words">@if ($e->url && (! $e->permission || auth()->user()->can($e->permission)))<a href="{{ $e->url }}" class="text-primary-ink hover:underline">{{ $e->description }}</a>@else{{ $e->description }}@endif</p><p class="tnum font-semibold">{{ $signed(R::isIn($e), R::amount($e)) }}</p></div>
        @empty
          <p class="flex items-center gap-2 p-4 text-[14px] text-ok"><x-icon name="check" sm />{{ __('reconciliation.nothing') }}</p>
        @endforelse
        @if (count($o['entries']) > $shown)<p class="border-t border-line p-4 text-[13px] text-text-2">{{ __('reconciliation.more', ['n' => $n(count($o['entries']) - $shown)]) }}</p>@endif
      </x-card>
    </div>

    <x-card flush data-list="matched">
      <details>
        <summary class="cursor-pointer p-4 font-semibold focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('reconciliation.matched') }} ({{ $n($o['matched']->count()) }})</summary>
        @foreach ($o['matched']->take($shown) as $l)
          <div wire:key="mt-{{ $l->id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-line p-4" data-matched="{{ $l->id }}">
            <div class="min-w-0"><p class="break-words">{{ $day($l->line_date) }} · {{ $l->description ?: '—' }} · <span class="tnum font-semibold">{{ $signed($l->isIn(), $l->amount()) }}</span></p>
              @foreach ($l->matches as $m)<p class="break-words text-[13.5px] text-text-2">↔ {{ $o['all'][$m->key()]->description ?? '' }} · {{ $day($o['all'][$m->key()]->date) }} · {{ $m->user->name ?? '' }}</p>@endforeach</div>
            <x-button wire:click="unmatch({{ $l->id }})" wire:loading.attr="disabled">{{ __('reconciliation.unmatch') }}</x-button>
          </div>
        @endforeach
        @if ($o['matched']->count() > $shown)<p class="border-t border-line p-4 text-[13px] text-text-2">{{ __('reconciliation.more_matched', ['n' => $n($o['matched']->count() - $shown)]) }}</p>@endif
      </details>
    </x-card>
    </div>
  @endif

  @if ($line)
    <x-dialog :title="__('reconciliation.choose_title')">
      <p class="break-words">{{ $day($line->line_date) }} · {{ $line->description ?: '—' }}</p><p class="tnum text-lg font-semibold">{{ $signed($line->isIn(), $line->amount()) }}</p>
      <p class="mt-2 text-[14px] text-text-2">{{ __('reconciliation.choose_text') }}</p>
      @php($total = array_reduce($picked, fn ($t, $k) => isset($candidates[$k]) ? bcadd($t, R::amount($candidates[$k]), 2) : $t, '0.00'))
      <ul class="mt-3 max-h-72 divide-y divide-line overflow-auto rounded-md border border-line">
        @forelse (array_slice($candidates, 0, 60, true) as $key => $e)
          <li wire:key="cd-{{ $key }}"><label class="flex cursor-pointer items-start gap-3 p-3 hover:bg-surface-2"><input type="checkbox" value="{{ $key }}" wire:model.live="picked" class="mt-1 size-5 shrink-0 accent-[var(--primary)]"><span class="min-w-0"><span class="block break-words">{{ $e->description }}</span><span class="tnum text-[13.5px] text-text-2">{{ $day($e->date) }} · {{ $money(R::amount($e)) }}</span></span></label></li>
        @empty
          <li class="p-3 text-[14px] text-text-2">{{ __('reconciliation.no_candidates') }}</li>
        @endforelse
      </ul>
      <p class="mt-3 text-[14px]" aria-live="polite">{{ __('reconciliation.picked_total') }}: <span class="tnum font-semibold {{ bccomp($total, $line->amount(), 2) === 0 ? 'text-ok' : '' }}">{{ $money($total) }}</span> / {{ $money($line->amount()) }}</p>
      @if ($errors->has('picked'))<p role="alert" class="mt-2 text-[13.5px] text-bad">{{ $errors->first('picked') }}</p>@endif
      <x-slot:footer><x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button><x-button variant="primary" wire:click="matchPicked" wire:loading.attr="disabled">{{ __('reconciliation.match') }}</x-button></x-slot:footer>
    </x-dialog>
  @endif
</div>

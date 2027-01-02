{{-- spec: 023-cash-book-and-cash-count (L12) --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $state = fn ($d) => bccomp((string) $d, '0', 2) === 0 ? ['ok', 'match'] : ((float) $d < 0 ? ['bad', 'short'] : ['warn', 'over']);
@endphp
<div x-data x-on:keydown.window="if ($event.key === 'F2') { $event.preventDefault(); $wire.save() }">
  <x-page-header :title="__('cash_book.title.count')" :subtitle="__('cash_book.subtitle.count')">
    @can('account.view')<x-button href="/cash-book?account={{ $accountId }}&from={{ $date }}&to={{ $date }}"><x-icon name="book" />{{ __('cash_book.title.book') }}</x-button>@endcan
  </x-page-header>
  <x-card class="mb-5 max-w-3xl">
    <form wire:submit="save" novalidate>
      @if ($errors->has('form'))<p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('cash_book.fields.account')" name="accountId" :error="$errors->first('accountId')" required><x-select name="accountId" wire:model.live="accountId" :error="$errors->first('accountId')">@foreach ($accounts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select></x-field>
        <x-field :label="__('cash_book.fields.date')" name="date" :error="$errors->first('date')" required><x-input type="date" name="date" wire:model.live="date" max="{{ today()->toDateString() }}" :error="$errors->first('date')" /></x-field>
      </div>
      <p class="mb-4"><span class="block text-[13px] text-text-2">{{ __('cash_book.fields.system') }}</span><span class="text-3xl font-semibold tnum">{{ $system === null ? '—' : $money($system) }}</span></p>
      <x-field :label="__('cash_book.fields.counted')" name="counted" :error="$errors->first('counted')" required><x-input name="counted" wire:model.live.debounce.300ms="counted" inputmode="decimal" class="tnum text-right" :error="$errors->first('counted')" autocomplete="off" /></x-field>
      <div aria-live="polite" class="mb-4 min-h-7">@if ($difference !== null)@php([$tone, $word] = $state($difference))<x-badge :status="$tone" class="text-[15px]">{{ __('cash_book.difference.'.$word) }}@if ($word !== 'match') {{ $money($difference) }}@endif</x-badge>@endif</div>
      <x-field :label="__('cash_book.fields.note')" name="note" :error="$errors->first('note')" :helper="__('cash_book.hints.note')"><x-input name="note" wire:model="note" maxlength="255" :error="$errors->first('note')" autocomplete="off" /></x-field>
      <x-button type="submit" variant="primary" kbd="F2" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('cash_book.actions.save_count') }}</x-button>
      <p class="mt-3 text-[13px] text-muted">{{ __('cash_book.hints.permanent') }}</p>
    </form>
  </x-card>

  <x-card :title="__('cash_book.title.history')" flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-3">
      <div><label for="cc-account" class="sr-only">{{ __('cash_book.fields.account') }}</label><x-select name="cc-account" wire:model.live="accountFilter"><option value="">{{ __('cash_book.fields.all_accounts') }}</option>@foreach ($accounts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select></div>
      <div><label for="cc-from" class="sr-only">{{ __('cash_book.fields.from') }}</label><x-input type="date" name="cc-from" wire:model.live="dateFrom" :title="__('cash_book.fields.from')" /></div>
      <div><label for="cc-to" class="sr-only">{{ __('cash_book.fields.to') }}</label><x-input type="date" name="cc-to" wire:model.live="dateTo" :title="__('cash_book.fields.to')" /></div>
    </div>
    @if ($counts->isEmpty())
      <x-empty-state icon="cash" :title="__('cash_book.empty.counts')" />
    @else
      <x-table :caption="__('cash_book.title.history')" class="min-w-[860px]">
        <x-slot:head><tr><x-table.th>{{ __('cash_book.fields.date') }}</x-table.th><x-table.th>{{ __('cash_book.fields.account') }}</x-table.th><x-table.th right>{{ __('cash_book.fields.system') }}</x-table.th><x-table.th right>{{ __('cash_book.fields.counted') }}</x-table.th><x-table.th>{{ __('cash_book.fields.difference') }}</x-table.th><x-table.th>{{ __('cash_book.fields.note') }}</x-table.th><x-table.th>{{ __('cash_book.fields.user') }}</x-table.th></tr></x-slot:head>
        @foreach ($counts as $c)
          @php([$tone, $word] = $state($c->difference))
          <tr wire:key="cc-{{ $c->id }}" class="hover:bg-surface-2">
            <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($c->count_date, 'date') }}</x-table.td>
            <x-table.td class="break-words">{{ $c->account->name }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap">{{ $money($c->system_balance) }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap">{{ $money($c->counted_balance) }}</x-table.td>
            <x-table.td><x-badge :status="$tone">{{ __('cash_book.difference.'.$word) }}@if ($word !== 'match') {{ $money($c->difference) }}@endif</x-badge></x-table.td>
            <x-table.td class="break-words text-text-2">{{ $c->note }}</x-table.td>
            <x-table.td class="break-words">{{ $c->user?->name ?? '—' }}</x-table.td>
          </tr>
        @endforeach
      </x-table>
      @if ($counts->hasPages())<div class="p-4 border-t border-line">{{ $counts->links() }}</div>@endif
    @endif
  </x-card>
</div>

{{-- spec: 023-cash-book-and-cash-count (L3) --}}
@php($money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v))
<div>
  <x-page-header :title="__('cash_book.title.book')" :subtitle="__('cash_book.subtitle.book')">
    @if ($canCount)<x-button href="/cash-count?account={{ $accountId }}&date={{ $to }}"><x-icon name="cash" />{{ __('cash_book.actions.count') }}</x-button>@endif
    @if ($book)<x-button href="/cash-book/print?account={{ $accountId }}&from={{ $from }}&to={{ $to }}" target="_blank" rel="noopener"><x-icon name="doc" />{{ __('cash_book.actions.print') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-4 items-end">
      <div><label for="cb-account" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('cash_book.fields.account') }}</label><x-select name="cb-account" wire:model.live="accountId">@foreach ($accountNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select></div>
      <div><label for="cb-from" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('cash_book.fields.from') }}</label><x-input type="date" name="cb-from" wire:model.live="from" /></div>
      <div><label for="cb-to" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('cash_book.fields.to') }}</label><x-input type="date" name="cb-to" wire:model.live="to" /></div>
      <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model.live="showVoid" class="size-5 shrink-0 accent-[var(--primary)]"><span>{{ __('cash_book.fields.show_void') }}</span></label>
    </div>
    @if (! $book)
      <p role="alert" class="p-5 text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ __('cash_book.errors.'.(\Illuminate\Support\Carbon::hasFormat($from, 'Y-m-d') && \Illuminate\Support\Carbon::hasFormat($to, 'Y-m-d') ? 'range_invalid' : 'date_invalid')) }}</p>
    @else
      <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 p-4 border-b border-line">
        @foreach (['opening' => $book->opening, 'total_in' => $book->totalIn, 'total_out' => $book->totalOut, 'closing' => $book->closing] as $key => $value)
          <div><dt class="text-[13px] text-text-2">{{ __('cash_book.fields.'.$key) }}</dt><dd class="text-lg font-semibold tnum {{ (float) $value < 0 ? 'text-bad' : '' }}">{{ $money($value) }}</dd></div>
        @endforeach
      </dl>
      @if ($book->count)<p class="px-4 py-3 border-b border-line text-[14px]">{{ __('cash_book.counted_line', ['date' => \App\Support\Numeric::format($book->count->count_date, 'date'), 'counted' => $money($book->count->counted_balance), 'difference' => $money($book->count->difference)]) }}</p>@endif
      @if ($rows->isEmpty())
        <x-empty-state icon="book" :title="__('cash_book.empty.rows')" />
      @else
        <div wire:loading.class="opacity-60">
          <x-table :caption="__('cash_book.title.book')" class="min-w-[760px]">
            <x-slot:head><tr><x-table.th>{{ __('cash_book.fields.date') }}</x-table.th><x-table.th>{{ __('cash_book.fields.description') }}</x-table.th><x-table.th right>{{ __('cash_book.fields.in') }}</x-table.th><x-table.th right>{{ __('cash_book.fields.out') }}</x-table.th><x-table.th right>{{ __('cash_book.fields.running') }}</x-table.th></tr></x-slot:head>
            @foreach ($rows as $row)
              @php($e = $row['entry'])
              <tr wire:key="cb-{{ $e->sourceType }}-{{ $e->sourceId }}" @class(['hover:bg-surface-2', 'text-muted' => $e->isVoid])>
                <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($e->date, 'date') }}</x-table.td>
                <x-table.td class="break-words">@if ($e->url && (! $e->permission || auth()->user()->can($e->permission)))<a href="{{ $e->url }}" class="text-primary-ink hover:underline">{{ $e->description }}</a>@else{{ $e->description }}@endif @if ($e->isVoid)<x-badge class="ml-1">{{ __('cash_book.fields.void') }}</x-badge>@endif</x-table.td>
                <x-table.td right class="tnum whitespace-nowrap {{ $e->isVoid ? 'line-through' : '' }}">{{ (float) $e->in > 0 ? $money($e->in) : '' }}</x-table.td>
                <x-table.td right class="tnum whitespace-nowrap {{ $e->isVoid ? 'line-through' : '' }}">{{ (float) $e->out > 0 ? $money($e->out) : '' }}</x-table.td>
                <x-table.td right class="tnum whitespace-nowrap">{{ $row['running'] === null ? '' : $money($row['running']) }}</x-table.td>
              </tr>
            @endforeach
          </x-table>
        </div>
        @if ($rows->hasPages())<div class="p-4 border-t border-line">{{ $rows->links() }}</div>@endif
      @endif
    @endif
  </x-card>
</div>

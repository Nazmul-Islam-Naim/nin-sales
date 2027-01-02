@php
  $due = $b['due'] ?? '0.00';
  $advance = (float) $due < 0;
  $over = (bool) ($b['over_limit'] ?? false);
  $avail = $b['available_credit'] ?? '0.00';
  $signed = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div>
  <x-page-header :title="$r->shop_name" :subtitle="$r->code.' · '.\App\Support\Numeric::format($r->phone)">
    <x-button href="/retailers"><x-icon name="chevron-down" class="rotate-90" />{{ __('retailers.back') }}</x-button>
    @if (\Illuminate\Support\Facades\Route::has('orders.create'))<x-button variant="primary" href="{{ route('orders.create', ['retailer' => $r->id]) }}"><x-icon name="cart" />{{ __('retailers.new_order') }}</x-button>@endif
    @if (\Illuminate\Support\Facades\Route::has('payments.create'))<x-button href="{{ route('payments.create', ['retailer' => $r->id]) }}"><x-icon name="cash" />{{ __('retailers.collect_payment') }}</x-button>@endif
    @can('reminder.send')@if ((float) $due > 0)<x-button href="{{ route('reminders.index', ['retailer' => $r->id]) }}"><x-icon name="clock" />{{ __('reminders.remind') }}</x-button>@endif @endcan
    @if ($canUpdate)
      <x-button href="/retailers/{{ $r->id }}/edit"><x-icon name="edit" />{{ __('retailers.edit') }}</x-button>
      @if ($r->is_active)
        <x-button variant="danger" wire:click="open('deactivate')">{{ __('retailers.deactivate') }}</x-button>
      @else
        <x-button wire:click="setActive(true)" wire:loading.attr="disabled" wire:target="setActive">{{ __('retailers.reactivate') }}</x-button>
      @endif
      <x-button variant="danger" wire:click="open('delete')">{{ __('retailers.delete') }}</x-button>
    @endif
  </x-page-header>

  @if ($dialogError && $dialog === '')
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $dialogError }}</p>
  @endif

  <div class="mb-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-[14.5px]">
    @if ($r->is_active)<x-badge status="ok">{{ __('retailers.active') }}</x-badge>@else<x-badge status="neutral">{{ __('retailers.inactive') }}</x-badge>@endif
    @can('payment.view')
      @php($hand = \App\Domain\Cheques\ChequeService::pendingFor('received', $r->id))
      @if ($hand['count'])<a href="{{ route('cheques.index', ['direction' => 'received', 'q' => $r->code]) }}" class="font-semibold text-primary-ink hover:underline">{{ __('cheques.pending_line', ['n' => \App\Support\Numeric::format($hand['count']), 'amount' => \App\Support\Money::format($hand['amount'])]) }}</a>@endif
    @endcan
    <span><span class="text-text-2">{{ __('retailers.owner_name') }}:</span> {{ $r->owner_name ?: __('retailers.none') }}</span>
    <span><span class="text-text-2">{{ __('retailers.area') }}:</span> {{ $r->area?->name ?? __('retailers.none') }}</span>
    <span class="break-words"><span class="text-text-2">{{ __('retailers.address') }}:</span> {{ $r->address ?: __('retailers.none') }}</span>
  </div>

  <div class="mb-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
    <x-card :title="$advance ? __('retailers.advance_card') : __('retailers.due_card')">
      <p class="text-2xl font-semibold tnum {{ $advance ? 'text-ok' : '' }}">{{ \App\Support\Money::format(ltrim($due, '-')) }}</p>
      @if ($advance)<p class="mt-1 inline-flex items-center gap-1.5 text-[13px] font-semibold text-ok"><x-icon name="check" sm />{{ __('retailers.advance') }}</p>@endif
    </x-card>
    <x-card :title="__('retailers.credit_limit')">
      <p class="text-2xl font-semibold tnum">{{ \App\Support\Money::format($b['credit_limit'] ?? $r->credit_limit) }}</p>
    </x-card>
    <x-card :title="__('retailers.available_credit')" @class(['!border-bad' => $over])>
      <p @class(['text-2xl font-semibold tnum', 'text-bad' => $over])>{{ $signed($avail) }}</p>
      @if ($over)<p role="alert" class="mt-1 inline-flex items-start gap-1.5 text-[13px] font-semibold text-bad"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('retailers.over_limit_warning') }}</p>@endif
    </x-card>
  </div>

  <x-card :title="__('retailers.ledger_title')" flush>
    <div class="flex flex-wrap items-end gap-3 p-4 border-b border-line">
      <div>
        <label for="l-from" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('retailers.from') }}</label>
        <x-input type="date" name="l-from" wire:model.live="from" />
      </div>
      <div>
        <label for="l-to" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('retailers.to') }}</label>
        <x-input type="date" name="l-to" wire:model.live="to" />
      </div>
      <label class="flex items-center gap-3 min-h-10 cursor-pointer">
        <input type="checkbox" wire:model.live="showVoid" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <span class="text-[14px]">{{ __('retailers.show_void') }}</span>
      </label>
    </div>
    @if ($rangeBad)
      <p role="alert" class="p-5 text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ __('retailers.range_invalid') }}</p>
    @else
      <div wire:loading.class="opacity-60" wire:target="from,to,showVoid">
        <x-table :caption="__('retailers.ledger_title')" class="min-w-[760px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('retailers.date') }}</x-table.th>
              <x-table.th>{{ __('retailers.description') }}</x-table.th>
              <x-table.th right>{{ __('retailers.debit') }}</x-table.th>
              <x-table.th right>{{ __('retailers.credit') }}</x-table.th>
              <x-table.th right>{{ __('retailers.running') }}</x-table.th>
            </tr>
          </x-slot:head>
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('retailers.opening_balance') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">{{ $signed($ledger['opening']) }}</x-table.td>
          </tr>
          @forelse ($ledger['rows'] as $i => $row)
            @php($e = $row['entry'])
            @php($href = $e->sourceId !== null && \Illuminate\Support\Facades\Route::has($e->sourceType.'s.show') ? route($e->sourceType.'s.show', $e->sourceId) : null)
            <tr wire:key="led-{{ $i }}" @class(['text-muted' => $e->isVoid])>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($e->date, 'date') }}</x-table.td>
              <x-table.td class="break-words">
                @if ($href)<a href="{{ $href }}" class="text-primary-ink hover:underline">{{ __($e->description) }}</a>@else{{ __($e->description) }}@endif
                @if ($e->isVoid)<x-badge status="neutral" class="ml-1">{{ __('retailers.void') }}</x-badge>@endif
              </x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ (float) $e->debit > 0 ? \App\Support\Money::format($e->debit) : '' }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ (float) $e->credit > 0 ? \App\Support\Money::format($e->credit) : '' }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ $signed($row['running']) }}</x-table.td>
            </tr>
          @empty
            <tr><x-table.td colspan="5" class="text-text-2">{{ __('retailers.ledger_empty') }}</x-table.td></tr>
          @endforelse
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('retailers.closing_balance') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">{{ $signed($ledger['closing']) }}</x-table.td>
          </tr>
        </x-table>
      </div>
      <p class="p-4 text-[13px] text-muted border-t border-line">{{ __('retailers.ledger_hint') }}</p>
    @endif
  </x-card>

  @if ($dialog === 'deactivate')
    <x-dialog :title="__('retailers.deactivate_title', ['name' => $r->shop_name])">
      <p class="text-text-2">{{ __('retailers.deactivate_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="setActive(false)" wire:loading.attr="disabled" wire:target="setActive">{{ __('retailers.deactivate') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'delete')
    <x-dialog :title="__('retailers.delete_title', ['name' => $r->shop_name])">
      <p class="text-text-2">{{ __('retailers.delete_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('retailers.delete') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

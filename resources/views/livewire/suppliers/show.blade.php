@php
  $due = $b['due'] ?? '0.00';
  $advance = (float) $due < 0;
  $signed = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div>
  <x-page-header :title="$s->name" :subtitle="$s->code.' · '.($s->phone ? \App\Support\Numeric::format($s->phone) : __('suppliers.none'))">
    <x-button href="/suppliers"><x-icon name="chevron-down" class="rotate-90" />{{ __('suppliers.back') }}</x-button>
    @if (\Illuminate\Support\Facades\Route::has('supplier-payments.create'))<x-button variant="primary" href="{{ route('supplier-payments.create', ['supplier' => $s->id]) }}"><x-icon name="cash" />{{ __('suppliers.pay_supplier') }}</x-button>@endif
    @if ($canUpdate)
      <x-button href="/suppliers/{{ $s->id }}/edit"><x-icon name="edit" />{{ __('suppliers.edit') }}</x-button>
      @if ($s->is_active)
        <x-button variant="danger" wire:click="open('deactivate')">{{ __('suppliers.deactivate') }}</x-button>
      @else
        <x-button wire:click="setActive(true)" wire:loading.attr="disabled" wire:target="setActive">{{ __('suppliers.reactivate') }}</x-button>
      @endif
      <x-button variant="danger" wire:click="open('delete')">{{ __('suppliers.delete') }}</x-button>
    @endif
  </x-page-header>

  @if ($dialogError && $dialog === '')
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $dialogError }}</p>
  @endif

  <div class="mb-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-[14.5px]">
    @if ($s->is_active)<x-badge status="ok">{{ __('suppliers.active') }}</x-badge>@else<x-badge status="neutral">{{ __('suppliers.inactive') }}</x-badge>@endif
    @can('supplier_payment.view')
      @php($hand = \App\Domain\Cheques\ChequeService::pendingFor('issued', $s->id))
      @if ($hand['count'])<a href="{{ route('cheques.index', ['direction' => 'issued', 'q' => $s->code]) }}" class="font-semibold text-primary-ink hover:underline">{{ __('cheques.pending_line', ['n' => \App\Support\Numeric::format($hand['count']), 'amount' => \App\Support\Money::format($hand['amount'])]) }}</a>@endif
    @endcan
    <span><span class="text-text-2">{{ __('suppliers.contact_person') }}:</span> {{ $s->contact_person ?: __('suppliers.none') }}</span>
    <span class="break-words"><span class="text-text-2">{{ __('suppliers.address') }}:</span> {{ $s->address ?: __('suppliers.none') }}</span>
  </div>
  <div class="mb-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
    <x-card :title="$advance ? __('suppliers.advance_card') : __('suppliers.due_card')">
      <p class="text-2xl font-semibold tnum {{ $advance ? 'text-ok' : '' }}">{{ \App\Support\Money::format(ltrim($due, '-')) }}</p>
      @if ($advance)<p class="mt-1 inline-flex items-center gap-1.5 text-[13px] font-semibold text-ok"><x-icon name="check" sm />{{ __('suppliers.advance') }}</p>@elseif ((float) $due > 0)<p class="mt-1 inline-flex items-center gap-1.5 text-[13px] font-semibold text-text-2"><x-icon name="in" sm />{{ __('suppliers.payable') }}</p>@endif
    </x-card>
    <x-card :title="__('suppliers.total_purchased')">
      <p class="text-2xl font-semibold tnum">{{ \App\Support\Money::format($b['purchased'] ?? '0.00') }}</p>
    </x-card>
    <x-card :title="__('suppliers.total_paid')">
      <p class="text-2xl font-semibold tnum">{{ \App\Support\Money::format($b['paid'] ?? '0.00') }}</p>
    </x-card>
  </div>

  <x-card :title="__('suppliers.ledger_title')" flush>
    <div class="flex flex-wrap items-end gap-3 p-4 border-b border-line">
      <div>
        <label for="l-from" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('suppliers.from') }}</label>
        <x-input type="date" name="l-from" wire:model.live="from" />
      </div>
      <div>
        <label for="l-to" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('suppliers.to') }}</label>
        <x-input type="date" name="l-to" wire:model.live="to" />
      </div>
      <label class="flex items-center gap-3 min-h-10 cursor-pointer">
        <input type="checkbox" wire:model.live="showVoid" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        <span class="text-[14px]">{{ __('suppliers.show_void') }}</span>
      </label>
    </div>
    @if ($rangeBad)
      <p role="alert" class="p-5 text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ __('suppliers.range_invalid') }}</p>
    @else
      <div wire:loading.class="opacity-60" wire:target="from,to,showVoid">
        <x-table :caption="__('suppliers.ledger_title')" class="min-w-[760px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('suppliers.date') }}</x-table.th>
              <x-table.th>{{ __('suppliers.description') }}</x-table.th>
              <x-table.th right>{{ __('suppliers.debit') }}</x-table.th>
              <x-table.th right>{{ __('suppliers.credit') }}</x-table.th>
              <x-table.th right>{{ __('suppliers.running') }}</x-table.th>
            </tr>
          </x-slot:head>
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('suppliers.opening_balance') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">{{ $signed($ledger['opening']) }}</x-table.td>
          </tr>
          @forelse ($ledger['rows'] as $i => $row)
            @php($e = $row['entry'])
            @php($href = $e->sourceId !== null && \Illuminate\Support\Facades\Route::has(str_replace('_', '-', $e->sourceType).'s.show') ? route(str_replace('_', '-', $e->sourceType).'s.show', $e->sourceId) : null)
            <tr wire:key="led-{{ $i }}" @class(['text-muted' => $e->isVoid])>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($e->date, 'date') }}</x-table.td>
              <x-table.td class="break-words">
                @if ($href)<a href="{{ $href }}" class="text-primary-ink hover:underline">{{ __($e->description) }}</a>@else{{ __($e->description) }}@endif
                @if ($e->isVoid)<x-badge status="neutral" class="ml-1">{{ __('suppliers.void') }}</x-badge>@endif
              </x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ (float) $e->debit > 0 ? \App\Support\Money::format($e->debit) : '' }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ (float) $e->credit > 0 ? \App\Support\Money::format($e->credit) : '' }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">{{ $signed($row['running']) }}</x-table.td>
            </tr>
          @empty
            <tr><x-table.td colspan="5" class="text-text-2">{{ __('suppliers.ledger_empty') }}</x-table.td></tr>
          @endforelse
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('suppliers.closing_balance') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">{{ $signed($ledger['closing']) }}</x-table.td>
          </tr>
        </x-table>
      </div>
      <p class="p-4 text-[13px] text-muted border-t border-line">{{ __('suppliers.ledger_hint') }}</p>
    @endif
  </x-card>

  @if ($dialog === 'deactivate')
    <x-dialog :title="__('suppliers.deactivate_title', ['name' => $s->name])">
      <p class="text-text-2">{{ __('suppliers.deactivate_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="setActive(false)" wire:loading.attr="disabled" wire:target="setActive">{{ __('suppliers.deactivate') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'delete')
    <x-dialog :title="__('suppliers.delete_title', ['name' => $s->name])">
      <p class="text-text-2">{{ __('suppliers.delete_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('suppliers.delete') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

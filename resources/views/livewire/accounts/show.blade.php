@php
  $bal = (string) $b['balance'];
  $neg = (float) $bal < 0;
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div>
  <x-page-header :title="$a->name" :subtitle="($a->type === 'cash' ? __('accounts.type_cash') : __('accounts.type_bank')).($a->bank_name ? ' · '.$a->bank_name : '').($a->account_no ? ' · '.\App\Support\Numeric::format($a->account_no) : '')">
    <x-button href="/accounts"><x-icon name="chevron-down" class="rotate-90" />{{ __('accounts.back') }}</x-button>
    @if ($canTransfer)<x-button href="/accounts/transfers"><x-icon name="rows" />{{ __('accounts.transfers') }}</x-button>@endif
    @if ($canManage)
      <x-button href="/accounts/{{ $a->id }}/edit"><x-icon name="edit" />{{ __('accounts.edit') }}</x-button>
      @if (! $a->is_default && $a->type !== 'cash')
        @if ($a->is_active)
          <x-button variant="danger" wire:click="open">{{ __('accounts.deactivate') }}</x-button>
        @else
          <x-button wire:click="setActive(true)" wire:loading.attr="disabled" wire:target="setActive">{{ __('accounts.reactivate') }}</x-button>
        @endif
      @endif
    @endif
  </x-page-header>

  @if ($dialogError && $dialog === '')
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $dialogError }}</p>
  @endif

  <div class="mb-5 flex flex-wrap items-center gap-x-6 gap-y-2">
    @if ($a->is_active)<x-badge status="ok">{{ __('accounts.active') }}</x-badge>@else<x-badge status="neutral">{{ __('accounts.inactive') }}</x-badge>@endif
    @if ($a->is_default)<x-badge status="info">{{ __('accounts.default') }}</x-badge>@endif
  </div>
  <div class="mb-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
    <x-card :title="__('accounts.balance')">
      <p class="text-2xl font-semibold tnum {{ $neg ? 'text-bad' : '' }}">{{ $money($bal) }}</p>
      @if ($neg)<p class="mt-1 inline-flex items-center gap-1.5 text-[13px] font-semibold text-bad"><x-icon name="alert" sm />{{ __('accounts.negative') }}</p>@endif
    </x-card>
    <x-card :title="__('accounts.in')"><p class="text-2xl font-semibold tnum">{{ \App\Support\Money::format($b['in']) }}</p></x-card>
    <x-card :title="__('accounts.out')"><p class="text-2xl font-semibold tnum">{{ \App\Support\Money::format($b['out']) }}</p></x-card>
  </div>

  <x-card :title="__('accounts.history_title')" flush>
    <div class="flex flex-wrap items-end gap-3 p-4 border-b border-line">
      <div>
        <label for="h-from" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('accounts.from') }}</label>
        <x-input type="date" name="h-from" wire:model.live="from" />
      </div>
      <div>
        <label for="h-to" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('accounts.to') }}</label>
        <x-input type="date" name="h-to" wire:model.live="to" />
      </div>
    </div>
    @if ($rangeBad)
      <p role="alert" class="p-5 text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ __('accounts.range_invalid') }}</p>
    @else
      <div wire:loading.class="opacity-60" wire:target="from,to">
        <x-table :caption="__('accounts.history_title')" class="min-w-[760px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('accounts.date') }}</x-table.th>
              <x-table.th>{{ __('accounts.description') }}</x-table.th>
              <x-table.th right>{{ __('accounts.in') }}</x-table.th>
              <x-table.th right>{{ __('accounts.out') }}</x-table.th>
              <x-table.th right>{{ __('accounts.running') }}</x-table.th>
            </tr>
          </x-slot:head>
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('accounts.opening_balance') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap tnum">{{ $money($history['opening']) }}</x-table.td>
          </tr>
          @forelse ($history['rows'] as $i => $row)
            @php($e = $row['entry'])
            @php($href = $e->url && (! $e->permission || auth()->user()->can($e->permission)) ? $e->url : null)
            <tr wire:key="his-{{ $i }}" @class(['text-muted' => $e->isVoid])>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($e->date, 'date') }}</x-table.td>
              <x-table.td class="break-words">
                @if ($href)<a href="{{ $href }}" class="text-primary-ink hover:underline">{{ __($e->description) }}</a>@else{{ __($e->description) }}@endif
                @if ($e->isVoid)<x-badge status="neutral" class="ml-1">{{ __('accounts.void') }}</x-badge>@endif
              </x-table.td>
              <x-table.td right class="whitespace-nowrap tnum">{{ (float) $e->in > 0 ? \App\Support\Money::format($e->in) : '' }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum">{{ (float) $e->out > 0 ? \App\Support\Money::format($e->out) : '' }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum">{{ $money($row['running']) }}</x-table.td>
            </tr>
          @empty
            <tr><x-table.td colspan="5" class="text-text-2">{{ __('accounts.history_empty') }}</x-table.td></tr>
          @endforelse
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('accounts.closing_balance') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">
              <span class="tnum {{ (float) $history['closing'] < 0 ? 'text-bad' : '' }}">{{ $money($history['closing']) }}</span>
              @if ((float) $history['closing'] < 0)<span class="flex items-center justify-end gap-1 text-xs text-bad"><x-icon name="alert" sm />{{ __('accounts.negative') }}</span>@endif
            </x-table.td>
          </tr>
        </x-table>
      </div>
      <p class="p-4 text-[13px] text-muted border-t border-line">{{ __('accounts.history_hint') }}</p>
    @endif
  </x-card>

  @if ($dialog === 'deactivate')
    <x-dialog :title="__('accounts.deactivate_title', ['name' => $a->name])">
      <p class="text-text-2">{{ __('accounts.deactivate_text') }}</p>
      @if ((float) $bal != 0)<p role="status" class="mt-3 flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('accounts.inactive_warn', ['balance' => $money($bal)]) }}</p>@endif
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="setActive(false)" wire:loading.attr="disabled" wire:target="setActive">{{ __('accounts.deactivate') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

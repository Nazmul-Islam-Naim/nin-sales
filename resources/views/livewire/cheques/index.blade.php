{{-- spec: 033-mobile-banking-and-cheques --}}
@php
  $money = fn ($v) => \App\Support\Money::format($v);
  $day = fn ($v) => \App\Support\Numeric::format($v, 'date');
  $n = fn ($v) => \App\Support\Numeric::format($v);
  $badge = ['pending' => 'warn', 'cleared' => 'ok', 'bounced' => 'bad', 'cancelled' => 'neutral'];
  $pill = 'min-h-10 rounded-full border px-4 text-[14px] font-semibold focus-visible:outline-none focus-visible:shadow-[var(--ring)]';
@endphp
<div>
  <x-page-header :title="__('cheques.title')" :subtitle="__('cheques.subtitle')">
    @if ($canCreate)<x-button variant="primary" href="{{ route('cheques.create', ['direction' => $direction]) }}"><x-icon name="plus" />{{ __('cheques.create') }}</x-button>@endif
  </x-page-header>
  @if ($errors->has('form'))<p role="alert" class="mb-4 flex items-start gap-2 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif

  @if (count($directions) > 1)
    <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="{{ __('cheques.direction_label') }}">
      @foreach ($directions as $d)
        <button type="button" wire:click="show('{{ $d }}', 'pending')" aria-pressed="{{ $direction === $d ? 'true' : 'false' }}" @class([$pill, 'border-primary bg-primary-soft text-primary-ink' => $direction === $d, 'border-line-strong text-text-2 hover:bg-surface-2' => $direction !== $d])>{{ __('cheques.direction.'.$d) }}</button>
      @endforeach
    </div>
  @endif

  <dl class="mb-5 grid gap-4 sm:grid-cols-2">
    @foreach ([['pending_total', 'count', 'amount'], ['due_total', 'due_count', 'due_amount']] as [$label, $c, $a])
      <div class="rounded-md border border-line bg-surface p-4" data-total="{{ $label }}"><dt class="text-[13px] text-text-2">{{ __('cheques.'.$label) }}</dt><dd class="tnum mt-1 text-xl font-semibold">{{ $money($totals[$a]) }} <span class="text-[14px] font-normal text-text-2">· {{ __('cheques.count', ['n' => $n($totals[$c])]) }}</span></dd></div>
    @endforeach
  </dl>

  <x-card flush>
    <div class="grid gap-3 border-b border-line p-4">
      <div><label for="cq-q" class="sr-only">{{ __('cheques.search') }}</label><x-input name="cq-q" wire:model.live.debounce.300ms="q" :placeholder="__('cheques.search')" autocomplete="off" /></div>
      <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('cheques.state_label') }}">
        @foreach ([...\App\Models\Cheque::STATES, ''] as $s)
          <button type="button" wire:click="show('{{ $direction }}', '{{ $s ?: 'all' }}')" aria-pressed="{{ $current === $s ? 'true' : 'false' }}" @class([$pill, 'border-primary bg-primary-soft text-primary-ink' => $current === $s, 'border-line-strong text-text-2 hover:bg-surface-2' => $current !== $s])>{{ __('cheques.state.'.($s ?: 'all')) }}</button>
        @endforeach
      </div>
    </div>

    @if ($rows->isEmpty())
      <x-empty-state icon="card" :title="__('cheques.empty')" />
    @else
      <ul class="divide-y divide-line" wire:loading.class="opacity-60" wire:target="q,show">
        @foreach ($rows as $c)
          <li wire:key="c-{{ $c->id }}" class="p-4 sm:p-5" data-cheque="{{ $c->cheque_no }}">
            <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
              <div class="min-w-0">
                <p class="break-words font-semibold">{{ $c->partyName() }} <span class="tnum text-[13px] font-normal text-text-2">{{ $c->isReceived() ? $c->retailer?->code : $c->supplier?->code }}</span></p>
                <p class="break-words text-[14px] text-text-2"><span class="tnum">{{ $c->cheque_no }}</span> · {{ $c->bank_name }}</p>
              </div>
              <div class="text-right">
                <p class="tnum text-lg font-semibold">{{ $money($c->amount) }}</p>
                <x-badge :status="$badge[$c->status]">{{ __('cheques.state.'.$c->status) }}</x-badge>
              </div>
            </div>
            <p @class(['mt-2 text-[14px]', 'font-semibold text-warn' => $c->isDue(), 'text-text-2' => ! $c->isDue()])>{{ __('cheques.cheque_date') }}: {{ $day($c->cheque_date) }}@if ($c->isDue()) · {{ __('cheques.date_come') }}@endif</p>
            @if ($c->status === 'cleared')
              <p class="mt-1 text-[14px] text-text-2">{{ __('cheques.cleared_line', ['date' => $day($c->cleared_on), 'account' => $c->account->name ?? '—', 'no' => $c->payment->payment_no ?? $c->supplierPayment->payment_no ?? '—']) }}</p>
            @endif
            @if ($c->reason)<p class="mt-1 break-words text-[14px]"><span class="text-text-2">{{ __('payments.fields.reason') }}:</span> {{ $c->reason }}</p>@endif
            @if ($c->note)<p class="mt-1 break-words text-[14px]"><span class="text-text-2">{{ __('cheques.note') }}:</span> {{ $c->note }}</p>@endif
            <p class="mt-1 text-[13px] text-text-2">{{ __('cheques.by', ['name' => $c->decider->name ?? $c->creator->name ?? '—', 'time' => \App\Support\Numeric::format($c->decided_at ?? $c->created_at, 'datetime')]) }}</p>
            @if ($canCreate)
              <div class="mt-3 flex flex-wrap gap-2">
                @if ($c->status === 'pending')
                  @if ($c->isDue())<x-button variant="primary" wire:click="open('clear', {{ $c->id }})"><x-icon name="check" />{{ __('cheques.clear') }}</x-button>@endif
                  <x-button wire:click="open('bounce', {{ $c->id }})">{{ __('cheques.bounce') }}</x-button>
                  <x-button wire:click="open('cancel', {{ $c->id }})">{{ __('cheques.cancel') }}</x-button>
                @elseif ($c->status === 'bounced')
                  <x-button wire:click="depositAgain({{ $c->id }})" wire:loading.attr="disabled">{{ __('cheques.deposit_again') }}</x-button>
                  <x-button wire:click="open('cancel', {{ $c->id }})">{{ __('cheques.cancel') }}</x-button>
                @elseif ($c->status === 'cleared' && $canReverse)
                  <x-button wire:click="open('bounce', {{ $c->id }})">{{ __('cheques.bounce_late') }}</x-button>
                @endif
              </div>
            @endif
          </li>
        @endforeach
      </ul>
      @if ($rows->hasPages())<div class="border-t border-line p-4">{{ $rows->links() }}</div>@endif
    @endif
  </x-card>

  @if ($cheque)
    <x-dialog :title="__('cheques.dialog.'.$dialog, ['no' => $cheque->cheque_no])">
      <p class="font-semibold">{{ $cheque->partyName() }} · <span class="tnum">{{ $money($cheque->amount) }}</span></p>
      <p class="mt-2 text-text-2">{{ __('cheques.text.'.($dialog === 'clear' ? 'clear_'.$cheque->direction : ($dialog === 'bounce' && $cheque->status === 'cleared' ? 'bounce_late' : $dialog))) }}</p>
      @if ($dialog === 'clear')
        <x-field :label="__('cheques.clear_account')" name="accountId" :error="$errors->first('accountId')" class="mt-4" required>
          <x-select name="accountId" wire:model="accountId" :error="$errors->first('accountId')">
            <option value="">{{ __('cheques.pick_bank') }}</option>
            @foreach ($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('cheques.cleared_on')" name="date" :error="$errors->first('date')" class="!mb-0" required>
          <x-input type="date" name="date" wire:model="date" min="{{ $cheque->cheque_date->toDateString() }}" max="{{ today()->toDateString() }}" :error="$errors->first('date')" />
        </x-field>
      @else
        <x-field :label="__('payments.fields.reason')" name="reason" :error="$errors->first('reason')" class="mt-4 !mb-0" required>
          <x-input name="reason" wire:model="reason" wire:keydown.enter="confirm" maxlength="255" autocomplete="off" :error="$errors->first('reason')" />
        </x-field>
      @endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('cheques.back') }}</x-button>
        <x-button :variant="$dialog === 'clear' ? 'primary' : 'danger'" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm">{{ __('cheques.'.$dialog) }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

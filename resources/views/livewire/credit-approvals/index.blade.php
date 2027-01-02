{{-- spec: 031-credit-approval --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $time = fn ($t) => \App\Support\Numeric::format($t, 'datetime');
  $badge = ['pending' => 'warn', 'approved' => 'info', 'used' => 'ok', 'rejected' => 'bad', 'expired' => 'neutral', 'cancelled' => 'neutral'];
@endphp
<div wire:poll.10s.visible>
  <x-page-header :title="__('credit.title')" :subtitle="__($canApprove ? 'credit.subtitle' : 'credit.subtitle_own')" />
  @if ($errors->has('form'))<p role="alert" class="mb-4 flex items-start gap-2 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif

  <x-card flush>
    <div class="flex flex-wrap gap-2 border-b border-line p-4" role="group" aria-label="{{ __('credit.state_label') }}">
      @foreach ([...\App\Models\CreditApproval::STATES, 'all'] as $s)
        <button type="button" wire:click="show('{{ $s }}')" aria-pressed="{{ $state === $s ? 'true' : 'false' }}"
          @class(['min-h-10 rounded-full border px-4 text-[14px] font-semibold focus-visible:outline-none focus-visible:shadow-[var(--ring)]', 'border-primary bg-primary-soft text-primary-ink' => $state === $s, 'border-line-strong text-text-2 hover:bg-surface-2' => $state !== $s])>{{ $s === 'all' ? __('credit.all') : __('credit.state.'.$s) }}</button>
      @endforeach
    </div>

    @if ($rows->isEmpty())
      <x-empty-state icon="check" :title="__($state === 'pending' ? 'credit.empty' : 'credit.empty_state')" />
    @else
      <ul class="divide-y divide-line">
        @foreach ($rows as $a)
          @php($st = $a->state())
          <li wire:key="a-{{ $a->id }}" class="p-4 sm:p-5" data-approval-row="{{ $a->id }}">
            <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
              <div class="min-w-0">
                <p class="break-words font-semibold">{{ $a->retailer->shop_name }} <span class="tnum text-[13px] font-normal text-text-2">{{ $a->retailer->code }}</span></p>
                <p class="text-[13px] text-text-2">{{ __('credit.requested', ['name' => $a->requester->name ?? '—', 'time' => $time($a->created_at)]) }}</p>
              </div>
              <x-badge :status="$badge[$st]">{{ __('credit.state.'.$st) }}</x-badge>
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 text-[14.5px] sm:grid-cols-3 lg:grid-cols-5">
              @foreach ([['credit_amount', $a->credit_amount, 'font-semibold'], ['due_before', $a->due_before, ''], ['limit', $a->credit_limit, ''], ['due_after', $a->due_after, 'font-semibold'], ['over_by', bcsub($a->due_after, $a->credit_limit, 2), 'font-semibold text-bad']] as [$k, $v, $cls])
                <div><dt class="text-[13px] text-text-2">{{ __("credit.$k") }}</dt><dd class="tnum {{ $cls }}">{{ $money($v) }}</dd></div>
              @endforeach
            </dl>
            @if ($a->note)<p class="mt-3 break-words text-[14px]"><span class="text-text-2">{{ __('credit.note') }}:</span> {{ $a->note }}</p>@endif
            @if ($a->decided_at)
              <p class="mt-2 break-words text-[13px] text-text-2">{{ __('credit.decided', ['name' => $a->decider->name ?? '—', 'time' => $time($a->decided_at)]) }}@if ($a->decision_note) · {{ __('credit.reason') }}: {{ $a->decision_note }}@endif
                @if ($a->invoice) · @if ($canInvoice)<a href="/invoices/{{ $a->invoice->invoice_no }}" class="tnum font-semibold text-primary-ink hover:underline">{{ $a->invoice->invoice_no }}</a>@else<span class="tnum">{{ $a->invoice->invoice_no }}</span>@endif @endif</p>
            @endif
            @if ($canApprove && $st === 'pending')
              <div class="mt-4 flex flex-wrap gap-2">
                <x-button variant="primary" wire:click="approve({{ $a->id }})" wire:loading.attr="disabled"><x-icon name="check" />{{ __('credit.approve') }}</x-button>
                <x-button wire:click="openReject({{ $a->id }})"><x-icon name="x" />{{ __('credit.reject') }}</x-button>
              </div>
            @endif
          </li>
        @endforeach
      </ul>
      @if ($rows->hasPages())<div class="border-t border-line p-4">{{ $rows->links() }}</div>@endif
    @endif
  </x-card>

  @if ($rejecting)
    <x-dialog :title="__('credit.reject_title')">
      <p class="text-text-2">{{ __('credit.reject_text') }}</p>
      <x-field :label="__('credit.reason')" name="reason" :error="$errors->first('reason')" class="mt-4 !mb-0" required>
        <x-input name="reason" wire:model="reason" wire:keydown.enter="reject" maxlength="255" autocomplete="off" :error="$errors->first('reason')" />
      </x-field>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('credit.back') }}</x-button>
        <x-button variant="danger" wire:click="reject" wire:loading.attr="disabled" wire:target="reject">{{ __('credit.reject') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

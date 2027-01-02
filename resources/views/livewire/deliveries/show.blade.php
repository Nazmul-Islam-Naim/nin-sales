{{-- spec: 019-delivery-and-trips · $money is null for a driver --}}
<div>
  <x-page-header :title="$d->invoiceNo" :subtitle="$d->shopName">
    <x-button href="/deliveries"><x-icon name="chevron-down" class="rotate-90" />{{ __('deliveries.actions.back') }}</x-button>
    @if ($canEdit)<x-button wire:click="open('edit')"><x-icon name="edit" />{{ __('deliveries.actions.edit') }}</x-button>@endif
    @if ($canCancel)<x-button variant="danger" wire:click="open('cancel')">{{ __('deliveries.actions.cancel_delivery') }}</x-button>@endif
  </x-page-header>

  @if ($saved)<p role="status" class="mb-4 rounded-md border border-ok bg-ok-soft text-ok px-4 py-3 flex items-start gap-2"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('deliveries.toast.created') }}</p>@endif
  @if ($dialog === '')@include('livewire.deliveries._error')@endif

  <x-card :title="__('deliveries.fields.status')" class="mb-5">
    <x-delivery-status :status="$d->status" />
    @if ($d->status === 'cancelled')<p class="mt-2 break-words">{{ __('deliveries.fields.reason') }}: {{ $cancelReason }}</p>@endif
    @if ($d->deliveredAt)<p class="mt-2 text-text-2">{{ __('deliveries.fields.delivered_at') }}: {{ \App\Support\Numeric::format($d->deliveredAt, 'datetime') }}</p>@endif
    @if ($moves)
      <div class="mt-4 flex flex-col-reverse sm:flex-row flex-wrap gap-3">
        @foreach ($moves as $to)
          @php($forward = \App\Domain\Deliveries\DeliveryStateMachine::next($d->method, $d->status) === $to)
          <x-button :variant="$forward ? 'primary' : 'secondary'" class="min-h-12" wire:click="move('{{ $to }}')" wire:loading.attr="disabled" wire:target="move">{{ __($forward ? 'deliveries.actions.mark' : 'deliveries.actions.back_to', ['status' => __('deliveries.status.'.$to)]) }}</x-button>
        @endforeach
      </div>
    @endif
  </x-card>

  <div class="grid gap-5 lg:grid-cols-2 mb-5">
    <x-card :title="__('deliveries.fields.retailer')">
      <p class="font-semibold break-words">{{ $d->shopName }}</p>
      <p class="break-words">{{ $d->address ?: '—' }}{{ $d->area ? ' · '.$d->area : '' }}</p>
      @if ($d->phone)<p class="mt-2"><a href="tel:{{ $d->phone }}" class="inline-flex items-center min-h-11 text-primary-ink font-semibold tnum hover:underline">{{ $d->phone }}</a></p>@endif
    </x-card>
    <x-card :title="__('deliveries.title.header')">
      <dl class="grid gap-3 sm:grid-cols-2 text-[14.5px]">
        <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.method') }}</dt><dd>{{ __('deliveries.method.'.$d->method) }}</dd></div>
        @if ($d->method === 'own')<div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.trip') }}</dt><dd class="tnum">@if ($d->tripNo && $canTrip)<a href="/trips/{{ $d->tripNo }}" class="text-primary-ink font-semibold hover:underline">{{ $d->tripNo }}</a>@else{{ $d->tripNo ?: __('deliveries.hints.no_trip') }}@endif</dd></div>@endif
        @if ($money)
          <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.invoice_total') }}</dt><dd class="tnum"><a href="/invoices/{{ $d->invoiceNo }}" class="text-primary-ink font-semibold hover:underline">{{ \App\Support\Money::format($money['invoice_total']) }}</a></dd></div>
          @if ($money['courier'])
            <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.courier_name') }}</dt><dd class="break-words">{{ $money['courier']['name'] }}</dd></div>
            <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.tracking_no') }}</dt><dd class="tnum break-words">{{ $money['courier']['tracking'] ?: '—' }}</dd></div>
            <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.courier_fee') }}</dt><dd class="tnum">{{ \App\Support\Money::format($money['courier']['fee']) }}
              @if ($money['expense_no'])<a href="/expenses/{{ $money['expense_no'] }}" class="block text-primary-ink hover:underline">{{ $money['expense_no'] }}</a>@endif</dd></div>
          @endif
        @endif
        <div class="sm:col-span-2"><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.note') }}</dt><dd class="break-words">{{ $d->note ?: '—' }}</dd></div>
      </dl>
      @if ($canExpense)<x-button class="mt-4" wire:click="open('expense')"><x-icon name="card" />{{ __('deliveries.actions.add_expense') }}</x-button>@endif
    </x-card>
  </div>

  <div class="grid gap-5 lg:grid-cols-2">
    <x-card :title="__('deliveries.title.items')">
      <ul class="divide-y divide-line">@foreach ($d->items as $i)<li class="flex justify-between gap-3 py-2"><span class="break-words min-w-0">{{ $i['name'] }}</span><span class="tnum font-semibold whitespace-nowrap">{{ \App\Support\Numeric::format($i['quantity']) }} {{ $i['unit'] }}</span></li>@endforeach</ul>
    </x-card>
    <x-card :title="__('deliveries.title.history')">
      <ol class="divide-y divide-line">@foreach ($logs as $l)<li class="py-2 flex flex-wrap items-center justify-between gap-2"><x-delivery-status :status="$l->to_status" /><span class="text-[13px] text-text-2">{{ $l->user->name ?? '' }} · {{ \App\Support\Numeric::format($l->changed_at, 'datetime') }}</span></li>@endforeach</ol>
    </x-card>
  </div>

  @if ($dialog === 'cancel')
    <x-dialog :title="__('deliveries.actions.cancel_delivery')">
      @include('livewire.deliveries._error')
      <p class="text-text-2">{{ __('deliveries.hints.cancel') }}</p>
      <x-field :label="__('deliveries.fields.reason')" name="reason" class="mt-4 !mb-0" :error="$errors->first('reason')" required><x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" :error="$errors->first('reason')" /></x-field>
      <x-slot:footer><x-button wire:click="closeDialog">{{ __('deliveries.actions.close') }}</x-button><x-button variant="danger" wire:click="confirmCancel" wire:loading.attr="disabled">{{ __('deliveries.actions.cancel_delivery') }}</x-button></x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'edit')
    <x-dialog :title="__('deliveries.actions.edit')">
      @include('livewire.deliveries._error')
      @include('livewire.deliveries._details')
      <x-slot:footer><x-button wire:click="closeDialog">{{ __('deliveries.actions.close') }}</x-button><x-button variant="primary" wire:click="saveDetails" wire:loading.attr="disabled">{{ __('deliveries.actions.save') }}</x-button></x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'expense')
    <x-dialog :title="__('deliveries.actions.add_expense')">
      @include('livewire.deliveries._error')
      <p class="mb-4">{{ __('deliveries.hints.expense', ['amount' => \App\Support\Money::format($money['courier']['fee'])]) }}</p>
      <x-field :label="__('deliveries.fields.account')" name="accountId" class="!mb-0" required><x-select name="accountId" wire:model="accountId">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</x-select></x-field>
      <x-slot:footer><x-button wire:click="closeDialog">{{ __('deliveries.actions.close') }}</x-button><x-button variant="primary" wire:click="addExpense" wire:loading.attr="disabled">{{ __('deliveries.actions.add_expense') }}</x-button></x-slot:footer>
    </x-dialog>
  @endif
</div>

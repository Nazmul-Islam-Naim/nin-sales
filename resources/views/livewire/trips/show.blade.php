{{-- spec: 019-delivery-and-trips --}}
<div>
  <x-page-header :title="$trip->trip_no" :subtitle="\App\Support\Numeric::format($trip->trip_date, 'date')">
    <x-button href="/trips"><x-icon name="chevron-down" class="rotate-90" />{{ __('deliveries.actions.back_trips') }}</x-button>
    <x-button href="/trips/{{ $trip->trip_no }}/print" target="_blank" rel="noopener"><x-icon name="doc" />{{ __('deliveries.actions.print') }}</x-button>
    @if ($canRun && $trip->status === 'planned')<x-button variant="primary" class="min-h-12" wire:click="start" wire:loading.attr="disabled"><x-icon name="truck" />{{ __('deliveries.actions.start') }}</x-button>@endif
    @if ($canRun && $trip->status === 'on_the_way')<x-button variant="primary" class="min-h-12" wire:click="complete" wire:loading.attr="disabled"><x-icon name="check" />{{ __('deliveries.actions.complete') }}</x-button>@endif
  </x-page-header>
  @include('livewire.deliveries._error')
  <x-card class="mb-5">
    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 text-[14.5px]">
      <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.status') }}</dt><dd><x-delivery-status :status="$trip->status" /></dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.driver') }}</dt><dd class="break-words">{{ $trip->driverLabel() }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.vehicle') }}</dt><dd class="break-words">{{ trim($trip->vehicle_name.' '.$trip->vehicle_no) ?: '—' }}</dd></div>
      <div><dt class="text-text-2 text-[13px]">{{ __('deliveries.fields.note') }}</dt><dd class="break-words">{{ $trip->note ?: '—' }}</dd></div>
    </dl>
  </x-card>
  <x-card :title="__('deliveries.title.index')" class="mb-5">
    @if (! $rows)<p class="text-text-2">{{ __('deliveries.errors.trip_empty') }}</p>@endif
    <ol class="divide-y divide-line">
      @foreach ($rows as $r)
        <li wire:key="r-{{ $r->id }}" class="py-4 flex flex-wrap items-start gap-3">
          <div class="min-w-0 flex-1 basis-64 break-words">
            <p>@if ($canOpen)<a href="/deliveries/{{ $r->id }}" class="inline-flex items-center min-h-11 sm:min-h-0 font-semibold text-primary-ink hover:underline">{{ $r->shopName }}</a>@else<span class="font-semibold">{{ $r->shopName }}</span>@endif <span class="text-[13px] text-muted tnum">{{ $r->invoiceNo }}</span></p>
            <p class="text-text-2">{{ $r->address }}{{ $r->area ? ' · '.$r->area : '' }}</p>
            <p class="text-[13.5px]">{{ $r->itemsSummary() }}</p>
          </div>
          <x-delivery-status :status="$r->status" />
          @if ($canPlan)<x-button variant="ghost" wire:click="removeDelivery({{ $r->id }})" aria-label="{{ __('deliveries.actions.remove') }}: {{ $r->invoiceNo }}"><x-icon name="x" /></x-button>@endif
        </li>
      @endforeach
    </ol>
    @if ($canPlan && ! $adding)<x-button wire:click="$set('adding', true)"><x-icon name="plus" />{{ __('deliveries.actions.add_deliveries') }}</x-button>@endif
  </x-card>
  @if ($canPlan && $adding)
    <x-card :title="__('deliveries.title.pick')">
      @include('livewire.trips._picker')
      <div class="mt-4 flex gap-3">@if ($options)<x-button variant="primary" wire:click="addPicked">{{ __('deliveries.actions.add_deliveries') }}</x-button>@endif<x-button wire:click="$set('adding', false)">{{ __('deliveries.actions.close') }}</x-button></div>
    </x-card>
  @endif
</div>

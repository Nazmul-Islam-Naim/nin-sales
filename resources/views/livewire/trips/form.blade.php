{{-- spec: 019-delivery-and-trips --}}
<div>
  <x-page-header :title="__('deliveries.title.trip_create')" :subtitle="__('deliveries.subtitle.trip_create')">
    <x-button href="/trips"><x-icon name="chevron-down" class="rotate-90" />{{ __('deliveries.actions.back_trips') }}</x-button>
  </x-page-header>
  <form wire:submit.prevent="save" novalidate>
    @include('livewire.deliveries._error')
    <x-card class="mb-5">
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('deliveries.fields.date')" name="date" :error="$errors->first('date')" required><x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" /></x-field>
        <x-field :label="__('deliveries.fields.driver')" name="driverUserId" :error="$errors->first('driverUserId')"><x-select name="driverUserId" wire:model.live="driverUserId" :error="$errors->first('driverUserId')"><option value="">{{ __('deliveries.fields.driver_typed') }}</option>@foreach ($drivers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select></x-field>
        @if ($driverUserId === '')<x-field :label="__('deliveries.fields.driver_name')" name="driverName" :error="$errors->first('driverName')" required><x-input name="driverName" wire:model="driverName" maxlength="100" autocomplete="off" :error="$errors->first('driverName')" /></x-field>@endif
        <x-field :label="__('deliveries.fields.vehicle_name')" name="vehicleName" :error="$errors->first('vehicleName')"><x-input name="vehicleName" wire:model="vehicleName" maxlength="60" autocomplete="off" /></x-field>
        <x-field :label="__('deliveries.fields.vehicle_no')" name="vehicleNo" :error="$errors->first('vehicleNo')"><x-input name="vehicleNo" wire:model="vehicleNo" maxlength="30" autocomplete="off" class="tnum" /></x-field>
        <x-field :label="__('deliveries.fields.note')" name="note" :error="$errors->first('note')"><x-input name="note" wire:model="note" maxlength="255" autocomplete="off" /></x-field>
      </div>
    </x-card>
    <x-card :title="__('deliveries.title.pick')" class="mb-5">@include('livewire.trips._picker')</x-card>
    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('deliveries.actions.save_trip') }}</x-button>
  </form>
</div>

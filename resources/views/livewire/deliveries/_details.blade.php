<x-field :label="__('deliveries.fields.method')" name="method" :error="$errors->first('method')" required>
  <x-select name="method" wire:model.live="method">@foreach (\App\Domain\Deliveries\DeliveryService::METHODS as $m)<option value="{{ $m }}">{{ __('deliveries.method.'.$m) }}</option>@endforeach</x-select>
</x-field>
@if ($method === 'courier')
  <x-field :label="__('deliveries.fields.courier_name')" name="courierName" :error="$errors->first('courierName')" required><x-input name="courierName" wire:model="courierName" maxlength="100" autocomplete="off" :error="$errors->first('courierName')" /></x-field>
  <x-field :label="__('deliveries.fields.tracking_no')" name="trackingNo" :error="$errors->first('trackingNo')"><x-input name="trackingNo" wire:model="trackingNo" maxlength="60" autocomplete="off" class="tnum" :error="$errors->first('trackingNo')" /></x-field>
  <x-field :label="__('deliveries.fields.courier_fee')" name="courierFee" :error="$errors->first('courierFee')"><x-input name="courierFee" wire:model="courierFee" inputmode="decimal" autocomplete="off" class="tnum text-right" :error="$errors->first('courierFee')" /></x-field>
@endif
<x-field :label="__('deliveries.fields.note')" name="note" :error="$errors->first('note')"><x-input name="note" wire:model="note" maxlength="255" autocomplete="off" :error="$errors->first('note')" /></x-field>

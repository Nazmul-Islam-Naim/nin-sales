{{-- spec: 019-delivery-and-trips --}}
<div>
  <x-page-header :title="__('deliveries.title.trips')" :subtitle="__('deliveries.subtitle.trips')">
    @can('delivery.view')<x-button href="/deliveries"><x-icon name="rows" />{{ __('deliveries.title.index') }}</x-button>@endcan
    @if ($canCreate)<x-button variant="primary" href="/trips/create"><x-icon name="plus" />{{ __('deliveries.actions.add_trip') }}</x-button>@endif
  </x-page-header>
  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-4">
      <div><label for="t-q" class="sr-only">{{ __('deliveries.fields.trip_search') }}</label><x-input name="t-q" wire:model.live.debounce.300ms="q" :placeholder="__('deliveries.fields.trip_search')" autocomplete="off" /></div>
      <div><label for="t-status" class="sr-only">{{ __('deliveries.fields.status') }}</label><x-select name="t-status" wire:model.live="status"><option value="">{{ __('deliveries.fields.all_status') }}</option>@foreach (\App\Domain\Deliveries\TripService::STATUSES as $s)<option value="{{ $s }}">{{ __('deliveries.status.'.$s) }}</option>@endforeach</x-select></div>
      <div><label for="t-from" class="sr-only">{{ __('deliveries.fields.from') }}</label><x-input type="date" name="t-from" wire:model.live="dateFrom" :title="__('deliveries.fields.from')" /></div>
      <div><label for="t-to" class="sr-only">{{ __('deliveries.fields.to') }}</label><x-input type="date" name="t-to" wire:model.live="dateTo" :title="__('deliveries.fields.to')" /></div>
    </div>
    @if ($trips->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'truck'" :title="__('deliveries.empty.'.($filtered ? 'trips_filtered' : 'trips'))" />
    @else
      <x-table :caption="__('deliveries.title.trips')" class="min-w-[680px]">
        <x-slot:head><tr>@foreach (['trip', 'date', 'driver', 'vehicle', 'count', 'status'] as $h)<x-table.th :right="$h === 'count'">{{ __('deliveries.fields.'.$h) }}</x-table.th>@endforeach</tr></x-slot:head>
        @foreach ($trips as $t)
          <tr wire:key="t-{{ $t->id }}" class="hover:bg-surface-2">
            <x-table.td class="tnum whitespace-nowrap"><a href="/trips/{{ $t->trip_no }}" class="text-primary-ink font-semibold hover:underline">{{ $t->trip_no }}</a></x-table.td>
            <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($t->trip_date, 'date') }}</x-table.td>
            <x-table.td class="break-words">{{ $t->driverLabel() }}</x-table.td>
            <x-table.td class="break-words">{{ trim($t->vehicle_name.' '.$t->vehicle_no) ?: '—' }}</x-table.td>
            <x-table.td right class="tnum">{{ \App\Support\Numeric::format($t->deliveries_count) }}</x-table.td>
            <x-table.td><x-delivery-status :status="$t->status" /></x-table.td>
          </tr>
        @endforeach
      </x-table>
      @if ($trips->hasPages())<div class="p-4 border-t border-line">{{ $trips->links() }}</div>@endif
    @endif
  </x-card>
</div>

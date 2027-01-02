{{-- spec: 019-delivery-and-trips --}}
<div>
  <x-page-header :title="__('deliveries.title.index')" :subtitle="__($restricted ? 'deliveries.subtitle.mine' : 'deliveries.subtitle.index')">
    @if ($canTrip)<x-button href="/trips"><x-icon name="truck" />{{ __('deliveries.title.trips') }}</x-button>@endif
    @if ($canCreate)<x-button variant="primary" href="/deliveries/create"><x-icon name="plus" />{{ __('deliveries.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-5">
      <div><label for="d-q" class="sr-only">{{ __('deliveries.fields.search') }}</label><x-input name="d-q" wire:model.live.debounce.300ms="q" :placeholder="__('deliveries.fields.search')" autocomplete="off" /></div>
      <div><label for="d-status" class="sr-only">{{ __('deliveries.fields.status') }}</label>
        <x-select name="d-status" wire:model.live="status"><option value="">{{ __('deliveries.fields.all_status') }}</option>@foreach (\App\Domain\Deliveries\DeliveryService::STATUSES as $s)<option value="{{ $s }}">{{ __('deliveries.status.'.$s) }}</option>@endforeach</x-select></div>
      @unless ($restricted)
        <div><label for="d-method" class="sr-only">{{ __('deliveries.fields.method') }}</label>
          <x-select name="d-method" wire:model.live="method"><option value="">{{ __('deliveries.fields.all_methods') }}</option>@foreach (\App\Domain\Deliveries\DeliveryService::METHODS as $m)<option value="{{ $m }}">{{ __('deliveries.method.'.$m) }}</option>@endforeach</x-select></div>
      @endunless
      <div><label for="d-from" class="sr-only">{{ __('deliveries.fields.from') }}</label><x-input type="date" name="d-from" wire:model.live="dateFrom" :title="__('deliveries.fields.from')" /></div>
      <div><label for="d-to" class="sr-only">{{ __('deliveries.fields.to') }}</label><x-input type="date" name="d-to" wire:model.live="dateTo" :title="__('deliveries.fields.to')" /></div>
    </div>

    @if (! $rows)
      <x-empty-state :icon="$filtered ? 'search' : 'truck'" :title="__('deliveries.empty.'.($filtered ? 'filtered' : ($restricted ? 'mine' : 'index')))" />
    @else
      {{-- phone: one tappable block per delivery --}}
      <ul class="sm:hidden divide-y divide-line">
        @foreach ($rows as $r)
          <li wire:key="c-{{ $r->id }}"><a href="/deliveries/{{ $r->id }}" class="block p-4 hover:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <span class="flex items-start justify-between gap-3"><span class="font-semibold break-words min-w-0">{{ $r->shopName }}</span><x-delivery-status :status="$r->status" /></span>
            <span class="block text-text-2 text-[14px] break-words">{{ $r->address ?: $r->area }}</span>
            <span class="block text-muted text-[13px] tnum">{{ $r->invoiceNo }}{{ $r->tripNo ? ' · '.$r->tripNo : '' }}</span>
          </a></li>
        @endforeach
      </ul>
      <div class="hidden sm:block" wire:loading.class="opacity-60">
        <x-table :caption="__('deliveries.title.index')" class="min-w-[900px]">
          <x-slot:head><tr>
            @foreach (['invoice_no', 'retailer', 'address', 'area', 'method', 'trip', 'status', 'date'] as $h)<x-table.th>{{ __('deliveries.fields.'.$h) }}</x-table.th>@endforeach
          </tr></x-slot:head>
          @foreach ($rows as $r)
            <tr wire:key="d-{{ $r->id }}" class="hover:bg-surface-2">
              <x-table.td class="tnum whitespace-nowrap"><a href="/deliveries/{{ $r->id }}" class="text-primary-ink font-semibold hover:underline">{{ $r->invoiceNo }}</a></x-table.td>
              <x-table.td class="break-words">{{ $r->shopName }}</x-table.td>
              <x-table.td class="break-words">{{ $r->address ?: '—' }}</x-table.td>
              <x-table.td>{{ $r->area ?: '—' }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ __('deliveries.method.'.$r->method) }}</x-table.td>
              <x-table.td class="tnum whitespace-nowrap">@if ($r->tripNo && $canTrip)<a href="/trips/{{ $r->tripNo }}" class="text-primary-ink hover:underline">{{ $r->tripNo }}</a>@else{{ $r->tripNo ?: '—' }}@endif</x-table.td>
              <x-table.td><x-delivery-status :status="$r->status" /></x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($r->createdAt, 'date') }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($page->hasPages())<div class="p-4 border-t border-line">{{ $page->links() }}</div>@endif
    @endif
  </x-card>
</div>

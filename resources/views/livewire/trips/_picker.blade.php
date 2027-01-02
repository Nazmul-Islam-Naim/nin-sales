@if (! $options)
  <p class="text-text-2">{{ __('deliveries.empty.unassigned') }}</p>
@else
  <ul class="divide-y divide-line max-h-96 overflow-y-auto">
    @foreach ($options as $o)
      <li wire:key="o-{{ $o->id }}"><label class="flex items-start gap-3 py-3 min-h-11 cursor-pointer">
        <input type="checkbox" wire:model="picked" value="{{ $o->id }}" class="mt-1 size-5 shrink-0 accent-[var(--primary)]">
        <span class="min-w-0 flex-1 break-words"><span class="font-semibold">{{ $o->shopName }}</span>{{ $o->area ? ' · '.$o->area : '' }}<br><span class="text-[13px] text-text-2 tnum">{{ $o->invoiceNo }}</span></span>
        <x-delivery-status :status="$o->status" />
      </label></li>
    @endforeach
  </ul>
@endif

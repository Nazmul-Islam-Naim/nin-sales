{{-- spec: 030-inbox-and-quotation --}}
@php($num = fn ($n) => \App\Support\Numeric::format($n))
<div>
  <x-page-header :title="__('inbox.title')" :subtitle="__('inbox.subtitle')" />

  <x-card flush>
    <div class="flex flex-wrap gap-2 border-b border-line p-4" role="group" aria-label="{{ __('inbox.status_label') }}">
      @foreach (['', ...\App\Models\WebsiteRequest::STATUSES] as $s)
        <button type="button" wire:click="$set('status', '{{ $s }}')" aria-pressed="{{ $status === $s ? 'true' : 'false' }}"
          @class(['min-h-10 rounded-full border px-4 text-[14px] font-semibold focus-visible:outline-none focus-visible:shadow-[var(--ring)]', 'border-primary bg-primary-soft text-primary-ink' => $status === $s, 'border-line-strong text-text-2 hover:bg-surface-2' => $status !== $s])>
          {{ $s === '' ? __('inbox.all') : __('inbox.status.'.$s) }} <span class="tnum font-normal">{{ $num($s === '' ? array_sum($counts) : ($counts[$s] ?? 0)) }}</span></button>
      @endforeach
    </div>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div><label for="i-q" class="sr-only">{{ __('inbox.search') }}</label><x-input name="i-q" wire:model.live.debounce.300ms="search" :placeholder="__('inbox.search')" autocomplete="off" /></div>
      <div><label for="type" class="sr-only">{{ __('inbox.type_label') }}</label>
        <x-select name="type" wire:model.live="type"><option value="">{{ __('inbox.all_types') }}</option>@foreach (\App\Models\WebsiteRequest::TYPES as $t)<option value="{{ $t }}">{{ __('inbox.type.'.$t) }}</option>@endforeach</x-select></div>
    </div>

    @if ($requests->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'inbox'" :title="__($filtered ? 'inbox.no_match' : 'inbox.empty')" :text="$filtered ? null : __('inbox.empty_text')" />
    @else
      <ul class="divide-y divide-line" wire:loading.class="opacity-60">
        @foreach ($requests as $r)
          <li wire:key="r-{{ $r->id }}"><a href="/inbox/{{ $r->id }}" @class(['grid gap-x-4 gap-y-1 p-4 hover:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)] sm:grid-cols-[minmax(0,2fr)_minmax(0,1.4fr)_auto] sm:items-center'])>
            <span class="min-w-0"><span class="block break-words font-semibold">{{ $r->shop_name ?: $r->name }}</span><span class="block text-[13.5px] text-text-2">{{ $r->shop_name ? $r->name.' · ' : '' }}<span class="tnum">{{ $r->phone }}</span></span></span>
            <span class="text-[13.5px] text-text-2"><span class="font-semibold text-text">{{ __('inbox.type.'.$r->type) }}</span> · {{ __('inbox.items') }} {{ __('inbox.items_count', ['n' => $num($r->items_count)]) }}<span class="block tnum text-muted">{{ $r->reference }} · {{ \App\Support\Numeric::format($r->created_at, 'datetime') }}</span></span>
            <span><x-request-status :status="$r->status" /></span>
          </a></li>
        @endforeach
      </ul>
      @if ($requests->hasPages())<div class="p-4 border-t border-line">{{ $requests->links() }}</div>@endif
    @endif
  </x-card>
</div>

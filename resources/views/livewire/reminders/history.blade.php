{{-- spec: 032-due-reminders --}}
@php($badge = ['opened' => 'info', 'sending' => 'warn', 'sent' => 'ok', 'failed' => 'bad', 'unknown' => 'accent'])
<div>
  <x-page-header :title="__('reminders.history')" :subtitle="__('reminders.history_subtitle')">
    <x-button href="/reminders"><x-icon name="chevron-down" class="rotate-90" />{{ __('reminders.back') }}</x-button>
  </x-page-header>
  <x-card flush>
    <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
      <div><label for="h-q" class="mb-1.5 block text-[13px] text-text-2">{{ __('reminders.search') }}</label><x-input type="search" name="h-q" wire:model.live.debounce.300ms="search" autocomplete="off" /></div>
      <div><label for="h-channel" class="mb-1.5 block text-[13px] text-text-2">{{ __('reminders.channel.label') }}</label>
        <x-select name="h-channel" wire:model.live="channel"><option value="">{{ __('reminders.channel.all') }}</option>@foreach (['whatsapp', 'sms'] as $c)<option value="{{ $c }}">{{ __("reminders.channel.$c") }}</option>@endforeach</x-select></div>
      <div><label for="h-status" class="mb-1.5 block text-[13px] text-text-2">{{ __('reminders.status.label') }}</label>
        <x-select name="h-status" wire:model.live="status"><option value="">{{ __('reminders.status.all') }}</option>@foreach ($states as $s)<option value="{{ $s }}">{{ __("reminders.status.$s") }}</option>@endforeach</x-select></div>
    </div>
    @if ($rows->isEmpty())
      <x-empty-state icon="inbox" :title="__('reminders.history_empty')" />
    @else
      <ul class="divide-y divide-line">
        @foreach ($rows as $m)
          @php($st = $m->state())
          <li wire:key="h-{{ $m->id }}" class="p-4 sm:px-5" data-reminder="{{ $m->id }}">
            <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
              <div class="min-w-0">
                <p class="break-words font-semibold">@if ($canRetailer && ! $m->retailer->trashed())<a href="/retailers/{{ $m->retailer_id }}" class="text-primary-ink hover:underline">{{ $m->retailer->shop_name }}</a>@else{{ $m->retailer->shop_name }}@endif <span class="tnum text-[13px] font-normal text-text-2">{{ \App\Support\Numeric::format($m->phone) }}</span></p>
                <p class="text-[13px] text-text-2">{{ __('reminders.by', ['name' => $m->sender->name ?? '—', 'time' => \App\Support\Numeric::format($m->created_at, 'datetime')]) }} · {{ __('reminders.channel.'.$m->channel) }}@if ($m->channel === 'sms') · {{ __('reminders.parts_count', ['n' => \App\Support\Numeric::format($m->parts)]) }}@endif · {{ __('reminders.due') }} <span class="tnum">{{ \App\Support\Money::format($m->due_amount) }}</span></p>
              </div>
              <x-badge :status="$badge[$st]">{{ __("reminders.status.$st") }}</x-badge>
            </div>
            <p class="mt-2 whitespace-pre-line break-words text-[14px]">{{ $m->message }}</p>
            @if ($m->response && $st !== 'sent')<p class="mt-1 break-words text-[13px] text-text-2">{{ __('reminders.answer') }}: {{ $m->response }}</p>@endif
          </li>
        @endforeach
      </ul>
      @if ($rows->hasPages())<div class="border-t border-line p-4">{{ $rows->links() }}</div>@endif
    @endif
  </x-card>
</div>

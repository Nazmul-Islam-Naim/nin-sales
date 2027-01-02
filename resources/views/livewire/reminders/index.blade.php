{{-- spec: 032-due-reminders --}}
@php($num = fn ($n) => \App\Support\Numeric::format((string) $n))
<div>
  <x-page-header :title="__('reminders.title')" :subtitle="__('reminders.subtitle')">
    <x-button href="/reminders/history"><x-icon name="rows" />{{ __('reminders.history') }}</x-button>
    @if ($smsReady)<x-button variant="primary" wire:click="askBulk" x-bind:disabled="$wire.selected.length === 0"><x-icon name="inbox" />{{ __('reminders.bulk') }} <span class="tnum" x-show="$wire.selected.length" x-cloak>(<span x-text="$wire.selected.length"></span>)</span></x-button>@endif
  </x-page-header>
  @if ($errors->has('form'))<p role="alert" class="mb-4 flex items-start gap-2 rounded-md border border-bad bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif
  @unless ($smsReady)
    <p class="mb-4 flex items-start gap-2 rounded-md bg-surface-2 px-4 py-3 text-[14px] text-text-2"><x-icon name="info" class="mt-0.5 shrink-0" /><span>{{ __('reminders.sms_off') }} @if ($canSettings)<a href="/settings/reminders" class="font-semibold text-primary-ink hover:underline">{{ __('reminders.sms_setup') }}</a>@endif</span></p>
  @endunless

  <x-card flush>
    <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
      <div><label for="m-q" class="mb-1.5 block text-[13px] text-text-2">{{ __('reminders.search') }}</label><x-input type="search" name="m-q" wire:model.live.debounce.300ms="search" autocomplete="off" /></div>
      <div><label for="m-area" class="mb-1.5 block text-[13px] text-text-2">{{ __('reminders.area') }}</label>
        <x-select name="m-area" wire:model.live="areaId"><option value="">{{ __('reminders.all_areas') }}</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</x-select></div>
      <div><label for="m-min" class="mb-1.5 block text-[13px] text-text-2">{{ __('reminders.min_due') }}</label><x-input name="m-min" wire:model.live.debounce.300ms="minDue" inputmode="decimal" class="tnum" autocomplete="off" /></div>
    </div>

    @if ($rows->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'check'" :title="__($filtered ? 'reminders.no_match' : 'reminders.empty')" />
    @else
      @if ($smsReady)
        @php($ids = $rows->getCollection()->pluck('id')->map(fn ($i) => (string) $i)->all())
        <label class="flex min-h-12 cursor-pointer items-center gap-3 border-b border-line px-4 sm:px-5">
          <input type="checkbox" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]" x-data="{ ids: @js($ids) }" x-bind:checked="$wire.selected.length === ids.length" x-on:change="$wire.selected = $event.target.checked ? [...ids] : []">
          <span class="text-[14px]">{{ __('reminders.select_page') }}</span>
        </label>
      @endif
      <ul class="divide-y divide-line" wire:loading.class="opacity-60" wire:target="search,areaId,minDue">
        @foreach ($rows as $r)
          @php($last = $r->lastReminder)
          <li wire:key="s-{{ $r->id }}" class="flex items-start gap-3 p-4 sm:items-center sm:px-5" data-shop="{{ $r->id }}">
            @if ($smsReady)<input type="checkbox" value="{{ $r->id }}" wire:model="selected" aria-label="{{ __('reminders.select', ['name' => $r->shop_name]) }}" class="mt-0.5 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)] sm:mt-0">@endif
            <div class="grid min-w-0 flex-1 gap-x-4 gap-y-2 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto] sm:items-center">
              <div class="min-w-0">
                <p class="break-words font-semibold">@if ($canRetailer)<a href="/retailers/{{ $r->id }}" class="text-primary-ink hover:underline">{{ $r->shop_name }}</a>@else{{ $r->shop_name }}@endif</p>
                <p class="tnum text-[13px] text-text-2">{{ $num($r->phone) }}@if ($r->area) · {{ $r->area->name }}@endif</p>
                @unless (\App\Domain\Reminders\ReminderService::mobile($r->phone))<p class="mt-0.5 flex items-center gap-1 text-[13px] text-bad"><x-icon name="alert" sm />{{ __('reminders.bad_phone') }}</p>@endunless
              </div>
              <p class="tnum font-semibold sm:text-right"><span class="sr-only">{{ __('reminders.due') }}:</span> {{ \App\Support\Money::format($r->balance['due']) }}</p>
              <p class="text-[13px] text-text-2"><span class="block text-muted">{{ __('reminders.last') }}</span>@if ($last){{ \App\Support\Numeric::format($last->created_at, 'datetime') }} · {{ __('reminders.channel.'.$last->channel) }}@else{{ __('reminders.never') }}@endif</p>
              <x-button wire:click="open({{ $r->id }})" wire:loading.attr="disabled" wire:target="open({{ $r->id }})" aria-label="{{ __('reminders.remind') }}: {{ $r->shop_name }}">{{ __('reminders.remind') }}</x-button>
            </div>
          </li>
        @endforeach
      </ul>
      @if ($rows->hasPages())<div class="border-t border-line p-4">{{ $rows->links() }}</div>@endif
    @endif
  </x-card>

  @if ($shop)
    @php($ok = \App\Domain\Reminders\ReminderService::mobile($shop->phone))
    <x-dialog :title="$shop->shop_name" wire:key="dlg-{{ $shop->id }}">
      <div x-data="{ get n() { const t = $wire.message.trim(), a = /^[\x0A\x0D\x20-\x7E]*$/.test(t), one = a ? 160 : 70, more = a ? 153 : 67; return t.length <= one ? 1 : Math.ceil(t.length / more) } }">
        @if ($shopToday)<p role="alert" class="mb-4 flex items-start gap-2 rounded-md bg-warn-soft px-3 py-2 text-[14px] text-warn"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('reminders.today', ['name' => $shopToday->sender->name ?? '—', 'time' => $num($shopToday->created_at->format('H:i')), 'channel' => __('reminders.channel.'.$shopToday->channel)]) }}</p>@endif
        @unless ($ok)<p role="alert" class="mb-4 flex items-start gap-2 text-bad"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('reminders.errors.phone') }}</p>@endunless
        <p class="tnum mb-3 text-[14px] text-text-2">{{ $num($shop->phone) }}</p>
        <x-field :label="__('reminders.message')" name="message" :error="$errors->first('message')" class="!mb-0">
          <x-textarea name="message" wire:model="message" rows="6" maxlength="{{ \App\Domain\Reminders\ReminderText::MAX }}" :error="$errors->first('message')" />
        </x-field>
        @if ($smsReady)<p class="mt-2 text-[13px] text-muted">{{ __('reminders.parts') }} <span class="tnum" x-text="n.toLocaleString(@js(app()->getLocale() === 'bn' ? 'bn-BD' : 'en'))"></span> {{ __('reminders.parts_unit') }}</p>@endif
        <p class="mt-1 text-[13px] text-muted">{{ __('reminders.whatsapp_hint') }}</p>
      </div>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('reminders.cancel') }}</x-button>
        @if ($ok)
          <x-button :variant="$smsReady ? 'secondary' : 'primary'" href="https://wa.me/88{{ $shop->phone }}" target="_blank" rel="noopener noreferrer" data-whatsapp
            x-bind:href="'https://wa.me/88{{ $shop->phone }}?text=' + encodeURIComponent($wire.message.trim())" x-on:click="$wire.openedWhatsapp($wire.message)">{{ __('reminders.whatsapp') }}</x-button>
          @if ($smsReady)<x-button variant="primary" wire:click="sendSms" wire:loading.attr="disabled" wire:target="sendSms">{{ __('reminders.sms') }}</x-button>@endif
        @endif
      </x-slot:footer>
    </x-dialog>
  @endif

  @if ($bulk)
    <x-dialog :title="__('reminders.bulk_title')">
      <div data-bulk x-data="{
          ids: @js($bulk['ids']), state: 'ask', done: 0, broken: false, tally: { sent: 0, failed: 0, unknown: 0, skipped: 0 },
          show(n) { return n.toLocaleString(@js(app()->getLocale() === 'bn' ? 'bn-BD' : 'en')) },
          async run() {
            if (this.state !== 'ask') return;
            this.state = 'busy';
            for (const id of this.ids) {
              let r;
              try { r = await $wire.sendOne(id); } catch (e) { this.broken = true; break; }
              this.tally[r.status]++; this.done++;
            }
            this.state = 'done';
          } }" x-on:bulk-run.window="run()" x-on:beforeunload.window="if (state === 'busy') $event.preventDefault()">
        <div x-show="state === 'ask'">
          <p class="font-medium">{{ $bulk['ids'] ? __('reminders.bulk_count', ['n' => $num(count($bulk['ids'])), 'p' => $num($bulk['parts'])]) : __('reminders.bulk_none') }}</p>
          @if ($bulk['today'])<p class="mt-2 text-[14px] text-text-2">{{ __('reminders.bulk_today', ['n' => $num($bulk['today'])]) }}</p>@endif
          @if ($bulk['phone'])<p class="mt-2 text-[14px] text-text-2">{{ __('reminders.bulk_phone', ['n' => $num($bulk['phone'])]) }}</p>@endif
          @if ($bulk['sample'])<p class="mt-4 text-[13px] text-text-2">{{ __('reminders.bulk_sample') }}</p><p class="mt-1 whitespace-pre-line break-words rounded-md bg-surface-2 px-3 py-2 text-[14px]">{{ $bulk['sample'] }}</p>@endif
        </div>
        <div x-show="state !== 'ask'" x-cloak aria-live="polite">
          <p class="font-medium"><span x-text="state === 'busy' ? @js(__('reminders.bulk_progress')) : @js(__('reminders.bulk_done'))"></span> <span class="tnum" x-text="show(done) + ' / ' + show(ids.length)"></span></p>
          <dl class="mt-3 text-[14.5px]">
            @foreach (['sent', 'failed', 'unknown', 'skipped'] as $k)<div class="flex justify-between gap-3 py-1" x-show="tally.{{ $k }} > 0 || '{{ $k }}' === 'sent'"><dt class="text-text-2">{{ __('reminders.bulk_'.$k) }}</dt><dd class="tnum" x-text="show(tally.{{ $k }})"></dd></div>@endforeach
          </dl>
          <p x-show="broken" role="alert" class="mt-2 text-[14px] text-bad">{{ __('reminders.bulk_broken') }}</p>
          <x-button class="mt-4" x-show="state === 'done'" wire:click="finishBulk">{{ __('reminders.bulk_close') }}</x-button>
        </div>
      </div>
      <x-slot:footer>
        <div class="flex flex-wrap gap-2" x-data="{ gone: false }" x-show="! gone">
          <x-button wire:click="closeDialog">{{ __('reminders.cancel') }}</x-button>
          @if ($bulk['ids'])<x-button variant="primary" x-on:click="gone = true; $dispatch('bulk-run')">{{ __('reminders.bulk_send') }}</x-button>@endif
        </div>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

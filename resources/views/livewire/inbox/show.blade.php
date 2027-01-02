{{-- spec: 030-inbox-and-quotation --}}
@php
  $num = fn ($n) => \App\Support\Numeric::format($n);
  $link = 'text-primary-ink font-semibold hover:underline';
@endphp
<div>
  <x-page-header :title="$r->shop_name ?: $r->name" :subtitle="$r->reference.' · '.__('inbox.type.'.$r->type).' · '.$num($r->created_at, 'datetime')">
    <x-button href="/inbox"><x-icon name="chevron-down" class="rotate-90" />{{ __('inbox.back') }}</x-button>
    @if ($canQuote)<x-button :variant="$r->type === 'quotation' ? 'primary' : 'secondary'" href="/quotations/create?request={{ $r->id }}"><x-icon name="doc" />{{ __('inbox.make_quotation') }}</x-button>@endif
    @if ($canOrder)<x-button :variant="$r->type === 'order' ? 'primary' : 'secondary'" href="/orders/create?request={{ $r->id }}"><x-icon name="check" />{{ __('inbox.make_order') }}</x-button>@endif
  </x-page-header>

  <div class="grid gap-5 lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)] lg:items-start">
    <div class="grid min-w-0 gap-5">
      <x-card :title="__('inbox.lines')" flush>
        <ul class="divide-y divide-line">
          @foreach ($r->items as $it)
            <li wire:key="i-{{ $it->id }}" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3">
              <span class="min-w-0 break-words font-semibold">{{ $it->product_name }}</span>
              <span class="text-[14.5px]"><span class="tnum font-semibold">{{ $num(rtrim(rtrim((string) $it->qty, '0'), '.') ?: '0') }}</span> {{ $it->unit_name }} <span class="text-[13px] text-text-2">· {{ __('inbox.mrp') }} <span class="tnum">{{ \App\Support\Money::format($it->mrp) }}</span></span></span>
            </li>
          @endforeach
        </ul>
      </x-card>

      @if ($r->note)<x-card :title="__('inbox.note')"><p class="whitespace-pre-line break-words">{{ $r->note }}</p></x-card>@endif

      <x-card :title="__('inbox.handling')">
        <form wire:submit="save" novalidate>
          <x-field :label="__('inbox.status_label')" name="status" :error="$errors->first('status')">
            <x-select name="status" wire:model="status" :error="$errors->first('status')" :disabled="$r->isOrdered()">@foreach ($statuses as $s)<option value="{{ $s }}">{{ __('inbox.status.'.$s) }}</option>@endforeach</x-select>
          </x-field>
          <x-field :label="__('inbox.staff_note')" name="staffNote" :error="$errors->first('staff_note')" :helper="__('inbox.staff_note_hint')">
            <x-textarea name="staffNote" wire:model="staffNote" maxlength="1000" :error="$errors->first('staff_note')" described />
          </x-field>
          <div class="flex flex-wrap items-center gap-3">
            <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('common.save') }}</x-button>
            @if ($r->handler)<span class="text-[13px] text-text-2">{{ __('inbox.handled', ['name' => $r->handler->name, 'time' => $num($r->handled_at, 'datetime')]) }}</span>@endif
          </div>
        </form>
      </x-card>
    </div>

    <div class="grid min-w-0 gap-5">
      <x-card :title="__('inbox.contact')">
        <div class="mb-4"><x-request-status :status="$r->status" /></div>
        <dl class="grid gap-3 text-[14.5px]">
          <div><dt class="text-[13px] text-text-2">{{ __('inbox.name') }}</dt><dd class="break-words">{{ $r->name }}</dd></div>
          <div><dt class="text-[13px] text-text-2">{{ __('inbox.phone') }}</dt><dd><a href="tel:{{ $r->phone }}" class="tnum {{ $link }}">{{ $r->phone }}</a></dd></div>
          @if ($r->address)<div><dt class="text-[13px] text-text-2">{{ __('inbox.address') }}</dt><dd class="break-words">{{ $r->address }}</dd></div>@endif
        </dl>
      </x-card>

      <x-card :title="__('inbox.retailer')">
        @if ($retailer)
          <p class="break-words font-semibold">{{ $retailer->shop_name }}</p>
          <p class="text-[13.5px] text-text-2 tnum">{{ $retailer->code }} · {{ $retailer->phone }}</p>
          @if (! $r->retailer_id)<p class="mt-1 flex items-center gap-1.5 text-[13px] text-ok"><x-icon name="check" sm />{{ __('inbox.matched') }}</p>@endif
        @else
          <p class="text-text-2">{{ __('inbox.no_retailer') }}</p>
        @endif
        @if ($r->canBeUsed())
          @if ($picking)
            <div class="mt-4">
              <label for="retailerSearch" class="sr-only">{{ __('inbox.retailer_search') }}</label>
              <x-input name="retailerSearch" wire:model.live.debounce.250ms="retailerSearch" :placeholder="__('inbox.retailer_search')" autocomplete="off" />
              @if (trim($retailerSearch) !== '')
                <ul class="mt-2 max-h-64 overflow-auto rounded-md border border-line">
                  @forelse ($found as $f)
                    <li wire:key="f-{{ $f->id }}"><button type="button" wire:click="pickRetailer({{ $f->id }})" class="w-full px-3 py-2 text-left hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none"><span class="font-semibold">{{ $f->shop_name }}</span> <span class="tnum text-[13px] text-text-2">{{ $f->code }} · {{ $f->phone }}</span></button></li>
                  @empty<li class="px-3 py-2 text-text-2">{{ __('inbox.retailer_none') }}</li>
                  @endforelse
                </ul>
              @endif
              <x-button class="mt-3" wire:click="$set('picking', false)">{{ __('inbox.cancel_pick') }}</x-button>
            </div>
          @else
            <div class="mt-4 flex flex-wrap gap-2">
              <x-button wire:click="$set('picking', true)"><x-icon name="search" />{{ __($retailer ? 'inbox.change' : 'inbox.pick') }}</x-button>
              @if (! $retailer && $canAddRetailer)<x-button href="/retailers/create?request={{ $r->id }}"><x-icon name="plus" />{{ __('inbox.add_retailer') }}</x-button>@endif
            </div>
          @endif
        @endif
      </x-card>

      @if ($r->invoice || $r->quotations->isNotEmpty())
        <x-card :title="__('inbox.documents')">
          <ul class="grid gap-3 text-[14.5px]">
            @if ($r->invoice)<li class="flex flex-wrap items-center justify-between gap-2"><span>{{ __('inbox.invoice') }} @if ($canInvoice)<a href="/invoices/{{ $r->invoice->invoice_no }}" class="tnum {{ $link }}">{{ $r->invoice->invoice_no }}</a>@else<span class="tnum">{{ $r->invoice->invoice_no }}</span>@endif</span>@if ($r->invoice->status === 'void')<x-badge status="bad">{{ __('inbox.invoice_void') }}</x-badge>@endif</li>@endif
            @foreach ($r->quotations as $q)<li class="flex flex-wrap items-center justify-between gap-2">@if ($canQuotations)<a href="/quotations/{{ $q->id }}" class="tnum {{ $link }}">{{ $q->quotation_no }}</a>@else<span class="tnum">{{ $q->quotation_no }}</span>@endif<x-quotation-state :state="$q->state()" /></li>@endforeach
          </ul>
        </x-card>
      @endif
    </div>
  </div>
</div>

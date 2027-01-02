{{-- contract: 014-retailer-return-credit-note v1 --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $qtyf = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
  $pname = function ($item) {
      $pr = $item->unit->product ?? null;
      return $pr ? (app()->getLocale() === 'bn' ? ($pr->name_bn ?: $pr->name_en) : ($pr->name_en ?: $pr->name_bn)) : '#'.$item->product_unit_id;
  };
@endphp
<div x-data="{ busy: false, go() { if (this.busy || $wire.savedNo !== '' || {{ $inv ? 'false' : 'true' }}) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }">
  <x-page-header :title="__('credit_notes.title.create')" :subtitle="__('credit_notes.subtitle.create')">
    <x-button href="/credit-notes"><x-icon name="chevron-down" class="rotate-90" />{{ __('credit_notes.actions.back') }}</x-button>
  </x-page-header>

  @if ($savedNo !== '')
    <x-card>
      <p role="status" class="flex items-start gap-2 text-ok font-semibold"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('credit_notes.title.done') }}: <span class="tnum">{{ $savedNo }}</span></p>
      <div class="mt-4 flex flex-wrap gap-3">
        <x-button variant="primary" href="/credit-notes/{{ $savedNo }}"><x-icon name="doc" />{{ __('credit_notes.actions.view') }}</x-button>
        <x-button wire:click="newReturn"><x-icon name="plus" />{{ __('credit_notes.actions.new_return') }}</x-button>
        <x-button href="/credit-notes">{{ __('credit_notes.actions.back') }}</x-button>
      </div>
    </x-card>
  @elseif (! $inv)
    <x-card>
      <form wire:submit.prevent="findInvoice" novalidate>
        <x-field :label="__('credit_notes.fields.invoice_no')" name="invoiceNo" :error="$errors->first('invoiceNo')" required>
          <div class="flex gap-2">
            <x-input name="invoiceNo" wire:model="invoiceNo" :placeholder="__('credit_notes.fields.invoice_lookup')" class="tnum" autocomplete="off" autofocus :error="$errors->first('invoiceNo')" />
            <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="findInvoice"><x-icon name="search" />{{ __('credit_notes.actions.find') }}</x-button>
          </div>
        </x-field>
        <p class="text-[13px] text-muted">{{ __('credit_notes.empty.pick_invoice') }}</p>
      </form>
    </x-card>
  @else
    <form x-on:submit.prevent="go()" novalidate>
      @if ($errors->has('form'))
        <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
      @endif

      <x-card class="mb-5">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-[14.5px]">
          <p><span class="text-text-2 text-[13px]">{{ __('credit_notes.fields.invoice_no') }}</span><br><a href="/invoices/{{ $inv->invoice_no }}" class="tnum font-semibold text-primary-ink hover:underline">{{ $inv->invoice_no }}</a></p>
          <p class="min-w-0 break-words"><span class="text-text-2 text-[13px]">{{ __('credit_notes.fields.retailer') }}</span><br><span class="font-semibold">{{ $inv->retailer->shop_name ?? '' }}</span></p>
          <p><span class="text-text-2 text-[13px]">{{ __('credit_notes.fields.date') }}</span><br>{{ \App\Support\Numeric::format($inv->invoice_date, 'date') }}</p>
          <button type="button" wire:click="changeInvoice" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('credit_notes.actions.change_invoice') }}</button>
        </div>
      </x-card>

      <x-card :title="__('credit_notes.title.items')" flush class="mb-5">
        <x-table :caption="__('credit_notes.title.items')" class="min-w-[900px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('credit_notes.fields.product') }}</x-table.th>
              <x-table.th>{{ __('credit_notes.fields.unit') }}</x-table.th>
              <x-table.th right>{{ __('credit_notes.fields.sold') }}</x-table.th>
              <x-table.th right>{{ __('credit_notes.fields.returned') }}</x-table.th>
              <x-table.th right>{{ __('credit_notes.fields.remaining') }}</x-table.th>
              <x-table.th right>{{ __('credit_notes.fields.return_qty') }}</x-table.th>
              <x-table.th>{{ __('credit_notes.fields.mode') }}</x-table.th>
              <x-table.th right>{{ __('credit_notes.fields.credit') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($inv->items as $it)
            @php($r = $returnable[$it->id] ?? null)
            @php($left = $r ? (float) $r['remaining'] : 0)
            <tr wire:key="row-{{ $it->id }}">
              <x-table.td class="break-words font-semibold">{{ $pname($it) }}</x-table.td>
              <x-table.td>{{ $it->unit->unit_name ?? '—' }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap">{{ $qtyf($r['sold'] ?? $it->quantity) }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap">{{ $qtyf($r['returned'] ?? 0) }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ $qtyf($r['remaining'] ?? 0) }}</x-table.td>
              <x-table.td right class="w-36 relative">
                @if ($left > 0)
                  <label for="qty-{{ $it->id }}" class="sr-only">{{ __('credit_notes.fields.return_qty') }}: {{ $pname($it) }}</label>
                  <x-input name="qty-{{ $it->id }}" wire:model.live.debounce.300ms="qty.{{ $it->id }}" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('qty.'.$it->id)" />
                  @if ($errors->has('qty.'.$it->id))<p role="alert" class="mt-1 text-[12.5px] text-bad text-left">{{ $errors->first('qty.'.$it->id) }}</p>@endif
                @else
                  <span class="text-muted">—</span>
                @endif
              </x-table.td>
              <x-table.td class="w-44 relative">
                @if ($left > 0)
                  <label for="mode-{{ $it->id }}" class="sr-only">{{ __('credit_notes.fields.mode') }}: {{ $pname($it) }}</label>
                  <x-select name="mode-{{ $it->id }}" wire:model.live="mode.{{ $it->id }}">
                    <option value="restock">{{ __('credit_notes.fields.restock') }}</option>
                    <option value="damage">{{ __('credit_notes.fields.damage') }}</option>
                  </x-select>
                @endif
              </x-table.td>
              <x-table.td right class="tnum whitespace-nowrap">{{ isset($preview['by'][$it->id]) ? $money($preview['by'][$it->id]['credit']) : '—' }}</x-table.td>
            </tr>
          @endforeach
        </x-table>
        @if (collect($returnable)->every(fn ($r) => (float) $r['remaining'] <= 0))
          <p class="p-4 text-text-2">{{ __('credit_notes.empty.no_returnable') }}</p>
        @endif
      </x-card>

      <x-card class="mb-5">
        <div class="grid gap-x-4 sm:grid-cols-2">
          <x-field :label="__('credit_notes.fields.date')" name="date" :error="$errors->first('date')" required>
            <x-input type="date" name="date" wire:model.live="date" max="{{ now()->toDateString() }}" :error="$errors->first('date')" />
          </x-field>
          <x-field :label="__('credit_notes.fields.reason')" name="reason" :error="$errors->first('reason')">
            <x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" :error="$errors->first('reason')" />
          </x-field>
        </div>

        @if ($preview)
          <dl class="ml-auto max-w-sm text-[14.5px]" aria-live="polite">
            @if ((float) $preview['vat_total'] > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($preview['vat_included'] ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum">{{ $money($preview['vat_total']) }}</dd></div>@endif
            <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('credit_notes.fields.total') }}</dt><dd class="tnum">{{ $money($preview['total']) }}</dd></div>
            <div class="flex justify-between gap-3 py-1 border-t border-line"><dt class="text-text-2">{{ __('credit_notes.fields.due_before') }}</dt><dd class="tnum">{{ $money($preview['due_before']) }}</dd></div>
            <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('credit_notes.fields.due_after') }}</dt><dd class="tnum">{{ $money($preview['due_after']) }}</dd></div>
          </dl>
          @if ($preview['advance'])<p role="status" class="mt-3 inline-flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13.5px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('credit_notes.warnings.advance') }}</p>@endif
        @endif
      </x-card>

      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" /><span x-text="busy ? @js(__('credit_notes.actions.saving')) : @js(__('credit_notes.actions.save'))">{{ __('credit_notes.actions.save') }}</span></x-button>
        <x-button href="/credit-notes">{{ __('credit_notes.actions.cancel') }}</x-button>
        <p class="text-[13px] text-muted">{{ __('credit_notes.warnings.shortcuts') }} {{ __('credit_notes.warnings.damage_hint') }}</p>
      </div>
    </form>
  @endif
</div>

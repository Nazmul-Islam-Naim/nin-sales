{{-- spec: 018-supplier-return-debit-note --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $qtyf = fn ($n) => \App\Support\Numeric::format(rtrim(rtrim((string) $n, '0'), '.') ?: '0');
  $pname = function ($item) {
      $pr = $item->unit->product ?? null;
      return $pr ? (app()->getLocale() === 'bn' ? ($pr->name_bn ?: $pr->name_en) : ($pr->name_en ?: $pr->name_bn)) : '#'.$item->product_unit_id;
  };
@endphp
<div x-data="{ busy: false, go() { if (this.busy || $wire.savedNo !== '' || {{ $purchase ? 'false' : 'true' }}) return; this.busy = true; $wire.save().finally(() => this.busy = false) } }"
     x-on:keydown.window="if (event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) { event.preventDefault(); go() }">
  <x-page-header :title="__('supplier_returns.title.create')" :subtitle="__('supplier_returns.subtitle.create')">
    <x-button href="/supplier-returns"><x-icon name="chevron-down" class="rotate-90" />{{ __('supplier_returns.actions.back') }}</x-button>
  </x-page-header>

  @if ($savedNo !== '')
    <x-card>
      <p role="status" class="flex items-start gap-2 text-ok font-semibold"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('supplier_returns.title.done') }}: <span class="tnum">{{ $savedNo }}</span></p>
      <div class="mt-4 flex flex-wrap gap-3">
        <x-button variant="primary" href="/supplier-returns/{{ $savedNo }}"><x-icon name="doc" />{{ __('supplier_returns.actions.view') }}</x-button>
        <x-button wire:click="newReturn"><x-icon name="plus" />{{ __('supplier_returns.actions.new_return') }}</x-button>
        <x-button href="/supplier-returns">{{ __('supplier_returns.actions.back') }}</x-button>
      </div>
    </x-card>
  @elseif (! $purchase)
    <x-card>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('supplier_returns.fields.supplier')" name="supplierId">
          <x-select name="supplierId" wire:model.live="supplierId">
            <option value="">{{ __('supplier_returns.fields.choose') }}</option>
            @foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('supplier_returns.fields.purchase')" name="choice">
          <x-select name="choice" wire:model.live="choice" :disabled="$purchases->isEmpty()">
            <option value="">{{ $supplierId !== '' && $purchases->isEmpty() ? __('supplier_returns.empty.no_purchases') : __('supplier_returns.fields.choose') }}</option>
            @foreach ($purchases as $pu)<option value="{{ $pu->id }}">{{ $pu->purchase_no }} · {{ \App\Support\Numeric::format($pu->purchase_date, 'date') }}</option>@endforeach
          </x-select>
        </x-field>
      </div>
      <form wire:submit.prevent="findPurchase" novalidate>
        <x-field :label="__('supplier_returns.fields.purchase_no')" name="purchaseNo" :error="$errors->first('purchaseNo')">
          <div class="flex gap-2">
            <x-input name="purchaseNo" wire:model="purchaseNo" :placeholder="__('supplier_returns.fields.purchase_lookup')" class="tnum" autocomplete="off" :error="$errors->first('purchaseNo')" />
            <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="findPurchase"><x-icon name="search" />{{ __('supplier_returns.actions.find') }}</x-button>
          </div>
        </x-field>
        <p class="text-[13px] text-muted">{{ __('supplier_returns.empty.pick_purchase') }}</p>
      </form>
    </x-card>
  @else
    <form x-on:submit.prevent="go()" novalidate>
      @if ($errors->has('form'))
        <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
      @endif

      <x-card class="mb-5">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-[14.5px]">
          <p><span class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.purchase_no') }}</span><br><a href="/purchases/{{ $purchase->id }}" class="tnum font-semibold text-primary-ink hover:underline">{{ $purchase->purchase_no }}</a></p>
          <p class="min-w-0 break-words"><span class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.supplier') }}</span><br><span class="font-semibold">{{ $purchase->supplier->name ?? '' }}</span></p>
          <p><span class="text-text-2 text-[13px]">{{ __('supplier_returns.fields.purchase_date') }}</span><br>{{ \App\Support\Numeric::format($purchase->purchase_date, 'date') }}</p>
          <button type="button" wire:click="changePurchase" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('supplier_returns.actions.change_purchase') }}</button>
        </div>
      </x-card>

      <x-card :title="__('supplier_returns.title.items')" flush class="mb-5">
        <x-table :caption="__('supplier_returns.title.items')" class="min-w-[900px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('supplier_returns.fields.product') }}</x-table.th>
              <x-table.th>{{ __('supplier_returns.fields.unit') }}</x-table.th>
              <x-table.th right>{{ __('supplier_returns.fields.purchased') }}</x-table.th>
              <x-table.th right>{{ __('supplier_returns.fields.returned') }}</x-table.th>
              <x-table.th right>{{ __('supplier_returns.fields.remaining') }}</x-table.th>
              <x-table.th right>{{ __('supplier_returns.fields.in_stock') }}</x-table.th>
              <x-table.th right>{{ __('supplier_returns.fields.return_qty') }}</x-table.th>
              @if ($showCost)<x-table.th right>{{ __('supplier_returns.fields.unit_cost') }}</x-table.th><x-table.th right>{{ __('supplier_returns.fields.line_total') }}</x-table.th>@endif
            </tr>
          </x-slot:head>
          @foreach ($purchase->items as $it)
            @php($r = $returnable[$it->id] ?? null)
            @php($left = $r ? (float) $r['remaining'] : 0)
            <tr wire:key="row-{{ $it->id }}">
              <x-table.td class="break-words font-semibold">{{ $pname($it) }}</x-table.td>
              <x-table.td>{{ $it->unit->unit_name ?? '—' }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap">{{ $qtyf($r['purchased'] ?? $it->quantity) }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap">{{ $qtyf($r['returned'] ?? 0) }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ $qtyf($r['remaining'] ?? 0) }}</x-table.td>
              <x-table.td right class="tnum whitespace-nowrap">{{ $qtyf($r['in_stock'] ?? 0) }}</x-table.td>
              <x-table.td right class="w-36 relative">
                @if ($left > 0)
                  <label for="qty-{{ $it->id }}" class="sr-only">{{ __('supplier_returns.fields.return_qty') }}: {{ $pname($it) }}</label>
                  <x-input name="qty-{{ $it->id }}" wire:model.live.debounce.300ms="qty.{{ $it->id }}" inputmode="decimal" class="tnum text-right" autocomplete="off" :error="$errors->first('qty.'.$it->id)" />
                  @if ($errors->has('qty.'.$it->id))<p role="alert" class="mt-1 text-[12.5px] text-bad text-left">{{ $errors->first('qty.'.$it->id) }}</p>@endif
                @else
                  <span class="text-muted">—</span>
                @endif
              </x-table.td>
              @if ($showCost)
                <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($it->unit_cost) }}</x-table.td>
                <x-table.td right class="tnum whitespace-nowrap">{{ isset($preview['lines'][$it->id]) ? $money($preview['lines'][$it->id]) : '—' }}</x-table.td>
              @endif
            </tr>
          @endforeach
        </x-table>
        @if (collect($returnable)->every(fn ($r) => (float) $r['remaining'] <= 0))
          <p class="p-4 text-text-2">{{ __('supplier_returns.empty.no_returnable') }}</p>
        @endif
      </x-card>

      <x-card class="mb-5">
        <div class="grid gap-x-4 sm:grid-cols-2">
          <x-field :label="__('supplier_returns.fields.date')" name="date" :error="$errors->first('date')" required>
            <x-input type="date" name="date" wire:model.live="date" max="{{ now()->toDateString() }}" :error="$errors->first('date')" />
          </x-field>
          <x-field :label="__('supplier_returns.fields.reason')" name="reason" :error="$errors->first('reason')">
            <x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" :error="$errors->first('reason')" />
          </x-field>
        </div>

        @if ($preview)
          <dl class="ml-auto max-w-sm text-[14.5px]" aria-live="polite">
            @if ((float) $preview['vat_total'] > 0)<div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('vat.fields.vat') }}</dt><dd class="tnum">{{ $money($preview['vat_total']) }}</dd></div>@endif
            <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('supplier_returns.fields.total') }}</dt><dd class="tnum">{{ $money($preview['total']) }}</dd></div>
            <div class="flex justify-between gap-3 py-1 border-t border-line"><dt class="text-text-2">{{ __('supplier_returns.fields.due_before') }}</dt><dd class="tnum">{{ $money($preview['due_before']) }}</dd></div>
            <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('supplier_returns.fields.due_after') }}</dt><dd class="tnum">{{ $money($preview['due_after']) }}</dd></div>
          </dl>
          @if ($preview['advance'])<p role="status" class="mt-3 inline-flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13.5px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('supplier_returns.warnings.advance') }}</p>@endif
        @endif
      </x-card>

      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" kbd="F2" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" /><span x-text="busy ? @js(__('supplier_returns.actions.saving')) : @js(__('supplier_returns.actions.save'))">{{ __('supplier_returns.actions.save') }}</span></x-button>
        <x-button href="/supplier-returns">{{ __('supplier_returns.actions.cancel') }}</x-button>
        <p class="text-[13px] text-muted">{{ __('supplier_returns.warnings.shortcuts') }}</p>
      </div>
    </form>
  @endif
</div>

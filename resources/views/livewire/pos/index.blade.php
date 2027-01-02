{{-- contract: 016-pos v2 --}}
@php
  $bn = app()->getLocale() === 'bn';
  $config = [
      'uid' => auth()->id(), 'token' => $token, 'bn' => $bn, 'canPrice' => $canPrice, 'vatIncluded' => $vatIncluded,
      'profile' => ($profiles->firstWhere('is_default', true) ?? $profiles->first())?->id,
      'text' => collect(['added', 'not_found', 'saved', 'items_removed', 'retailer_gone', 'no_last', 'request_failed', 'print_frame'])
          ->mapWithKeys(fn ($k) => [$k => __("pos.$k")])->all(),
  ];
  $btn = 'min-h-12';
  $icon = 'grid place-items-center size-12 shrink-0 rounded-md border border-line-strong text-lg font-semibold hover:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]';
  $field = 'min-h-12! text-right tnum';
@endphp
<div wire:ignore x-data="pos(@js($config))" x-on:keydown.window="keydown($event)">
  <x-page-header :title="__('pos.title')">
    @if ($profiles->count() > 1)
      <select x-model="profile" aria-label="{{ __('printing.fields.profile') }}" class="min-h-12 rounded-md border border-line-strong bg-surface px-3 focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
        @foreach ($profiles as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
      </select>
    @endif
    @if ($profiles->isNotEmpty())
      <x-button class="{{ $btn }}" kbd="F9" x-on:click="reprint()">{{ __('pos.reprint') }}</x-button>
    @endif
    <x-button class="{{ $btn }}" kbd="Esc" x-on:click="$dispatch('open-modal', 'pos-clear')" x-bind:disabled="!rows.length">{{ __('pos.clear') }}</x-button>
  </x-page-header>

  <template x-if="pending">
    <div role="alert" class="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-warn bg-warn-soft px-4 py-3">
      <x-icon name="alert" class="text-warn shrink-0" />
      <p class="mr-auto font-medium" x-text="@js(__('pos.saved_cart')).replace(':count', digits(pending.rows.length))"></p>
      <x-button variant="primary" class="{{ $btn }}" x-on:click="resume()">{{ __('pos.continue') }}</x-button>
      <x-button class="{{ $btn }}" x-on:click="discard()">{{ __('pos.discard') }}</x-button>
    </div>
  </template>

  <div role="alert" x-show="error" x-cloak class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3">
    <p class="flex items-start gap-2 font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" /><span x-text="error"></span></p>
    <template x-for="m in otherErrors" :key="m"><p class="ml-7 text-[14px]" x-text="m"></p></template>
  </div>

  <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start" x-bind:inert="!!pending">
    <section aria-label="{{ __('pos.cart') }}" class="min-w-0">
      <div class="relative mb-4">
        <label for="pos-scan" class="sr-only">{{ __('pos.scan') }}</label>
        <x-input name="pos-scan" class="min-h-14! text-lg" x-ref="scan" x-model="q" x-on:input.debounce.200ms="typed()" x-on:keydown.enter.prevent="enter()"
          x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" autocomplete="off" enterkeyhint="search" :placeholder="__('pos.scan_placeholder')" />
        <p x-show="prefixQty" x-cloak class="mt-1 text-[13px] text-primary-ink font-semibold" x-text="@js(__('pos.qty_prefix')).replace(':qty', digits(prefixQty))"></p>
        <ul x-show="found.length && q" x-cloak class="absolute z-20 mt-1 w-full max-h-80 overflow-auto rounded-md border border-line bg-surface shadow-lg">
          <template x-for="(f, n) in found" :key="f.unit_id">
            <li><button type="button" x-on:click="pick(f)" class="flex w-full min-h-12 items-center gap-3 px-3 py-2 text-left hover:bg-surface-2" x-bind:class="n === hi && 'bg-primary-soft'">
              <span class="min-w-0 flex-1"><span class="font-semibold break-words" x-text="f.name"></span>
                <span class="text-[13px] text-text-2"> · <span x-text="f.unit_name"></span> · <span class="tnum" x-text="f.sku"></span></span></span>
              <span class="tnum whitespace-nowrap" x-text="amount(f.price)"></span>
            </button></li>
          </template>
        </ul>
      </div>

      <p x-show="!rows.length" class="rounded-md border border-line bg-surface py-10 px-4 text-center text-text-2">{{ __('pos.empty') }}</p>
      <ul x-show="rows.length" x-cloak class="rounded-md border border-line bg-surface">
        <template x-for="(r, i) in rows" :key="r.unit_id">
          <li class="flex flex-wrap items-start gap-3 border-b border-line px-3 py-3 last:border-b-0 transition-colors duration-300"
              x-bind:class="flash === r.unit_id ? 'bg-ok-soft' : (selected === i ? 'bg-primary-soft' : '')" x-on:click="selected = i" x-on:focusin="selected = i" x-bind:aria-current="selected === i">
            <span class="w-6 pt-3 text-text-2 tnum" x-text="digits(i + 1)"></span>
            <div class="min-w-0 flex-1">
              <p class="font-semibold text-lg break-words" x-text="r.name"></p>
              <p class="text-[13px] text-text-2" x-text="r.unit_name"></p>
              <p x-show="isShort(r)" class="mt-1"><x-badge status="bad">{{ __('invoices.fields.stock_short') }}: {{ __('invoices.fields.available') }} <span class="tnum" x-text="qtyText(r.available_base)"></span></x-badge></p>
              <p x-show="rowError(i)" role="alert" class="mt-1 text-[13px] text-bad" x-text="rowError(i)"></p>
            </div>
            <button type="button" class="{{ $icon }} text-text-2 hover:text-bad" aria-label="{{ __('invoices.actions.remove_row') }}" x-on:click.stop="remove(i)"><x-icon name="x" /></button>
            <div class="flex w-full flex-wrap items-end gap-3 pl-9">
            <div class="flex items-center gap-1">
              <button type="button" class="{{ $icon }}" aria-label="{{ __('pos.decrease') }}" x-on:click="step(i, -1)">−</button>
              <input type="text" inputmode="decimal" autocomplete="off" x-model="r.qty" x-on:keydown.enter.prevent="focusScan()" aria-label="{{ __('invoices.fields.quantity') }}"
                     class="w-20 min-h-12 rounded-md border border-line-strong bg-surface px-2 text-center text-lg tnum focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
              <button type="button" class="{{ $icon }}" aria-label="{{ __('pos.increase') }}" x-on:click="step(i, 1)">+</button>
            </div>
            <label class="block w-28"><span class="block text-[12px] text-text-2">{{ __('invoices.fields.unit_price') }}</span>
              @if ($canPrice)
                <input type="text" inputmode="decimal" autocomplete="off" x-model="r.unit_price" x-on:keydown.enter.prevent="focusScan()"
                       class="w-full min-h-12 rounded-md border border-line-strong bg-surface px-2 text-right tnum focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
              @else
                <output class="block min-h-12 pt-3 text-right tnum" x-text="amount(r.unit_price)"></output>
              @endif
            </label>
            <label class="block w-24"><span class="block text-[12px] text-text-2">{{ __('invoices.fields.line_discount') }}</span>
              <input type="text" inputmode="decimal" autocomplete="off" x-model="r.discount" placeholder="0" x-on:keydown.enter.prevent="focusScan()"
                     class="w-full min-h-12 rounded-md border border-line-strong bg-surface px-2 text-right tnum focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
            </label>
            <div class="ml-auto text-right"><span class="block text-[12px] text-text-2">{{ __('invoices.fields.line_total') }}</span>
              <span class="block pt-3 text-lg font-semibold tnum whitespace-nowrap" x-text="money(lineTotal(r))"></span></div>
            </div>
          </li>
        </template>
      </ul>
      <p class="mt-3 text-[13px] text-muted">{{ __('pos.shortcuts') }}</p>
    </section>

    <aside class="grid gap-4 lg:sticky lg:top-20">
      <x-card :title="__('pos.retailer')">
        <div class="relative">
          <label for="pos-retailer" class="sr-only">{{ __('invoices.fields.retailer_search') }}</label>
          <x-input name="pos-retailer" class="min-h-12!" x-ref="retailer" x-model="rq" x-on:input.debounce.250ms="searchRetailers()" x-on:keydown.enter.prevent="rfound[0] && selectRetailer(rfound[0].id)" autocomplete="off" :placeholder="__('invoices.fields.retailer_search')" />
          <ul x-show="rfound.length && rq" x-cloak class="absolute z-20 mt-1 w-full max-h-72 overflow-auto rounded-md border border-line bg-surface shadow-lg">
            <template x-for="c in rfound" :key="c.id">
              <li><button type="button" x-on:click="selectRetailer(c.id); focusScan()" class="w-full min-h-12 px-3 py-2 text-left hover:bg-surface-2"><span class="font-semibold" x-text="c.shop_name"></span> <span class="text-[13px] text-text-2 tnum" x-text="c.code + ' · ' + c.phone"></span></button></li>
            </template>
          </ul>
        </div>
        <div x-show="recent.length" x-cloak class="mt-3 flex flex-wrap gap-2" role="group" aria-label="{{ __('pos.recent') }}">
          <template x-for="c in recent" :key="c.id">
            <button type="button" x-on:click="selectRetailer(c.id); focusScan()" class="min-h-12 rounded-full border border-line-strong px-4 text-[14px] hover:bg-surface-2" x-bind:class="retailer?.id === c.id && 'bg-primary-soft text-primary-ink font-semibold'" x-text="c.name"></button>
          </template>
        </div>
        @if ($canQuickAdd)
          <x-button class="{{ $btn }} mt-3 w-full" x-on:click="openQuickAdd()"><x-icon name="plus" />{{ __('pos.new_retailer') }}</x-button>
        @endif
        <p x-show="!retailer" class="mt-3 text-text-2">{{ __('pos.no_retailer') }}</p>
        <template x-if="retailer">
          <div class="mt-3" aria-live="polite">
            <p class="text-lg font-semibold break-words" x-text="retailer.name"></p>
            <dl class="mt-2 text-[14.5px]">
              <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.current_due') }}</dt><dd class="tnum" x-text="amount(retailer.due)"></dd></div>
              <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.credit_limit') }}</dt><dd class="tnum" x-text="amount(retailer.limit)"></dd></div>
              <div class="flex justify-between gap-3 py-1" x-bind:class="overLimit && 'text-bad font-semibold'"><dt>{{ __('invoices.fields.available_credit') }}</dt><dd class="tnum" x-text="amount(retailer.available)"></dd></div>
            </dl>
            <p x-show="overLimit" role="alert" class="mt-1 flex items-center gap-1.5 text-bad font-medium"><x-icon name="alert" sm />{{ __('pos.over_limit') }}</p>
          </div>
        </template>
      </x-card>

      <x-card>
        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-3 mb-4">
          <label class="block"><span class="block text-[13px] text-text-2 mb-1">{{ __('invoices.fields.discount_type') }}</span>
            <select x-model="discountType" class="w-full min-h-12 rounded-md border border-line-strong bg-surface px-3 focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
              <option value="amount">{{ __('invoices.fields.discount_amount') }}</option>
              <option value="percent">{{ __('invoices.fields.discount_percent') }}</option>
            </select></label>
          <label class="block"><span class="block text-[13px] text-text-2 mb-1">{{ __('invoices.fields.invoice_discount') }}</span>
            <x-input name="pos-discount" class="{{ $field }}" x-model="discountValue" inputmode="decimal" autocomplete="off" placeholder="0" /></label>
        </div>
        <dl class="text-[15px]">
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.subtotal') }}</dt><dd class="tnum" x-text="money(subtotal)"></dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.discount') }}</dt><dd class="tnum" x-text="money(discountTotal)"></dd></div>
          <div x-show="vatTotal" x-cloak class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __($vatIncluded ? 'vat.fields.vat_included' : 'vat.fields.vat') }}</dt><dd class="tnum" x-text="money(vatTotal)"></dd></div>
          <div class="flex justify-between gap-3 py-2 border-t border-line text-2xl font-semibold"><dt>{{ __('invoices.fields.total') }}</dt><dd class="tnum" x-text="money(total)"></dd></div>
        </dl>

        <label for="pos-received" class="block text-[13px] text-text-2 mt-3 mb-1">{{ __('pos.received') }} <kbd class="text-xs border border-line-strong rounded px-1.5">F8</kbd></label>
        <x-input name="pos-received" class="min-h-14! text-right text-2xl font-semibold tnum" x-ref="received" x-bind:value="receivedText" x-on:input="received = $event.target.value" x-on:keydown.enter.prevent="focusScan()" inputmode="decimal" autocomplete="off" />
        <div class="mt-2 grid grid-cols-2 gap-2">
          <x-button class="{{ $btn }}" x-on:click="received = null">{{ __('pos.all_cash') }}</x-button>
          <x-button class="{{ $btn }}" x-on:click="received = '0'">{{ __('pos.all_due') }}</x-button>
        </div>
        <dl class="mt-3 text-[15px]">
          <div class="flex justify-between gap-3 py-1 font-semibold" x-bind:class="overLimit && 'text-bad'"><dt>{{ __('pos.due_after') }}</dt><dd class="tnum" x-text="money(retailer ? dueAfter : Math.max(total - receivedPaisa, 0))"></dd></div>
          <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('pos.change') }}</dt><dd class="tnum text-lg font-semibold" x-text="money(change)"></dd></div>
        </dl>

        <p x-show="anyShort" x-cloak role="alert" class="mt-3 flex items-center gap-1.5 text-[13.5px] text-bad"><x-icon name="alert" sm />{{ __('invoices.warnings.save_blocked_short') }}</p>
        <template x-if="approval">
          <div class="mt-3" aria-live="polite" x-bind:data-approval="approval.state">
            <p x-show="approval.state === 'pending'" class="flex items-start gap-2 rounded-md bg-warn-soft px-3 py-2 text-warn"><x-icon name="clock" class="mt-0.5 shrink-0" />{{ __('credit.waiting') }}</p>
            <p x-show="approval.state === 'approved'" class="flex items-start gap-2 rounded-md bg-ok-soft px-3 py-2 text-ok"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('credit.ready') }}</p>
            <p x-show="approval.state === 'expired'" class="flex items-start gap-2 rounded-md bg-surface-2 px-3 py-2 text-text-2"><x-icon name="clock" class="mt-0.5 shrink-0" />{{ __('credit.ended') }}</p>
            <p x-show="approval.state === 'rejected'" class="flex items-start gap-2 rounded-md bg-bad-soft px-3 py-2 text-bad"><x-icon name="x-circle" class="mt-0.5 shrink-0" /><span>{{ __('credit.refused') }} <span class="break-words" x-text="approval.reason"></span></span></p>
          </div>
        </template>
        <x-button variant="primary" class="min-h-16 w-full mt-3 text-xl" kbd="F2" x-on:click="save()" x-bind:disabled="!canSave" x-bind:aria-busy="saving">
          <x-icon name="check" /><span x-text="saving ? @js(__('invoices.actions.saving')) : @js(__('pos.save_print'))">{{ __('pos.save_print') }}</span>
        </x-button>
      </x-card>
    </aside>
  </div>

  <div x-ref="printArea"></div>

  <x-modal name="pos-confirm" :title="__('invoices.title.over_limit')">
    <p class="flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" /><span x-text="confirmText"></span></p>
    <dl class="mt-4 text-[14.5px]">
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.credit_limit') }}</dt><dd class="tnum" x-text="amount(retailer?.limit)"></dd></div>
      <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('pos.due_after') }}</dt><dd class="tnum text-bad" x-text="money(dueAfter)"></dd></div>
    </dl>
    <x-slot:footer>
      <x-button class="{{ $btn }}" x-on:click="$dispatch('close-modal')">{{ __('invoices.actions.go_back') }}</x-button>
      <x-button variant="danger" class="{{ $btn }}" x-on:click="$dispatch('close-modal'); save(true)">{{ __('invoices.actions.confirm_save') }}</x-button>
    </x-slot:footer>
  </x-modal>

  <x-modal name="pos-approval" :title="__('credit.ask_title')">
    <p class="flex items-start gap-2 text-bad font-medium"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('credit.needed') }}</p>
    <dl class="mt-4 text-[14.5px]">
      <div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('invoices.fields.credit_limit') }}</dt><dd class="tnum" x-text="amount(retailer?.limit)"></dd></div>
      <div class="flex justify-between gap-3 py-1 font-semibold border-t border-line"><dt>{{ __('pos.due_after') }}</dt><dd class="tnum text-bad" x-text="money(dueAfter)"></dd></div>
    </dl>
    <label class="mt-4 block"><span class="mb-1 block text-[13px] text-text-2">{{ __('credit.note') }}</span>
      <x-input name="pos-approval-note" class="min-h-12!" x-model="approvalNote" maxlength="255" autocomplete="off" x-on:keydown.enter.prevent="askApproval()" /></label>
    <p class="mt-1.5 text-[13px] text-muted">{{ __('credit.note_hint') }}</p>
    <p x-show="approvalError" role="alert" class="mt-2 text-[13.5px] text-bad" x-text="approvalError"></p>
    <x-slot:footer>
      <x-button class="{{ $btn }}" x-on:click="$dispatch('close-modal')">{{ __('invoices.actions.go_back') }}</x-button>
      <x-button variant="primary" class="{{ $btn }}" x-on:click="askApproval()" x-bind:disabled="asking">{{ __('credit.ask') }}</x-button>
    </x-slot:footer>
  </x-modal>

  <x-modal name="pos-clear" :title="__('pos.clear_title')">
    <p class="text-text-2">{{ __('pos.clear_text') }}</p>
    <x-slot:footer>
      <x-button class="{{ $btn }}" x-on:click="$dispatch('close-modal')">{{ __('pos.keep') }}</x-button>
      <x-button variant="danger" class="{{ $btn }}" x-on:click="clear()">{{ __('pos.clear') }}</x-button>
    </x-slot:footer>
  </x-modal>

  @if ($canQuickAdd)
    <x-modal name="pos-quick-add" :title="__('pos.new_retailer')">
      <form x-on:submit.prevent="quickAdd()" novalidate class="grid gap-3">
        @foreach (['shop_name' => 'text', 'phone' => 'tel'] as $key => $type)
          <label class="block"><span class="block text-[13px] text-text-2 mb-1">{{ __("pos.$key") }} <span class="text-bad" aria-hidden="true">*</span></span>
            <x-input name="pos-{{ $key }}" :type="$type" class="min-h-12!" x-model="quick.{{ $key }}" autocomplete="off" required />
            <span x-show="quickErrors.{{ $key }}" role="alert" class="block mt-1 text-[13px] text-bad" x-text="quickErrors.{{ $key }}"></span></label>
        @endforeach
        <label class="block"><span class="block text-[13px] text-text-2 mb-1">{{ __('pos.area') }}</span>
          <select x-model="quick.area_id" class="w-full min-h-12 rounded-md border border-line-strong bg-surface px-3 focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
            <option value="">{{ __('pos.no_area') }}</option>
            @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
          </select>
          <span x-show="quickErrors.area_id" role="alert" class="block mt-1 text-[13px] text-bad" x-text="quickErrors.area_id"></span></label>
        <x-button type="submit" variant="primary" class="{{ $btn }}" x-bind:disabled="quickBusy">{{ __('pos.create') }}</x-button>
      </form>
    </x-modal>
  @endif
</div>

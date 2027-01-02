{{-- spec: 021-other-income-and-owner-money · $kind is income or owner --}}
@php
  $owner = $kind === 'owner';
  $fmt = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div x-data x-on:keydown.window="if ($event.key === 'F2' && $wire.dialog === 'add') { $event.preventDefault(); $wire.save() }">
  <x-page-header :title="__('other_money.'.$kind.'.title')" :subtitle="__('other_money.'.$kind.'.subtitle')">
    <x-button variant="primary" wire:click="openAdd"><x-icon name="plus" />{{ __('other_money.'.$kind.'.add') }}</x-button>
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-4">
      <div><label for="om-from" class="sr-only">{{ __('other_money.fields.from') }}</label><x-input type="date" name="om-from" wire:model.live="dateFrom" :title="__('other_money.fields.from')" /></div>
      <div><label for="om-to" class="sr-only">{{ __('other_money.fields.to') }}</label><x-input type="date" name="om-to" wire:model.live="dateTo" :title="__('other_money.fields.to')" /></div>
      <div>
        <label for="om-account" class="sr-only">{{ __('other_money.fields.account') }}</label>
        <x-select name="om-account" wire:model.live="accountFilter"><option value="">{{ __('other_money.fields.all_accounts') }}</option>@foreach ($accountNames as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-select>
      </div>
      <div>
        <label for="om-status" class="sr-only">{{ __('other_money.fields.status') }}</label>
        <x-select name="om-status" wire:model.live="status"><option value="">{{ __('other_money.fields.all_status') }}</option><option value="active">{{ __('other_money.status.active') }}</option><option value="void">{{ __('other_money.status.void') }}</option></x-select>
      </div>
    </div>

    @if ($rows->isEmpty())
      <x-empty-state icon="cash" :title="__('other_money.empty.'.($filtered ? 'filtered' : $kind))" />
    @else
      <dl class="flex flex-wrap gap-x-8 gap-y-2 px-4 py-3 border-b border-line">
        @foreach ($totals as $key => $total)<div><dt class="text-[13px] text-text-2">{{ __('other_money.totals.'.$key) }}</dt><dd class="tnum font-semibold">{{ $fmt($total) }}</dd></div>@endforeach
      </dl>
      <x-table :caption="__('other_money.'.$kind.'.title')" class="min-w-[900px]">
        <x-slot:head>
          <tr>
            <x-table.th>{{ __('other_money.fields.no') }}</x-table.th>
            <x-table.th>{{ __('other_money.fields.date') }}</x-table.th>
            <x-table.th>{{ __('other_money.fields.'.($owner ? 'type' : 'title')) }}</x-table.th>
            <x-table.th>{{ __('other_money.fields.account') }}</x-table.th>
            <x-table.th right>{{ __('other_money.fields.amount') }}</x-table.th>
            <x-table.th>{{ __('other_money.fields.status') }}</x-table.th>
            <x-table.th>{{ __('other_money.fields.note') }}</x-table.th>
            <x-table.th right>{{ __('other_money.fields.actions') }}</x-table.th>
          </tr>
        </x-slot:head>
        @foreach ($rows as $r)
          @php($void = $r->status === 'void')
          @php($no = $owner ? $r->txn_no : $r->income_no)
          <tr wire:key="om-{{ $r->id }}" @class(['hover:bg-surface-2', 'text-muted' => $void])>
            <x-table.td class="tnum whitespace-nowrap font-semibold">{{ $no }}</x-table.td>
            <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($owner ? $r->txn_date : $r->income_date, 'date') }}</x-table.td>
            <x-table.td class="break-words">@if ($owner)<span class="inline-flex items-center gap-1.5 whitespace-nowrap"><x-icon name="in" sm @class(['rotate-180' => $r->type !== 'capital']) />{{ __('other_money.type.'.$r->type) }}</span>@else{{ $r->title }}@endif</x-table.td>
            <x-table.td class="break-words">{{ $r->account->name }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap font-semibold {{ $void ? 'line-through' : '' }}">{{ $fmt($r->amount) }}</x-table.td>
            <x-table.td><x-badge :status="$void ? 'bad' : 'ok'">{{ __('other_money.status.'.$r->status) }}</x-badge></x-table.td>
            <x-table.td class="break-words text-text-2">{{ $r->note }}@if ($void)<span class="block text-[13px]">{{ __('other_money.void_info', ['reason' => $r->void_reason, 'name' => $r->voider?->name ?? '—', 'at' => \App\Support\Numeric::format($r->voided_at, 'datetime')]) }}</span>@endif</x-table.td>
            <x-table.td right>@if (! $void)<x-button variant="danger" class="whitespace-nowrap" wire:click="openVoid({{ $r->id }})" aria-label="{{ __('other_money.actions.void') }}: {{ $no }}">{{ __('other_money.actions.void') }}</x-button>@endif</x-table.td>
          </tr>
        @endforeach
      </x-table>
      @if ($rows->hasPages())<div class="p-4 border-t border-line">{{ $rows->links() }}</div>@endif
    @endif
  </x-card>

  @if ($dialog === 'add')
    <x-dialog :title="__('other_money.'.$kind.'.add')" class="max-h-[calc(100dvh-2rem)] overflow-y-auto">
      <form wire:submit="save" novalidate>
        @if ($errors->has('form'))<p role="alert" class="mb-3 text-[13.5px] text-bad">{{ $errors->first('form') }}</p>@endif
        @if ($owner)
          <x-field :label="__('other_money.fields.type')" name="type" :error="$errors->first('type')" required>
            <x-select name="type" wire:model.live="type" :error="$errors->first('type')"><option value="">{{ __('other_money.fields.choose') }}</option><option value="capital">{{ __('other_money.type.capital') }}</option><option value="withdrawal">{{ __('other_money.type.withdrawal') }}</option></x-select>
          </x-field>
        @else
          <x-field :label="__('other_money.fields.title')" name="title" :error="$errors->first('title')" required><x-input name="title" wire:model="title" maxlength="120" :placeholder="__('other_money.fields.title_hint')" :error="$errors->first('title')" autocomplete="off" /></x-field>
        @endif
        <x-field :label="__('other_money.fields.account')" name="accountId" :error="$errors->first('accountId')" :helper="$warnings['balance'] !== null ? __('other_money.fields.balance', ['balance' => $fmt($warnings['balance'])]) : null" required>
          <x-select name="accountId" wire:model.live="accountId" :error="$errors->first('accountId')"><option value="">{{ __('other_money.fields.choose') }}</option>@foreach ($accounts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-select>
        </x-field>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <x-field :label="__('other_money.fields.amount')" name="amount" :error="$errors->first('amount')" required><x-input name="amount" wire:model.live.debounce.300ms="amount" inputmode="decimal" class="tnum text-right" :error="$errors->first('amount')" autocomplete="off" /></x-field>
          <x-field :label="__('other_money.fields.date')" name="date" :error="$errors->first('date')" required><x-input type="date" name="date" wire:model.live="date" max="{{ today()->toDateString() }}" :error="$errors->first('date')" /></x-field>
        </div>
        <div aria-live="polite">
          @if ($type === 'withdrawal' && $warnings['low_balance'])<p class="mb-4 flex items-start gap-1.5 rounded-md bg-bad-soft text-bad px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('other_money.warnings.low_balance') }}</p>@endif
          @if ($warnings['old_date'])<p class="mb-4 flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('other_money.warnings.old_date') }}</p>@endif
        </div>
        <x-field :label="__('other_money.fields.note')" name="note" :error="$errors->first('note')"><x-input name="note" wire:model="note" maxlength="255" :error="$errors->first('note')" autocomplete="off" /></x-field>
        <div class="flex flex-wrap justify-end gap-2">
          <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
          <x-button type="submit" variant="primary" kbd="F2" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
        </div>
      </form>
    </x-dialog>
  @elseif ($dialog === 'void')
    <x-dialog :title="__('other_money.actions.void').' '.$voidNo">
      <form wire:submit="confirmVoid" novalidate>
        <p class="mb-4 text-text-2">{{ __('other_money.warnings.void') }}</p>
        <x-field :label="__('other_money.fields.reason')" name="reason" :error="$errors->first('reason') ?: $errors->first('form')" required><x-input name="reason" wire:model="reason" maxlength="255" :error="$errors->first('reason')" autocomplete="off" /></x-field>
        <div class="flex flex-wrap justify-end gap-2">
          <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
          <x-button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('other_money.actions.void') }}</x-button>
        </div>
      </form>
    </x-dialog>
  @endif
</div>

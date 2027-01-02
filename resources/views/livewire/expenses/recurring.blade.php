{{-- spec: 020-recurring-expense --}}
@php
  $catName = fn ($c) => $c ? (app()->getLocale() === 'bn' && $c->name_bn ? $c->name_bn : $c->name_en) : '';
  $n = fn ($v) => \App\Support\Numeric::format($v);
  $overdue = fn (int $days) => $days === 0 ? __('recurring.status.due_today') : __('recurring.status.overdue', ['days' => $n($days)]);
@endphp
<div>
  <x-page-header :title="__('recurring.title.index')" :subtitle="__('recurring.subtitle.index')">
    <x-button href="/expenses"><x-icon name="chevron-down" class="rotate-90" />{{ __('expenses.actions.back') }}</x-button>
    @if ($canManage)<x-button variant="primary" wire:click="openEdit"><x-icon name="plus" />{{ __('recurring.actions.add') }}</x-button>@endif
  </x-page-header>

  @if ($paidNo !== '')<p role="status" class="mb-4 rounded-md border border-ok bg-ok-soft text-ok px-4 py-3 flex items-start gap-2"><x-icon name="check" class="mt-0.5 shrink-0" /><span>{{ __('expenses.toast.created', ['no' => $paidNo]) }} <a href="/expenses/{{ $paidNo }}" class="font-semibold underline">{{ __('expenses.actions.view') }}</a></span></p>@endif

  <x-card :title="__('recurring.title.due')" class="mb-5">
    @if ($due->isEmpty())
      <p class="text-text-2">{{ __('recurring.empty.due') }}</p>
    @else
      <ul class="divide-y divide-line">
        @foreach ($due as $d)
          <li wire:key="due-{{ $d->item->id }}" class="py-3 flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1 basis-56 break-words"><p class="font-semibold">{{ $d->item->title }}</p><p class="text-[13.5px] text-text-2">{{ $catName($d->item->category) }} · {{ $d->item->account->name }}</p></div>
            <x-badge :status="$d->daysOverdue ? 'bad' : 'warn'">{{ $overdue($d->daysOverdue) }}</x-badge>
            <span class="tnum font-semibold whitespace-nowrap">{{ \App\Support\Money::format($d->item->amount) }}</span>
            @if ($canPay)<x-button variant="primary" wire:click="openPay({{ $d->item->id }})" aria-label="{{ __('recurring.actions.pay') }}: {{ $d->item->title }}">{{ __('recurring.actions.pay') }}</x-button>@endif
          </li>
        @endforeach
      </ul>
    @endif
  </x-card>

  <x-card flush>
    <div class="p-4 border-b border-line max-w-xs">
      <label for="rc-state" class="sr-only">{{ __('expenses.fields.status') }}</label>
      <x-select name="rc-state" wire:model.live="state">
        <option value="">{{ __('expenses.fields.all_status') }}</option>
        <option value="active">{{ __('expenses.status.active') }}</option>
        <option value="inactive">{{ __('expenses.status.inactive') }}</option>
      </x-select>
    </div>
    @if ($items->isEmpty())
      <x-empty-state icon="card" :title="__($state === '' ? 'recurring.empty.index' : 'recurring.empty.filtered')" />
    @else
      <x-table :caption="__('recurring.title.index')" class="min-w-[960px]">
        <x-slot:head>
          <tr>
            <x-table.th>{{ __('recurring.fields.title') }}</x-table.th>
            <x-table.th>{{ __('expenses.fields.category') }}</x-table.th>
            <x-table.th>{{ __('expenses.fields.account') }}</x-table.th>
            <x-table.th right>{{ __('expenses.fields.amount') }}</x-table.th>
            <x-table.th right>{{ __('recurring.fields.day') }}</x-table.th>
            <x-table.th>{{ __('recurring.fields.this_month') }}</x-table.th>
            @if ($canManage)<x-table.th right>{{ __('expenses.fields.actions') }}</x-table.th>@endif
          </tr>
        </x-slot:head>
        @foreach ($items as $i)
          <tr wire:key="rc-{{ $i->id }}" @class(['hover:bg-surface-2', 'text-muted' => ! $i->is_active])>
            <x-table.td class="break-words font-semibold">{{ $i->title }}</x-table.td>
            <x-table.td class="break-words">{{ $catName($i->category) }}</x-table.td>
            <x-table.td class="break-words">{{ $i->account->name }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap">{{ \App\Support\Money::format($i->amount) }}</x-table.td>
            <x-table.td right class="tnum">{{ $n($i->day_of_month) }}</x-table.td>
            <x-table.td>
              @if ($paidOn->has($i->id))
                <x-badge status="ok">{{ __('recurring.status.paid', ['date' => \App\Support\Numeric::format($paidOn[$i->id], 'date')]) }}</x-badge>
              @elseif (! $i->is_active)
                <x-badge>{{ __('expenses.status.inactive') }}</x-badge>
              @elseif (today()->day >= $i->day_of_month)
                <x-badge :status="today()->day > $i->day_of_month ? 'bad' : 'warn'">{{ $overdue(today()->day - $i->day_of_month) }}</x-badge>
              @else
                <x-badge status="info">{{ __('recurring.status.upcoming') }}</x-badge>
              @endif
            </x-table.td>
            @if ($canManage)
              <x-table.td right>
                <div class="flex justify-end gap-2">
                  <x-button wire:click="openEdit({{ $i->id }})"><x-icon name="edit" />{{ __('recurring.actions.edit') }}</x-button>
                  <x-button :variant="$i->is_active ? 'danger' : 'secondary'" wire:click="setActive({{ $i->id }}, {{ $i->is_active ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="setActive">{{ __('expenses.actions.'.($i->is_active ? 'deactivate' : 'reactivate')) }}</x-button>
                </div>
              </x-table.td>
            @endif
          </tr>
        @endforeach
      </x-table>
    @endif
  </x-card>

  @if ($dialog !== '')
    @php($pay = $dialog === 'pay')
    <x-dialog :title="$pay ? __('recurring.title.pay', ['title' => $title]) : __($itemId ? 'recurring.title.edit' : 'recurring.actions.add')" class="max-h-[calc(100dvh-2rem)] overflow-y-auto">
      <form wire:submit="{{ $pay ? 'pay' : 'save' }}" novalidate>
        @if ($errors->has('form'))<p role="alert" class="mb-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif
        @if ($pay)
          <p class="mb-4 text-text-2">{{ __('expenses.fields.category') }}: {{ $catName($item?->category) }}</p>
        @else
          <x-field :label="__('recurring.fields.title')" name="title" :error="$errors->first('title')" required><x-input name="title" wire:model="title" maxlength="100" :placeholder="__('recurring.fields.title_hint')" :error="$errors->first('title')" autocomplete="off" /></x-field>
          <x-field :label="__('expenses.fields.category')" name="categoryId" :error="$errors->first('categoryId')" required>
            <x-select name="categoryId" wire:model="categoryId" :error="$errors->first('categoryId')"><option value="">{{ __('expenses.fields.choose') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $catName($c) }}</option>@endforeach</x-select>
          </x-field>
        @endif
        <x-field :label="__('expenses.fields.account')" name="accountId" :error="$errors->first('accountId')" required>
          <x-select name="accountId" wire:model="accountId" :error="$errors->first('accountId')"><option value="">{{ __('expenses.fields.choose') }}</option>@foreach ($accounts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-select>
        </x-field>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <x-field :label="__('expenses.fields.amount')" name="amount" :error="$errors->first('amount')" required><x-input name="amount" wire:model="amount" inputmode="decimal" class="tnum" :error="$errors->first('amount')" autocomplete="off" /></x-field>
          @if ($pay)
            <x-field :label="__('expenses.fields.date')" name="date" :error="$errors->first('date')" required><x-input type="date" name="date" wire:model="date" max="{{ today()->toDateString() }}" :error="$errors->first('date')" /></x-field>
          @else
            <x-field :label="__('recurring.fields.day_long')" name="day" :error="$errors->first('day')" required><x-input name="day" wire:model="day" inputmode="numeric" maxlength="2" class="tnum" :error="$errors->first('day')" autocomplete="off" /></x-field>
          @endif
        </div>
        @if ($pay)
          <div class="mb-4">
            <label for="receipt" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('expenses.fields.receipt') }}</label>
            <input id="receipt" type="file" wire:model="receipt" accept="image/jpeg,image/png,image/webp,application/pdf" aria-describedby="receipt-msg" @if ($errors->has('receipt')) aria-invalid="true" @endif
              class="block w-full text-[13px] text-text-2 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-line-strong file:bg-surface file:px-4 file:py-2 file:font-medium file:text-text hover:file:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
            <p id="receipt-msg" @class(['mt-1.5 text-[13px]', 'text-bad' => $errors->has('receipt'), 'text-muted' => ! $errors->has('receipt')]) @if ($errors->has('receipt')) role="alert" @endif>{{ $errors->first('receipt') ?: __('expenses.receipt.hint') }}</p>
          </div>
          <x-field :label="__('expenses.fields.note')" name="note" :error="$errors->first('note')"><x-input name="note" wire:model="note" maxlength="255" :placeholder="$title" :error="$errors->first('note')" autocomplete="off" /></x-field>
        @endif
        <div class="flex flex-wrap justify-end gap-2">
          <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save,pay,receipt">{{ __($pay ? 'recurring.actions.confirm_pay' : 'common.save') }}</x-button>
        </div>
      </form>
    </x-dialog>
  @endif
</div>

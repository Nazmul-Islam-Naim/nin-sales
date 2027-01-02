{{-- contract: 017-expense v2 --}}
@php
  $catName = fn ($c) => $c ? (app()->getLocale() === 'bn' && $c->name_bn ? $c->name_bn : $c->name_en) : '';
@endphp
<div>
  <x-page-header :title="__('expenses.title.index')" :subtitle="__('expenses.subtitle.index')">
    <x-button href="/expenses/recurring"><x-icon name="clock" />{{ __('recurring.actions.open') }}</x-button>
    @if ($canManage)<x-button href="/expenses/categories"><x-icon name="gear" />{{ __('expenses.actions.categories') }}</x-button>@endif
    @if ($canCreate)<x-button variant="primary" href="/expenses/create"><x-icon name="plus" />{{ __('expenses.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-6">
      <div>
        <label for="ex-category" class="sr-only">{{ __('expenses.fields.category') }}</label>
        <x-select name="ex-category" wire:model.live="category">
          <option value="">{{ __('expenses.fields.all_categories') }}</option>
          @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $catName($c) }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="ex-account" class="sr-only">{{ __('expenses.fields.account') }}</label>
        <x-select name="ex-account" wire:model.live="accountFilter">
          <option value="">{{ __('expenses.fields.all_accounts') }}</option>
          @foreach ($accountNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="ex-from" class="sr-only">{{ __('expenses.fields.from') }}</label>
        <x-input type="date" name="ex-from" wire:model.live="dateFrom" :title="__('expenses.fields.from')" />
      </div>
      <div>
        <label for="ex-to" class="sr-only">{{ __('expenses.fields.to') }}</label>
        <x-input type="date" name="ex-to" wire:model.live="dateTo" :title="__('expenses.fields.to')" />
      </div>
      <div>
        <label for="ex-status" class="sr-only">{{ __('expenses.fields.status') }}</label>
        <x-select name="ex-status" wire:model.live="status">
          <option value="">{{ __('expenses.fields.all_status') }}</option>
          <option value="active">{{ __('expenses.status.active') }}</option>
          <option value="void">{{ __('expenses.status.void') }}</option>
        </x-select>
      </div>
      <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model.live="withReceipt" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><span>{{ __('expenses.fields.with_receipt') }}</span></label>
    </div>

    @if ($expenses->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('expenses.empty.filtered')" />
      @else
        <x-empty-state icon="card" :title="__('expenses.empty.index')">
          @if ($canCreate)<x-button variant="primary" href="/expenses/create"><x-icon name="plus" />{{ __('expenses.actions.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="category,accountFilter,dateFrom,dateTo,status,withReceipt,gotoPage,nextPage,previousPage">
        <x-table :caption="__('expenses.title.index')" class="min-w-[960px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('expenses.fields.expense_no') }}</x-table.th>
              <x-table.th>{{ __('expenses.fields.date') }}</x-table.th>
              <x-table.th>{{ __('expenses.fields.category') }}</x-table.th>
              <x-table.th>{{ __('expenses.fields.account') }}</x-table.th>
              <x-table.th right>{{ __('expenses.fields.amount') }}</x-table.th>
              <x-table.th>{{ __('expenses.fields.receipt') }}</x-table.th>
              <x-table.th>{{ __('expenses.fields.status') }}</x-table.th>
              <x-table.th>{{ __('expenses.fields.note') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($expenses as $x)
            @php($void = $x->status === 'void')
            <tr wire:key="expense-{{ $x->id }}" @class(['hover:bg-surface-2', 'text-muted' => $void])>
              <x-table.td class="tnum whitespace-nowrap"><a href="/expenses/{{ $x->expense_no }}" class="font-semibold text-primary-ink hover:underline">{{ $x->expense_no }}</a></x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($x->expense_date, 'date') }}</x-table.td>
              <x-table.td class="break-words">{{ $catName($x->category) }}</x-table.td>
              <x-table.td class="break-words">{{ $x->account?->name ?? '#'.$x->account_id }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $void ? 'line-through' : '' }}">{{ \App\Support\Money::format($x->amount) }}</x-table.td>
              <x-table.td class="whitespace-nowrap">
                @if ($x->receipt_path)
                  <a href="/expenses/{{ $x->expense_no }}/receipt" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-primary-ink hover:underline"><x-icon name="doc" sm />{{ __('expenses.receipt.yes') }}</a>
                @else
                  <span class="inline-flex items-center gap-1.5 text-muted"><x-icon name="x" sm />{{ __('expenses.receipt.none') }}</span>
                @endif
              </x-table.td>
              <x-table.td><x-badge :status="$void ? 'bad' : 'ok'">{{ __('expenses.status.'.($void ? 'void' : 'active')) }}</x-badge></x-table.td>
              <x-table.td class="break-words text-text-2">{{ \Illuminate\Support\Str::limit((string) $x->note, 40) }}</x-table.td>
            </tr>
          @endforeach
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="4">{{ __('expenses.fields.total') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap tnum">{{ \App\Support\Money::format($total) }}</x-table.td>
            <x-table.td colspan="3"></x-table.td>
          </tr>
        </x-table>
      </div>
      @if ($expenses->hasPages())<div class="p-4 border-t border-line">{{ $expenses->links() }}</div>@endif
    @endif
  </x-card>
</div>

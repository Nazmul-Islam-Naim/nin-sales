{{-- contract: 013-payment-collection v1 · print: 015-print-and-printer-profiles v1 --}}
<div>
  <x-page-header :title="__('payments.title.index')" :subtitle="__('payments.subtitle.index')">
    @if ($canCreate)<x-button variant="primary" href="/payments/create"><x-icon name="plus" />{{ __('payments.actions.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-6">
      <div>
        <label for="pay-q" class="sr-only">{{ __('payments.fields.search') }}</label>
        <x-input name="pay-q" wire:model.live.debounce.300ms="q" :placeholder="__('payments.fields.search')" autocomplete="off" />
      </div>
      <div>
        <label for="pay-retailer" class="sr-only">{{ __('payments.fields.retailer') }}</label>
        <x-select name="pay-retailer" wire:model.live="retailer">
          <option value="">{{ __('payments.fields.all_retailers') }}</option>
          @foreach ($retailers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="pay-account" class="sr-only">{{ __('payments.fields.account') }}</label>
        <x-select name="pay-account" wire:model.live="accountFilter">
          <option value="">{{ __('payments.fields.all_accounts') }}</option>
          @foreach ($accountNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="pay-from" class="sr-only">{{ __('payments.fields.from') }}</label>
        <x-input type="date" name="pay-from" wire:model.live="dateFrom" :title="__('payments.fields.from')" />
      </div>
      <div>
        <label for="pay-to" class="sr-only">{{ __('payments.fields.to') }}</label>
        <x-input type="date" name="pay-to" wire:model.live="dateTo" :title="__('payments.fields.to')" />
      </div>
      <div>
        <label for="pay-status" class="sr-only">{{ __('payments.fields.status') }}</label>
        <x-select name="pay-status" wire:model.live="status">
          <option value="">{{ __('payments.fields.all_status') }}</option>
          <option value="active">{{ __('payments.status.active') }}</option>
          <option value="reversed">{{ __('payments.status.reversed') }}</option>
        </x-select>
      </div>
    </div>

    @if ($payments->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('payments.empty.filtered')" />
      @else
        <x-empty-state icon="cash" :title="__('payments.empty.index')">
          @if ($canCreate)<x-button variant="primary" href="/payments/create"><x-icon name="plus" />{{ __('payments.actions.add') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="q,retailer,accountFilter,dateFrom,dateTo,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('payments.title.index')" class="min-w-[960px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('payments.fields.payment_no') }}</x-table.th>
              <x-table.th>{{ __('payments.fields.date') }}</x-table.th>
              <x-table.th>{{ __('payments.fields.retailer') }}</x-table.th>
              <x-table.th right>{{ __('payments.fields.amount') }}</x-table.th>
              <x-table.th>{{ __('payments.fields.account') }}</x-table.th>
              <x-table.th>{{ __('payments.fields.source') }}</x-table.th>
              <x-table.th>{{ __('payments.fields.status') }}</x-table.th>
              <x-table.th>{{ __('payments.fields.user') }}</x-table.th>
              <x-table.th><span class="sr-only">{{ __('payments.actions.reverse') }}</span></x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($payments as $pay)
            @php($rev = $pay->status === 'reversed')
            <tr wire:key="pay-{{ $pay->id }}" @class(['hover:bg-surface-2', 'text-muted' => $rev])>
              <x-table.td class="tnum whitespace-nowrap">{{ $pay->payment_no }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($pay->paid_on, 'date') }}</x-table.td>
              <x-table.td class="break-words"><a href="/retailers/{{ $pay->retailer_id }}" class="text-primary-ink hover:underline">{{ $retailers[$pay->retailer_id] ?? '#'.$pay->retailer_id }}</a></x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $rev ? 'line-through' : '' }}">{{ \App\Support\Money::format($pay->amount) }}</x-table.td>
              <x-table.td class="break-words">{{ $accountNames[$pay->account_id] ?? '#'.$pay->account_id }}@if ($pay->reference)<p class="tnum text-[12.5px] text-text-2 break-all">{{ $pay->reference }}</p>@endif</x-table.td>
              <x-table.td class="whitespace-nowrap">
                @if ($pay->invoice_id && isset($invoiceNos[$pay->invoice_id]))<a href="/invoices/{{ $invoiceNos[$pay->invoice_id] }}" class="text-primary-ink hover:underline tnum">{{ $invoiceNos[$pay->invoice_id] }}</a>@else{{ __('payments.fields.collection') }}@endif
              </x-table.td>
              <x-table.td>
                @if ($rev)
                  <x-badge status="bad">{{ __('payments.status.reversed') }}</x-badge>
                  <p class="mt-1 text-[12.5px] text-text-2 break-words">{{ __('payments.fields.reason') }}: {{ $pay->reverse_reason }}</p>
                @else
                  <x-badge status="ok">{{ __('payments.status.active') }}</x-badge>
                @endif
              </x-table.td>
              <x-table.td class="break-words">{{ $users[$pay->created_by] ?? '' }}</x-table.td>
              <x-table.td right><div class="flex justify-end gap-2"><x-print-button route="payments.receipt" :param="$pay->payment_no" :label="__('payments.actions.print_receipt')" />@if (isset($chequeNos[$pay->id]))<x-button :href="route('cheques.index', ['direction' => 'received', 'state' => 'all', 'q' => $chequeNos[$pay->id]])">{{ __('cheques.one') }}</x-button>@elseif ($canReverse && ! $rev)<x-button variant="danger" wire:click="openReverse({{ $pay->id }})">{{ __('payments.actions.reverse') }}</x-button>@endif</div></x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($payments->hasPages())<div class="p-4 border-t border-line">{{ $payments->links() }}</div>@endif
    @endif
  </x-card>

  @if ($reversing)
    <x-dialog :title="__('payments.title.reverse', ['no' => $reversing->payment_no])">
      <p class="text-text-2">{{ __('payments.warnings.reverse_text') }}</p>
      <dl class="mt-3 text-[14.5px]"><div class="flex justify-between gap-3 py-1"><dt class="text-text-2">{{ __('payments.fields.amount') }}</dt><dd class="tnum font-semibold">{{ \App\Support\Money::format($reversing->amount) }}</dd></div></dl>
      <x-field :label="__('payments.fields.reason')" name="reason" class="mt-4 !mb-0" required>
        <x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('payments.actions.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmReverse" wire:loading.attr="disabled" wire:target="confirmReverse">{{ __('payments.actions.confirm_reverse') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

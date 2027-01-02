{{-- contract: 010-purchase-and-supplier-payment v1 --}}
<div>
  <x-page-header :title="__('purchases.title.payments')" :subtitle="__('purchases.subtitle.payments')">
    @if ($canCreate)<x-button variant="primary" href="/supplier-payments/create"><x-icon name="plus" />{{ __('purchases.actions.new_payment') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-5">
      <div>
        <label for="sp-supplier" class="sr-only">{{ __('purchases.fields.supplier') }}</label>
        <x-select name="sp-supplier" wire:model.live="supplier">
          <option value="">{{ __('purchases.fields.all_suppliers') }}</option>
          @foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="sp-account" class="sr-only">{{ __('purchases.fields.account') }}</label>
        <x-select name="sp-account" wire:model.live="accountFilter">
          <option value="">{{ __('purchases.fields.account') }}</option>
          @foreach ($accountNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="sp-from" class="sr-only">{{ __('purchases.fields.from') }}</label>
        <x-input type="date" name="sp-from" wire:model.live="dateFrom" :title="__('purchases.fields.from')" />
      </div>
      <div>
        <label for="sp-to" class="sr-only">{{ __('purchases.fields.to') }}</label>
        <x-input type="date" name="sp-to" wire:model.live="dateTo" :title="__('purchases.fields.to')" />
      </div>
      <div>
        <label for="sp-status" class="sr-only">{{ __('purchases.fields.status') }}</label>
        <x-select name="sp-status" wire:model.live="status">
          <option value="">{{ __('purchases.fields.all_status') }}</option>
          <option value="active">{{ __('purchases.status.active') }}</option>
          <option value="reversed">{{ __('purchases.status.reversed') }}</option>
        </x-select>
      </div>
    </div>

    @if ($payments->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('purchases.empty.payments_filtered')" />
      @else
        <x-empty-state icon="cash" :title="__('purchases.empty.payments')">
          @if ($canCreate)<x-button variant="primary" href="/supplier-payments/create"><x-icon name="plus" />{{ __('purchases.actions.new_payment') }}</x-button>@endif
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="supplier,accountFilter,dateFrom,dateTo,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('purchases.title.payments')" class="min-w-[880px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('purchases.fields.payment_no') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.date') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.supplier') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.account') }}</x-table.th>
              <x-table.th right>{{ __('purchases.fields.amount') }}</x-table.th>
              <x-table.th>{{ __('purchases.fields.status') }}</x-table.th>
              <x-table.th><span class="sr-only">{{ __('purchases.actions.reverse') }}</span></x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($payments as $pay)
            @php($rev = $pay->status === 'reversed')
            <tr wire:key="spay-{{ $pay->id }}" @class(['hover:bg-surface-2', 'text-muted' => $rev])>
              <x-table.td class="tnum whitespace-nowrap">{{ $pay->payment_no }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($pay->paid_on, 'date') }}</x-table.td>
              <x-table.td class="break-words"><a href="/suppliers/{{ $pay->supplier_id }}" class="text-primary-ink hover:underline">{{ $suppliers[$pay->supplier_id] ?? '#'.$pay->supplier_id }}</a></x-table.td>
              <x-table.td class="break-words">{{ $accountNames[$pay->account_id] ?? '#'.$pay->account_id }}@if ($pay->reference)<p class="tnum text-[12.5px] text-text-2 break-all">{{ $pay->reference }}</p>@endif</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum font-semibold {{ $rev ? 'line-through' : '' }}">{{ \App\Support\Money::format($pay->amount) }}</x-table.td>
              <x-table.td>
                @if ($rev)
                  <x-badge status="bad">{{ __('purchases.status.reversed') }}</x-badge>
                  <p class="mt-1 text-[12.5px] text-text-2 break-words">{{ __('purchases.fields.reason') }}: {{ $pay->reverse_reason }} · {{ $users[$pay->reversed_by] ?? '' }}</p>
                @else
                  <x-badge status="ok">{{ __('purchases.status.active') }}</x-badge>
                @endif
              </x-table.td>
              <x-table.td right>@if (isset($chequeNos[$pay->id]))<x-button :href="route('cheques.index', ['direction' => 'issued', 'state' => 'all', 'q' => $chequeNos[$pay->id]])">{{ __('cheques.one') }}</x-button>@elseif ($canReverse && ! $rev)<x-button variant="danger" wire:click="openReverse({{ $pay->id }})">{{ __('purchases.actions.reverse') }}</x-button>@endif</x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($payments->hasPages())<div class="p-4 border-t border-line">{{ $payments->links() }}</div>@endif
    @endif
  </x-card>

  @if ($reversing)
    <x-dialog :title="__('purchases.title.reverse', ['no' => $reversing->payment_no])">
      <p class="text-text-2">{{ __('purchases.warnings.reverse_text') }}</p>
      <x-field :label="__('purchases.fields.reason')" name="reason" class="mt-4 !mb-0" required>
        <x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('purchases.actions.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmReverse" wire:loading.attr="disabled" wire:target="confirmReverse">{{ __('purchases.actions.confirm_reverse') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

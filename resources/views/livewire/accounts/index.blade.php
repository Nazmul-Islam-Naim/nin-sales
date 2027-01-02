@php
  $bal = fn ($a) => (string) (is_array($a->balance ?? null) ? ($a->balance['balance'] ?? '0.00') : ($a->balance ?? '0.00'));
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
@endphp
<div>
  <x-page-header :title="__('accounts.title')" :subtitle="__('accounts.subtitle')">
    @if ($canTransfer)<x-button href="/accounts/transfers"><x-icon name="rows" />{{ __('accounts.transfers') }}</x-button>@endif
    @if ($canManage)<x-button variant="primary" href="/accounts/create"><x-icon name="plus" />{{ __('accounts.add') }}</x-button>@endif
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2">
      <div>
        <label for="a-type" class="sr-only">{{ __('accounts.filter_type') }}</label>
        <x-select name="a-type" wire:model.live="type">
          <option value="">{{ __('accounts.all_types') }}</option>
          <option value="cash">{{ __('accounts.type_cash') }}</option>
          <option value="bank">{{ __('accounts.type_bank') }}</option>
          <option value="mobile">{{ __('accounts.type_mobile') }}</option>
        </x-select>
      </div>
      <div>
        <label for="a-status" class="sr-only">{{ __('accounts.filter_status') }}</label>
        <x-select name="a-status" wire:model.live="status">
          <option value="">{{ __('accounts.all_status') }}</option>
          <option value="active">{{ __('accounts.active') }}</option>
          <option value="inactive">{{ __('accounts.inactive') }}</option>
        </x-select>
      </div>
    </div>

    @if ($accounts->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'cash'" :title="$filtered ? __('accounts.no_match') : __('accounts.empty')" />
    @else
      <div wire:loading.class="opacity-60" wire:target="status,type">
        <x-table :caption="__('accounts.title')" class="min-w-[760px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('accounts.name') }}</x-table.th>
              <x-table.th>{{ __('accounts.type') }}</x-table.th>
              <x-table.th>{{ __('accounts.bank_and_no') }}</x-table.th>
              <x-table.th right>{{ __('accounts.balance') }}</x-table.th>
              <x-table.th>{{ __('accounts.status') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($accounts as $a)
            @php($b = $bal($a))
            <tr wire:key="account-{{ $a->id }}" class="hover:bg-surface-2">
              <x-table.td><a href="/accounts/{{ $a->id }}" class="font-semibold text-primary-ink hover:underline break-words">{{ $a->name }}</a></x-table.td>
              <x-table.td>
                @if ($a->type === 'cash')<x-badge status="info">{{ __('accounts.type_cash') }}</x-badge>@else<x-badge status="neutral">{{ __('accounts.type_'.$a->type) }}</x-badge>@endif
              </x-table.td>
              <x-table.td class="break-words">{{ trim(($a->bank_name ?? '').' '.($a->account_no ? \App\Support\Numeric::format($a->account_no) : '')) ?: __('accounts.none') }}</x-table.td>
              <x-table.td right class="whitespace-nowrap">
                <span class="font-semibold tnum {{ (float) $b < 0 ? 'text-bad' : '' }}">{{ $money($b) }}</span>
                @if ((float) $b < 0)<span class="flex items-center justify-end gap-1 text-xs font-semibold text-bad"><x-icon name="alert" sm />{{ __('accounts.negative') }}</span>@endif
              </x-table.td>
              <x-table.td>
                @if ($a->is_active)<x-badge status="ok">{{ __('accounts.active') }}</x-badge>@else<x-badge status="neutral">{{ __('accounts.inactive') }}</x-badge>@endif
              </x-table.td>
            </tr>
          @endforeach
          <tr class="bg-surface-2 font-semibold">
            <x-table.td colspan="3">{{ __('accounts.total_active') }}</x-table.td>
            <x-table.td right class="whitespace-nowrap">
              <span class="tnum {{ (float) $total < 0 ? 'text-bad' : '' }}">{{ $money($total) }}</span>
              @if ((float) $total < 0)<span class="flex items-center justify-end gap-1 text-xs text-bad"><x-icon name="alert" sm />{{ __('accounts.negative') }}</span>@endif
            </x-table.td>
            <x-table.td></x-table.td>
          </tr>
        </x-table>
      </div>
    @endif
  </x-card>
</div>

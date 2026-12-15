@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $nm = fn ($id) => $names[$id] ?? ('#'.$id);
@endphp
<div x-data x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); $wire.save() }">
  <x-page-header :title="__('accounts.transfers_title')" :subtitle="__('accounts.transfers_subtitle')">
    <x-button href="/accounts"><x-icon name="chevron-down" class="rotate-90" />{{ __('accounts.back') }}</x-button>
  </x-page-header>

  <x-card :title="__('accounts.new_transfer')" class="mb-5">
    <form wire:submit="save" novalidate>
      @if ($errors->has('form'))
        <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
      @endif
      @if ($savedWarning !== '')
        <p role="status" class="mb-4 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[13px] font-semibold"><x-icon name="alert" sm />{{ __($savedWarning) }}</p>
      @endif
      <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-field :label="__('accounts.from_account')" name="fromId" :error="$errors->first('fromId')" required>
          <x-select name="fromId" wire:model.live="fromId" :error="$errors->first('fromId')">
            <option value="">{{ __('accounts.choose') }}</option>
            @foreach ($pickers as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('accounts.to_account')" name="toId" :error="$errors->first('toId')" required>
          <x-select name="toId" wire:model.live="toId" :error="$errors->first('toId')">
            <option value="">{{ __('accounts.choose') }}</option>
            @foreach ($pickers as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('accounts.amount')" name="amount" :error="$errors->first('amount')" required>
          <x-input name="amount" wire:model.live.debounce.400ms="amount" inputmode="decimal" :error="$errors->first('amount')" autocomplete="off" class="tnum text-right" />
        </x-field>
        <x-field :label="__('accounts.transfer_date')" name="date" :error="$errors->first('date')" required>
          <x-input type="date" name="date" wire:model="date" :error="$errors->first('date')" />
        </x-field>
      </div>
      <x-field :label="__('accounts.note')" name="note" :error="$errors->first('note')">
        <x-input name="note" wire:model="note" maxlength="255" :error="$errors->first('note')" autocomplete="off" />
      </x-field>

      @if ($preview)
        <div class="mb-4 grid gap-3 sm:grid-cols-2" wire:loading.class="opacity-60" wire:target="fromId,toId,amount">
          @foreach (['from' => $fromId, 'to' => $toId] as $side => $id)
            <div class="rounded-md border border-line bg-surface-2 px-4 py-3">
              <p class="font-semibold break-words">{{ $nm((int) $id) }}</p>
              <p class="mt-1 flex flex-wrap justify-between gap-x-3 text-[13.5px]"><span class="text-text-2">{{ __('accounts.current') }}</span><span class="tnum">{{ $money($preview[$side]['balance']) }}</span></p>
              <p class="flex flex-wrap justify-between gap-x-3 text-[13.5px] font-semibold"><span class="text-text-2 font-normal">{{ __('accounts.after') }}</span><span class="tnum {{ (float) $preview[$side]['after'] < 0 ? 'text-bad' : '' }}">{{ $money($preview[$side]['after']) }}</span></p>
            </div>
          @endforeach
        </div>
        @if ($preview['would_go_negative'])
          <p role="status" class="mb-4 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[13px] font-semibold"><x-icon name="alert" sm />{{ __('accounts.would_negative', ['name' => $nm((int) $fromId)]) }}</p>
        @endif
      @endif

      <div class="flex flex-wrap items-center gap-3">
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('accounts.save_transfer') }}</x-button>
        <p class="text-[13px] text-muted">{{ __('accounts.save_hint') }}</p>
      </div>
    </form>
  </x-card>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <label for="t-account" class="sr-only">{{ __('accounts.filter_account') }}</label>
        <x-select name="t-account" wire:model.live="accountFilter">
          <option value="">{{ __('accounts.all_accounts') }}</option>
          @foreach ($all as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="t-from" class="sr-only">{{ __('accounts.date_from') }}</label>
        <x-input type="date" name="t-from" wire:model.live="dateFrom" :title="__('accounts.date_from')" />
      </div>
      <div>
        <label for="t-to" class="sr-only">{{ __('accounts.date_to') }}</label>
        <x-input type="date" name="t-to" wire:model.live="dateTo" :title="__('accounts.date_to')" />
      </div>
      <div>
        <label for="t-status" class="sr-only">{{ __('accounts.filter_status') }}</label>
        <x-select name="t-status" wire:model.live="status">
          <option value="">{{ __('accounts.all_status') }}</option>
          <option value="active">{{ __('accounts.st_active') }}</option>
          <option value="void">{{ __('accounts.st_void') }}</option>
        </x-select>
      </div>
    </div>

    @if ($transfers->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'rows'" :title="$filtered ? __('accounts.transfers_no_match') : __('accounts.transfers_empty')" />
    @else
      <div wire:loading.class="opacity-60" wire:target="accountFilter,dateFrom,dateTo,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('accounts.transfers_title')" class="min-w-[960px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('accounts.transfer_no') }}</x-table.th>
              <x-table.th>{{ __('accounts.transfer_date') }}</x-table.th>
              <x-table.th>{{ __('accounts.from_account') }}</x-table.th>
              <x-table.th>{{ __('accounts.to_account') }}</x-table.th>
              <x-table.th right>{{ __('accounts.amount') }}</x-table.th>
              <x-table.th>{{ __('accounts.status') }}</x-table.th>
              <x-table.th>{{ __('accounts.user') }}</x-table.th>
              <x-table.th><span class="sr-only">{{ __('accounts.void_action') }}</span></x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($transfers as $t)
            @php($isVoid = $t->status === 'void')
            <tr wire:key="transfer-{{ $t->id }}" @class(['hover:bg-surface-2', 'text-muted' => $isVoid])>
              <x-table.td class="tnum whitespace-nowrap">{{ $t->transfer_no }}</x-table.td>
              <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($t->transfer_date, 'date') }}</x-table.td>
              <x-table.td class="break-words">{{ $nm($t->from_account_id) }}</x-table.td>
              <x-table.td class="break-words">{{ $nm($t->to_account_id) }}</x-table.td>
              <x-table.td right class="whitespace-nowrap tnum {{ $isVoid ? 'line-through' : '' }}">{{ \App\Support\Money::format($t->amount) }}</x-table.td>
              <x-table.td>
                @if ($isVoid)
                  <x-badge status="bad">{{ __('accounts.st_void') }}</x-badge>
                  <p class="mt-1 text-[12.5px] text-text-2 break-words">{{ __('accounts.void_reason') }}: {{ $t->void_reason }}</p>
                @else
                  <x-badge status="ok">{{ __('accounts.st_active') }}</x-badge>
                @endif
              </x-table.td>
              <x-table.td class="break-words">{{ $users[$t->created_by] ?? __('accounts.none') }}</x-table.td>
              <x-table.td right>
                @unless ($isVoid)
                  <x-button variant="danger" wire:click="openVoid({{ $t->id }})">{{ __('accounts.void_action') }}</x-button>
                @endunless
              </x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($transfers->hasPages())<div class="p-4 border-t border-line">{{ $transfers->links() }}</div>@endif
    @endif
  </x-card>

  @if ($voiding)
    <x-dialog :title="__('accounts.void_title', ['no' => $voiding->transfer_no])">
      <p class="text-text-2">{{ __('accounts.void_text') }}</p>
      <x-field :label="__('accounts.void_reason_label')" name="voidReason" class="mt-4 !mb-0" required>
        <x-input name="voidReason" wire:model="voidReason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmVoid" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('accounts.confirm_void') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

{{-- spec: 022-staff-and-salary (I3) --}}
@php($fmt = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v))
<div class="max-w-3xl" x-data x-on:keydown.window="if ($event.key === 'F2') { $event.preventDefault(); $wire.save() }">
  <x-page-header :title="__('salary.title.entry')" :subtitle="__('salary.subtitle.entry')">
    @if ($canView)<x-button href="/staff"><x-icon name="chevron-down" class="rotate-90" />{{ __('salary.actions.back') }}</x-button>@endif
  </x-page-header>
  @if ($savedNo !== '')<p role="status" class="mb-4 rounded-md border border-ok bg-ok-soft text-ok px-4 py-3 flex items-start gap-2"><x-icon name="check" class="mt-0.5 shrink-0" /><span>{{ __('salary.toast.paid', ['no' => $savedNo]) }} @if ($canView && $staffId !== '')<a href="/staff/{{ $staffId }}" class="font-semibold underline">{{ __('salary.actions.history') }}</a>@endif</span></p>@endif
  <x-card class="mb-5">
    <form wire:submit="save" novalidate>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('salary.fields.staff')" name="staffId" :error="$errors->first('staffId')" required>
          <x-select name="staffId" wire:model.live="staffId" :error="$errors->first('staffId')"><option value="">{{ __('salary.fields.choose') }}</option>@foreach ($staffNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select>
        </x-field>
        <x-field :label="__('salary.fields.type')" name="type" :error="$errors->first('type')" :helper="__('salary.type_hint.'.(in_array($type, \App\Domain\Salary\SalaryService::TYPES, true) ? $type : 'salary'))" required>
          <x-select name="type" wire:model.live="type" :error="$errors->first('type')">@foreach (\App\Domain\Salary\SalaryService::TYPES as $t)<option value="{{ $t }}">{{ __('salary.type.'.$t) }}</option>@endforeach</x-select>
        </x-field>
        <x-field :label="__('salary.fields.month')" name="month" :error="$errors->first('month')" required><x-input type="month" name="month" wire:model.live="month" :error="$errors->first('month')" /></x-field>
        <x-field :label="__('salary.fields.amount')" name="amount" :error="$errors->first('amount')" required><x-input name="amount" wire:model.live.debounce.300ms="amount" inputmode="decimal" class="tnum text-right" :error="$errors->first('amount')" autocomplete="off" /></x-field>
        @if ($type !== 'deduction')
          <x-field :label="__('salary.fields.account')" name="accountId" :error="$errors->first('accountId')" :helper="$warnings['balance'] !== null ? __('salary.fields.balance', ['balance' => $fmt($warnings['balance'])]) : null" required>
            <x-select name="accountId" wire:model.live="accountId" :error="$errors->first('accountId')"><option value="">{{ __('salary.fields.choose') }}</option>@foreach ($accounts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select>
          </x-field>
        @endif
        <x-field :label="__('salary.fields.date')" name="date" :error="$errors->first('date')" required><x-input type="date" name="date" wire:model="date" max="{{ today()->toDateString() }}" :error="$errors->first('date')" /></x-field>
      </div>
      <div aria-live="polite">
        @if ($warnings['low_balance'])<p class="mb-4 flex items-start gap-1.5 rounded-md bg-bad-soft text-bad px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('salary.warnings.low_balance') }}</p>@endif
        @if ($warnings['second_salary'])<p class="mb-4 flex items-start gap-1.5 rounded-md bg-warn-soft text-warn px-3 py-2 text-[13px] font-semibold"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('salary.warnings.second_salary') }}</p>@endif
      </div>
      <x-field :label="__('salary.fields.note')" name="note" :error="$errors->first('note')"><x-input name="note" wire:model="note" maxlength="255" :error="$errors->first('note')" autocomplete="off" /></x-field>
      <x-button type="submit" variant="primary" kbd="F2" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('common.save') }}</x-button>
    </form>
  </x-card>
  @if ($summary)<x-card :title="__('salary.title.summary')">@include('livewire.salary._summary')</x-card>@endif
</div>

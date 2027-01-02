{{-- spec: 022-staff-and-salary (I4) --}}
@php($icons = ['salary' => 'cash', 'advance' => 'clock', 'bonus' => 'plus', 'deduction' => 'info'])
<div>
  <x-page-header :title="$staff->name" :subtitle="collect([$staff->designation, $staff->phone, __('salary.fields.monthly_salary').': '.\App\Support\Money::format($staff->monthly_salary)])->filter()->join(' · ')">
    <x-button href="/staff"><x-icon name="chevron-down" class="rotate-90" />{{ __('salary.actions.back') }}</x-button>
    @if ($canManage)<x-button href="/staff/{{ $staff->id }}/edit"><x-icon name="edit" />{{ __('salary.actions.edit') }}</x-button>@endif
    @if ($canPay && $staff->is_active)<x-button variant="primary" href="/staff/pay?staff={{ $staff->id }}"><x-icon name="plus" />{{ __('salary.actions.pay') }}</x-button>@endif
  </x-page-header>
  @if ($months->isEmpty())<x-card><x-empty-state icon="cash" :title="__('salary.empty.history')" /></x-card>@endif
  @foreach ($months as $month => $m)
    <x-card flush class="mb-5" wire:key="m-{{ $month }}">
      <div class="p-4 border-b border-line">
        <h2 class="mb-3 text-[17px] font-semibold">{{ \App\Support\Numeric::format(\Carbon\Carbon::parse($month.'-01')->locale(app()->getLocale())->translatedFormat('F Y')) }}</h2>
        @include('livewire.salary._summary', ['summary' => $m['summary']])
      </div>
      <x-table :caption="__('salary.title.entry').' '.\App\Support\Numeric::format($month)" class="min-w-[820px]">
        <x-slot:head><tr>
          <x-table.th>{{ __('salary.fields.no') }}</x-table.th><x-table.th>{{ __('salary.fields.date') }}</x-table.th><x-table.th>{{ __('salary.fields.type') }}</x-table.th><x-table.th>{{ __('salary.fields.account') }}</x-table.th>
          <x-table.th right>{{ __('salary.fields.amount') }}</x-table.th><x-table.th>{{ __('salary.fields.status') }}</x-table.th><x-table.th>{{ __('salary.fields.note') }}</x-table.th>@if ($canPay)<x-table.th right>{{ __('salary.fields.actions') }}</x-table.th>@endif
        </tr></x-slot:head>
        @foreach ($m['entries'] as $e)
          @php($reversed = $e->status === 'reversed')
          <tr wire:key="sp-{{ $e->id }}" @class(['hover:bg-surface-2', 'text-muted' => $reversed])>
            <x-table.td class="tnum whitespace-nowrap font-semibold">{{ $e->entry_no }}</x-table.td>
            <x-table.td class="whitespace-nowrap">{{ \App\Support\Numeric::format($e->paid_on, 'date') }}</x-table.td>
            <x-table.td><span class="inline-flex items-center gap-1.5 whitespace-nowrap"><x-icon :name="$icons[$e->type]" sm />{{ __('salary.type.'.$e->type) }}</span></x-table.td>
            <x-table.td class="break-words">{{ $e->account?->name ?? '—' }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap font-semibold {{ $reversed ? 'line-through' : '' }}">{{ \App\Support\Money::format($e->amount) }}</x-table.td>
            <x-table.td><x-badge :status="$reversed ? 'bad' : 'ok'">{{ __('salary.status.'.($reversed ? 'reversed' : 'valid')) }}</x-badge></x-table.td>
            <x-table.td class="break-words text-text-2">{{ $e->note }}@if ($reversed)<span class="block text-[13px]">{{ __('salary.reverse_info', ['reason' => $e->reverse_reason, 'name' => $e->reverser?->name ?? '—', 'at' => \App\Support\Numeric::format($e->reversed_at, 'datetime')]) }}</span>@endif</x-table.td>
            @if ($canPay)<x-table.td right>@if (! $reversed)<x-button variant="danger" wire:click="openReverse({{ $e->id }})" aria-label="{{ __('salary.actions.reverse') }}: {{ $e->entry_no }}">{{ __('salary.actions.reverse') }}</x-button>@endif</x-table.td>@endif
          </tr>
        @endforeach
      </x-table>
    </x-card>
  @endforeach
  @if ($reversing)
    <x-dialog :title="__('salary.actions.reverse').' '.$reversing->entry_no">
      <form wire:submit="confirmReverse" novalidate>
        <p class="mb-4 text-text-2">{{ __('salary.warnings.reverse_'.($reversing->type === 'deduction' ? 'note' : 'money')) }}</p>
        <x-field :label="__('salary.fields.reason')" name="reason" :error="$errors->first('reason') ?: $errors->first('form')" required><x-input name="reason" wire:model="reason" maxlength="255" :error="$errors->first('reason')" autocomplete="off" /></x-field>
        <div class="flex flex-wrap justify-end gap-2"><x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button><x-button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="confirmReverse">{{ __('salary.actions.reverse') }}</x-button></div>
      </form>
    </x-dialog>
  @endif
</div>

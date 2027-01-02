{{-- spec: 022-staff-and-salary (I1) --}}
<div>
  <x-page-header :title="__('salary.title.index')" :subtitle="__('salary.subtitle.index')">
    @if ($canPay)<x-button href="/staff/pay"><x-icon name="cash" />{{ __('salary.actions.pay') }}</x-button>@endif
    @if ($canManage)<x-button variant="primary" href="/staff/create"><x-icon name="plus" />{{ __('salary.actions.add') }}</x-button>@endif
  </x-page-header>
  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2">
      <div><label for="st-search" class="sr-only">{{ __('salary.fields.search') }}</label><x-input type="search" name="st-search" wire:model.live.debounce.300ms="search" :placeholder="__('salary.fields.search')" autocomplete="off" /></div>
      <div><label for="st-status" class="sr-only">{{ __('salary.fields.status') }}</label><x-select name="st-status" wire:model.live="status"><option value="">{{ __('salary.fields.all_status') }}</option><option value="active">{{ __('salary.status.active') }}</option><option value="inactive">{{ __('salary.status.inactive') }}</option></x-select></div>
    </div>
    @if ($staff->isEmpty())
      <x-empty-state icon="user" :title="__('salary.empty.'.($search === '' && $status === '' ? 'index' : 'filtered'))" />
    @else
      <x-table :caption="__('salary.title.index')" class="min-w-[820px]">
        <x-slot:head><tr>
          <x-table.th>{{ __('salary.fields.name') }}</x-table.th><x-table.th>{{ __('salary.fields.designation') }}</x-table.th><x-table.th>{{ __('salary.fields.phone') }}</x-table.th>
          <x-table.th right>{{ __('salary.fields.monthly_salary') }}</x-table.th><x-table.th>{{ __('salary.fields.linked_user') }}</x-table.th><x-table.th>{{ __('salary.fields.status') }}</x-table.th>
          @if ($canManage)<x-table.th right>{{ __('salary.fields.actions') }}</x-table.th>@endif
        </tr></x-slot:head>
        @foreach ($staff as $s)
          <tr wire:key="st-{{ $s->id }}" @class(['hover:bg-surface-2', 'text-muted' => ! $s->is_active])>
            <x-table.td class="break-words"><a href="/staff/{{ $s->id }}" class="font-semibold text-primary-ink hover:underline">{{ $s->name }}</a></x-table.td>
            <x-table.td class="break-words">{{ $s->designation ?? '—' }}</x-table.td>
            <x-table.td class="tnum whitespace-nowrap">{{ $s->phone ?? '—' }}</x-table.td>
            <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ \App\Support\Money::format($s->monthly_salary) }}</x-table.td>
            <x-table.td>{{ __('salary.linked.'.($s->user_id ? 'yes' : 'no')) }}</x-table.td>
            <x-table.td><x-badge :status="$s->is_active ? 'ok' : 'neutral'">{{ __('salary.status.'.($s->is_active ? 'active' : 'inactive')) }}</x-badge></x-table.td>
            @if ($canManage)<x-table.td right><x-button href="/staff/{{ $s->id }}/edit" aria-label="{{ __('salary.actions.edit') }}: {{ $s->name }}"><x-icon name="edit" />{{ __('salary.actions.edit') }}</x-button></x-table.td>@endif
          </tr>
        @endforeach
      </x-table>
      @if ($staff->hasPages())<div class="p-4 border-t border-line">{{ $staff->links() }}</div>@endif
    @endif
  </x-card>
</div>

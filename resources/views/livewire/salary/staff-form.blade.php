{{-- spec: 022-staff-and-salary (I2) --}}
<div class="max-w-3xl">
  <x-page-header :title="__($staffId ? 'salary.title.edit' : 'salary.title.create')" :subtitle="__('salary.subtitle.form')">
    <x-button href="/staff"><x-icon name="chevron-down" class="rotate-90" />{{ __('salary.actions.back') }}</x-button>
  </x-page-header>
  <x-card>
    <form wire:submit="save" novalidate>
      @if ($errors->has('form'))<p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3">{{ $errors->first('form') }}</p>@endif
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('salary.fields.name')" name="name" :error="$errors->first('name')" required><x-input name="name" wire:model="name" maxlength="100" :error="$errors->first('name')" autocomplete="off" /></x-field>
        <x-field :label="__('salary.fields.designation')" name="designation" :error="$errors->first('designation')"><x-input name="designation" wire:model="designation" maxlength="60" :error="$errors->first('designation')" autocomplete="off" /></x-field>
        <x-field :label="__('salary.fields.phone')" name="phone" :error="$errors->first('phone')"><x-input name="phone" wire:model="phone" maxlength="20" inputmode="tel" class="tnum" :error="$errors->first('phone')" autocomplete="off" /></x-field>
        <x-field :label="__('salary.fields.monthly_salary')" name="monthlySalary" :error="$errors->first('monthlySalary')" required><x-input name="monthlySalary" wire:model="monthlySalary" inputmode="decimal" class="tnum text-right" :error="$errors->first('monthlySalary')" autocomplete="off" /></x-field>
        <x-field :label="__('salary.fields.joined_on')" name="joinedOn" :error="$errors->first('joinedOn')"><x-input type="date" name="joinedOn" wire:model="joinedOn" :error="$errors->first('joinedOn')" /></x-field>
        <x-field :label="__('salary.fields.linked_user')" name="userId" :error="$errors->first('userId')" :helper="__('salary.hints.user')">
          <x-select name="userId" wire:model="userId" :error="$errors->first('userId')"><option value="">{{ __('salary.linked.no') }}</option>@foreach ($users as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-select>
        </x-field>
      </div>
      <label class="mb-4 flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model="isActive" class="size-5 shrink-0 accent-[var(--primary)]"><span>{{ __('salary.status.active') }}</span></label>
      <div class="flex flex-wrap gap-3">
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('common.save') }}</x-button>
        @if ($canDelete)<x-button variant="danger" wire:click="delete" wire:confirm="{{ __('salary.hints.delete') }}">{{ __('salary.actions.delete') }}</x-button>@endif
      </div>
    </form>
  </x-card>
</div>

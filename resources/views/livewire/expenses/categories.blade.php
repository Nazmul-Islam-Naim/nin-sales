{{-- contract: 017-expense v2 --}}
<div>
  <x-page-header :title="__('expenses.title.categories')" :subtitle="__('expenses.subtitle.categories')">
    <x-button href="/expenses"><x-icon name="chevron-down" class="rotate-90" />{{ __('expenses.actions.back') }}</x-button>
    <x-button variant="primary" wire:click="open"><x-icon name="plus" />{{ __('expenses.actions.add_category') }}</x-button>
  </x-page-header>

  <x-card flush>
    @if ($categories->isEmpty())
      <x-empty-state icon="card" :title="__('expenses.empty.categories')" />
    @else
      <x-table :caption="__('expenses.title.categories')" class="min-w-[640px]">
        <x-slot:head>
          <tr>
            <x-table.th>{{ __('expenses.fields.name_en') }}</x-table.th>
            <x-table.th>{{ __('expenses.fields.name_bn') }}</x-table.th>
            <x-table.th right>{{ __('expenses.fields.usage') }}</x-table.th>
            <x-table.th>{{ __('expenses.fields.status') }}</x-table.th>
            <x-table.th><span class="sr-only">{{ __('expenses.fields.actions') }}</span></x-table.th>
          </tr>
        </x-slot:head>
        @foreach ($categories as $c)
          <tr wire:key="category-{{ $c->id }}" class="hover:bg-surface-2">
            <x-table.td class="break-words">
              <span class="font-semibold">{{ $c->name_en }}</span>
              @if ($c->is_system)<x-badge status="info" class="ml-1">{{ __('expenses.status.system') }}</x-badge>@endif
            </x-table.td>
            <x-table.td class="break-words">{{ $c->name_bn ?: '—' }}</x-table.td>
            <x-table.td right class="tnum">{{ \App\Support\Numeric::format($c->expenses_count) }}</x-table.td>
            <x-table.td><x-badge :status="$c->is_active ? 'ok' : 'neutral'">{{ __('expenses.status.'.($c->is_active ? 'active' : 'inactive')) }}</x-badge></x-table.td>
            <x-table.td right>
              <div class="flex justify-end gap-2">
                <x-button wire:click="open({{ $c->id }})"><x-icon name="edit" />{{ __('expenses.actions.rename') }}</x-button>
                @if (! $c->is_active)
                  <x-button wire:click="setActive({{ $c->id }}, true)" wire:loading.attr="disabled" wire:target="setActive">{{ __('expenses.actions.reactivate') }}</x-button>
                @elseif (! $c->is_system)
                  <x-button variant="danger" wire:click="setActive({{ $c->id }}, false)" wire:loading.attr="disabled" wire:target="setActive">{{ __('expenses.actions.deactivate') }}</x-button>
                @endif
              </div>
            </x-table.td>
          </tr>
        @endforeach
      </x-table>
    @endif
  </x-card>

  @if ($editId !== null)
    <x-dialog :title="__($editId ? 'expenses.actions.rename' : 'expenses.actions.add_category')">
      <form wire:submit="save" novalidate>
        @if ($errors->has('form'))<p role="alert" class="mb-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>@endif
        <x-field :label="__('expenses.fields.name_en')" name="nameEn" :error="$errors->first('nameEn')" required>
          <x-input name="nameEn" wire:model="nameEn" maxlength="80" :error="$errors->first('nameEn')" autocomplete="off" />
        </x-field>
        <x-field :label="__('expenses.fields.name_bn')" name="nameBn" :error="$errors->first('nameBn')">
          <x-input name="nameBn" wire:model="nameBn" maxlength="80" :error="$errors->first('nameBn')" autocomplete="off" />
        </x-field>
        <div class="flex flex-wrap justify-end gap-2">
          <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
        </div>
      </form>
    </x-dialog>
  @endif
</div>

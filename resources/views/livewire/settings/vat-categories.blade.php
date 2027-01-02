{{-- spec: 024-vat-and-tax-mode (K3) --}}
@php
  $num = fn ($v) => \App\Support\Numeric::format((string) $v);
  $pct = fn ($v) => $v === null ? '—' : $num(rtrim(rtrim((string) $v, '0'), '.') ?: '0').'%';
@endphp
<div>
  <x-page-header :title="__('vat.categories.title')" :subtitle="__('vat.categories.subtitle')">
    <x-button href="{{ route('settings.vat') }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('vat.categories.back') }}</x-button>
    <x-button variant="primary" wire:click="openAdd"><x-icon name="plus" />{{ __('vat.categories.add') }}</x-button>
  </x-page-header>

  <p class="mb-5 flex items-start gap-2 rounded-md border border-warn bg-warn-soft px-4 py-3 text-warn"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ __('vat.categories.verify') }}</p>

  <x-card flush>
    <x-table :caption="__('vat.categories.title')" class="min-w-[760px]">
      <x-slot:head>
        <tr>
          <x-table.th>{{ __('vat.fields.name') }}</x-table.th>
          <x-table.th right>{{ __('vat.fields.current_rate') }}</x-table.th>
          <x-table.th>{{ __('vat.fields.history') }}</x-table.th>
          <x-table.th>{{ __('vat.fields.status') }}</x-table.th>
          <x-table.th><span class="sr-only">{{ __('vat.fields.actions') }}</span></x-table.th>
        </tr>
      </x-slot:head>
      @foreach ($categories as $c)
        <tr wire:key="vat-{{ $c->id }}">
          <x-table.td class="break-words font-semibold">{{ $c->name }}</x-table.td>
          <x-table.td right class="tnum whitespace-nowrap font-semibold">{{ $c->is_exempt ? __('vat.fields.exempt') : $pct($c->current_rate) }}</x-table.td>
          <x-table.td>
            @if ($c->rates->isEmpty())
              —
            @else
              <ul class="text-[13px] text-text-2">
                @foreach ($c->rates as $r)
                  <li class="whitespace-nowrap"><span class="tnum font-medium text-text">{{ $pct($r->rate) }}</span> · {{ __('vat.fields.since', ['date' => \App\Support\Numeric::format($r->effective_from->toDateString(), 'date')]) }} · {{ $r->creator->name ?? __('vat.fields.seeded') }}</li>
                @endforeach
              </ul>
            @endif
          </x-table.td>
          <x-table.td><x-badge :status="$c->is_active ? 'ok' : 'neutral'">{{ __('vat.fields.'.($c->is_active ? 'active' : 'inactive')) }}</x-badge></x-table.td>
          <x-table.td right>
            <div class="flex justify-end gap-2">
              @if (! $c->is_exempt)<x-button wire:click="openRate({{ $c->id }})">{{ __('vat.categories.new_rate') }}</x-button>@endif
              <x-button wire:click="setActive({{ $c->id }}, {{ $c->is_active ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="setActive">{{ __('vat.categories.'.($c->is_active ? 'deactivate' : 'reactivate')) }}</x-button>
            </div>
          </x-table.td>
        </tr>
      @endforeach
    </x-table>
  </x-card>

  @if ($adding)
    <x-dialog :title="__('vat.categories.add')">
      <form wire:submit="create" novalidate>
        <x-field :label="__('vat.fields.name')" name="name" :error="$errors->first('name')" required>
          <x-input name="name" wire:model="name" maxlength="60" :error="$errors->first('name')" autocomplete="off" />
        </x-field>
        <label class="mb-4 flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" wire:model="isExempt" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><span>{{ __('vat.fields.is_exempt') }}</span></label>
        <div class="flex flex-wrap justify-end gap-2">
          <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="create">{{ __('common.save') }}</x-button>
        </div>
      </form>
    </x-dialog>
  @endif

  @if ($rateCategory)
    <x-dialog :title="__('vat.categories.rate_title', ['name' => $rateCategory->name])">
      <form wire:submit="addRate" novalidate>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <x-field :label="__('vat.fields.rate')" name="rate" :error="$errors->first('rate')" required>
            <x-input name="rate" wire:model="rate" inputmode="decimal" maxlength="6" :error="$errors->first('rate')" autocomplete="off" class="tnum" />
          </x-field>
          <x-field :label="__('vat.fields.effective_from')" name="effectiveFrom" :error="$errors->first('effectiveFrom')" required>
            <x-input type="date" name="effectiveFrom" wire:model.live="effectiveFrom" min="{{ $earliest }}" :error="$errors->first('effectiveFrom')" />
          </x-field>
        </div>
        @if ($isPast)<p role="status" class="mb-3 flex items-start gap-1.5 text-[13.5px] text-warn"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ __('vat.categories.past_warning') }}</p>@endif
        <p class="mb-4 text-[13px] text-muted">{{ __('vat.categories.rate_hint') }}</p>
        <div class="flex flex-wrap justify-end gap-2">
          <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="addRate">{{ __('common.save') }}</x-button>
        </div>
      </form>
    </x-dialog>
  @endif
</div>

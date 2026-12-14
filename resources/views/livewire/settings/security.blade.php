<div>
  <x-page-header :title="__('settings.security.title')" :subtitle="__('settings.security.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('settings.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    <x-card class="mb-5 max-w-[720px]">
      @foreach ($fields as $key => [$min, $max])
        @php($err = $errors->first("values.$key"))
        <div wire:key="f-{{ $key }}" class="mb-5 last:mb-0">
          <label for="{{ $key }}" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __("settings.security.f_$key") }}</label>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <div class="w-32">
              <x-input type="number" name="{{ $key }}" wire:model="values.{{ $key }}" inputmode="numeric" min="{{ $min }}" max="{{ $max }}" step="1" :error="$err" :described="true" class="tnum" />
            </div>
            <span class="text-[13px] text-muted">{{ __('settings.security.default') }}: {{ \App\Support\Numeric::format($defaults[$key]) }}</span>
            <button type="button" wire:click="resetField('{{ $key }}')" class="text-[13px] font-medium text-primary-ink underline min-h-8 focus-visible:outline-none focus-visible:shadow-[var(--ring)] rounded">{{ __('settings.security.reset') }}</button>
          </div>
          @if ($err)
            <p id="{{ $key }}-msg" role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $err }}</p>
          @else
            <p id="{{ $key }}-msg" class="mt-1.5 text-[13px] text-muted">{{ __("settings.security.h_$key", ['min' => \App\Support\Numeric::format($min), 'max' => \App\Support\Numeric::format($max)]) }}</p>
          @endif
        </div>
      @endforeach
    </x-card>
    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
  </form>
</div>

<div>
  <x-page-header :title="$roleId ? __('roles.edit_title') : __('roles.create_title')" :subtitle="__('roles.edit_subtitle')">
    <x-button href="/roles"><x-icon name="chevron-down" class="rotate-90" />{{ __('roles.back') }}</x-button>
  </x-page-header>

  @if ($readonly)
    <div role="note" class="mb-5 flex items-start gap-3 rounded-md border border-line-strong bg-primary-soft text-primary-ink px-4 py-3">
      <x-icon name="shield" class="mt-0.5 shrink-0" /><p>{{ __('roles.admin_readonly') }}</p>
    </div>
  @endif

  <form wire:submit="save" novalidate>
    <x-card class="mb-5 max-w-[960px]">
      <x-field :label="__('roles.name')" name="name" :error="$errors->first('name')" class="!mb-0" required>
        <x-input name="name" wire:model="name" maxlength="60" :error="$errors->first('name')" :readonly="$readonly" :disabled="$readonly" autocomplete="off" />
      </x-field>
    </x-card>

    <div class="sticky top-16 z-10 bg-bg py-3 mb-2 max-w-[960px]">
      <label for="perm-search" class="sr-only">{{ __('roles.search') }}</label>
      <div class="relative">
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="perm-search" id="perm-search" wire:model.live.debounce.250ms="search" :placeholder="__('roles.search')" class="!pl-10" autocomplete="off" />
      </div>
    </div>
    @error('selected')<p role="alert" class="mb-3 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $message }}</p>@enderror

    <div class="grid gap-4 max-w-[960px]">
      @forelse ($groups as $module => $items)
        <x-card :title="Lang::has('roles.modules.'.$module) ? __('roles.modules.'.$module) : Str::headline($module)" wire:key="mod-{{ $module }}">
          @unless ($readonly)
            <div class="flex flex-wrap gap-2 mb-3">
              <x-button class="!min-h-9 !px-3 text-[13px]" wire:click="selectModule('{{ $module }}')">{{ __('roles.select_module') }}</x-button>
              <x-button class="!min-h-9 !px-3 text-[13px]" wire:click="clearModule('{{ $module }}')">{{ __('roles.clear_module') }}</x-button>
            </div>
          @endunless
          <ul class="grid gap-1 grid-cols-1 md:grid-cols-2">
            @foreach ($items as $p)
              <li wire:key="p-{{ $p['key'] }}">
                <label class="flex items-start gap-3 rounded-md px-2 py-2 min-h-11 hover:bg-surface-2 {{ $readonly ? 'cursor-default' : 'cursor-pointer' }}">
                  <input type="checkbox" value="{{ $p['key'] }}" wire:model="selected" @disabled($readonly) @checked($readonly)
                         class="mt-0.5 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
                  <span class="min-w-0">
                    <span class="block break-words">{{ $p[$loc] }}</span>
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted"><code>{{ $p['key'] }}</code>
                      @if ($p['sensitive'])<span class="inline-flex items-center gap-1 font-semibold text-accent-ink"><x-icon name="shield" sm />{{ __('roles.sensitive') }}</span>@endif
                    </span>
                  </span>
                </label>
              </li>
            @endforeach
          </ul>
        </x-card>
      @empty
        <x-card><x-empty-state icon="search" :title="__('roles.no_match')" /></x-card>
      @endforelse
    </div>

    @unless ($readonly)
      <div class="sticky bottom-0 z-10 bg-bg py-3 mt-4 max-w-[960px] flex flex-wrap items-center gap-3 border-t border-line">
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
        <span class="text-[13px] text-text-2">{{ __('roles.selected_count', ['n' => \App\Support\Numeric::format(count($selected))]) }}</span>
      </div>
    @endunless
  </form>
</div>

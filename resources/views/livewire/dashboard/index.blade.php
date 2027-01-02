{{-- spec: 028-dashboard (B1) --}}
<div>
  <x-page-header :title="__('common.dashboard_title')" :subtitle="__('common.dashboard_subtitle')">
    @foreach ($actions as $key => [$url, $icon])
      <x-button href="{{ $url }}" variant="{{ $loop->first ? 'primary' : 'secondary' }}"><x-icon :name="$icon" />{{ __('dashboard.actions.'.$key) }}</x-button>
    @endforeach
  </x-page-header>

  @if ($noProducts)
    <x-card class="mb-5"><x-empty-state icon="box" :title="__('dashboard.empty.products')" :text="__('dashboard.empty.products_text')"><x-button href="/products/create" variant="primary"><x-icon name="plus" />{{ __('dashboard.empty.add_product') }}</x-button></x-empty-state></x-card>
  @endif

  <div class="mb-4 flex flex-wrap items-center gap-3">
    <div class="flex rounded-md border border-line-strong overflow-hidden bg-surface" role="group" aria-label="{{ __('dashboard.period.label') }}">
      @foreach (\App\Domain\Dashboard\DashboardService::PERIODS as $p)
        <button type="button" wire:click="$set('period', '{{ $p }}')" aria-pressed="{{ $period === $p ? 'true' : 'false' }}"
          @class(['min-h-10 px-4 text-[14px] cursor-pointer focus-visible:outline-none focus-visible:shadow-[var(--ring)]', 'bg-primary-soft text-primary-ink font-semibold' => $period === $p, 'text-text-2 hover:bg-surface-2' => $period !== $p])>{{ __('dashboard.period.'.$p) }}</button>
      @endforeach
    </div>
    <p class="text-[13px] text-muted">{{ __('dashboard.updated_at', ['time' => \App\Support\Numeric::format($readAt, 'datetime')]) }}</p>
    <x-button variant="ghost" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh"><x-icon name="clock" />{{ __('dashboard.refresh') }}</x-button>
  </div>

  @foreach (['notice' => '', 'cards' => 'mb-5 grid gap-4 grid-cols-1 min-[480px]:grid-cols-2 lg:grid-cols-4', 'charts' => 'mb-5 grid gap-4 lg:grid-cols-2', 'lists' => 'grid gap-4 lg:grid-cols-2'] as $group => $grid)
    @if ($sections[$group])
      <div class="{{ $grid }}">
        @foreach ($sections[$group] as $name)
          @php($mine = \App\Domain\Dashboard\DashboardService::periodic($name) ? $period : 'today')
          <div wire:key="s-{{ $name }}-{{ $mine }}-{{ $stamp }}" @class(['min-w-0', 'lg:col-span-2' => $name === 'chart' || $name === 'my_trips'])>
            <livewire:dashboard.section :name="$name" :period="$mine" :stamp="$stamp" :wire:key="'c-'.$name.'-'.$mine.'-'.$stamp" />
          </div>
        @endforeach
      </div>
    @endif
  @endforeach
</div>

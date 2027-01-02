{{-- spec: 027-reports (hub) --}}
<div>
  <x-page-header :title="__('reports.title')" :subtitle="__('reports.subtitle')" />
  @foreach (['sales' => 'cart', 'money' => 'cash', 'profit' => 'chart', 'stock' => 'box'] as $group => $icon)
    @if (! empty($groups[$group]))
      <section class="mb-6" aria-labelledby="rg-{{ $group }}">
        <h2 id="rg-{{ $group }}" class="text-[15px] font-semibold mb-2 flex items-center gap-2"><x-icon :name="$icon" sm />{{ __('reports.groups.'.$group) }}</h2>
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          @foreach ($groups[$group] as $r)
            <li><a href="/reports/{{ $r->key() }}" class="block h-full rounded-md border border-line bg-surface px-4 py-3 shadow-[var(--shadow)] hover:border-primary focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
              <span class="block font-semibold text-primary-ink">{{ __('reports.names.'.$r->key()) }}</span>
              <span class="block text-[13px] text-text-2 mt-0.5">{{ __('reports.about.'.$r->key()) }}</span>
            </a></li>
          @endforeach
        </ul>
      </section>
    @endif
  @endforeach
  @if (! $groups)<x-card><x-empty-state icon="chart" :title="__('reports.none')" /></x-card>@endif
</div>

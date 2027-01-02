@php
  use App\Support\Money; use App\Support\Numeric;
  $n = fn ($v) => Numeric::format(str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v);
  $money = fn ($v) => (float) $v < 0 ? '−'.Money::format(ltrim((string) $v, '-')) : Money::format($v);
  $label = fn ($r) => app()->getLocale() === 'bn' ? ($r['name_bn'] ?: $r['name_en']) : ($r['name_en'] ?: $r['name_bn']);
  $title = __('dashboard.sections.'.$name);
  $links = ['sales' => ['/invoices', 'invoice.view'], 'collection' => ['/payments', 'payment.view'], 'expense' => ['/expenses', 'expense.view'], 'retailer_due' => ['/retailers?hasDue=1', 'retailer.view'], 'supplier_due' => ['/suppliers', 'supplier.view'], 'cash' => ['/accounts', 'account.view'],
    'low_stock' => ['/stock?status=low', 'stock.view'], 'expiring' => ['/stock?status=expiring', 'stock.view'], 'over_limit' => ['/retailers?overLimit=1', 'retailer.view'], 'oldest_dues' => ['/retailers?hasDue=1', 'retailer.view'],
    'deliveries' => ['/deliveries', 'delivery.view'], 'my_trips' => ['/deliveries', 'delivery.view'], 'recurring' => ['/expenses/recurring', 'expense.view']];
  $link = isset($links[$name]) && \Illuminate\Support\Facades\Gate::allows($links[$name][1]) ? $links[$name][0] : null;
  $when = __('dashboard.period.'.$period);
  $tones = ['pending' => 'neutral', 'packed' => 'info', 'on_the_way' => 'accent'];
@endphp
<div class="h-full">
@if ($name === 'backup')
  @if ($d['failed'])
    <p role="alert" class="mb-5 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex flex-wrap items-center gap-2"><x-icon name="alert" class="shrink-0" />{{ __('dashboard.backup_failed') }} <a href="/settings/backup" class="font-semibold underline underline-offset-2">{{ __('dashboard.see') }}</a></p>
  @endif
@elseif (in_array($name, ['sales', 'collection', 'profit', 'expense', 'retailer_due', 'supplier_due', 'cash'], true))
  <section class="h-full bg-surface border border-line rounded-md shadow-[var(--shadow)] p-[var(--cardpad)]" aria-label="{{ $title }}">
    <h2 class="text-[13px] font-medium text-text-2">{{ $title }}@if (in_array($name, ['sales', 'collection', 'profit', 'expense'], true)) <span class="text-muted">· {{ $when }}</span>@endif</h2>
    @if ($d['empty'] ?? false)
      <p class="mt-2 text-text-2">{{ __('dashboard.empty.'.$name) }}</p>
      @php [$url, $ability] = ['sales' => ['/orders/create', 'invoice.create'], 'profit' => [null, null], 'retailer_due' => ['/retailers/create', 'retailer.update'], 'supplier_due' => ['/suppliers/create', 'supplier.update']][$name]; @endphp
      @if ($url && \Illuminate\Support\Facades\Gate::allows($ability))<a href="{{ $url }}" class="mt-1 inline-block text-primary-ink font-medium underline underline-offset-2">{{ __('dashboard.empty.'.$name.'_link') }}</a>@endif
    @else
      @php $value = ['sales' => 'net', 'profit' => 'net'][$name] ?? 'total'; @endphp
      <p @class(['mt-1 text-2xl font-semibold tnum break-words', 'text-bad' => $name === 'profit' && (float) $d[$value] < 0])>{{ $money($d[$value]) }}</p>
      <div class="mt-1 text-[13px] text-muted">
        @if ($name === 'sales'){{ __('dashboard.notes.invoices', ['n' => $n($d['invoices'])]) }}@if ((float) $d['returns'] > 0) · {{ __('dashboard.notes.returns', ['amount' => $money($d['returns'])]) }}@endif
        @elseif ($name === 'collection'){{ __('dashboard.notes.payments', ['n' => $n($d['count'])]) }}
        @elseif ($name === 'retailer_due'){{ __('dashboard.notes.shops', ['n' => $n($d['count'])]) }}
        @elseif ($name === 'supplier_due'){{ __('dashboard.notes.suppliers', ['n' => $n($d['count'])]) }}
        @elseif ($name === 'profit'){{ __('dashboard.notes.profit') }}
        @elseif ($name === 'cash')<ul>@foreach ($d['accounts'] as $a)<li class="flex justify-between gap-3"><span class="truncate">{{ $a['name'] }}</span><span class="tnum whitespace-nowrap">{{ $money($a['balance']) }}</span></li>@endforeach</ul>@endif
      </div>
      @if ($link)<a href="{{ $link }}" class="mt-2 inline-block text-[13px] font-medium text-primary-ink underline-offset-2 hover:underline">{{ __('dashboard.see') }}<span class="sr-only"> {{ $title }}</span></a>@endif
    @endif
  </section>
@elseif ($name === 'chart')
  <x-card :title="$title" class="h-full">
    @if ($d['empty'])
      <x-empty-state icon="chart" :title="__('dashboard.empty.sales')">@can('invoice.create')<x-button href="/orders/create" variant="primary">{{ __('dashboard.empty.sales_link') }}</x-button>@endcan</x-empty-state>
    @else
      @php
        $day = fn ($x) => Numeric::format($x, 'date');
        $days = $d['days']; $count = count($days); $max = max(1, ...array_values(array_map('floatval', $days)));
        $step = 10 ** floor(log10($max)); $top = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $step)->first(fn ($t) => $t >= $max); // a round axis end
        $sum = array_reduce($days, fn ($c, $v) => bcadd($c, $v, 2), '0'); $best = array_keys($days)[array_search(max($nums = array_values(array_map('floatval', $days))), $nums)];
        $short = fn ($v) => Numeric::format($v >= 100000 ? round($v / 100000, 1).__('dashboard.lakh') : ($v >= 1000 ? round($v / 1000, 1).__('dashboard.thousand') : (string) round($v)));
        $every = max(1, (int) ceil($count / 8));
      @endphp
      <p class="mb-4 text-[13px] text-text-2">{{ $day($d['from']) }} – {{ $day($d['to']) }} · {{ __('dashboard.chart.total', ['amount' => $money($sum)]) }}@if ((float) $days[$best] > 0) · {{ __('dashboard.chart.best', ['date' => $day($best), 'amount' => $money($days[$best])]) }}@endif</p>
      <div x-data="{ tip: '' }">
        <div class="flex gap-2" aria-hidden="true">
          <div class="flex h-48 flex-col justify-between text-right text-xs text-muted tnum -translate-y-2"><span>{{ $short($top) }}</span><span>{{ $short($top / 2) }}</span><span>{{ Numeric::format('0') }}</span></div>
          <div class="relative min-w-0 flex-1">
            <div class="absolute inset-x-0 top-0 border-t border-line"></div><div class="absolute inset-x-0 top-24 border-t border-line"></div>
            <div class="relative flex h-48 items-end gap-0.5 border-b border-line-strong">
              @foreach ($days as $date => $v)
                <div class="group flex h-full min-w-0 flex-1 items-end justify-center hover:bg-surface-2" x-on:mouseenter="tip = @js($day($date).': '.$money($v))" x-on:mouseleave="tip = ''">
                  <div class="w-full max-w-6 rounded-t-[4px] bg-primary group-hover:bg-primary-hover" style="height: {{ round(max(0, (float) $v) / $top * 100, 2) }}%"></div>
                </div>
              @endforeach
            </div>
            <div class="mt-1.5 flex gap-0.5 text-xs text-muted">@foreach (array_keys($days) as $i => $date)<span class="min-w-0 flex-1 text-center whitespace-nowrap overflow-visible">{{ $i % $every === 0 ? Numeric::format((string) (int) substr($date, 8)) : '' }}</span>@endforeach</div>
          </div>
        </div>
        <p class="mt-2 min-h-5 text-[13px] font-medium tnum" aria-hidden="true" x-text="tip"></p>
      </div>
      <details class="mt-1">
        <summary class="cursor-pointer text-[13px] font-medium text-primary-ink focus-visible:outline-none focus-visible:shadow-[var(--ring)] rounded-sm">{{ __('dashboard.chart.table') }}</summary>
        <div class="mt-3 max-h-72 overflow-y-auto"><x-table :caption="$title"><x-slot:head><tr><x-table.th>{{ __('dashboard.chart.date') }}</x-table.th><x-table.th right>{{ __('dashboard.chart.net') }}</x-table.th></tr></x-slot:head>
          @foreach ($days as $date => $v)<tr><x-table.td>{{ $day($date) }}</x-table.td><x-table.td right class="tnum">{{ $money($v) }}</x-table.td></tr>@endforeach</x-table></div>
      </details>
    @endif
  </x-card>
@elseif (in_array($name, ['top_products', 'top_retailers'], true))
  <x-card :title="$title.' · '.__('dashboard.period.'.($d['week'] ? 'week' : 'month'))" class="h-full">
    @if ($d['rows'] === [])
      <p class="text-text-2">{{ __('dashboard.empty.top') }}</p>
    @else
      @php $max = max(1, ...array_map(fn ($r) => (float) $r['value'], $d['rows'])); @endphp
      <ol class="space-y-3">
        @foreach ($d['rows'] as $r)
          <li>
            <div class="flex items-baseline justify-between gap-3"><span class="min-w-0 truncate" title="{{ $label($r) }}">{{ $label($r) }}</span><span class="tnum font-medium whitespace-nowrap">{{ $money($r['value']) }}</span></div>
            <div class="mt-1 h-2 rounded-[4px] bg-surface-2" aria-hidden="true"><div class="h-2 rounded-r-[4px] bg-primary" style="width: {{ round(max(0, (float) $r['value']) / $max * 100, 2) }}%"></div></div>
            <p class="mt-0.5 text-[13px] text-muted tnum">{{ __('dashboard.notes.'.($name === 'top_products' ? 'qty' : 'invoices'), ['n' => $n($r['qty'])]) }}</p>
          </li>
        @endforeach
      </ol>
    @endif
  </x-card>
@else
  <x-card flush class="h-full">
    <header class="flex items-center gap-2 px-5 py-4 border-b border-line">
      <h2 class="text-[15px] font-semibold">{{ $title }}</h2>
      @php $count = $d['count'] ?? count($d['rows']); @endphp
      @if ($name === 'deliveries')<span class="text-[13px] text-muted">{{ __('dashboard.notes.deliveries', ['pending' => $n($d['pending']), 'way' => $n($d['on_the_way'])]) }}</span>
      @elseif ($name === 'expiring' && ($d['expired'] || $d['count']))<span class="text-[13px] text-muted">{{ __('dashboard.notes.expiring', ['expired' => $n($d['expired']), 'soon' => $n($d['count'])]) }}</span>
      @elseif ($count)<x-badge status="neutral">{{ $n($count) }}</x-badge>@endif
      @if ($link)<a href="{{ $link }}" class="ml-auto text-[13px] font-medium text-primary-ink underline-offset-2 hover:underline whitespace-nowrap">{{ __('dashboard.see') }}<span class="sr-only"> {{ $title }}</span></a>@endif
    </header>
    @if ($d['rows'] === [])
      <p class="px-5 py-6 flex items-center gap-2 text-text-2"><x-icon name="{{ ($d['empty'] ?? false) ? 'info' : 'check' }}" class="shrink-0" />{{ __('dashboard.empty.'.(($d['empty'] ?? false) ? 'products' : $name)) }}</p>
    @else
      <ul class="divide-y divide-line">
        @foreach ($d['rows'] as $r)
          <li class="flex items-start justify-between gap-4 px-5 py-3">
            @switch($name)
              @case('low_stock')
                <span class="min-w-0 break-words">{{ $label($r) }} <span class="block text-[13px] text-muted">{{ $r['sku'] }}</span></span>
                <span class="shrink-0 text-right"><x-badge :status="(float) $r['qty'] <= 0 ? 'bad' : 'warn'">{{ __((float) $r['qty'] <= 0 ? 'dashboard.notes.out' : 'dashboard.notes.left', ['n' => $n($r['qty'])]) }}</x-badge><span class="block mt-0.5 text-[13px] text-muted tnum">{{ __('dashboard.notes.min', ['n' => $n($r['min'])]) }}</span></span>
                @break
              @case('expiring')
                <span class="min-w-0 break-words">{{ $label($r) }} <span class="block text-[13px] text-muted">{{ __('dashboard.notes.qty', ['n' => $n($r['qty'])]) }}</span></span>
                <span class="shrink-0 text-right"><x-badge :status="$r['days'] < 0 ? 'bad' : 'warn'">{{ $r['days'] < 0 ? __('dashboard.notes.expired') : ($r['days'] === 0 ? __('dashboard.notes.expires_today') : __('dashboard.notes.expires_in', ['n' => $n($r['days'])])) }}</x-badge><span class="block mt-0.5 text-[13px] text-muted">{{ Numeric::format($r['date'], 'date') }}</span></span>
                @break
              @case('over_limit')
                @can('retailer.view')<a href="/retailers/{{ $r['id'] }}" class="min-w-0 break-words text-primary-ink">{{ $r['name'] }}</a>@else<span class="min-w-0 break-words">{{ $r['name'] }}</span>@endcan
                <span class="shrink-0 text-right tnum"><span class="font-medium text-bad">{{ __('dashboard.notes.excess', ['amount' => $money($r['excess'])]) }}</span><span class="block text-[13px] text-muted">{{ __('dashboard.notes.due_limit', ['due' => $money($r['due']), 'limit' => $money($r['limit'])]) }}</span></span>
                @break
              @case('oldest_dues')
                @can('retailer.view')<a href="/retailers/{{ $r['id'] }}" class="min-w-0 break-words text-primary-ink">{{ $r['name'] }}</a>@else<span class="min-w-0 break-words">{{ $r['name'] }}</span>@endcan
                <span class="shrink-0 text-right tnum"><span class="font-medium">{{ $money($r['due']) }}</span><span class="block text-[13px] text-muted">{{ __('dashboard.notes.since', ['date' => Numeric::format($r['since'], 'date'), 'n' => $n($r['days'])]) }}</span></span>
                @break
              @case('recurring')
                <span class="min-w-0 break-words">{{ $r['title'] }} <span class="block text-[13px] {{ $r['overdue'] > 0 ? 'text-bad' : 'text-muted' }}">{{ $r['overdue'] > 0 ? __('dashboard.notes.overdue', ['n' => $n($r['overdue'])]) : __('dashboard.notes.due_today') }}</span></span>
                <span class="shrink-0 font-medium tnum">{{ $money($r['amount']) }}</span>
                @break
              @default
                <span class="min-w-0 break-words"><a href="/deliveries/{{ $r['id'] }}" class="text-primary-ink font-medium">{{ $r['invoice'] }}</a> · {{ $r['shop'] }}<span class="block text-[13px] text-muted">{{ $name === 'my_trips' ? implode(' · ', array_filter([$r['trip'], $r['address'], $r['phone']])) : Numeric::format($r['since'], 'date') }}</span></span>
                <x-badge :status="$tones[$r['status']]" class="shrink-0">{{ __('deliveries.status.'.$r['status']) }}</x-badge>
            @endswitch
          </li>
        @endforeach
      </ul>
    @endif
  </x-card>
@endif
</div>

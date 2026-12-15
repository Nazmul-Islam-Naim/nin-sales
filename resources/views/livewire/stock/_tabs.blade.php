{{-- contract: 011-stock v1 --}}
@php
  $tabs = [
    ['k' => 'index', 'url' => '/stock', 'can' => 'stock.view'],
    ['k' => 'movements', 'url' => '/stock/movements', 'can' => 'stock.view'],
    ['k' => 'counts', 'url' => '/stock/counts', 'can' => 'stock.adjust'],
    ['k' => 'damages', 'url' => '/stock/damages', 'can' => 'damage.create'],
  ];
@endphp
<nav aria-label="{{ __('stock.title.nav') }}" class="mb-4 -mx-1 flex gap-1 overflow-x-auto border-b border-line px-1">
  @foreach ($tabs as $t)
    @can($t['can'])
      <a href="{{ $t['url'] }}" @if ($active === $t['k']) aria-current="page" @endif
         @class(['shrink-0 px-4 py-2.5 text-[14.5px] font-semibold border-b-2 -mb-px focus-visible:outline-none focus-visible:shadow-[var(--ring)]', 'border-primary text-primary-ink' => $active === $t['k'], 'border-transparent text-text-2 hover:text-text' => $active !== $t['k']])>{{ __('stock.tabs.'.$t['k']) }}</a>
    @endcan
  @endforeach
</nav>

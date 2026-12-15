{{-- contract: 011-stock v1 --}}
@if ($s === 'out')<x-badge status="bad">{{ __('stock.status.out') }}</x-badge>
@elseif ($s === 'low')<x-badge status="warn">{{ __('stock.status.low') }}</x-badge>
@else<x-badge status="ok">{{ __('stock.status.ok') }}</x-badge>@endif

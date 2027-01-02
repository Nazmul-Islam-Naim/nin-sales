@props(['status'])
<x-badge :status="['pending' => 'neutral', 'planned' => 'neutral', 'packed' => 'info', 'on_the_way' => 'warn', 'delivered' => 'ok', 'completed' => 'ok', 'cancelled' => 'bad'][$status]" {{ $attributes }}>{{ __('deliveries.status.'.$status) }}</x-badge>

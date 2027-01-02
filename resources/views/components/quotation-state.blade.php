@props(['state'])
{{-- spec: 030-inbox-and-quotation --}}
<x-badge :status="['open' => 'info', 'expired' => 'warn', 'ordered' => 'ok', 'cancelled' => 'bad'][$state]">{{ __('quotations.state.'.$state) }}</x-badge>

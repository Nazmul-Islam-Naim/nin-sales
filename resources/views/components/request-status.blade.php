@props(['status'])
{{-- spec: 030-inbox-and-quotation --}}
<x-badge :status="['new' => 'accent', 'contacted' => 'info', 'done' => 'ok', 'cancelled' => 'bad'][$status]">{{ __('inbox.status.'.$status) }}</x-badge>

@props(['type' => 'text'])
@php $size = ['text' => 'h-4 w-full', 'money' => 'h-7 w-28', 'row' => 'h-10 w-full', 'avatar' => 'size-9 rounded-full'][$type]; @endphp
<div {{ $attributes->class("animate-pulse bg-surface-2 rounded-sm $size") }} role="status" aria-label="{{ __('common.loading') }}"></div>

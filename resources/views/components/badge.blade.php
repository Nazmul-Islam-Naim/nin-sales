@props(['status' => 'neutral'])
@php
[$cls, $icon] = [
  'ok' => ['bg-ok-soft text-ok', 'check'],
  'warn' => ['bg-warn-soft text-warn', 'clock'],
  'bad' => ['bg-bad-soft text-bad', 'x-circle'],
  'info' => ['bg-primary-soft text-primary-ink', 'info'],
  'accent' => ['bg-accent-soft text-accent-ink', 'alert'],
  'neutral' => ['bg-surface-2 text-text-2', 'info'],
][$status];
@endphp
<span {{ $attributes->class("inline-flex items-center gap-1.5 text-[12.5px] font-semibold px-2.5 py-0.5 rounded-full whitespace-nowrap $cls") }}><x-icon :name="$icon" sm />{{ $slot }}</span>

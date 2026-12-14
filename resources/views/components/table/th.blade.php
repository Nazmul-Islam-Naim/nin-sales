@props(['right' => false])
<th scope="col" {{ $attributes->class(['sticky top-0 bg-surface-2 text-text-2 text-xs font-semibold uppercase tracking-wider px-4 py-2.5 border-b border-line whitespace-nowrap', $right ? 'text-right' : 'text-left']) }}>{{ $slot }}</th>

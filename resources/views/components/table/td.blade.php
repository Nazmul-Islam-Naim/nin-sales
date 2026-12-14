@props(['right' => false])
<td {{ $attributes->class(['px-4 py-[var(--rowpad)] border-b border-line align-middle', 'text-right tnum' => $right]) }}>{{ $slot }}</td>

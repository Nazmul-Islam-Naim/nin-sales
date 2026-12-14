@props(['variant' => 'secondary', 'loading' => false, 'href' => null, 'type' => 'button', 'kbd' => null])
@php
$v = [
  'primary' => 'bg-primary border-primary text-on-primary font-semibold hover:bg-primary-hover',
  'secondary' => 'bg-surface border-line-strong text-text hover:bg-surface-2',
  'danger' => 'bg-bad border-bad text-surface font-semibold hover:opacity-90',
  'ghost' => 'bg-transparent border-transparent text-text-2 hover:bg-surface-2',
][$variant];
$cls = "inline-flex items-center justify-center gap-2 min-h-10 px-4 py-2 rounded-md border font-medium cursor-pointer transition-colors duration-150 disabled:opacity-60 disabled:cursor-not-allowed aria-disabled:opacity-60 $v";
@endphp
@if ($href)
<a href="{{ $href }}" {{ $attributes->merge(['class' => $cls]) }}>{{ $slot }}@if($kbd)<kbd class="ml-1 text-xs opacity-80 border border-current rounded px-1.5">{{ $kbd }}</kbd>@endif</a>
@else
<button type="{{ $type }}" {{ $attributes->merge(['class' => $cls]) }} @disabled($loading) @if($loading) aria-busy="true" @endif>
  @if ($loading)<svg class="i animate-spin" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>@endif
  {{ $slot }}@if($kbd)<kbd class="ml-1 text-xs opacity-80 border border-current rounded px-1.5">{{ $kbd }}</kbd>@endif
</button>
@endif

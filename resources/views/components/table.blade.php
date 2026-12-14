@props(['head' => null, 'density' => null, 'caption' => null])
{{-- density: null follows html[data-density]; comfort|compact forces it. Use <x-table.th right> for numeric columns. --}}
<div class="overflow-x-auto" @if($density) style="--rowpad:{{ $density === 'compact' ? '7px' : '12px' }}" @endif>
  <table {{ $attributes->class('tbl w-full border-collapse text-[14.5px]') }}>
    @if ($caption)<caption class="sr-only">{{ $caption }}</caption>@endif
    @if ($head)<thead>{{ $head }}</thead>@endif
    <tbody>{{ $slot }}</tbody>
  </table>
</div>

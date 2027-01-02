{{-- spec: 027-reports. Always A4, sideways when a table is wide; an A4 printer profile sets the font size and margin. --}}
@php
  $fmt = fn ($v, $s) => \App\Support\Numeric::format($v, $s);
  $a4 = $profile->paper === 'a4';
  $font = $a4 ? (float) $profile->font_size_pt : 9;
  $margin = $a4 ? (float) $profile->margin_mm : 12;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('reports.names.'.$type->key()) }}</title>
<style>
@font-face{font-family:'Fira Sans';font-weight:400;font-display:block;src:url('/fonts/fira-sans-latin-400.woff2') format('woff2')}
@font-face{font-family:'Fira Sans';font-weight:600;font-display:block;src:url('/fonts/fira-sans-latin-600.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:400;font-display:block;src:url('/fonts/noto-sans-bengali-400.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:600;font-display:block;src:url('/fonts/noto-sans-bengali-600.woff2') format('woff2')}
@page{size:A4{{ $result->wide() ? ' landscape' : '' }};margin:{{ $margin }}mm}
body{margin:0;background:#fff;color:#000;font:{{ $font }}pt 'Fira Sans','Noto Sans Bengali',sans-serif;font-variant-numeric:tabular-nums}
.bar{padding:8px 10px;background:#f3f4f6;border-bottom:1px solid #d1d5db}
.bar button{min-height:36px;padding:0 12px;border:1px solid #6b7280;border-radius:6px;background:#fff;font:inherit;cursor:pointer}
main{max-width:{{ ($result->wide() ? 297 : 210) - 2 * $margin }}mm;margin:0 auto;padding:6mm {{ $margin }}mm}
h1{font-size:1.5em;margin:0}h2{font-size:1.2em;margin:1mm 0}
h3{font-size:1.05em;margin:5mm 0 1mm}.s td{font-weight:600}.sub td:first-child{padding-left:6mm}footer{margin-top:6mm;padding-top:1mm;border-top:.15mm solid #888;font-size:.85em}.note{font-size:.85em;margin:1mm 0}
table{width:100%;border-collapse:collapse}thead{display:table-header-group}tr{break-inside:avoid}
th,td{padding:1mm;border-bottom:.15mm solid #888;text-align:left;vertical-align:top;overflow-wrap:anywhere}th{border-bottom:.3mm solid #000}.n{text-align:right;white-space:nowrap}
@media print{.bar{display:none}main{max-width:none;padding:0}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">{{ __('printing.buttons.print') }}</button></div>
<main>
  <h1>{{ $company }}</h1>
  <h2>{{ __('reports.names.'.$type->key()) }}</h2>
  <p>@if ($type->dated()){{ $fmt($filter->period->from, 'date') }}@if ($filter->period->from !== $filter->period->to) – {{ $fmt($filter->period->to, 'date') }}@endif @else{{ __('reports.as_of', ['date' => $fmt(today(), 'date')]) }}@endif
    @foreach ($type->filters() as $key => $options)
      @if ($filter->get($key) !== '') · {{ __('reports.filters.'.$key) }}: {{ $options === null ? \App\Support\Money::format($filter->get($key)) : $options[$filter->get($key)] }}@endif
    @endforeach
  </p>
  @foreach ($result->tables as $plain)
    @php $t = $plain->sorted($sort); @endphp
    @if ($t->title)<h3>{{ $t->title }}</h3>@endif
    <table>
      <thead><tr>@foreach ($t->columns as $c)<th @class(['n' => $c->right()])>{{ $c->label }}</th>@endforeach</tr></thead>
      <tbody>
        @forelse ($t->rows as $row)
          <tr @class(['s' => $row['_strong'] ?? false, 'sub' => $row['_sub'] ?? false])>@foreach ($t->columns as $c)<td @class(['n' => $c->right()])>{{ $c->text($row[$c->key] ?? null) }}</td>@endforeach</tr>
        @empty
          <tr><td colspan="{{ count($t->columns) }}">{{ __('reports.empty') }}</td></tr>
        @endforelse
        @if ($t->totals && $t->rows)<tr class="s">@foreach ($t->columns as $c)<td @class(['n' => $c->right()])>@if ($loop->first){{ __('reports.total') }}@elseif (isset($t->totals[$c->key])){{ $c->text($t->totals[$c->key]) }}@endif</td>@endforeach</tr>@endif
      </tbody>
    </table>
  @endforeach
  @foreach ($result->notes as $note)<p class="note">{{ $note }}</p>@endforeach
  <footer>{{ __('reports.printed_by', ['name' => $by->name, 'time' => $fmt(now(), 'datetime')]) }}</footer>
</main>
<script>(document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { setTimeout(function () { window.print(); }, 100); });</script>
</body>
</html>

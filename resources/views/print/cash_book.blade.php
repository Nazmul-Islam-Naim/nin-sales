{{-- spec: 023-cash-book-and-cash-count (P7). Always A4; an A4 printer profile sets the font size and margin. --}}
@php
  $money = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v);
  $day = fn ($d) => \App\Support\Numeric::format($d, 'date');
  $a4 = $profile->paper === 'a4';
  $font = $a4 ? (float) $profile->font_size_pt : 10;
  $margin = $a4 ? (float) $profile->margin_mm : 12;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('cash_book.title.book') }} {{ $book->account->name }}</title>
<style>
@font-face{font-family:'Fira Sans';font-weight:400;font-display:block;src:url('/fonts/fira-sans-latin-400.woff2') format('woff2')}
@font-face{font-family:'Fira Sans';font-weight:600;font-display:block;src:url('/fonts/fira-sans-latin-600.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:400;font-display:block;src:url('/fonts/noto-sans-bengali-400.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:600;font-display:block;src:url('/fonts/noto-sans-bengali-600.woff2') format('woff2')}
@page{size:A4;margin:{{ $margin }}mm}
body{margin:0;background:#fff;color:#000;font:{{ $font }}pt 'Fira Sans','Noto Sans Bengali',sans-serif;font-variant-numeric:tabular-nums}
.bar{padding:8px 10px;background:#f3f4f6;border-bottom:1px solid #d1d5db}
.bar button{min-height:36px;padding:0 12px;border:1px solid #6b7280;border-radius:6px;background:#fff;font:inherit;cursor:pointer}
main{max-width:{{ 210 - 2 * $margin }}mm;margin:0 auto;padding:6mm {{ $margin }}mm}
h1{font-size:1.5em;margin:0}h2{font-size:1.2em;margin:1mm 0}
dl{display:grid;grid-template-columns:repeat(4,1fr);gap:3mm;margin:4mm 0;padding:2mm 0;border-top:.3mm solid #000;border-bottom:.3mm solid #000}dt{font-size:.85em}dd{margin:0;font-weight:600}
table{width:100%;border-collapse:collapse}thead{display:table-header-group}tr{break-inside:avoid}
th,td{padding:1mm;border-bottom:.15mm solid #888;text-align:left;vertical-align:top;overflow-wrap:anywhere}th{border-bottom:.3mm solid #000}.n{text-align:right;white-space:nowrap}
.sign{margin-top:18mm;width:60mm;border-top:.2mm solid #000;font-size:.85em}
@media print{.bar{display:none}main{max-width:none;padding:0}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">{{ __('printing.buttons.print') }}</button></div>
<main>
  <h1>{{ $company }}</h1>
  <h2>{{ __('cash_book.title.book') }}: {{ $book->account->name }}</h2>
  <p>{{ $day($book->from) }}@if (! $book->from->isSameDay($book->to)) – {{ $day($book->to) }}@endif</p>
  <dl>
    @foreach (['opening' => $book->opening, 'total_in' => $book->totalIn, 'total_out' => $book->totalOut, 'closing' => $book->closing] as $key => $value)<div><dt>{{ __('cash_book.fields.'.$key) }}</dt><dd>{{ $money($value) }}</dd></div>@endforeach
  </dl>
  <table>
    <thead><tr><th>{{ __('cash_book.fields.date') }}</th><th>{{ __('cash_book.fields.description') }}</th><th class="n">{{ __('cash_book.fields.in') }}</th><th class="n">{{ __('cash_book.fields.out') }}</th><th class="n">{{ __('cash_book.fields.running') }}</th></tr></thead>
    <tbody>
      @forelse ($book->rows as $row)
        <tr><td>{{ $day($row['entry']->date) }}</td><td>{{ $row['entry']->description }}</td><td class="n">{{ (float) $row['entry']->in > 0 ? $money($row['entry']->in) : '' }}</td><td class="n">{{ (float) $row['entry']->out > 0 ? $money($row['entry']->out) : '' }}</td><td class="n">{{ $money($row['running']) }}</td></tr>
      @empty
        <tr><td colspan="5">{{ __('cash_book.empty.rows') }}</td></tr>
      @endforelse
    </tbody>
  </table>
  @if ($book->count)<p>{{ __('cash_book.counted_line', ['date' => $day($book->count->count_date), 'counted' => $money($book->count->counted_balance), 'difference' => $money($book->count->difference)]) }}@if ($book->count->note) ({{ $book->count->note }})@endif</p>@endif
  <div class="sign">{{ __('cash_book.fields.signature') }}</div>
</main>
<script>(document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { setTimeout(function () { window.print(); }, 100); });</script>
</body>
</html>

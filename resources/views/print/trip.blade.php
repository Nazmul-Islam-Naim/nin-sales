{{-- spec: 019-delivery-and-trips (P4). A4, no prices: reads DeliveryViewModel only. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $trip->trip_no }}</title>
<style>
@font-face{font-family:'Fira Sans';font-weight:400;font-display:block;src:url('/fonts/fira-sans-latin-400.woff2') format('woff2')}
@font-face{font-family:'Fira Sans';font-weight:600;font-display:block;src:url('/fonts/fira-sans-latin-600.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:400;font-display:block;src:url('/fonts/noto-sans-bengali-400.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:600;font-display:block;src:url('/fonts/noto-sans-bengali-600.woff2') format('woff2')}
@page{size:A4;margin:12mm}
body{margin:0;background:#fff;color:#000;font:11pt 'Fira Sans','Noto Sans Bengali',sans-serif}
.bar{padding:8px 10px;background:#f3f4f6;border-bottom:1px solid #d1d5db}
.bar button{min-height:36px;padding:0 12px;border:1px solid #6b7280;border-radius:6px;background:#fff;font:inherit;cursor:pointer}
main{max-width:186mm;margin:0 auto;padding:6mm 12mm}
h1{font-size:15pt;margin:0}h2{font-size:12pt;margin:0}
.meta{margin:2mm 0 5mm;padding:2mm 0;border-top:.3mm solid #000;border-bottom:.3mm solid #000}
.stop{break-inside:avoid;border:.25mm solid #666;padding:3mm;margin-bottom:4mm;overflow-wrap:anywhere}
.stop p{margin:1mm 0}
table{width:100%;border-collapse:collapse;margin-top:2mm}td{padding:.8mm 1mm;border-bottom:.15mm solid #999}td:last-child{text-align:right;white-space:nowrap}
.sign{margin-top:9mm;width:70mm;border-top:.2mm solid #000;font-size:9pt}
@media print{.bar{display:none}main{max-width:none;padding:0}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">{{ __('printing.buttons.print') }}</button></div>
<main>
  <h1>{{ $company }}</h1>
  <h2>{{ __('deliveries.title.sheet') }} {{ $trip->trip_no }}</h2>
  <p class="meta">{{ __('deliveries.fields.date') }}: {{ \App\Support\Numeric::format($trip->trip_date, 'date') }} · {{ __('deliveries.fields.driver') }}: {{ $trip->driverLabel() }} · {{ __('deliveries.fields.vehicle') }}: {{ trim($trip->vehicle_name.' '.$trip->vehicle_no) ?: '—' }}</p>
  @foreach ($stops as $n => $s)
    <section class="stop">
      <h2>{{ \App\Support\Numeric::format($n + 1) }}. {{ $s->shopName }}</h2>
      <p>{{ $s->address }}{{ $s->area ? ' · '.$s->area : '' }}</p>
      <p>{{ $s->phone }} · {{ $s->invoiceNo }}</p>
      @if ($s->note)<p>{{ __('deliveries.fields.note') }}: {{ $s->note }}</p>@endif
      <table>@foreach ($s->items as $i)<tr><td>{{ $i['name'] }}</td><td>{{ \App\Support\Numeric::format($i['quantity']) }} {{ $i['unit'] }}</td></tr>@endforeach</table>
      <div class="sign">{{ __('deliveries.fields.signature') }}</div>
    </section>
  @endforeach
</main>
<script>(document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { setTimeout(function () { window.print(); }, 100); });</script>
</body>
</html>

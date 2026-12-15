{{-- contract: 015-print-and-printer-profiles v1 --}}
@php
  $paper = $profile->paper;
  $wmm = $paper === 'a4' ? 210 : ($paper === 'mm58' ? 58 : ($paper === 'mm80' ? 80 : (int) $profile->width_mm));
  $size = $paper === 'a4' ? 'A4' : $wmm.'mm auto';
  $font = (float) $profile->font_size_pt + 0;
  $margin = (float) $profile->margin_mm + 0;
  $isTest = $doc->kind === 'test';
  $copies = $isTest ? 1 : max(1, (int) $profile->copies);
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $doc->number }}</title>
<style>
@font-face{font-family:'Fira Sans';font-weight:400;font-display:block;src:url('/fonts/fira-sans-latin-400.woff2') format('woff2')}
@font-face{font-family:'Fira Sans';font-weight:500;font-display:block;src:url('/fonts/fira-sans-latin-500.woff2') format('woff2')}
@font-face{font-family:'Fira Sans';font-weight:600;font-display:block;src:url('/fonts/fira-sans-latin-600.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:400;font-display:block;src:url('/fonts/noto-sans-bengali-400.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:500;font-display:block;src:url('/fonts/noto-sans-bengali-500.woff2') format('woff2')}
@font-face{font-family:'Noto Sans Bengali';font-weight:600;font-display:block;src:url('/fonts/noto-sans-bengali-600.woff2') format('woff2')}
@page { size: {{ $size }}; margin: {{ $margin }}mm; }
html,body{margin:0;padding:0;background:#fff;color:#000}
body{font-family:'Fira Sans','Noto Sans Bengali',sans-serif;font-size:{{ $font }}pt}
.bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:8px 10px;background:#f3f4f6;border-bottom:1px solid #d1d5db;font:14px 'Fira Sans','Noto Sans Bengali',sans-serif}
.bar button,.bar select,.bar a{min-height:36px;padding:0 12px;border:1px solid #6b7280;border-radius:6px;background:#fff;color:#000;font:inherit;text-decoration:none;display:inline-flex;align-items:center;cursor:pointer}
.bar .hint{color:#4b5563;font-size:13px}
.sheet{width:100%;max-width:{{ $wmm }}mm;margin:0 auto;padding:{{ $margin }}mm;overflow-x:hidden}
.ruler{height:6mm;margin-top:4mm;background:repeating-linear-gradient(90deg,#000 0,#000 .3mm,transparent .3mm,transparent 10mm);border-bottom:.3mm solid #000}
.copy+.copy{break-before:page;page-break-before:always}
@media print{.no-print{display:none!important}.sheet{max-width:none;padding:0;margin:0}}
@include('print.partials.style')
</style>
</head>
<body>
<div class="bar no-print">
  <button type="button" onclick="window.print()">{{ __('printing.buttons.print') }}</button>
  @if ($isTest)
    <label>{{ __('printing.fields.profile') }}
      <select onchange="location.search='?profile='+this.value">
        @foreach (app(\App\Domain\Printing\PrinterProfileService::class)->all() as $p)
          <option value="{{ $p->id }}" @selected($p->id === $profile->id)>{{ $p->name }}</option>
        @endforeach
      </select>
    </label>
  @endif
  <span class="hint">{{ __('printing.print.toolbar_hint') }}</span>
</div>
<main class="sheet">
  @for ($i = 0; $i < $copies; $i++)
    <div class="copy">@include('print.partials.document')</div>
  @endfor
  @yield('after')
</main>
@unless ($isTest)
<script>
  // contract: 015 - print only after the bundled fonts are loaded
  (document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { setTimeout(function () { window.print(); }, 100); });
</script>
@endunless
</body>
</html>

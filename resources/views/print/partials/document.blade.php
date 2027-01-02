{{-- contract: 015-print-and-printer-profiles v1 --}}
{{-- Reads only $doc (PrintDocumentView) and $profile (PrinterProfile). No cost, profit or bank data exists in $doc. --}}
@php
  $narrow = in_array($profile->paper, ['mm58', 'mm80'], true) || ($profile->paper === 'custom' && (int) $profile->width_mm < 120);
  $logo = $profile->show_logo && ! empty($doc->company['logo_url']);
  $num = fn ($v) => \App\Support\Numeric::format(number_format((float) $v, 2, '.', ','));
  $strong = ['total', 'total_due', 'due_after', 'amount', 'credit_total'];
  $pct = fn ($v) => \App\Support\Numeric::format(rtrim(rtrim((string) $v, '0'), '.') ?: '0').'%';
  $hasMrp = collect($doc->lines)->contains(fn ($l) => ! empty($l['mrp']));
@endphp
<article class="pd {{ $narrow ? 'pd-narrow' : 'pd-wide' }}">
  @if ($doc->is_reprint)<div class="pd-reprint">{{ __('printing.print.reprint') }}</div>@endif
  <header class="pd-head">
    @if ($logo)<img src="{{ $doc->company['logo_url'] }}" alt="">@endif
    <div class="pd-co">{{ $doc->company['name'] ?? '' }}</div>
    @if (! empty($doc->company['address']))<div>{{ $doc->company['address'] }}</div>@endif
    @if (! empty($doc->company['phone']))<div>{{ $doc->company['phone'] }}</div>@endif
    @if ($doc->vat)<div>{{ __('vat.print.bin') }}: {{ \App\Support\Numeric::format($doc->vat['seller_bin']) }}</div>@endif
  </header>
  <div class="pd-title">{{ __('printing.print.'.$doc->kind) }}@if ($doc->vat) <small>({{ __('vat.print.layout', ['no' => \App\Support\Numeric::format($doc->vat['layout'])]) }})</small>@endif</div>
  <dl class="pd-meta">
    <div><dt>{{ __('printing.print.number') }}</dt><dd>{{ \App\Support\Numeric::format($doc->number) }}</dd></div>
    <div><dt>{{ __('printing.print.date') }}</dt><dd>{{ \App\Support\Numeric::format($doc->date, 'date') }}</dd></div>
    <div><dt>{{ $doc->kind === 'debit_note' ? __('vat.print.supplier') : __('printing.print.retailer') }}</dt><dd>{{ $doc->party['name'] ?? '' }}</dd></div>
    @if (! empty($doc->party['phone']))<div><dt>{{ __('printing.print.phone') }}</dt><dd>{{ $doc->party['phone'] }}</dd></div>@endif
    @if ($doc->vat && $doc->vat['party_bin'] !== '')<div><dt>{{ __('vat.print.retailer_bin') }}</dt><dd>{{ \App\Support\Numeric::format($doc->vat['party_bin']) }}</dd></div>@endif
    @if ($doc->valid_until)<div><dt>{{ __('printing.print.valid_until') }}</dt><dd>{{ \App\Support\Numeric::format($doc->valid_until, 'date') }}</dd></div>@endif
    @if ($doc->account)<div><dt>{{ __('printing.print.account') }}</dt><dd>{{ $doc->account }}</dd></div>@endif
  </dl>

  @if (count($doc->lines))
    @if ($narrow)
      @foreach ($doc->lines as $l)
        <div class="pd-line">
          <div class="n">{{ $l['name'] }}</div>
          <div class="d">
            <span>{{ \App\Support\Numeric::format($l['qty']) }} × {{ $num($l['price']) }}@if (! empty($l['mrp'])) <small>({{ __('printing.print.mrp') }} {{ $num($l['mrp']) }})</small>@endif</span>
            <span class="num">{{ $num($l['total']) }}</span>
          </div>
          @if ($doc->vat)<div class="d"><span>{{ __('vat.print.vat') }} {{ $pct($l['vat_rate']) }}</span><span class="num">{{ $num($l['vat']) }}</span></div>@endif
        </div>
      @endforeach
    @else
      <table>
        <thead><tr>
          <th>{{ __('printing.print.item') }}</th><th>{{ __('printing.print.qty') }}</th>
          @if ($hasMrp)<th class="num">{{ __('printing.print.mrp') }}</th>@endif
          <th class="num">{{ __('printing.print.price') }}</th><th class="num">{{ __('printing.print.line_total') }}</th>
          @if ($doc->vat)<th class="num">{{ __('vat.print.rate') }}</th><th class="num">{{ __('vat.print.vat') }}</th>@endif
        </tr></thead>
        <tbody>
          @foreach ($doc->lines as $l)
            <tr>
              <td>{{ $l['name'] }}</td><td>{{ \App\Support\Numeric::format($l['qty']) }}</td>
              @if ($hasMrp)<td class="num">{{ ! empty($l['mrp']) ? $num($l['mrp']) : '' }}</td>@endif
              <td class="num">{{ $num($l['price']) }}</td><td class="num">{{ $num($l['total']) }}</td>
              @if ($doc->vat)<td class="num">{{ $pct($l['vat_rate']) }}</td><td class="num">{{ $num($l['vat']) }}</td>@endif
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  @endif

  <div class="pd-tot">
    @foreach ($doc->totals as $t)
      <div @class(['s' => in_array($t['key'], $strong, true)])><span>{{ __('printing.totals.'.$t['key']) }}</span><span class="num">{{ \App\Support\Money::format($t['amount']) }}</span></div>
    @endforeach
  </div>

  @if ($doc->vat && $doc->vat['included'])<div class="pd-note">{{ __('vat.print.included') }}</div>@endif
  @if ($doc->note)<div class="pd-note">{{ $doc->note }}</div>@endif
  @if ($doc->vat)<div class="pd-foot">{{ __('vat.print.draft') }}</div>@endif
  <div class="pd-foot">{{ $doc->footer ?: __('printing.print.thanks') }}</div>
</article>

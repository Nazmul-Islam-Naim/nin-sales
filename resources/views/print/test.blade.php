{{-- contract: 015-print-and-printer-profiles v1 --}}
@extends('print.layout')
@section('after')
  <div class="pd"><div class="ruler"></div><p style="margin:1mm 0">{{ __('printing.print.ruler') }}</p><p style="margin:1mm 0">{{ __('printing.print.sample') }}</p></div>
@endsection

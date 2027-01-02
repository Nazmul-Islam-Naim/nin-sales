{{-- $summary from SalaryQuery; the last figure is a hint and may be negative --}}
@php($fmt = fn ($v) => (float) $v < 0 ? '−'.\App\Support\Money::format(ltrim((string) $v, '-')) : \App\Support\Money::format($v))
<dl class="grid gap-3 grid-cols-2 lg:grid-cols-3">
  @foreach ($summary as $key => $value)
    <div><dt class="text-[13px] text-text-2">{{ __('salary.summary.'.$key) }}</dt><dd class="tnum {{ in_array($key, ['monthly', 'remaining'], true) ? 'font-semibold' : '' }}">{{ $fmt($value) }}</dd></div>
  @endforeach
</dl>

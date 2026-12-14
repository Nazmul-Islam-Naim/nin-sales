@props(['changes' => []])
{{-- Side-by-side old/new. Changed marker is symbol (- / +) plus colour, never colour alone. --}}
@php
$fmt = fn ($v) => $v === null ? '' : (is_scalar($v) ? (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
@endphp
@if (count($changes) === 0)
  <p class="text-text-2 text-[13.5px]">{{ __('audit.no_changes') }}</p>
@else
  <div class="overflow-x-auto">
    <table class="w-full text-[13.5px] border-collapse min-w-[460px]">
      <caption class="sr-only">{{ __('audit.changes') }}</caption>
      <thead>
        <tr class="text-left text-text-2">
          <th scope="col" class="py-1.5 pr-3 font-semibold">{{ __('audit.field') }}</th>
          <th scope="col" class="py-1.5 pr-3 font-semibold">{{ __('audit.old_value') }}</th>
          <th scope="col" class="py-1.5 font-semibold">{{ __('audit.new_value') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($changes as $c)
          @php($o = $fmt($c['old'] ?? null))
          @php($n = $fmt($c['new'] ?? null))
          <tr class="align-top border-t border-line">
            <th scope="row" class="py-1.5 pr-3 font-mono text-[12.5px] font-semibold break-all">{{ $c['field'] }}</th>
            <td class="py-1.5 pr-3"><span class="inline-flex gap-1.5 px-2 py-0.5 rounded bg-bad-soft text-bad max-w-full"><span aria-hidden="true" class="font-bold">&minus;</span><span class="sr-only">{{ __('audit.old_value') }}:</span><span class="break-words min-w-0 tnum">{{ $o === '' ? __('audit.empty_value') : $o }}</span></span></td>
            <td class="py-1.5"><span class="inline-flex gap-1.5 px-2 py-0.5 rounded bg-ok-soft text-ok max-w-full"><span aria-hidden="true" class="font-bold">+</span><span class="sr-only">{{ __('audit.new_value') }}:</span><span class="break-words min-w-0 tnum">{{ $n === '' ? __('audit.empty_value') : $n }}</span></span></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif

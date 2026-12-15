{{-- contract: 015-print-and-printer-profiles v1 --}}
@props(['route', 'param', 'label' => null])
@php
  $show = auth()->user()?->can('invoice.print') && \Illuminate\Support\Facades\Route::has($route);
  if ($show) {
      // one query per request, even when used in every row of a list
      $profiles = request()->attributes->get('printing.profiles') ?? tap(app(\App\Domain\Printing\PrinterProfileService::class)->all(), fn ($c) => request()->attributes->set('printing.profiles', $c));
      $def = $profiles->firstWhere('is_default', true) ?? $profiles->first();
      $url = route($route, $param);
  }
@endphp
@if ($show)
  <span x-data="{ p: '{{ $def?->id }}' }" {{ $attributes->class('inline-flex items-center gap-2') }}>
    @if ($profiles->count() > 1)
      <select x-model="p" aria-label="{{ __('printing.fields.profile') }}" class="min-h-10 max-w-[10rem] rounded-md border border-line-strong bg-surface px-2 text-[13px] focus:border-primary focus:outline-none focus:shadow-[var(--ring)]">
        @foreach ($profiles as $pr)<option value="{{ $pr->id }}">{{ $pr->name }}</option>@endforeach
      </select>
    @endif
    <x-button href="{{ $url }}" x-bind:href="'{{ $url }}?profile=' + p" target="_blank" rel="noopener" title="{{ __('printing.buttons.print_hint') }}"><x-icon name="doc" />{{ $label ?? __('printing.buttons.print') }}</x-button>
  </span>
@endif

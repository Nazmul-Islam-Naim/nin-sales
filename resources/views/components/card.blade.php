@props(['title' => null, 'action' => null, 'flush' => false])
<section {{ $attributes->class('bg-surface border border-line rounded-md shadow-[var(--shadow)]') }}>
  @if ($title)
  <header class="flex items-center gap-3 px-5 py-4 border-b border-line">
    <h3 class="text-[15px] font-semibold">{{ $title }}</h3>
    @if ($action)<div class="ml-auto text-[13px] font-medium text-primary-ink">{{ $action }}</div>@endif
  </header>
  @endif
  <div @class(['p-[var(--cardpad)]' => ! $flush])>{{ $slot }}</div>
</section>

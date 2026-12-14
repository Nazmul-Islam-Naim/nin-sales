@props(['name', 'title'])
{{-- open with $dispatch('open-modal', '<name>'); Esc and backdrop close it --}}
<div x-data="{ open: false }" x-cloak x-show="open" x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true"
     x-on:keydown.escape.window="open = false" x-on:close-modal.window="open = false"
     class="fixed inset-0 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="{{ $name }}-title">
  <div class="absolute inset-0 bg-scrim" x-on:click="open = false"></div>
  <div x-show="open" x-trap.noscroll="open" {{ $attributes->class('relative w-full max-w-lg bg-surface border border-line rounded-md shadow-lg') }}>
    <header class="flex items-center gap-3 px-5 py-4 border-b border-line">
      <h2 id="{{ $name }}-title" class="text-[17px] font-semibold">{{ $title }}</h2>
      <button type="button" x-on:click="open = false" aria-label="{{ __('common.close') }}" class="ml-auto grid place-items-center size-9 rounded-md text-text-2 hover:bg-surface-2"><x-icon name="x" /></button>
    </header>
    <div class="p-5">{{ $slot }}</div>
    @isset($footer)<footer class="flex justify-end gap-2 px-5 py-4 border-t border-line">{{ $footer }}</footer>@endisset
  </div>
</div>

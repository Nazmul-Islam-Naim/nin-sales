@props(['title', 'close' => 'closeDialog'])
{{-- server-driven dialog: render it only while open, so closing removes its content from the DOM --}}
<div class="fixed inset-0 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="dlg-title" x-data x-on:keydown.escape.window="$wire.{{ $close }}()">
  <div class="absolute inset-0 bg-scrim" wire:click="{{ $close }}"></div>
  <div x-trap.noscroll="true" {{ $attributes->class('relative w-full max-w-lg bg-surface border border-line rounded-md shadow-lg') }}>
    <header class="flex items-center gap-3 px-5 py-4 border-b border-line">
      <h2 id="dlg-title" class="text-[17px] font-semibold">{{ $title }}</h2>
      <button type="button" wire:click="{{ $close }}" aria-label="{{ __('common.close') }}" class="ml-auto grid place-items-center size-9 rounded-md text-text-2 hover:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]"><x-icon name="x" /></button>
    </header>
    <div class="p-5">{{ $slot }}</div>
    @isset($footer)<footer class="flex flex-wrap justify-end gap-2 px-5 py-4 border-t border-line">{{ $footer }}</footer>@endisset
  </div>
</div>

@props(['password'])
{{-- shown once; the value lives only in this rendered HTML, never in a wire:model, URL or flash --}}
<div x-data="{ ok: false, async copy() { try { await navigator.clipboard.writeText($refs.pw.textContent.trim()); this.ok = true; setTimeout(() => this.ok = false, 2500) } catch (e) {} } }"
     {{ $attributes->class('rounded-md border border-line-strong bg-surface-2 p-4') }}>
  <div class="flex flex-wrap items-center gap-3">
    <code x-ref="pw" class="flex-1 min-w-40 break-all text-[18px] font-semibold tracking-wider select-all">{{ $password }}</code>
    <x-button x-on:click="copy()"><x-icon name="copy" /><span x-text="ok ? @js(__('users.copied')) : @js(__('users.copy'))">{{ __('users.copy') }}</span></x-button>
  </div>
  <p class="mt-3 text-[13px] text-text-2 flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0 text-warn" />{{ __('users.shown_once') }}</p>
  <p class="sr-only" role="status" aria-live="polite" x-text="ok ? @js(__('users.copied')) : ''"></p>
</div>

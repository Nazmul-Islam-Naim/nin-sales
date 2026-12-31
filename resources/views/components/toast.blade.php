{{-- Place once in the layout. Fire: $dispatch('toast', { type: 'ok|bad|warn|info', message: '...' }). Auto-closes after 4s. --}}
@props(['side' => 'right-4'])
<div x-data="{ items: [], n: 0,
     icons: { ok: 'check', bad: 'x-circle', warn: 'alert', info: 'info' },
     tone: { ok: 'text-ok', bad: 'text-bad', warn: 'text-warn', info: 'text-primary-ink' },
     add(d) { const id = ++this.n; this.items.push({ id, type: d.type || 'info', message: d.message }); setTimeout(() => this.items = this.items.filter(i => i.id !== id), 4000) } }"
     x-on:toast.window="add($event.detail)" class="fixed bottom-4 {{ $side }} z-[60] flex flex-col gap-2 w-[min(22rem,calc(100vw-2rem))]" aria-live="polite">
  <template x-for="t in items" :key="t.id">
    <div class="flex items-start gap-3 bg-surface border border-line-strong rounded-md px-4 py-3 shadow-lg" :role="t.type === 'bad' ? 'alert' : 'status'">
      <svg class="i mt-0.5" :class="tone[t.type]" aria-hidden="true"><use :href="'#' + icons[t.type]"/></svg>
      <p class="flex-1 text-[14px]" x-text="t.message"></p>
      <button type="button" class="text-muted hover:text-text" aria-label="{{ __('common.close') }}" x-on:click="items = items.filter(i => i.id !== t.id)"><svg class="i sm" aria-hidden="true"><use href="#x"/></svg></button>
    </div>
  </template>
</div>

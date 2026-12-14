@props(['name', 'type' => 'text', 'error' => null, 'described' => false])
<input type="{{ $type }}" name="{{ $name }}" id="{{ $attributes->get('id', $name) }}"
  @if($error) aria-invalid="true" @endif @if($error || $described) aria-describedby="{{ $name }}-msg" @endif
  {{ $attributes->except('id')->class(['w-full px-3 min-h-[var(--inputh)] rounded-md border bg-surface text-text placeholder:text-muted transition-colors duration-150 focus:border-primary focus:outline-none focus:shadow-[var(--ring)] disabled:bg-surface-2 disabled:text-muted disabled:cursor-not-allowed', $error ? 'border-bad' : 'border-line-strong']) }}>

@props(['name', 'error' => null, 'described' => false])
<textarea name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" rows="{{ $attributes->get('rows', 3) }}"
  @if($error) aria-invalid="true" @endif @if($error || $described) aria-describedby="{{ $name }}-msg" @endif
  {{ $attributes->except(['id', 'rows'])->class(['w-full px-3 py-2.5 rounded-md border bg-surface text-text placeholder:text-muted transition-colors duration-150 focus:border-primary focus:outline-none focus:shadow-[var(--ring)] disabled:bg-surface-2 disabled:text-muted disabled:cursor-not-allowed', $error ? 'border-bad' : 'border-line-strong']) }}>{{ $slot }}</textarea>

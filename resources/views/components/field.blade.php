@props(['label', 'name', 'error' => null, 'helper' => null, 'required' => false])
<div {{ $attributes->class('mb-4') }}>
  <label for="{{ $name }}" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ $label }}@if($required)<span class="text-bad" aria-hidden="true"> *</span>@endif</label>
  {{ $slot }}
  @if ($error)<p id="{{ $name }}-msg" role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $error }}</p>
  @elseif ($helper)<p id="{{ $name }}-msg" class="mt-1.5 text-[13px] text-muted">{{ $helper }}</p>@endif
</div>

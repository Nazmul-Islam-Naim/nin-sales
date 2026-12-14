@props(['title', 'subtitle' => null])
<div class="flex flex-wrap items-end gap-4 mb-5">
  <div>
    <h1 class="text-2xl font-semibold leading-tight tracking-tight">{{ $title }}</h1>
    @if ($subtitle)<p class="text-muted mt-0.5">{{ $subtitle }}</p>@endif
  </div>
  @if ($slot->isNotEmpty())<div class="ml-auto flex flex-wrap gap-2">{{ $slot }}</div>@endif
</div>

@props(['icon' => 'inbox', 'title', 'text' => null])
<div {{ $attributes->class('flex flex-col items-center text-center px-6 py-12') }}>
  <span class="grid place-items-center size-12 rounded-full bg-primary-soft text-primary-ink mb-4"><x-icon :name="$icon" class="!size-6" /></span>
  <h3 class="text-[17px] font-semibold">{{ $title }}</h3>
  @if ($text)<p class="mt-1 text-text-2 max-w-sm">{{ $text }}</p>@endif
  @if ($slot->isNotEmpty())<div class="mt-5">{{ $slot }}</div>@endif
</div>

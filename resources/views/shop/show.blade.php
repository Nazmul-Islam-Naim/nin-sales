{{-- spec: 029-public-catalog-website --}}
@extends('layouts.shop')
@php
  $pick = fn ($m) => \App\Livewire\Products\Names::pick($m->name_bn, $m->name_en);
  $name = $pick($product);
  $trim = fn ($q) => \App\Support\Numeric::format(rtrim(rtrim((string) $q, '0'), '.'));
  $base = $product->units->firstWhere('is_base', true);
@endphp
@section('title', $name)
@section('description', \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $product->description ?: $name), 150))
@section('content')
  <a href="{{ route('shop.index') }}" class="inline-flex min-h-10 items-center gap-1 rounded text-[14px] font-medium text-primary-ink"><x-icon name="chevron-down" class="rotate-90" />{{ __('shop.back') }}</a>
  <div class="mt-3 grid gap-6 md:grid-cols-[minmax(0,420px)_minmax(0,1fr)]">
    <div class="grid aspect-square place-items-center overflow-hidden rounded-md border border-line bg-surface-2 text-muted">
      @if ($product->image_path)<img src="{{ $product->imageUrl() }}" alt="{{ $name }}" class="size-full object-contain">@else<span class="flex flex-col items-center gap-2"><x-icon name="box" class="!size-12" />{{ __('shop.no_image') }}</span>@endif
    </div>
    <div class="min-w-0">
      @if ($product->category)<p class="text-[14px] text-muted">{{ $pick($product->category) }}</p>@endif
      <h1 class="text-2xl font-semibold leading-tight break-words">{{ $name }}</h1>
      <ul class="mt-5 divide-y divide-line rounded-md border border-line bg-surface">
        @foreach ($product->units as $u)
          <li class="flex flex-wrap items-center gap-3 p-4">
            <div class="min-w-[130px] flex-1">
              <p class="font-medium">{{ $u->unit_name }}@if (! $u->is_base && $base) <span class="text-[13px] font-normal text-muted">({{ __('shop.pack', ['qty' => $trim($u->qty_in_base), 'base' => $base->unit_name]) }})</span>@endif</p>
              <p>@include('shop._price', ['unit' => $u])</p>
            </div>
            <form method="POST" action="{{ route('shop.list') }}" class="flex items-center gap-2">@csrf
              <input type="hidden" name="unit_id" value="{{ $u->id }}"><input type="hidden" name="add" value="1">
              <div class="w-20"><x-input name="qty" id="qty-{{ $u->id }}" value="1" inputmode="decimal" autocomplete="off" class="tnum text-center" :aria-label="__('shop.qty_for', ['name' => $name, 'unit' => $u->unit_name])" /></div>
              <x-button type="submit" variant="primary"><x-icon name="plus" />{{ __('shop.add') }}</x-button>
            </form>
          </li>
        @endforeach
      </ul>
      @if ($product->description)<p class="mt-5 whitespace-pre-line break-words text-text-2">{{ $product->description }}</p>@endif
    </div>
  </div>
@endsection

{{-- spec: 029-public-catalog-website --}}
@extends('layouts.shop')
@php
  $nm = fn ($m) => \App\Livewire\Products\Names::pick(data_get($m, 'name_bn'), data_get($m, 'name_en'));
  $chip = fn (bool $on) => 'inline-flex items-center min-h-10 rounded-full border px-4 text-[14px] whitespace-nowrap '.($on ? 'border-primary bg-primary-soft text-primary-ink font-semibold' : 'border-line-strong bg-surface text-text-2 hover:bg-surface-2');
@endphp
@section('content')
  <h1 class="text-2xl font-semibold tracking-tight">{{ __('shop.title') }}</h1>
  <form method="GET" action="{{ route('shop.index') }}" role="search" class="mt-4 flex max-w-[560px] gap-2">
    <label for="q" class="sr-only">{{ __('shop.search') }}</label>
    <x-input type="search" name="q" :value="$search" :placeholder="__('shop.search')" maxlength="100" />
    @if ($category)<input type="hidden" name="category" value="{{ $category }}">@endif
    <x-button type="submit" variant="primary" class="shrink-0"><x-icon name="search" />{{ __('shop.search_btn') }}</x-button>
  </form>
  @if ($categories)
    <nav aria-label="{{ __('shop.categories') }}" class="mt-4 flex gap-2 overflow-x-auto py-1 sm:flex-wrap">
      <a href="{{ route('shop.index', array_filter(['q' => $search])) }}" class="{{ $chip(! $category) }}" @if (! $category) aria-current="true" @endif>{{ __('shop.all') }}</a>
      @foreach ($categories as $c)
        <a href="{{ route('shop.index', array_filter(['q' => $search, 'category' => $c['id']])) }}" class="{{ $chip($category === $c['id']) }}" @if ($category === $c['id']) aria-current="true" @endif>{{ $nm($c) }}</a>
      @endforeach
    </nav>
  @endif

  @if ($products->isEmpty())
    @if ($search !== '' || $category)
      <x-empty-state icon="search" :title="__('shop.no_match')" :text="__('shop.no_match_text')"><x-button :href="route('shop.index')">{{ __('shop.show_all') }}</x-button></x-empty-state>
    @else
      <x-empty-state icon="box" :title="__('shop.empty')" />
    @endif
  @else
    <p class="mt-4 text-[14px] text-muted">{{ __('shop.found', ['n' => \App\Support\Numeric::format($products->total())]) }}</p>
    <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4">
      @foreach ($products as $p)
        <li>
          <a href="{{ route('shop.show', $p->id) }}" class="flex h-full flex-col overflow-hidden rounded-md border border-line bg-surface transition-colors hover:border-primary">
            <span class="grid aspect-square place-items-center bg-surface-2 text-muted">
              @if ($p->image_path)<img src="{{ $p->thumbUrl() }}" alt="" loading="lazy" class="size-full object-contain">@else<x-icon name="box" class="!size-9" />@endif
            </span>
            <span class="flex flex-1 flex-col gap-1 p-3">
              <span class="font-medium leading-snug break-words">{{ $nm($p) }}</span>
              @if ($u = $p->units->first())<span class="mt-auto">@include('shop._price', ['unit' => $u]) <span class="text-[13px] text-muted">/ {{ $u->unit_name }}</span></span>@endif
            </span>
          </a>
        </li>
      @endforeach
    </ul>
    <div class="mt-6">{{ $products->links() }}</div>
  @endif
@endsection

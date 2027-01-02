{{-- spec: 029-public-catalog-website --}}
@extends('layouts.shop')
@section('title', __('shop.done_title'))
@section('content')
  <x-empty-state icon="check" :title="__('shop.done_title')" :text="__('shop.done_text')">
    <p class="text-[13px] text-muted">{{ __('shop.reference') }}</p>
    <p class="mb-6 text-2xl font-semibold tracking-wide" data-reference>{{ $reference }}</p>
    <x-button :href="route('shop.index')">{{ __('shop.back') }}</x-button>
  </x-empty-state>
@endsection

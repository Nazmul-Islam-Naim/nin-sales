@extends('layouts.app')
@section('title', __('errors.403_title'))
@section('content')
  <x-card class="max-w-xl mx-auto mt-10">
    <x-empty-state icon="shield" :title="__('errors.403_title')" :text="__('errors.403_text')">
      <x-button variant="primary" href="/">{{ __('errors.back_dashboard') }}</x-button>
    </x-empty-state>
  </x-card>
@endsection

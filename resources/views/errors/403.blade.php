{{-- Guests (e.g. a forbidden /storage URL) have no user, and layouts.app needs one. --}}
@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', __('errors.403_title'))
@section('content')
  <x-card class="max-w-xl mx-auto mt-10">
    <x-empty-state icon="shield" :title="__('errors.403_title')" :text="__('errors.403_text')">
      <x-button variant="primary" :href="auth()->check() ? '/' : '/login'">{{ auth()->check() ? __('errors.back_dashboard') : __('auth.sign_in') }}</x-button>
    </x-empty-state>
  </x-card>
@endsection

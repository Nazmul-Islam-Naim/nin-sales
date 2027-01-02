@extends('layouts.app')
@section('title', __('dashboard.no_access.title'))
@section('content')
  <x-card><x-empty-state icon="shield" :title="__('dashboard.no_access.title')" :text="__('dashboard.no_access.text')"><x-button href="/account"><x-icon name="user" />{{ __('nav.account') }}</x-button></x-empty-state></x-card>
@endsection

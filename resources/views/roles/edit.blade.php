@extends('layouts.app')
@section('title', __('roles.title'))
@section('content')
  <livewire:roles.edit :role="$role ?? null" />
@endsection

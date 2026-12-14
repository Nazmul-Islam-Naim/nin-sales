{{-- contract: 004-user-management v1 --}}
@extends('layouts.app')
@section('title', __('users.title'))
@section('content')
  <livewire:users.form :user="$user ?? null" />
@endsection

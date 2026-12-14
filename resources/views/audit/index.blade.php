{{-- contract: 005-audit-log v1 --}}
@extends('layouts.app')
@section('title', __('audit.title'))
@section('content')
  @include('audit._tabs')
  <livewire:audit.activity />
@endsection

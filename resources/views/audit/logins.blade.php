{{-- contract: 005-audit-log v1 --}}
@extends('layouts.app')
@section('title', __('audit.logins_title'))
@section('content')
  @include('audit._tabs')
  <livewire:audit.logins />
@endsection

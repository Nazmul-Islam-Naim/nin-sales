{{-- contract: 008-supplier-master v1 --}}
@extends('layouts.app')
@section('title', __('suppliers.title'))
@section('content')
  <livewire:suppliers.form :supplier="$supplier ?? null" />
@endsection

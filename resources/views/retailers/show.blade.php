{{-- contract: 007-retailer-master v1 --}}
@extends('layouts.app')
@section('title', __('retailers.title'))
@section('content')
  <livewire:retailers.show :retailer="$retailer ?? null" />
@endsection

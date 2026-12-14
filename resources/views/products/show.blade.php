{{-- contract: 006-product-master v1 --}}
@extends('layouts.app')
@section('title', __('products.title'))
@section('content')
  <livewire:products.show :product="$product" />
@endsection

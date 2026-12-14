{{-- contract: 006-product-master v1 --}}
@extends('layouts.app')
@section('title', __('products.tax_title'))
@section('content')
  <livewire:products.taxonomy :tab="$tab ?? ''" />
@endsection

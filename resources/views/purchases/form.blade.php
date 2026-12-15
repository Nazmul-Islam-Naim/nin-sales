{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@extends('layouts.app')
@section('title', __('purchases.title.create'))
@section('content')
  <livewire:purchases.form />
@endsection

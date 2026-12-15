{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@extends('layouts.app')
@section('title', __('purchases.title.payments'))
@section('content')
  <livewire:supplier-payments.index />
@endsection

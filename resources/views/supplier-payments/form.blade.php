{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@extends('layouts.app')
@section('title', __('purchases.title.payment_create'))
@section('content')
  <livewire:supplier-payments.form />
@endsection

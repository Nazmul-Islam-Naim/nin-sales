{{-- contract: 010-purchase-and-supplier-payment v1 --}}
@extends('layouts.app')
@section('title', __('purchases.title.show'))
@section('content')
  <livewire:purchases.show :purchase="$purchase ?? null" />
@endsection

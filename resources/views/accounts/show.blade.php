{{-- contract: 009-cash-bank-accounts v2 --}}
@extends('layouts.app')
@section('title', __('accounts.title'))
@section('content')
  <livewire:accounts.show :account="$account ?? null" />
@endsection

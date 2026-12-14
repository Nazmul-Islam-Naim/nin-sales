@extends('layouts.app')
@section('title', __('common.dashboard_title'))
@section('header')
  <x-page-header :title="__('common.dashboard_title')" :subtitle="__('common.dashboard_subtitle')" />
@endsection
@section('content')
  <x-card>
    <x-empty-state icon="chart" :title="__('common.empty_title')" :text="__('common.empty_text')" />
  </x-card>
@endsection

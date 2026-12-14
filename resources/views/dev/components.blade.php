@extends('layouts.app')
@section('title', 'Components')
@section('header')
  <x-page-header title="Components" subtitle="Local only. Every base component with all its states.">
    <x-button variant="secondary" x-on:click="$dispatch('open-modal', 'demo')">Open modal</x-button>
    <x-button variant="primary" kbd="F2" x-on:click="$dispatch('toast', { type: 'ok', message: 'Saved' })">Primary action</x-button>
  </x-page-header>
@endsection
@section('content')
@php
  $rows = [['Rahim Store', 'ok', 125000.5], ['Karim Traders', 'warn', 8450], ['Salma Enterprise', 'bad', 0]];
  $statusLabel = ['ok' => 'status_ok', 'warn' => 'status_warn', 'bad' => 'status_bad'];
@endphp
<div class="grid gap-4 lg:grid-cols-2">

  <x-card title="Button">
    <div class="flex flex-wrap gap-2 mb-3">
      <x-button variant="primary">Primary</x-button>
      <x-button>Secondary</x-button>
      <x-button variant="danger">Danger</x-button>
      <x-button variant="ghost">Ghost</x-button>
    </div>
    <div class="flex flex-wrap gap-2">
      <x-button variant="primary" :loading="true">Loading</x-button>
      <x-button variant="primary" disabled>Disabled</x-button>
      <x-button href="#">As link</x-button>
      <x-button variant="primary" kbd="F2">With shortcut</x-button>
    </div>
  </x-card>

  <x-card title="Badge (icon + text)">
    <div class="flex flex-wrap gap-2">
      @foreach (['ok', 'warn', 'bad', 'info', 'accent', 'neutral'] as $s)
        <x-badge :status="$s">{{ __("common.status_$s") }}</x-badge>
      @endforeach
    </div>
  </x-card>

  <x-card title="Field, input, select, textarea">
    <x-field label="Default" name="f1" helper="Helper text under the field"><x-input name="f1" placeholder="Placeholder" described /></x-field>
    <x-field label="With value" name="f2"><x-input name="f2" value="Rahim Store" /></x-field>
    <x-field label="Error" name="f3" error="This field is required." required><x-input name="f3" :error="true" /></x-field>
    <x-field label="Disabled" name="f4"><x-input name="f4" value="Read only" disabled /></x-field>
    <x-field label="Amount (right aligned)" name="f5"><x-input name="f5" class="text-right tnum" value="{{ App\Support\Money::format(1250.5) }}" /></x-field>
    <x-field label="Select" name="f6"><x-select name="f6"><option>Option A</option><option>Option B</option></x-select></x-field>
    <x-field label="Select error" name="f7" error="Choose a value."><x-select name="f7" :error="true"><option value="">-</option></x-select></x-field>
    <x-field label="Textarea" name="f8" helper="Up to 200 characters" class="mb-0"><x-textarea name="f8" described></x-textarea></x-field>
  </x-card>

  <div class="grid gap-4 content-start">
    <x-card title="Card" :action="'Link'"><p class="text-text-2">Card with title bar and action link. Padding follows density.</p></x-card>
    <x-card><p class="text-text-2">Card without title.</p></x-card>
    <x-card title="Skeleton">
      <div class="space-y-3"><x-skeleton type="money" /><x-skeleton /><x-skeleton type="row" /><x-skeleton type="avatar" /></div>
    </x-card>
    <x-card title="Toast">
      <div class="flex flex-wrap gap-2">
        @foreach (['ok' => 'Saved', 'warn' => 'Check the amount', 'bad' => 'Something failed', 'info' => 'Heads up'] as $t => $m)
          <x-button x-on:click="$dispatch('toast', { type: '{{ $t }}', message: '{{ $m }}' })">{{ ucfirst($t) }}</x-button>
        @endforeach
      </div>
    </x-card>
  </div>

  @foreach (['comfort', 'compact'] as $d)
  <x-card :title="'Table ('.$d.')'" flush>
    <x-table :density="$d" :caption="'Sample '.$d.' table'">
      <x-slot:head><tr><x-table.th>Retailer</x-table.th><x-table.th>Status</x-table.th><x-table.th right>Balance</x-table.th></tr></x-slot:head>
      @foreach ($rows as [$n, $s, $amt])
        <tr><x-table.td>{{ $n }}</x-table.td><x-table.td><x-badge :status="$s">{{ __('common.'.$statusLabel[$s]) }}</x-badge></x-table.td><x-table.td right>{{ App\Support\Money::format($amt) }}</x-table.td></tr>
      @endforeach
    </x-table>
  </x-card>
  @endforeach

  <x-card title="Empty state"><x-empty-state title="No retailers yet" text="Add the first retailer to start taking orders."><x-button variant="primary"><x-icon name="plus" sm />Add retailer</x-button></x-empty-state></x-card>
  <x-card title="Page header, density, dark mode"><p class="text-text-2">The page header is at the top of this page. Use the topbar toggles to check density and dark mode; the number {{ App\Support\Numeric::format(1234567) }} follows the chosen language.</p></x-card>
</div>

<x-modal name="demo" title="Modal title">
  <x-field label="Name" name="m1" class="mb-0"><x-input name="m1" /></x-field>
  <x-slot:footer>
    <x-button x-on:click="$dispatch('close-modal')">{{ __('common.cancel') }}</x-button>
    <x-button variant="primary" x-on:click="$dispatch('close-modal'); $dispatch('toast', { type: 'ok', message: 'Saved' })">{{ __('common.save') }}</x-button>
  </x-slot:footer>
</x-modal>
@endsection

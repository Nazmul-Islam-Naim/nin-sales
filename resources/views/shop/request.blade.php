{{-- spec: 029-public-catalog-website --}}
@extends('layouts.shop')
@php($trim = fn ($q) => rtrim(rtrim((string) $q, '0'), '.'))
@section('title', __('shop.request_title'))
@section('content')
  <a href="{{ route('shop.index') }}" class="inline-flex min-h-10 items-center gap-1 rounded text-[14px] font-medium text-primary-ink"><x-icon name="chevron-down" class="rotate-90" />{{ __('shop.back') }}</a>
  <h1 class="mt-2 text-2xl font-semibold tracking-tight">{{ __('shop.my_list') }}</h1>
  @if ($lines->isEmpty())
    <x-empty-state icon="cart" :title="__('shop.list_empty')" :text="__('shop.list_empty_text')"><x-button variant="primary" :href="route('shop.index')">{{ __('shop.show_all') }}</x-button></x-empty-state>
  @else
    <div class="mt-4 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,440px)]">
      <ul class="divide-y divide-line rounded-md border border-line bg-surface">
        @foreach ($lines as $id => $l)
          @php($name = \App\Livewire\Products\Names::pick($l['unit']->product->name_bn, $l['unit']->product->name_en))
          <li class="flex flex-wrap items-center gap-3 p-4">
            <div class="min-w-[150px] flex-1">
              <a href="{{ route('shop.show', $l['unit']->product_id) }}" class="font-medium break-words hover:underline">{{ $name }}</a>
              <p>@include('shop._price', ['unit' => $l['unit']]) <span class="text-[13px] text-muted">/ {{ $l['unit']->unit_name }}</span></p>
            </div>
            <form method="POST" action="{{ route('shop.list') }}" class="flex items-center gap-2">@csrf
              <input type="hidden" name="unit_id" value="{{ $id }}">
              <div class="w-20"><x-input name="qty" id="qty-{{ $id }}" :value="$trim($l['qty'])" inputmode="decimal" autocomplete="off" class="tnum text-center" :aria-label="__('shop.qty_for', ['name' => $name, 'unit' => $l['unit']->unit_name])" /></div>
              <x-button type="submit">{{ __('shop.update') }}</x-button>
            </form>
            <form method="POST" action="{{ route('shop.list') }}">@csrf
              <input type="hidden" name="unit_id" value="{{ $id }}"><input type="hidden" name="qty" value="0">
              <x-button type="submit" variant="ghost" class="!px-2.5" :aria-label="__('shop.remove_for', ['name' => $name])"><x-icon name="x" /></x-button>
            </form>
          </li>
        @endforeach
      </ul>

      <x-card :title="__('shop.request_title')">
        <p class="mb-4 text-[14px] text-text-2">{{ __('shop.request_text') }}</p>
        <form method="POST" action="{{ route('shop.submit') }}" novalidate>@csrf
          <input type="hidden" name="submit_token" value="{{ $token }}">
          <div class="absolute -left-[9999px]" aria-hidden="true"><label for="website">{{ __('shop.leave_empty') }}</label><input type="text" id="website" name="website" tabindex="-1" autocomplete="off"></div>
          <fieldset class="mb-4">
            <legend class="mb-1.5 text-[13px] font-medium text-text-2">{{ __('shop.f_type') }}</legend>
            <div class="flex flex-wrap gap-x-6">
              @foreach (\App\Models\WebsiteRequest::TYPES as $t)
                <label class="flex min-h-10 cursor-pointer items-center gap-2"><input type="radio" name="type" value="{{ $t }}" @checked(old('type', 'order') === $t) class="size-5 accent-[var(--primary)]">{{ __("shop.type_$t") }}</label>
              @endforeach
            </div>
          </fieldset>
          <x-field :label="__('shop.f_name')" name="name" :error="$errors->first('name')" required><x-input name="name" :value="old('name')" :error="$errors->first('name')" autocomplete="name" maxlength="100" /></x-field>
          <x-field :label="__('shop.f_phone')" name="phone" :error="$errors->first('phone')" required><x-input type="tel" name="phone" :value="old('phone')" :error="$errors->first('phone')" autocomplete="tel" maxlength="25" /></x-field>
          <x-field :label="__('shop.f_shop_name')" name="shop_name" :error="$errors->first('shop_name')"><x-input name="shop_name" :value="old('shop_name')" :error="$errors->first('shop_name')" autocomplete="organization" maxlength="150" /></x-field>
          <x-field :label="__('shop.f_address')" name="address" :error="$errors->first('address')"><x-textarea name="address" rows="2" :error="$errors->first('address')" autocomplete="street-address" maxlength="300">{{ old('address') }}</x-textarea></x-field>
          <x-field :label="__('shop.f_note')" name="note" :error="$errors->first('note')"><x-textarea name="note" :error="$errors->first('note')" maxlength="1000">{{ old('note') }}</x-textarea></x-field>
          <x-field :label="__('shop.f_sum', ['a' => \App\Support\Numeric::format($sum[0]), 'b' => \App\Support\Numeric::format($sum[1])])" name="sum" :error="$errors->first('sum')" :helper="__('shop.sum_hint')" required>
            <div class="w-28"><x-input name="sum" value="" :error="$errors->first('sum')" :described="true" inputmode="numeric" autocomplete="off" maxlength="4" class="tnum" /></div>
          </x-field>
          @if ($shopPreview)
            <p class="text-[14px] text-warn">{{ __('shop.preview_no_send') }}</p>
          @else
            <x-button type="submit" variant="primary" class="w-full">{{ __('shop.send') }}</x-button>
          @endif
        </form>
      </x-card>
    </div>
  @endif
@endsection

@extends('layouts.app')
@section('title', __('auth.account_title'))
@section('header')
  <x-page-header :title="__('auth.account_title')" :subtitle="__('auth.account_subtitle')" />
@endsection
@section('content')
  <div class="grid gap-6 lg:grid-cols-2 max-w-[960px]">
    <x-card :title="__('auth.password_section')">
      <form method="POST" action="/account/password" novalidate>@csrf @method('PUT')
        <x-field :label="__('auth.current_password')" name="current_password" :error="$errors->first('current_password')" required>
          <x-input type="password" name="current_password" :error="$errors->first('current_password')" autocomplete="current-password" required />
        </x-field>
        <x-field :label="__('auth.new_password')" name="password" :error="$errors->first('password')" :helper="__('auth.password_hint')" required>
          <x-input type="password" name="password" :error="$errors->first('password')" :described="true" autocomplete="new-password" minlength="8" required />
        </x-field>
        <x-field :label="__('auth.confirm_password')" name="password_confirmation" required>
          <x-input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required />
        </x-field>
        <x-button type="submit" variant="primary">{{ __('auth.update_password') }}</x-button>
      </form>
    </x-card>

    <x-card :title="__('auth.preferences_section')">
      <form method="POST" action="/account/preferences" novalidate x-on:submit="(() => { try { localStorage.removeItem('density') } catch (e) {} })()">@csrf @method('PUT')
        <x-field :label="__('auth.language')" name="language" :error="$errors->first('language')">
          <x-select name="language" :error="$errors->first('language')">
            @foreach (['bn', 'en'] as $l)<option value="{{ $l }}" @selected(old('language', $user->language) === $l)>{{ __("common.$l") }}</option>@endforeach
          </x-select>
        </x-field>
        <x-field :label="__('auth.density')" name="density" :error="$errors->first('density')">
          <x-select name="density" :error="$errors->first('density')">
            @foreach (['comfort', 'compact'] as $d)<option value="{{ $d }}" @selected(old('density', $user->density ?? 'comfort') === $d)>{{ __("auth.density_$d") }}</option>@endforeach
          </x-select>
        </x-field>
        <x-button type="submit" variant="primary">{{ __('auth.save_preferences') }}</x-button>
      </form>
    </x-card>
  </div>
@endsection

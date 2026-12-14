@extends('layouts.guest')
@section('title', __('auth.login_title'))
@section('content')
  <x-card>
    <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.login_title') }}</h1>
    <p class="text-muted mt-0.5 mb-5">{{ __('auth.login_subtitle') }}</p>

    @if (request()->boolean('expired'))
      <p role="status" class="mb-4 flex items-start gap-2 rounded-md border border-line-strong bg-surface-2 px-3 py-2 text-[14px]"><x-icon name="info" class="text-primary-ink mt-0.5" />{{ __('auth.session_expired') }}</p>
    @endif

    @php($err = $errors->first('identifier'))
    <form method="POST" action="/login" novalidate x-data="{ show: false }">@csrf
      <x-field :label="__('auth.identifier')" name="identifier" :error="$err">
        <x-input name="identifier" :value="old('identifier')" :error="$err" autofocus required autocomplete="username" autocapitalize="none" spellcheck="false" :placeholder="__('auth.identifier_placeholder')" />
      </x-field>

      <x-field :label="__('auth.password')" name="password">
        <div class="relative">
          <x-input name="password" ::type="show ? 'text' : 'password'" type="password" required autocomplete="current-password" class="pr-12" />
          <button type="button" x-on:click="show = !show" :aria-pressed="show"
                  :aria-label="show ? '{{ __('auth.hide_password') }}' : '{{ __('auth.show_password') }}'" aria-label="{{ __('auth.show_password') }}"
                  class="absolute right-1 top-1/2 -translate-y-1/2 grid place-items-center size-10 rounded-md text-text-2 hover:bg-surface-2 focus:outline-none focus-visible:shadow-[var(--ring)]">
            <x-icon name="eye" x-show="!show" /><x-icon name="eye-off" x-show="show" x-cloak />
          </button>
        </div>
      </x-field>

      <label class="flex items-center gap-2.5 mb-5 text-[14px] text-text-2 cursor-pointer">
        <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="size-4 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
        {{ __('auth.remember') }}
      </label>

      <x-button type="submit" variant="primary" class="w-full">{{ __('auth.sign_in') }}</x-button>
    </form>
  </x-card>
@endsection

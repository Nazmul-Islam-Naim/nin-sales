@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" data-mode="light" data-density="comfort">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', __('common.app_name')) | {{ __('common.app_name') }}</title>
  <link rel="preload" href="/fonts/fira-sans-latin-400.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="/fonts/noto-sans-bengali-400.woff2" as="font" type="font/woff2" crossorigin>
  <script>try{var d=document.documentElement,s=localStorage;d.dataset.mode=s.getItem('mode')||'light'}catch(e){}</script>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  @livewireStyles
</head>
<body class="min-h-screen">
  @include('partials.icons')
  <main class="min-h-screen grid place-items-center px-4 py-10">
    <div class="w-full max-w-[420px]">
      <div class="flex items-center justify-center gap-3 mb-6 text-brand-ink font-bold text-[20px]">
        <span class="grid place-items-center size-[40px] rounded-[10px] bg-accent text-[#1f1300] font-bold" aria-hidden="true">{{ __('common.logo_letter') }}</span>
        <span>{{ __('common.app_name') }}</span>
      </div>
      @yield('content')
      <div class="mt-5 flex justify-center">
        <div class="flex border border-line rounded-md overflow-hidden bg-surface" role="group" aria-label="{{ __('common.language') }}">
          @foreach (['bn', 'en'] as $l)
            <form method="POST" action="/locale">@csrf
              <input type="hidden" name="locale" value="{{ $l }}">
              <button type="submit" lang="{{ $l }}" aria-pressed="{{ $locale === $l ? 'true' : 'false' }}"
                      class="px-3 py-2 min-h-10 text-[14px] {{ $locale === $l ? 'bg-primary-soft text-primary-ink font-semibold' : 'text-text-2 hover:bg-surface-2' }}">{{ __("common.$l") }}</button>
            </form>
          @endforeach
        </div>
      </div>
    </div>
  </main>
  @livewireScripts
</body>
</html>

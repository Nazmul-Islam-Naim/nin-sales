{{-- spec: 029-public-catalog-website --}}
@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" data-mode="light" data-density="comfort">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', __('shop.title')) | {{ $company }}</title>
  @hasSection('description')<meta name="description" content="@yield('description')">@endif
  @if ($shopPreview)<meta name="robots" content="noindex">@endif
  <link rel="preload" href="/fonts/noto-sans-bengali-400.woff2" as="font" type="font/woff2" crossorigin>
  <script>try{document.documentElement.dataset.mode=localStorage.getItem('mode')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')}catch(e){}</script>
  @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen flex flex-col">
  @include('partials.icons')
  @if ($shopPreview)
    <p class="bg-warn-soft text-warn text-[14px] text-center px-4 py-2">{{ __('shop.preview') }} <a href="{{ route('settings.website') }}" class="underline font-semibold">{{ __('shop.preview_link') }}</a></p>
  @endif
  <header class="bg-surface border-b border-line">
    <div class="mx-auto flex max-w-[1180px] flex-wrap items-center gap-3 px-4 py-3">
      <a href="{{ route('shop.index') }}" class="flex min-w-0 basis-full items-center gap-3 rounded-md text-[18px] sm:flex-1 sm:basis-0 font-semibold text-brand-ink">
        @if ($logoUrl)<img src="{{ $logoUrl }}" alt="" class="h-10 w-auto max-w-[120px] shrink-0 object-contain">@endif
        <span class="min-w-0 break-words">{{ $company }}</span>
      </a>
      <div class="flex overflow-hidden rounded-md border border-line" role="group" aria-label="{{ __('common.language') }}">
        @foreach (['bn', 'en'] as $l)
          <form method="POST" action="/locale">@csrf
            <input type="hidden" name="locale" value="{{ $l }}">
            <button type="submit" lang="{{ $l }}" aria-pressed="{{ $locale === $l ? 'true' : 'false' }}" class="min-h-10 px-3 text-[14px] {{ $locale === $l ? 'bg-primary-soft text-primary-ink font-semibold' : 'text-text-2 hover:bg-surface-2' }}">{{ __("common.$l") }}</button>
          </form>
        @endforeach
      </div>
      <x-button :href="route('shop.request')"><x-icon name="cart" />{{ __('shop.my_list') }}<span class="tnum grid min-w-6 place-items-center rounded-full bg-primary px-1.5 text-[13px] font-semibold text-on-primary" data-count>{{ \App\Support\Numeric::format($listCount) }}</span></x-button>
    </div>
  </header>
  <main class="mx-auto w-full max-w-[1180px] flex-1 px-4 py-6">
    @if (session('shop_ok'))<p role="status" class="mb-5 flex flex-wrap items-center gap-2 rounded-md bg-ok-soft px-4 py-3 text-ok"><x-icon name="check" />{{ session('shop_ok') }}</p>@endif
    @if ($errors->hasAny(['qty', 'unit_id', 'list']))<p role="alert" class="mb-5 flex items-center gap-2 rounded-md bg-bad-soft px-4 py-3 text-bad"><x-icon name="alert" />{{ $errors->first('qty') ?: $errors->first('unit_id') ?: $errors->first('list') }}</p>@endif
    @yield('content')
  </main>
  @if ($companyPhone || $companyAddress)
    <footer class="border-t border-line bg-surface">
      <div class="mx-auto flex max-w-[1180px] flex-wrap gap-x-8 gap-y-2 px-4 py-5 text-[14px] text-text-2">
        @if ($companyPhone)<p>{{ __('shop.call') }}: <a href="tel:{{ preg_replace('/[^\d+]/', '', $companyPhone) }}" class="font-semibold text-primary-ink underline">{{ $companyPhone }}</a></p>@endif
        @if ($companyAddress)<p>{{ $companyAddress }}</p>@endif
      </div>
    </footer>
  @endif
</body>
</html>

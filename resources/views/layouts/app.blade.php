@php($locale = app()->getLocale())
@php($forced = (bool) auth()->user()?->must_change_password)
<!DOCTYPE html>
<html lang="{{ $locale }}" data-mode="light" data-density="{{ auth()->user()->density ?? 'comfort' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="session-lifetime" content="{{ config('session.lifetime') }}">
  <title>@yield('title', $title ?? __('common.app_name')) | {{ __('common.app_name') }}</title>
  <link rel="preload" href="/fonts/fira-sans-latin-400.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="/fonts/noto-sans-bengali-400.woff2" as="font" type="font/woff2" crossorigin>
  {{-- set mode/density before paint to avoid a flash --}}
  <script>try{var d=document.documentElement,s=localStorage;d.dataset.mode=s.getItem('mode')||'light';d.dataset.density=s.getItem('density')||d.dataset.density}catch(e){}</script>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  @livewireStyles
</head>
<body class="min-h-screen"
  x-data="{ collapsed: localStorage.getItem('side') === '1', drawer: false,
            mode: document.documentElement.dataset.mode, dens: document.documentElement.dataset.density, userMenu: false }"
  x-init="$watch('mode', v => { document.documentElement.dataset.mode = v; localStorage.setItem('mode', v) });
          $watch('dens', v => { document.documentElement.dataset.density = v; localStorage.setItem('density', v) });
          $watch('collapsed', v => localStorage.setItem('side', v ? '1' : '0'))"
  x-on:keydown.escape.window="drawer = false; userMenu = false">
  @include('partials.icons')
  <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[70] focus:bg-surface focus:px-3 focus:py-2 focus:rounded-md">{{ __('common.skip_to_content') }}</a>

  {{-- drawer scrim (below 1100px) --}}
  @unless ($forced)
  <div x-show="drawer" x-cloak class="fixed inset-0 z-30 bg-scrim min-[1100px]:hidden" x-on:click="drawer = false"></div>

  <aside class="fixed inset-y-0 left-0 z-40 flex flex-col bg-side text-side-text border-r border-side-line px-3 py-5 overflow-y-auto transition-[transform,width] duration-150 w-[248px] -translate-x-full min-[1100px]:translate-x-0"
         :class="[drawer ? '!translate-x-0' : '', collapsed ? 'min-[1100px]:!w-[72px]' : '']" aria-label="{{ __('common.main_nav') }}">
    <div class="flex items-center gap-3 px-2 pb-5 text-brand-ink font-bold text-[17px]">
      <span class="grid place-items-center size-[34px] shrink-0 rounded-[9px] bg-accent text-[#1f1300] font-bold" aria-hidden="true">{{ __('common.logo_letter') }}</span>
      <span class="truncate" :class="collapsed && 'min-[1100px]:hidden'">{{ __('common.app_name') }}</span>
    </div>
    <nav class="flex-1">
      @php($config = config('navigation'))
      @foreach ($config['groups'] as $gkey => $glabel)
        @php($visible = collect($config['items'])->where('group', $gkey)->filter(fn ($i) => $i['permission'] === null || \Illuminate\Support\Facades\Gate::allows($i['permission'])))
        @continue($visible->isEmpty())
        @if ($glabel)<div class="text-[11.5px] uppercase tracking-[.08em] text-side-grp mt-5 mb-2 mx-3" :class="collapsed && 'min-[1100px]:hidden'">{{ __($glabel) }}</div>@endif
        @foreach ($visible as $item)
          @continue($item['key'] === 'credit' && app(\App\Domain\Credit\CreditPolicy::class)->mode() !== 'approval')
          @php($on = $item['url'] !== '#' && request()->is(trim($item['url'], '/') ?: '/'))
          <a href="{{ $item['url'] }}" title="{{ __($item['label']) }}" data-permission="{{ $item['permission'] }}" @if($on) aria-current="page" @endif
             class="relative flex items-center gap-3 px-3 py-[9px] mb-0.5 rounded-sm font-medium transition-colors duration-150 {{ $on ? 'bg-side-on-bg text-side-on font-semibold before:absolute before:-left-3 before:top-2 before:bottom-2 before:w-[3px] before:rounded-r-[3px] before:bg-accent' : 'hover:bg-side-hover hover:text-side-hover-text' }}">
            <x-icon :name="$item['icon']" />
            <span class="truncate" :class="collapsed && 'min-[1100px]:hidden'">{{ __($item['label']) }}</span>
            @if ($waiting = match ($item['key']) { 'inbox' => \App\Domain\Shop\RequestInbox::newCount(), 'credit' => \App\Domain\Credit\CreditApprovalService::pendingCount(), 'cheques' => \App\Domain\Cheques\ChequeService::dueCount(), default => 0 })
              <span class="tnum ml-auto grid min-w-6 place-items-center rounded-full bg-accent px-1.5 text-[12.5px] font-semibold text-[#1f1300]" :class="collapsed && 'min-[1100px]:hidden'" data-waiting="{{ $item['key'] }}">{{ \App\Support\Numeric::format($waiting) }}<span class="sr-only"> {{ __($item['key'].'.new_count') }}</span></span>
            @endif
          </a>
        @endforeach
      @endforeach
    </nav>
    <button type="button" x-on:click="collapsed = !collapsed" class="hidden min-[1100px]:flex items-center gap-3 px-3 py-2 mt-4 rounded-sm text-side-text hover:bg-side-hover hover:text-side-hover-text"
            :aria-label="collapsed ? '{{ __('common.expand_sidebar') }}' : '{{ __('common.collapse_sidebar') }}'" :aria-expanded="!collapsed">
      <x-icon name="panel" /><span :class="collapsed && 'min-[1100px]:hidden'">{{ __('common.collapse_sidebar') }}</span>
    </button>
  </aside>
  @endunless

  <div class="transition-[padding] duration-150 {{ $forced ? '' : 'min-[1100px]:pl-[248px]' }}" @unless ($forced) :class="collapsed && 'min-[1100px]:!pl-[72px]'" @endunless>
    <header class="sticky top-0 z-20 flex items-center gap-3 h-16 px-4 min-[1100px]:px-8 bg-surface border-b border-line">
      @unless ($forced)<button type="button" class="min-[1100px]:hidden grid place-items-center size-10 rounded-md border border-line text-text-2 hover:bg-surface-2" x-on:click="drawer = true" aria-label="{{ __('common.menu') }}"><x-icon name="menu" /></button>@endunless

      <div class="relative flex-1 max-w-[440px] hidden md:block {{ $forced ? '!hidden' : '' }}">
        <label for="global-search" class="sr-only">{{ __('common.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <input id="global-search" type="search" placeholder="{{ __('common.search_placeholder') }}" autocomplete="off"
               class="w-full h-10 pl-10 pr-10 rounded-md bg-surface-2 border border-transparent hover:border-line-strong focus:border-primary focus:outline-none focus:shadow-[var(--ring)] placeholder:text-muted transition-colors duration-150">
        <kbd class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted border border-line-strong rounded px-1.5 bg-surface" aria-hidden="true">/</kbd>
      </div>

      <div class="ml-auto flex items-center gap-2 sm:gap-3">
        <div class="flex border border-line rounded-md overflow-hidden bg-surface" role="group" aria-label="{{ __('common.language') }}">
          @foreach (['bn', 'en'] as $l)
            <form method="POST" action="/locale">@csrf
              <input type="hidden" name="locale" value="{{ $l }}">
              <button type="submit" lang="{{ $l }}" aria-pressed="{{ $locale === $l ? 'true' : 'false' }}"
                      class="px-3 py-2 text-[14px] {{ $locale === $l ? 'bg-primary-soft text-primary-ink font-semibold' : 'text-text-2 hover:bg-surface-2' }}">{{ __("common.$l") }}</button>
            </form>
          @endforeach
        </div>
        <button type="button" x-on:click="dens = dens === 'compact' ? 'comfort' : 'compact'" :aria-pressed="dens === 'compact'"
                class="grid place-items-center size-10 rounded-md border border-line text-text-2 hover:bg-surface-2" :class="dens === 'compact' && 'bg-primary-soft !text-primary-ink'"
                title="{{ __('common.density') }}" aria-label="{{ __('common.density') }}"><x-icon name="rows" /></button>
        <button type="button" x-on:click="mode = mode === 'dark' ? 'light' : 'dark'" :aria-pressed="mode === 'dark'"
                class="grid place-items-center size-10 rounded-md border border-line text-text-2 hover:bg-surface-2" :class="mode === 'dark' && 'bg-primary-soft !text-primary-ink'"
                title="{{ __('common.dark_mode') }}" aria-label="{{ __('common.dark_mode') }}"><x-icon name="moon" /></button>

        <div class="relative">
          <button type="button" x-on:click="userMenu = !userMenu" aria-haspopup="true" :aria-expanded="userMenu" aria-label="{{ __('common.user_menu') }}" class="flex items-center gap-2.5 rounded-md p-1 hover:bg-surface-2">
            <span class="grid place-items-center size-9 rounded-full bg-primary text-on-primary" aria-hidden="true"><x-icon name="user" /></span>
            <span class="hidden sm:block text-left leading-tight"><b class="font-semibold block">{{ auth()->user()->name }}</b><small class="text-muted text-xs">{{ auth()->user()->is_super_admin ? __('auth.role_super_admin') : __('auth.role_staff') }}</small></span>
            <x-icon name="chevron-down" sm class="text-muted hidden sm:block" />
          </button>
          <div x-show="userMenu" x-cloak x-on:click.outside="userMenu = false" class="absolute right-0 mt-2 w-60 bg-surface border border-line rounded-md shadow-lg py-1 text-[14px]" role="menu">
            <a href="/account" role="menuitem" class="flex items-center gap-2.5 px-4 py-2.5 text-text hover:bg-surface-2"><x-icon name="user" />{{ __('auth.my_account') }}</a>
            <form method="POST" action="/logout">@csrf
              <button type="submit" role="menuitem" class="flex w-full items-center gap-2.5 px-4 py-2.5 text-left text-text hover:bg-surface-2"><x-icon name="logout" />{{ __('auth.logout') }}</button>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main id="main" class="px-4 py-6 min-[1100px]:px-8 pb-14 max-w-[1480px]">
      @yield('header')
      @yield('content')
    </main>
  </div>

  {{-- POS keeps its save button bottom right, so toasts go left there --}}
  <x-toast :side="request()->routeIs('pos.index') ? 'left-4' : 'right-4'" />
  @if (session('status'))
    <div x-data x-init="$nextTick(() => $dispatch('toast', { type: 'ok', message: @js(__('auth.status.' . session('status'))) }))"></div>
  @endif

  {{-- session timeout: warn 2 min before expiry; ping renews; expiry goes to /login --}}
  <div x-data="{ warn: false, t1: null, t2: null,
        life: (parseInt(document.querySelector('meta[name=session-lifetime]')?.content) || 120) * 60000,
        start() { clearTimeout(this.t1); clearTimeout(this.t2); this.warn = false;
          this.t1 = setTimeout(() => this.warn = true, Math.max(this.life - 120000, 0));
          this.t2 = setTimeout(() => location.href = '/login?expired=1', this.life); },
        async stay() { try { const r = await fetch('/session/ping', { method: 'GET', credentials: 'same-origin' });
          if (r.ok) this.start(); else location.href = '/login?expired=1'; } catch (e) {} } }"
       x-init="start()" x-show="warn" x-cloak role="alert"
       class="fixed bottom-4 left-4 z-[65] w-[min(24rem,calc(100vw-2rem))] bg-surface border border-line-strong rounded-md shadow-lg p-4">
    <p id="st-title" class="font-semibold flex items-center gap-2"><x-icon name="clock" class="text-warn" />{{ __('auth.timeout_title') }}</p>
    <p id="st-text" class="text-[14px] text-text-2 mt-1 mb-3">{{ __('auth.timeout_text') }}</p>
    <x-button variant="primary" x-on:click="stay()">{{ __('auth.stay_signed_in') }}</x-button>
  </div>
  @livewireScripts
</body>
</html>

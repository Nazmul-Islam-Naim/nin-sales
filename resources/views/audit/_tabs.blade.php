<nav aria-label="{{ __('audit.nav') }}" class="flex gap-1 mb-4 border-b border-line">
  @foreach ([['/audit-log', 'audit.tab_activity', request()->is('audit-log')], ['/audit-log/logins', 'audit.tab_logins', request()->is('audit-log/logins')]] as [$href, $label, $on])
    <a href="{{ $href }}" @if($on) aria-current="page" @endif
       class="px-4 py-2.5 -mb-px border-b-2 font-semibold text-[14.5px] focus-visible:outline-none focus-visible:shadow-[var(--ring)] {{ $on ? 'border-primary text-primary-ink' : 'border-transparent text-text-2 hover:text-text' }}">{{ __($label) }}</a>
  @endforeach
</nav>

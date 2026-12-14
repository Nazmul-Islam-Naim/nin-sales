<div>
  <x-page-header :title="__('audit.logins_title')" :subtitle="__('audit.logins_subtitle')" />

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-3">
      <div>
        <label for="l-result" class="block text-[13px] font-semibold mb-1">{{ __('audit.result') }}</label>
        <x-select name="result" id="l-result" wire:model.live="result">
          <option value="">{{ __('audit.all_results') }}</option>
          <option value="success">{{ __('audit.success') }}</option>
          <option value="failure">{{ __('audit.any_failure') }}</option>
          @foreach (['unknown_user', 'wrong_password', 'inactive', 'locked'] as $r)<option value="{{ $r }}">{{ __('audit.failure.'.$r) }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="l-event" class="block text-[13px] font-semibold mb-1">{{ __('audit.event') }}</label>
        <x-select name="event" id="l-event" wire:model.live="event">
          <option value="">{{ __('audit.all_events') }}</option>
          @foreach (['login', 'logout', 'password_changed', 'password_reset'] as $e)<option value="{{ $e }}">{{ __('audit.events.'.$e) }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="l-user" class="block text-[13px] font-semibold mb-1">{{ __('audit.user') }}</label>
        <x-select name="user_id" id="l-user" wire:model.live="user_id">
          <option value="">{{ __('audit.all_users') }}</option>
          @foreach ($users as $u)<option value="{{ data_get($u, 'id') }}">{{ data_get($u, 'name') }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="l-from" class="block text-[13px] font-semibold mb-1">{{ __('audit.from') }}</label>
        <x-input type="date" name="from" id="l-from" wire:model.live="from" />
      </div>
      <div>
        <label for="l-to" class="block text-[13px] font-semibold mb-1">{{ __('audit.to') }}</label>
        <x-input type="date" name="to" id="l-to" wire:model.live="to" />
      </div>
      <div>
        <label for="l-ip" class="block text-[13px] font-semibold mb-1">{{ __('audit.ip') }}</label>
        <x-input type="search" name="ip" id="l-ip" wire:model.live.debounce.400ms="ip" autocomplete="off" />
      </div>
      @if ($filtered)
        <div class="flex items-end"><x-button wire:click="clear"><x-icon name="x" sm />{{ __('audit.clear') }}</x-button></div>
      @endif
    </div>

    @if ($logs->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'inbox'" :title="$filtered ? __('audit.no_match') : __('audit.logins_empty')" />
    @else
      <div wire:loading.class="opacity-60" wire:target="result,event,user_id,from,to,ip,clear,gotoPage,nextPage,previousPage" aria-live="polite">
        <x-table :caption="__('audit.logins_title')" class="min-w-[860px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('audit.time') }}</x-table.th>
              <x-table.th>{{ __('audit.identifier') }}</x-table.th>
              <x-table.th>{{ __('audit.user') }}</x-table.th>
              <x-table.th>{{ __('audit.result') }}</x-table.th>
              <x-table.th>{{ __('audit.event') }}</x-table.th>
              <x-table.th>{{ __('audit.ip') }}</x-table.th>
              <x-table.th>{{ __('audit.user_agent') }}</x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($logs as $log)
            <tr wire:key="login-{{ $log->id }}" class="hover:bg-surface-2">
              <x-table.td class="whitespace-nowrap tnum">{{ \App\Support\Numeric::format($log->created_at, 'datetime') }}</x-table.td>
              <x-table.td class="break-all">{{ $log->identifier }}</x-table.td>
              <x-table.td>{{ $log->user?->name ?? '-' }}</x-table.td>
              <x-table.td>
                @if ($log->success)<x-badge status="ok">{{ __('audit.success') }}</x-badge>
                @else<x-badge status="bad">{{ trans()->has('audit.failure.'.$log->failure_reason) ? __('audit.failure.'.$log->failure_reason) : ($log->failure_reason ?: __('audit.any_failure')) }}</x-badge>@endif
              </x-table.td>
              <x-table.td class="whitespace-nowrap">{{ trans()->has('audit.events.'.$log->event) ? __('audit.events.'.$log->event) : $log->event }}</x-table.td>
              <x-table.td class="whitespace-nowrap tnum">{{ $log->ip_address ?: '-' }}</x-table.td>
              <x-table.td class="text-text-2 text-[13px]"><span title="{{ $log->user_agent }}">{{ \Illuminate\Support\Str::limit((string) $log->user_agent, 40) ?: '-' }}</span></x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($logs->hasPages())<div class="p-4 border-t border-line">{{ $logs->links() }}</div>@endif
    @endif
  </x-card>
</div>

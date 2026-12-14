@php $actionLabels = (array) __('audit.actions'); @endphp
<div>
  <x-page-header :title="__('audit.title')" :subtitle="__('audit.subtitle')" />

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <label for="a-user" class="block text-[13px] font-semibold mb-1">{{ __('audit.user') }}</label>
        <x-select name="user_id" id="a-user" wire:model.live="user_id">
          <option value="">{{ __('audit.all_users') }}</option>
          @foreach ($users as $u)<option value="{{ data_get($u, 'id') }}">{{ data_get($u, 'name') }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="a-from" class="block text-[13px] font-semibold mb-1">{{ __('audit.from') }}</label>
        <x-input type="date" name="from" id="a-from" wire:model.live="from" />
      </div>
      <div>
        <label for="a-to" class="block text-[13px] font-semibold mb-1">{{ __('audit.to') }}</label>
        <x-input type="date" name="to" id="a-to" wire:model.live="to" />
      </div>
      <div>
        <label for="a-action" class="block text-[13px] font-semibold mb-1">{{ __('audit.action') }}</label>
        <x-select name="action" id="a-action" wire:model.live="action">
          <option value="">{{ __('audit.all_actions') }}</option>
          @foreach ($groups as $module => $keys)
            <optgroup label="{{ trans()->has('audit.modules.'.$module) ? __('audit.modules.'.$module) : $module }}">
              <option value="{{ $module }}.*">{{ __('audit.all_in_module') }}</option>
              @foreach ($keys as $k)<option value="{{ $k }}">{{ ($actionLabels[$k] ?? $k) }}</option>@endforeach
            </optgroup>
          @endforeach
        </x-select>
      </div>
      <div>
        <label for="a-etype" class="block text-[13px] font-semibold mb-1">{{ __('audit.entity_type') }}</label>
        <x-select name="entity_type" id="a-etype" wire:model.live="entity_type">
          <option value="">{{ __('audit.all_entities') }}</option>
          @foreach ($entityTypes as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="a-eid" class="block text-[13px] font-semibold mb-1">{{ __('audit.entity_id') }}</label>
        <x-input type="number" min="1" name="entity_id" id="a-eid" wire:model.live.debounce.400ms="entity_id" inputmode="numeric" />
      </div>
      <div class="sm:col-span-2 lg:col-span-1">
        <label for="a-q" class="block text-[13px] font-semibold mb-1">{{ __('audit.reason_search') }}</label>
        <x-input type="search" name="q" id="a-q" wire:model.live.debounce.300ms="q" :placeholder="__('audit.reason_search')" autocomplete="off" />
      </div>
      @if ($filtered)
        <div class="flex items-end"><x-button wire:click="clear"><x-icon name="x" sm />{{ __('audit.clear') }}</x-button></div>
      @endif
    </div>

    @if ($logs->isEmpty())
      <x-empty-state :icon="$filtered ? 'search' : 'inbox'" :title="$filtered ? __('audit.no_match') : __('audit.empty')" :text="$filtered ? null : __('audit.empty_text')" />
    @else
      <div wire:loading.class="opacity-60" wire:target="user_id,from,to,action,entity_type,entity_id,q,clear,gotoPage,nextPage,previousPage" aria-live="polite">
        <x-table :caption="__('audit.title')" class="min-w-[860px]" x-data="{ open: null }">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('audit.time') }}</x-table.th>
              <x-table.th>{{ __('audit.user') }}</x-table.th>
              <x-table.th>{{ __('audit.action') }}</x-table.th>
              <x-table.th>{{ __('audit.entity') }}</x-table.th>
              <x-table.th>{{ __('audit.summary') }}</x-table.th>
              <x-table.th><span class="sr-only">{{ __('audit.details') }}</span></x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($logs as $log)
            @php
              $changes = $log->changes;
              $changes = is_array($changes) ? $changes : [];
              $names = collect($changes)->pluck('field');
              $url = \App\Domain\Audit\AuditEntityLink::url($log->entity_type, $log->entity_id);
              $hasDetail = $changes !== [];
            @endphp
            <tr wire:key="log-{{ $log->id }}" class="hover:bg-surface-2 align-top">
              <x-table.td class="whitespace-nowrap tnum">{{ \App\Support\Numeric::format($log->created_at, 'datetime') }}</x-table.td>
              <x-table.td>{{ $log->user?->name ?? __('audit.system') }}</x-table.td>
              <x-table.td>
                <span class="font-semibold">{{ ($actionLabels[$log->action] ?? $log->action) }}</span>
                @if ($log->reason)<span class="block text-text-2 text-[13px] break-words">{{ $log->reason }}</span>@endif
              </x-table.td>
              <x-table.td class="whitespace-nowrap">
                @if ($url)<a href="{{ $url }}" class="text-primary-ink underline focus-visible:outline-none focus-visible:shadow-[var(--ring)] rounded">{{ $log->entity_type }} #{{ $log->entity_id }}</a>
                @else {{ $log->entity_type }}@if ($log->entity_id) #{{ $log->entity_id }}@endif @endif
              </x-table.td>
              <x-table.td class="text-text-2 text-[13.5px]">
                @if ($hasDetail)
                  <span class="break-words">{{ $names->take(3)->implode(', ') }}</span>@if ($names->count() > 3) <span class="whitespace-nowrap">{{ __('audit.more', ['n' => \App\Support\Numeric::format($names->count() - 3)]) }}</span>@endif
                @else - @endif
              </x-table.td>
              <x-table.td class="text-right">
                @if ($hasDetail)
                  <x-button class="!min-h-9 !px-3 text-[13px]" type="button" @click="open = open === {{ $log->id }} ? null : {{ $log->id }}" x-bind:aria-expanded="open === {{ $log->id }}" aria-controls="log-detail-{{ $log->id }}">
                    <x-icon name="chevron-down" sm x-bind:class="open === {{ $log->id }} ? 'rotate-180' : ''" />{{ __('audit.details') }}
                  </x-button>
                @endif
              </x-table.td>
            </tr>
            @if ($hasDetail)
              <tr wire:key="log-detail-{{ $log->id }}" id="log-detail-{{ $log->id }}" x-show="open === {{ $log->id }}" x-cloak class="bg-surface-2">
                <td colspan="6" class="px-4 py-3"><x-audit.changes :changes="$changes" /></td>
              </tr>
            @endif
          @endforeach
        </x-table>
      </div>
      @if ($logs->hasPages())<div class="p-4 border-t border-line">{{ $logs->links() }}</div>@endif
    @endif
  </x-card>
</div>

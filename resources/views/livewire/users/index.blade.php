<div>
  <x-page-header :title="__('users.title')" :subtitle="__('users.subtitle')">
    <x-button variant="primary" href="/users/create"><x-icon name="plus" />{{ __('users.add') }}</x-button>
  </x-page-header>

  <x-card flush>
    <div class="grid gap-3 p-4 border-b border-line sm:grid-cols-[minmax(0,1fr)_auto_auto]">
      <div class="relative">
        <label for="u-search" class="sr-only">{{ __('users.search') }}</label>
        <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="u-search" wire:model.live.debounce.300ms="search" :placeholder="__('users.search')" class="!pl-10" autocomplete="off" />
      </div>
      <div>
        <label for="u-role" class="sr-only">{{ __('users.filter_role') }}</label>
        <x-select name="u-role" wire:model.live="roleId">
          <option value="">{{ __('users.all_roles') }}</option>
          @foreach ($roles as $r)<option value="{{ data_get($r, 'id') }}">{{ data_get($r, 'name') }}</option>@endforeach
        </x-select>
      </div>
      <div>
        <label for="u-status" class="sr-only">{{ __('users.filter_status') }}</label>
        <x-select name="u-status" wire:model.live="status">
          <option value="">{{ __('users.all_status') }}</option>
          <option value="active">{{ __('users.active') }}</option>
          <option value="inactive">{{ __('users.inactive') }}</option>
        </x-select>
      </div>
    </div>

    @if ($users->isEmpty())
      @if ($filtered)
        <x-empty-state icon="search" :title="__('users.no_match')" />
      @else
        <x-empty-state icon="user" :title="__('users.empty')" :text="__('users.empty_text')">
          <x-button variant="primary" href="/users/create"><x-icon name="plus" />{{ __('users.add') }}</x-button>
        </x-empty-state>
      @endif
    @else
      <div wire:loading.class="opacity-60" wire:target="search,roleId,status,gotoPage,nextPage,previousPage">
        <x-table :caption="__('users.title')" class="min-w-[820px]">
          <x-slot:head>
            <tr>
              <x-table.th>{{ __('users.name') }}</x-table.th>
              <x-table.th>{{ __('users.contact') }}</x-table.th>
              <x-table.th>{{ __('users.roles') }}</x-table.th>
              <x-table.th>{{ __('users.status') }}</x-table.th>
              <x-table.th>{{ __('users.last_login') }}</x-table.th>
              <x-table.th><span class="sr-only">{{ __('users.actions') }}</span></x-table.th>
            </tr>
          </x-slot:head>
          @foreach ($users as $u)
            @php($self = $u->id === auth()->id())
            <tr wire:key="user-{{ $u->id }}" class="hover:bg-surface-2">
              <x-table.td>
                <span class="font-semibold break-words">{{ $u->name }}</span>
                @if ($self)<span class="ml-1 text-xs text-muted">({{ __('users.you') }})</span>@endif
                @if ($u->is_super_admin)<span class="block text-xs text-accent-ink font-semibold">{{ __('auth.role_super_admin') }}</span>@endif
              </x-table.td>
              <x-table.td>
                <span class="block break-all">{{ $u->email ?: '-' }}</span>
                <span class="block text-text-2 text-[13px] tnum">{{ $u->phone ?: '' }}</span>
              </x-table.td>
              <x-table.td>
                <div class="flex flex-wrap gap-1">
                  @forelse ($u->roles as $role)
                    <span class="text-[12.5px] px-2 py-0.5 rounded-full bg-primary-soft text-primary-ink font-medium whitespace-nowrap">{{ $role->name }}</span>
                  @empty
                    <span class="text-muted">-</span>
                  @endforelse
                </div>
              </x-table.td>
              <x-table.td>
                @if ($u->is_active)<x-badge status="ok">{{ __('users.active') }}</x-badge>@else<x-badge status="bad">{{ __('users.inactive') }}</x-badge>@endif
              </x-table.td>
              <x-table.td class="whitespace-nowrap text-text-2">{{ $u->last_login_at?->diffForHumans() ?? __('users.never') }}</x-table.td>
              <x-table.td>
                <div class="flex flex-wrap justify-end gap-1.5">
                  <x-button class="!min-h-9 !px-3 text-[13px]" :href="'/users/'.$u->id.'/edit'" :aria-label="__('users.edit').' '.$u->name"><x-icon name="edit" sm />{{ __('users.edit') }}</x-button>
                  @unless ($self)
                    <x-button class="!min-h-9 !px-3 text-[13px]" wire:click="open('reset', {{ $u->id }})" :aria-label="__('users.reset_password').' '.$u->name"><x-icon name="key" sm />{{ __('users.reset_password') }}</x-button>
                    @if ($u->is_active)
                      <x-button variant="danger" class="!min-h-9 !px-3 text-[13px]" wire:click="open('deactivate', {{ $u->id }})" :aria-label="__('users.deactivate').' '.$u->name">{{ __('users.deactivate') }}</x-button>
                    @else
                      <x-button class="!min-h-9 !px-3 text-[13px]" wire:click="reactivate({{ $u->id }})" :aria-label="__('users.reactivate').' '.$u->name">{{ __('users.reactivate') }}</x-button>
                    @endif
                  @endunless
                </div>
              </x-table.td>
            </tr>
          @endforeach
        </x-table>
      </div>
      @if ($users->hasPages())<div class="p-4 border-t border-line">{{ $users->links() }}</div>@endif
    @endif
  </x-card>

  @if ($dialog === 'deactivate')
    <x-dialog :title="__('users.deactivate_title', ['name' => $targetName])">
      <form id="deactivate-form" wire:submit="deactivate" novalidate>
        <p class="mb-4 text-text-2">{{ __('users.deactivate_warning') }}</p>
        <x-field :label="__('users.reason')" name="reason" :error="$errors->first('reason')" class="!mb-0" required>
          <x-input name="reason" wire:model="reason" maxlength="255" :error="$errors->first('reason')" autocomplete="off" autofocus />
        </x-field>
        @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      </form>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" type="submit" form="deactivate-form" wire:loading.attr="disabled" wire:target="deactivate">{{ __('users.deactivate') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'reset')
    <x-dialog :title="__('users.reset_title', ['name' => $targetName])">
      <p class="text-text-2">{{ __('users.reset_warning') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="primary" wire:click="resetPassword" wire:loading.attr="disabled" wire:target="resetPassword">{{ __('users.reset_confirm') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @elseif ($dialog === 'temp' && $tempPassword)
    <x-dialog :title="__('users.temp_title', ['name' => $targetName])">
      <p class="mb-3 text-text-2">{{ __('users.temp_text') }}</p>
      <x-temp-password :password="$tempPassword" />
      <x-slot:footer>
        <x-button variant="primary" wire:click="closeDialog">{{ __('users.done') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

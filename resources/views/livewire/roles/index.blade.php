<div>
  <x-page-header :title="__('roles.title')" :subtitle="__('roles.subtitle')">
    @can('role.manage')
      <x-button variant="primary" href="/roles/create"><x-icon name="plus" />{{ __('roles.add') }}</x-button>
    @endcan
  </x-page-header>

  <x-card flush>
    @if ($roles->isEmpty())
      <x-empty-state icon="shield" :title="__('roles.empty')" />
    @else
      <ul class="divide-y divide-line">
        @foreach ($roles as $r)
          @php($id = data_get($r, 'id'))
          <li wire:key="role-{{ $id }}" class="px-4 sm:px-5 py-4">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
              <div class="min-w-0 flex-1 basis-56">
                @if ($renamingId === $id)
                  <form wire:submit="rename" class="flex flex-wrap items-start gap-2" novalidate>
                    <div class="flex-1 min-w-48">
                      <label for="rename-{{ $id }}" class="sr-only">{{ __('roles.name') }}</label>
                      <x-input name="rename-{{ $id }}" id="rename-{{ $id }}" wire:model="renameName" maxlength="60" :error="$errors->first('renameName')" autofocus />
                      @error('renameName')<p id="rename-{{ $id }}-msg" role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $message }}</p>@enderror
                    </div>
                    <x-button type="submit" variant="primary">{{ __('common.save') }}</x-button>
                    <x-button wire:click="cancelRename">{{ __('common.cancel') }}</x-button>
                  </form>
                @else
                  <div class="flex flex-wrap items-center gap-2">
                    <a href="/roles/{{ $id }}" class="font-semibold text-text hover:text-primary-ink rounded-sm focus-visible:outline-none focus-visible:shadow-[var(--ring)] break-words">{{ data_get($r, 'name') }}</a>
                    @if (data_get($r, 'is_system'))<x-badge status="info">{{ __('roles.system') }}</x-badge>@endif
                  </div>
                  <p class="text-[13px] text-text-2 mt-1">{{ __('roles.permission_count', ['n' => \App\Support\Numeric::format((int) data_get($r, 'permissions_count'))]) }} &middot; {{ __('roles.user_count', ['n' => \App\Support\Numeric::format((int) data_get($r, 'users_count'))]) }}</p>
                @endif
              </div>

              @can('role.manage')
                @if ($renamingId !== $id)
                  <div class="flex flex-wrap gap-2">
                    <x-button href="/roles/{{ $id }}"><x-icon name="shield" />{{ __('roles.edit_permissions') }}</x-button>
                    <x-button wire:click="startRename({{ $id }}, @js(data_get($r, 'name')))">{{ __('roles.rename') }}</x-button>
                    <x-button variant="danger" wire:click="delete({{ $id }})" wire:confirm="{{ __('roles.confirm_delete') }}">{{ __('common.delete') }}</x-button>
                  </div>
                @endif
              @endcan
            </div>
            @if (! empty($deleteErrors[$id]))
              <p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $deleteErrors[$id] }}</p>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </x-card>
</div>

<div>
  <x-page-header :title="$userId && ! $created ? __('users.edit_title') : __('users.create_title')" :subtitle="__('users.form_subtitle')">
    <x-button href="/users"><x-icon name="chevron-down" class="rotate-90" />{{ __('users.back') }}</x-button>
  </x-page-header>

  @if ($created)
    <x-card :title="__('users.created_title')" class="max-w-[640px]">
      @if ($createdPassword)
        <p class="mb-3 text-text-2">{{ __('users.created_text') }}</p>
        <x-temp-password :password="$createdPassword" />
      @endif
      <div class="mt-5"><x-button variant="primary" href="/users">{{ __('users.done') }}</x-button></div>
    </x-card>
  @else
  <form wire:submit="save" novalidate>
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 max-w-[640px] rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif
    <x-card class="mb-5 max-w-[640px]">
      <x-field :label="__('users.name')" name="name" :error="$errors->first('name')" required>
        <x-input name="name" wire:model="name" maxlength="120" :error="$errors->first('name')" autocomplete="off" />
      </x-field>
      <p class="mb-3 text-[13px] text-muted">{{ __('users.contact_hint') }}</p>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <x-field :label="__('users.email')" name="email" :error="$errors->first('email')">
          <x-input type="email" name="email" wire:model="email" :error="$errors->first('email')" autocomplete="off" />
        </x-field>
        <x-field :label="__('users.phone')" name="phone" :error="$errors->first('phone')">
          <x-input type="tel" name="phone" wire:model="phone" :error="$errors->first('phone')" placeholder="01XXXXXXXXX" autocomplete="off" />
        </x-field>
      </div>
      <x-field :label="__('users.language')" name="language" :error="$errors->first('language')">
        <x-select name="language" wire:model="language" :error="$errors->first('language')">
          @foreach (['bn', 'en'] as $l)<option value="{{ $l }}">{{ __("common.$l") }}</option>@endforeach
        </x-select>
      </x-field>
      @unless ($userId)
        <x-field :label="__('users.initial_password')" name="password" :error="$errors->first('password')" :helper="__('users.initial_password_hint')" class="!mb-0">
          <x-input type="text" name="password" wire:model="password" :error="$errors->first('password')" :described="true" autocomplete="off" spellcheck="false" />
        </x-field>
      @endunless
    </x-card>

    <x-card :title="__('users.roles')" class="mb-5 max-w-[640px]">
      <fieldset @if ($errors->has('role_ids')) aria-describedby="roles-msg" @endif>
        <legend class="sr-only">{{ __('users.roles') }}</legend>
        <ul class="grid gap-1 sm:grid-cols-2">
          @forelse ($roles as $r)
            <li wire:key="role-{{ $r->id }}">
              <label class="flex items-center gap-3 rounded-md px-2 py-2 min-h-11 hover:bg-surface-2 cursor-pointer">
                <input type="checkbox" value="{{ $r->id }}" wire:model="roleIds" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
                <span class="break-words">{{ $r->name }}</span>
              </label>
            </li>
          @empty
            <li class="text-muted">{{ __('users.no_roles') }}</li>
          @endforelse
        </ul>
      </fieldset>
      @error('role_ids')<p id="roles-msg" role="alert" class="mt-2 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $message }}</p>@enderror
    </x-card>

    <x-card :title="__('users.access')" class="mb-5 max-w-[640px]">
      @if ($userId)
        <p class="flex items-center gap-2">{{ __('users.status') }}:
          @if ($isActive)<x-badge status="ok">{{ __('users.active') }}</x-badge>@else<x-badge status="bad">{{ __('users.inactive') }}</x-badge>@endif
        </p>
        <p class="mt-2 text-[13px] text-muted">{{ __('users.status_edit_hint') }}</p>
      @else
        <label class="flex items-center gap-3 min-h-11 cursor-pointer">
          <input type="checkbox" wire:model="isActive" class="size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
          <span>{{ __('users.active_toggle') }}</span>
        </label>
      @endif
      @if (auth()->user()->is_super_admin)
        <label class="flex items-start gap-3 min-h-11 mt-3 cursor-pointer">
          <input type="checkbox" wire:model="isSuperAdmin" class="mt-0.5 size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
          <span>{{ __('users.super_admin') }}<span class="block text-[13px] text-muted">{{ __('users.super_admin_hint') }}</span></span>
        </label>
        @error('is_super_admin')<p role="alert" class="mt-2 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $message }}</p>@enderror
      @endif
    </x-card>

    <div class="flex flex-wrap items-center gap-3 max-w-[640px]">
      <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ $userId ? __('common.save') : __('users.create_submit') }}</x-button>
      <x-button href="/users">{{ __('common.cancel') }}</x-button>
    </div>
  </form>
  @endif
</div>

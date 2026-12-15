<div>
  @if ($open)
    <x-dialog :title="__('retailers.areas')" close="close">
      <form wire:submit="save" novalidate class="flex flex-wrap items-start gap-2">
        <div class="min-w-0 flex-1">
          <label for="area-name" class="sr-only">{{ __('retailers.area_name') }}</label>
          <x-input name="name" id="area-name" wire:model="name" maxlength="100" :error="$errors->first('name')" :placeholder="__('retailers.area_name')" autocomplete="off" />
          @if ($errors->has('name'))<p id="name-msg" role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('name') }}</p>@endif
        </div>
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="{{ $editingId ? 'check' : 'plus' }}" />{{ $editingId ? __('common.save') : __('retailers.area_add') }}</x-button>
        @if ($editingId)<x-button type="button" wire:click="cancelEdit">{{ __('common.cancel') }}</x-button>@endif
      </form>
      @if ($error)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $error }}</p>@endif

      <ul class="mt-4 max-h-72 overflow-y-auto divide-y divide-line border border-line rounded-md">
        @forelse ($areas as $a)
          <li wire:key="area-{{ $a->id }}" class="flex items-center gap-2 px-3 py-1.5">
            <span class="min-w-0 flex-1 break-words">{{ $a->name }}</span>
            <x-button type="button" variant="ghost" wire:click="edit({{ $a->id }})" aria-label="{{ __('retailers.area_rename') }}: {{ $a->name }}"><x-icon name="edit" /></x-button>
            <x-button type="button" variant="ghost" class="!text-bad" wire:click="delete({{ $a->id }})" wire:confirm="{{ __('retailers.area_delete_confirm', ['name' => $a->name]) }}" aria-label="{{ __('common.delete') }}: {{ $a->name }}"><x-icon name="x" /></x-button>
          </li>
        @empty
          <li class="px-3 py-4 text-text-2">{{ __('retailers.areas_empty') }}</li>
        @endforelse
      </ul>
      <x-slot:footer>
        <x-button wire:click="close">{{ __('common.close') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

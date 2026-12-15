{{-- contract: 015-print-and-printer-profiles v1 --}}
@php
  $pw = fn ($p) => $p->paper === 'custom' ? \App\Support\Numeric::format((int) $p->width_mm).' mm' : __('printing.papers.'.$p->paper);
  $pwmm = match ($preview->paper) { 'a4' => 210, 'mm58' => 58, 'mm80' => 80, default => (int) $preview->width_mm };
  $chk = 'size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]';
@endphp
<div>
  <x-page-header :title="__('printing.title')" :subtitle="__('printing.subtitle')">
    <x-button href="/settings"><x-icon name="chevron-down" class="rotate-90" />{{ __('printing.back') }}</x-button>
    <x-button variant="primary" wire:click="create"><x-icon name="plus" />{{ __('printing.buttons.new') }}</x-button>
  </x-page-header>

  @if ($errors->has('form'))
    <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
  @endif

  <div class="grid gap-5 lg:grid-cols-2 items-start">
    <div class="min-w-0 space-y-5">
      <x-card :title="__('printing.list_title')" flush>
        @if ($profiles->isEmpty())
          <p class="p-5 text-muted">{{ __('printing.empty') }}</p>
        @else
          <ul class="divide-y divide-line">
            @foreach ($profiles as $p)
              <li wire:key="p-{{ $p->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 py-3">
                <div class="min-w-0 flex-1 basis-40">
                  <p class="font-semibold break-words">{{ $p->name }} @if ($p->is_default)<x-badge status="ok">{{ __('printing.default_badge') }}</x-badge>@endif</p>
                  <p class="text-[13px] text-text-2">{{ $pw($p) }} · {{ \App\Support\Numeric::format((float) $p->font_size_pt + 0) }} pt</p>
                </div>
                <div class="flex flex-wrap gap-2">
                  <x-button wire:click="edit({{ $p->id }})"><x-icon name="edit" />{{ __('printing.buttons.edit') }}</x-button>
                  <x-button href="{{ route('settings.printer.test', ['profile' => $p->id]) }}" target="_blank" rel="noopener"><x-icon name="doc" />{{ __('printing.buttons.test_print') }}</x-button>
                  @unless ($p->is_default)
                    <x-button wire:click="makeDefault({{ $p->id }})">{{ __('printing.buttons.make_default') }}</x-button>
                    <x-button variant="danger" wire:click="askDelete({{ $p->id }})">{{ __('printing.buttons.delete') }}</x-button>
                  @endunless
                </div>
              </li>
            @endforeach
          </ul>
        @endif
      </x-card>

      @if ($formOpen)
        <form wire:submit="save" novalidate>
          <x-card :title="$editingId ? __('printing.edit_title') : __('printing.new_title')">
            <x-field :label="__('printing.fields.name')" name="name" :error="$errors->first('name')" required>
              <x-input name="name" wire:model.live.debounce.300ms="name" maxlength="60" :error="$errors->first('name')" autocomplete="off" />
            </x-field>
            <div class="grid gap-x-4 sm:grid-cols-2">
              <x-field :label="__('printing.fields.paper')" name="paper" :error="$errors->first('paper')" required>
                <x-select name="paper" wire:model.live="paper" :error="$errors->first('paper')">
                  @foreach (['mm58', 'mm80', 'a4', 'custom'] as $k)<option value="{{ $k }}">{{ __('printing.papers.'.$k) }}</option>@endforeach
                </x-select>
              </x-field>
              @if ($paper === 'custom')
                <x-field :label="__('printing.fields.width_mm')" name="width_mm" :error="$errors->first('width_mm')" :helper="__('printing.hints.width_mm')" required>
                  <x-input type="number" name="width_mm" wire:model.live.debounce.300ms="width_mm" inputmode="numeric" min="40" max="300" step="1" :error="$errors->first('width_mm')" :described="true" class="tnum" />
                </x-field>
              @endif
              <x-field :label="__('printing.fields.font_size_pt')" name="font_size_pt" :error="$errors->first('font_size_pt')" :helper="__('printing.hints.font_size_pt')" required>
                <x-input type="number" name="font_size_pt" wire:model.live.debounce.300ms="font_size_pt" inputmode="decimal" min="6" max="16" step="0.5" :error="$errors->first('font_size_pt')" :described="true" class="tnum" />
              </x-field>
              <x-field :label="__('printing.fields.margin_mm')" name="margin_mm" :error="$errors->first('margin_mm')" :helper="__('printing.hints.margin_mm')" required>
                <x-input type="number" name="margin_mm" wire:model.live.debounce.300ms="margin_mm" inputmode="decimal" min="0" max="20" step="0.5" :error="$errors->first('margin_mm')" :described="true" class="tnum" />
              </x-field>
              <x-field :label="__('printing.fields.copies')" name="copies" :error="$errors->first('copies')" :helper="__('printing.hints.copies')" required>
                <x-input type="number" name="copies" wire:model="copies" inputmode="numeric" min="1" max="5" step="1" :error="$errors->first('copies')" :described="true" class="tnum" />
              </x-field>
            </div>
            <x-field :label="__('printing.fields.footer_text')" name="footer_text" :error="$errors->first('footer_text')" :helper="__('printing.hints.footer_text')">
              <x-input name="footer_text" wire:model.live.debounce.300ms="footer_text" maxlength="255" :error="$errors->first('footer_text')" :described="true" autocomplete="off" />
            </x-field>

            <fieldset class="mb-4">
              <legend class="block text-[13px] font-medium text-text-2 mb-1">{{ __('printing.fields.visible_fields') }}</legend>
              <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model.live="show_logo" class="{{ $chk }}"><span>{{ __('printing.fields.show_logo') }}</span></label>
              @foreach (['mrp', 'previous_due', 'notes'] as $f)
                <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model.live="fields" value="{{ $f }}" class="{{ $chk }}"><span>{{ __('printing.fields.'.$f) }}</span></label>
              @endforeach
              @if ($errors->has('fields'))<p role="alert" class="mt-1 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('fields') }}</p>@endif
            </fieldset>

            <div class="mb-1">
              @php($locked = $current?->is_default)
              <label class="flex items-center gap-3 min-h-11 {{ $locked ? 'cursor-not-allowed' : 'cursor-pointer' }}"><input type="checkbox" wire:model="is_default" @disabled($locked) class="{{ $chk }}" aria-describedby="is_default-msg"><span>{{ __('printing.fields.is_default') }}</span></label>
              @if ($errors->has('is_default'))
                <p id="is_default-msg" role="alert" class="text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('is_default') }}</p>
              @elseif ($locked)
                <p id="is_default-msg" class="text-[13px] text-muted">{{ __('printing.hints.default_locked') }}</p>
              @endif
            </div>

            <div class="mt-4 flex flex-wrap gap-3">
              <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('printing.buttons.save') }}</x-button>
              <x-button wire:click="cancel">{{ __('printing.buttons.cancel') }}</x-button>
              @if ($editingId)
                <x-button href="{{ route('settings.printer.test', ['profile' => $editingId]) }}" target="_blank" rel="noopener"><x-icon name="doc" />{{ __('printing.buttons.test_print') }}</x-button>
              @endif
            </div>
          </x-card>
        </form>
      @endif
    </div>

    <div class="min-w-0 space-y-5">
      <x-card :title="__('printing.preview.title')">
        <p class="mb-3 text-[13px] text-muted">{{ __('printing.preview.note') }}</p>
        <div class="overflow-x-auto rounded-md border border-line bg-surface-2 p-3">
          <style>@include('print.partials.style')</style>
          <div class="mx-auto bg-white shadow-[var(--shadow)]" style="width:{{ $pwmm }}mm;padding:{{ (float) $preview->margin_mm + 0 }}mm;font-size:{{ (float) $preview->font_size_pt + 0 }}pt">
            @include('print.partials.document', ['doc' => $doc, 'profile' => $preview])
          </div>
        </div>
      </x-card>

      <x-card :title="__('printing.guidance.title')">
        <ul class="list-disc pl-5 space-y-1 text-[14px] text-text-2">
          @foreach (['margins', 'scale', 'headers', 'test'] as $g)<li>{{ __('printing.guidance.'.$g) }}</li>@endforeach
        </ul>
      </x-card>
    </div>
  </div>

  @if ($deleting)
    <x-dialog :title="__('printing.warnings.delete_title')">
      <p class="text-text-2">{{ __('printing.warnings.delete_text', ['name' => $deleting->name]) }}</p>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('printing.buttons.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmDelete" wire:loading.attr="disabled" wire:target="confirmDelete">{{ __('printing.buttons.confirm_delete') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

@php
  $numv = fn ($v) => str_replace(',', '', strtr(trim((string) $v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
  $box = 'size-5 shrink-0 accent-[var(--primary)] focus-visible:outline-none focus-visible:shadow-[var(--ring)]';
@endphp
<div x-data x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); $wire.save() }">
  <x-page-header :title="$productId ? __('products.edit_title') : __('products.create_title')" :subtitle="__('products.form_subtitle')">
    <x-button href="{{ $productId ? '/products/'.$productId : '/products' }}"><x-icon name="chevron-down" class="rotate-90" />{{ __('products.back') }}</x-button>
  </x-page-header>

  <form wire:submit="save" novalidate>
    @if ($errors->has('form'))
      <p role="alert" class="mb-4 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2"><x-icon name="alert" class="mt-0.5 shrink-0" />{{ $errors->first('form') }}</p>
    @endif

    <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card :title="__('products.basic')">
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('products.name_en')" name="nameEn" :error="$errors->first('nameEn')" required>
              <x-input name="nameEn" wire:model="nameEn" maxlength="150" :error="$errors->first('nameEn')" autocomplete="off" />
            </x-field>
            <x-field :label="__('products.name_bn')" name="nameBn" :error="$errors->first('nameBn')">
              <x-input name="nameBn" wire:model="nameBn" maxlength="150" lang="bn" :error="$errors->first('nameBn')" autocomplete="off" />
            </x-field>
          </div>
          <x-field :label="__('products.sku')" name="sku" :error="$errors->first('sku')" :helper="__('products.sku_hint')">
            <x-input name="sku" wire:model="sku" maxlength="50" :error="$errors->first('sku')" :described="true" autocomplete="off" spellcheck="false" />
          </x-field>
          <div class="grid gap-x-4 sm:grid-cols-2">
            <x-field :label="__('products.category')" name="categoryId" :error="$errors->first('categoryId')" required class="!mb-0">
              <x-select name="categoryId" wire:model="categoryId" :error="$errors->first('categoryId')">
                <option value="">{{ __('products.select_category') }}</option>
                @foreach ($categories as $c)<option value="{{ $c['id'] }}">{{ str_repeat('— ', $c['depth']) }}{{ $c['label'] }}</option>@endforeach
              </x-select>
            </x-field>
            <x-field :label="__('products.brand')" name="brandId" :error="$errors->first('brandId')" class="!mb-0">
              <x-select name="brandId" wire:model="brandId" :error="$errors->first('brandId')">
                <option value="">{{ __('products.no_brand') }}</option>
                @foreach ($brands as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
              </x-select>
            </x-field>
          </div>
          @if ($vatCategories !== null)
            <x-field :label="__('vat.fields.category')" name="vatCategoryId" :error="$errors->first('vatCategoryId')" class="mt-4 !mb-0">
              <x-select name="vatCategoryId" wire:model="vatCategoryId" :error="$errors->first('vatCategoryId')">
                <option value="">{{ __('vat.fields.no_category') }}</option>
                @foreach ($vatCategories as $v)<option value="{{ $v->id }}">{{ $v->name }}</option>@endforeach
              </x-select>
            </x-field>
          @endif
        </x-card>

        <x-card :title="__('products.units')">
          <p class="mb-4 text-[13px] text-muted">{{ __('products.units_hint') }}</p>
          @if ($errors->has('units'))<p role="alert" class="mb-3 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('units') }}</p>@endif

          @foreach ($units as $i => $u)
            @php($over = is_numeric($numv($u['mrp'])) && is_numeric($numv($u['wholesale_price'])) && (float) $numv($u['wholesale_price']) > (float) $numv($u['mrp']))
            <fieldset wire:key="unit-{{ $i }}" class="mb-4 rounded-md border border-line p-4 last:mb-0">
              <legend class="px-2 text-[13.5px] font-semibold">{{ $i === 0 ? __('products.base_unit_block') : __('products.larger_unit').' '.\App\Support\Numeric::format($i) }}</legend>
              <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-field :label="__('products.unit_name')" name="units.{{ $i }}.unit_name" :error="$errors->first('units.'.$i.'.unit_name')" required>
                  <x-input name="units.{{ $i }}.unit_name" wire:model="units.{{ $i }}.unit_name" maxlength="30" :error="$errors->first('units.'.$i.'.unit_name')" autocomplete="off" />
                </x-field>
                @if ($i > 0)
                  <x-field :label="__('products.qty_in_base')" name="units.{{ $i }}.qty_in_base" :error="$errors->first('units.'.$i.'.qty_in_base')" required>
                    <x-input name="units.{{ $i }}.qty_in_base" wire:model="units.{{ $i }}.qty_in_base" inputmode="decimal" :error="$errors->first('units.'.$i.'.qty_in_base')" autocomplete="off" />
                  </x-field>
                @endif
                <x-field :label="__('products.mrp')" name="units.{{ $i }}.mrp" :error="$errors->first('units.'.$i.'.mrp')" required>
                  <x-input name="units.{{ $i }}.mrp" wire:model.blur="units.{{ $i }}.mrp" inputmode="decimal" :error="$errors->first('units.'.$i.'.mrp')" autocomplete="off" />
                </x-field>
                <x-field :label="__('products.wholesale')" name="units.{{ $i }}.wholesale_price" :error="$errors->first('units.'.$i.'.wholesale_price')" required>
                  <x-input name="units.{{ $i }}.wholesale_price" wire:model.blur="units.{{ $i }}.wholesale_price" inputmode="decimal" :error="$errors->first('units.'.$i.'.wholesale_price')" autocomplete="off" />
                </x-field>
                <x-field :label="__('products.barcode')" name="units.{{ $i }}.barcode" :error="$errors->first('units.'.$i.'.barcode')" :class="$i > 0 ? 'sm:col-span-2 lg:col-span-4' : ''">
                  <x-input name="units.{{ $i }}.barcode" wire:model="units.{{ $i }}.barcode" maxlength="50" inputmode="numeric" :error="$errors->first('units.'.$i.'.barcode')" autocomplete="off" spellcheck="false" />
                </x-field>
              </div>
              @if ($over)
                <p role="status" class="inline-flex items-center gap-1.5 rounded-full bg-warn-soft text-warn px-3 py-1 text-[12.5px] font-semibold"><x-icon name="alert" sm />{{ __('products.wholesale_warning') }}</p>
              @endif
              @if ($i > 0)
                <div class="mt-3"><x-button type="button" variant="ghost" class="!text-bad" wire:click="removeUnit({{ $i }})"><x-icon name="x" />{{ __('products.remove_unit') }}</x-button></div>
              @endif
            </fieldset>
          @endforeach

          @if ($canAdd)
            <x-button type="button" wire:click="addUnit" class="mt-4"><x-icon name="plus" />{{ __('products.add_unit') }}</x-button>
          @endif
        </x-card>

        <x-card :title="__('products.inventory')">
          <x-field :label="__('products.min_stock')" name="minStock" :error="$errors->first('minStock')" class="max-w-xs">
            <x-input name="minStock" wire:model="minStock" inputmode="decimal" :error="$errors->first('minStock')" autocomplete="off" />
          </x-field>
          <x-field :label="__('products.description')" name="description" :error="$errors->first('description')" class="!mb-0">
            <x-textarea name="description" wire:model="description" rows="3" maxlength="2000" :error="$errors->first('description')" />
          </x-field>
        </x-card>
      </div>

      <div class="grid gap-5 content-start min-w-0 grid-cols-[minmax(0,1fr)]">
        <x-card :title="__('products.image_card')">
          <div class="flex flex-wrap items-center gap-4">
            <div class="grid size-24 shrink-0 place-items-center overflow-hidden rounded-md border border-line bg-surface-2">
              @if ($preview)
                <img src="{{ $preview }}" alt="{{ __('products.image_preview') }}" class="size-full object-cover">
              @elseif ($imageUrl && ! $removeImage)
                <img src="{{ $imageUrl }}" alt="{{ __('products.image_current') }}" class="size-full object-cover">
              @else
                <span class="px-2 text-center text-[12px] text-muted">{{ __('products.no_image') }}</span>
              @endif
            </div>
            <div class="min-w-0 flex-1">
              <label for="image" class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('products.image_file') }}</label>
              <input id="image" type="file" wire:model="image" accept="image/jpeg,image/png,image/webp" @if ($errors->has('image')) aria-invalid="true" @endif aria-describedby="image-msg"
                class="block w-full text-[13px] text-text-2 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-line-strong file:bg-surface file:px-4 file:py-2 file:font-medium file:text-text hover:file:bg-surface-2 focus-visible:outline-none focus-visible:shadow-[var(--ring)]">
              <p id="image-msg" @class(['mt-1.5 text-[13px]', 'text-bad' => $errors->has('image'), 'text-muted' => ! $errors->has('image')]) @if ($errors->has('image')) role="alert" @endif>{{ $errors->first('image') ?: __('products.image_hint') }}</p>
              <p wire:loading wire:target="image" class="mt-1.5 text-[13px] text-muted">{{ __('common.loading') }}</p>
            </div>
          </div>
          @if ($preview || ($imageUrl && ! $removeImage))
            <x-button type="button" variant="ghost" class="mt-3 !text-bad" wire:click="clearImage"><x-icon name="x" />{{ __('products.remove_image') }}</x-button>
          @elseif ($removeImage)
            <p class="mt-3 text-[13px] text-warn">{{ __('products.will_remove') }}
              <button type="button" wire:click="undoRemove" class="underline font-medium text-primary-ink">{{ __('products.undo') }}</button></p>
          @endif
        </x-card>

        <x-card>
          <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model="isActive" class="{{ $box }}"><span>{{ __('products.is_active') }}</span></label>
          <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model="trackExpiry" class="{{ $box }}"><span>{{ __('products.track_expiry') }}</span></label>
          <label class="flex items-center gap-3 min-h-11 cursor-pointer"><input type="checkbox" wire:model="showOnWebsite" class="{{ $box }}"><span>{{ __('products.show_on_website') }}</span></label>
        </x-card>

        <div class="flex flex-wrap items-center gap-3">
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save,image"><x-icon name="check" />{{ __('common.save') }}</x-button>
          <x-button href="{{ $productId ? '/products/'.$productId : '/products' }}">{{ __('common.cancel') }}</x-button>
          <p class="w-full text-[13px] text-muted">{{ __('products.save_hint') }}</p>
        </div>
      </div>
    </div>
  </form>

  @if ($confirming)
    <x-dialog :title="__('products.wholesale_confirm_title')">
      <p class="text-text-2">{{ __('products.wholesale_confirm_text') }}</p>
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="primary" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save">{{ __('products.save_anyway') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

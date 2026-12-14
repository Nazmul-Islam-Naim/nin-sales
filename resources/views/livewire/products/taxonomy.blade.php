@php($isBrand = $tab === 'brands')
<div>
  <x-page-header :title="__('products.tax_title')" :subtitle="__('products.tax_subtitle')">
    <x-button href="/products"><x-icon name="chevron-down" class="rotate-90" />{{ __('products.back') }}</x-button>
  </x-page-header>

  <nav aria-label="{{ __('products.tabs') }}" class="mb-4 flex gap-1 border-b border-line">
    @foreach (['categories' => '/products/categories', 'brands' => '/products/brands'] as $key => $url)
      <a href="{{ $url }}" @if ($tab === $key) aria-current="page" @endif
         class="-mb-px px-4 py-2.5 min-h-11 border-b-2 font-medium {{ $tab === $key ? 'border-primary text-primary-ink font-semibold' : 'border-transparent text-text-2 hover:text-text' }}">{{ __('products.'.$key) }}</a>
    @endforeach
  </nav>

  <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <x-card flush class="min-w-0 content-start self-start">
      <div class="p-4 border-b border-line relative">
        <label for="t-search" class="sr-only">{{ __($isBrand ? 'products.search_brands' : 'products.search_categories') }}</label>
        <x-icon name="search" class="absolute left-7 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
        <x-input type="search" name="t-search" wire:model.live.debounce.300ms="search" :placeholder="__($isBrand ? 'products.search_brands' : 'products.search_categories')" class="!pl-10" autocomplete="off" />
      </div>
      @if (count($rows) === 0)
        @if ($filtered)
          <x-empty-state icon="search" :title="__('products.tax_no_match')" />
        @else
          <x-empty-state :icon="$isBrand ? 'box' : 'rows'" :title="__($isBrand ? 'products.empty_brands' : 'products.empty_categories')" />
        @endif
      @else
        <div wire:loading.class="opacity-60" wire:target="search">
          <x-table :caption="__($isBrand ? 'products.brands' : 'products.categories')" class="min-w-[420px]">
            <x-slot:head>
              <tr>
                <x-table.th>{{ __('products.name') }}</x-table.th>
                @unless ($isBrand)<x-table.th right>{{ __('products.sort_order') }}</x-table.th>@endunless
                <x-table.th><span class="sr-only">{{ __('products.actions') }}</span></x-table.th>
              </tr>
            </x-slot:head>
            @foreach ($rows as $r)
              <tr wire:key="row-{{ $tab }}-{{ $r['id'] }}" @class(['hover:bg-surface-2', 'bg-primary-soft' => $editingId === $r['id']])>
                <x-table.td>
                  <span class="block break-words {{ $r['depth'] === 0 ? 'font-semibold' : '' }}" style="padding-inline-start: {{ $r['depth'] * 1.25 }}rem">@if ($r['depth'] > 0)<span aria-hidden="true" class="text-muted">└ </span>@endif{{ $r['name'] }}</span>
                  @if ($r['alt'] !== '')<span class="block text-[13px] text-muted" style="padding-inline-start: {{ $r['depth'] * 1.25 }}rem">{{ $r['alt'] }}</span>@endif
                </x-table.td>
                @unless ($isBrand)<x-table.td right>{{ \App\Support\Numeric::format($r['sort']) }}</x-table.td>@endunless
                <x-table.td>
                  <div class="flex flex-wrap justify-end gap-1.5">
                    <x-button class="!min-h-9 !px-3 text-[13px]" wire:click="edit({{ $r['id'] }})" :aria-label="__('products.edit').' '.$r['name']"><x-icon name="edit" sm />{{ __('products.edit') }}</x-button>
                    <x-button variant="danger" class="!min-h-9 !px-3 text-[13px]" wire:click="openDelete({{ $r['id'] }})" :aria-label="__('products.delete').' '.$r['name']">{{ __('products.delete') }}</x-button>
                  </div>
                </x-table.td>
              </tr>
            @endforeach
          </x-table>
        </div>
      @endif
    </x-card>

    <x-card :title="$editingId ? __($isBrand ? 'products.edit_brand' : 'products.edit_category') : __($isBrand ? 'products.add_brand' : 'products.add_category')" class="self-start">
      <form wire:submit="save" novalidate>
        @if ($errors->has('form'))<p role="alert" class="mb-3 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('form') }}</p>@endif
        @if ($isBrand)
          <x-field :label="__('products.brand_name')" name="brandName" :error="$errors->first('brandName')" required>
            <x-input name="brandName" wire:model="brandName" maxlength="100" :error="$errors->first('brandName')" autocomplete="off" />
          </x-field>
        @else
          <x-field :label="__('products.name_en')" name="nameEn" :error="$errors->first('nameEn')" required>
            <x-input name="nameEn" wire:model="nameEn" maxlength="100" :error="$errors->first('nameEn')" autocomplete="off" />
          </x-field>
          <x-field :label="__('products.name_bn')" name="nameBn" :error="$errors->first('nameBn')">
            <x-input name="nameBn" wire:model="nameBn" maxlength="100" lang="bn" :error="$errors->first('nameBn')" autocomplete="off" />
          </x-field>
          <x-field :label="__('products.parent')" name="parentId" :error="$errors->first('parentId')">
            <x-select name="parentId" wire:model="parentId" :error="$errors->first('parentId')">
              <option value="">{{ __('products.no_parent') }}</option>
              @foreach ($parents as $o)<option value="{{ $o['id'] }}">{{ str_repeat('— ', $o['depth']) }}{{ $o['label'] }}</option>@endforeach
            </x-select>
          </x-field>
          <x-field :label="__('products.sort_order')" name="sortOrder" :error="$errors->first('sortOrder')" :helper="__('products.sort_hint')">
            <x-input name="sortOrder" wire:model="sortOrder" inputmode="numeric" :error="$errors->first('sortOrder')" :described="true" autocomplete="off" />
          </x-field>
        @endif
        <div class="flex flex-wrap gap-2">
          <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</x-button>
          @if ($editingId)<x-button type="button" wire:click="cancelEdit">{{ __('products.cancel_edit') }}</x-button>@endif
        </div>
      </form>
    </x-card>
  </div>

  @if ($deleteId)
    <x-dialog :title="__($isBrand ? 'products.delete_brand_title' : 'products.delete_cat_title', ['name' => $deleteName])">
      <p class="text-text-2">{{ __('products.delete_taxonomy_text') }}</p>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('products.delete') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

{{-- shared by the order form (012) and the quotation form (030) --}}
        <div class="sm:col-span-2 mb-4">
          <span class="block text-[13px] font-medium text-text-2 mb-1.5">{{ __('invoices.fields.retailer') }}<span class="text-bad" aria-hidden="true"> *</span></span>
          @if ($retailerId !== '')
            <div class="flex flex-wrap items-center gap-2 min-h-[var(--inputh)] rounded-md border border-line-strong bg-surface-2 px-3 py-1.5">
              <span class="font-semibold break-words min-w-0">{{ $retailerName }}</span>
              <button type="button" wire:click="clearRetailer" class="ml-auto text-primary-ink text-[13px] font-semibold hover:underline focus-visible:outline-none focus-visible:shadow-[var(--ring)]">{{ __('invoices.actions.clear') }}</button>
            </div>
          @else
            <div class="relative">
              <label for="retailerSearch" class="sr-only">{{ __('invoices.fields.retailer_search') }}</label>
              <x-input name="retailerSearch" wire:model.live.debounce.250ms="retailerSearch" :placeholder="__('invoices.fields.retailer_search')" autocomplete="off" :error="$errors->first('retailerId')" />
              @if ($retailers->isNotEmpty())
                <ul class="absolute z-20 mt-1 w-full max-h-64 overflow-auto rounded-md border border-line bg-surface shadow-lg">
                  @foreach ($retailers as $r)
                    <li><button type="button" wire:click="pickRetailer({{ $r->id }})" class="w-full text-left px-3 py-2 hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:outline-none"><span class="font-semibold">{{ $r->shop_name }}</span> <span class="text-[13px] text-text-2 tnum">{{ $r->code }} · {{ $r->phone }}</span></button></li>
                  @endforeach
                </ul>
              @endif
            </div>
          @endif
          @if ($errors->has('retailerId'))<p role="alert" class="mt-1.5 text-[13px] text-bad flex items-center gap-1.5"><x-icon name="alert" sm />{{ $errors->first('retailerId') }}</p>@endif
        </div>

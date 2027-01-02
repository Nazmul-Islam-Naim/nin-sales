{{-- spec: 019-delivery-and-trips --}}
<div class="max-w-2xl">
  <x-page-header :title="__('deliveries.title.create')" :subtitle="__('deliveries.subtitle.create')">
    <x-button href="/deliveries"><x-icon name="chevron-down" class="rotate-90" />{{ __('deliveries.actions.back') }}</x-button>
  </x-page-header>
  @include('livewire.deliveries._error')
  <x-card>
    @if (! $invoice)
      <form wire:submit.prevent="findInvoice" novalidate>
        <x-field :label="__('deliveries.fields.invoice_no')" name="invoiceNo" :error="$errors->first('invoiceNo')" required>
          <div class="flex gap-2">
            <x-input name="invoiceNo" wire:model="invoiceNo" placeholder="INV-000001" class="tnum" autocomplete="off" autofocus :error="$errors->first('invoiceNo')" />
            <x-button type="submit" variant="primary" class="shrink-0"><x-icon name="search" />{{ __('deliveries.actions.find') }}</x-button>
          </div>
        </x-field>
      </form>
    @else
      <p class="mb-4 break-words"><a href="/invoices/{{ $invoice->invoice_no }}" class="tnum font-semibold text-primary-ink hover:underline">{{ $invoice->invoice_no }}</a> · <span class="font-semibold">{{ $invoice->retailer->shop_name }}</span><br><span class="text-text-2">{{ $invoice->retailer->address }}</span></p>
      <form wire:submit.prevent="save" novalidate>
        @include('livewire.deliveries._details')
        @if ($method === 'own')<p class="mb-4 text-[13px] text-muted">{{ __('deliveries.hints.own') }}</p>@endif
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" />{{ __('deliveries.actions.save') }}</x-button>
      </form>
    @endif
  </x-card>
</div>

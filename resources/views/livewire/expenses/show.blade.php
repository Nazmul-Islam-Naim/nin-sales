{{-- contract: 017-expense v2 --}}
@php
  $void = $e->status === 'void';
  $catName = app()->getLocale() === 'bn' && $e->category?->name_bn ? $e->category->name_bn : $e->category?->name_en;
  $receiptUrl = '/expenses/'.$e->expense_no.'/receipt';
  $isPdf = str_ends_with(strtolower((string) $e->receipt_path), '.pdf');
  $rows = [
    __('expenses.fields.date') => \App\Support\Numeric::format($e->expense_date, 'date'),
    __('expenses.fields.category') => $catName,
    __('expenses.fields.account') => $e->account?->name ?? '#'.$e->account_id,
    __('expenses.fields.amount') => \App\Support\Money::format($e->amount),
    __('expenses.fields.note') => $e->note ?: '—',
    __('expenses.fields.user') => $e->creator?->name ?? '—',
    __('expenses.fields.created_at') => \App\Support\Numeric::format($e->created_at, 'datetime'),
  ];
@endphp
<div>
  <x-page-header :title="$e->expense_no" :subtitle="__('expenses.title.show')">
    <x-button href="/expenses"><x-icon name="chevron-down" class="rotate-90" />{{ __('expenses.actions.back') }}</x-button>
    @if ($canCreate)<x-button href="/expenses/create"><x-icon name="plus" />{{ __('expenses.actions.add') }}</x-button>@endif
    @if ($canVoid && ! $void)<x-button variant="danger" wire:click="openVoid">{{ __('expenses.actions.void') }}</x-button>@endif
  </x-page-header>

  @if ($void)
    <div role="status" class="mb-5 rounded-md border border-bad bg-bad-soft text-bad px-4 py-3 flex items-start gap-2">
      <x-icon name="x-circle" class="mt-0.5 shrink-0" />
      <div class="min-w-0">
        <p class="font-semibold">{{ __('expenses.void_banner.title') }}</p>
        <p class="break-words">{{ __('expenses.fields.reason') }}: {{ $e->void_reason }}</p>
        <p class="text-[13px]">{{ __('expenses.void_banner.by', ['name' => $e->voider?->name ?? '—', 'at' => $e->voided_at ? \App\Support\Numeric::format($e->voided_at, 'datetime') : '—']) }}</p>
      </div>
    </div>
  @endif

  <div class="grid gap-5 grid-cols-[minmax(0,1fr)] lg:grid-cols-2">
    <x-card :title="__('expenses.fields.details')" class="content-start">
      <dl class="text-[14.5px]">
        <div class="flex justify-between gap-3 py-2 border-b border-line"><dt class="text-text-2">{{ __('expenses.fields.status') }}</dt><dd><x-badge :status="$void ? 'bad' : 'ok'">{{ __('expenses.status.'.($void ? 'void' : 'active')) }}</x-badge></dd></div>
        @foreach ($rows as $label => $value)
          <div class="flex justify-between gap-3 py-2 border-b border-line last:border-b-0"><dt class="text-text-2">{{ $label }}</dt><dd class="tnum text-right break-words min-w-0">{{ $value }}</dd></div>
        @endforeach
      </dl>
    </x-card>

    <x-card :title="__('expenses.fields.receipt')">
      @if ($e->receipt_path)
        @if ($isPdf)
          <iframe src="{{ $receiptUrl }}" title="{{ __('expenses.fields.receipt') }}" class="w-full h-[28rem] rounded-md border border-line"></iframe>
        @else
          <img src="{{ $receiptUrl }}" alt="{{ __('expenses.receipt.preview') }}" class="max-h-[28rem] max-w-full rounded-md border border-line">
        @endif
        <x-button href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="mt-3"><x-icon name="doc" />{{ __('expenses.receipt.open') }}</x-button>
      @else
        <p class="text-muted">{{ __('expenses.receipt.none') }}</p>
      @endif
    </x-card>
  </div>

  @if ($voidOpen)
    <x-dialog :title="__('expenses.title.void', ['no' => $e->expense_no])">
      <p class="text-text-2">{{ __('expenses.warnings.void_text') }}</p>
      <x-field :label="__('expenses.fields.reason')" name="reason" class="mt-4 !mb-0" required>
        <x-input name="reason" wire:model="reason" maxlength="255" autocomplete="off" />
      </x-field>
      @if ($dialogError)<p role="alert" class="mt-3 text-[13.5px] text-bad flex items-start gap-1.5"><x-icon name="alert" sm class="mt-0.5 shrink-0" />{{ $dialogError }}</p>@endif
      <x-slot:footer>
        <x-button wire:click="closeDialog">{{ __('common.cancel') }}</x-button>
        <x-button variant="danger" wire:click="confirmVoid" wire:loading.attr="disabled" wire:target="confirmVoid">{{ __('expenses.actions.confirm_void') }}</x-button>
      </x-slot:footer>
    </x-dialog>
  @endif
</div>

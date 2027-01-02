@props(['approval'])
{{-- spec: 031-credit-approval: where the staff member's own request stands --}}
@switch ($approval->state())
  @case('pending')<p role="status" class="flex items-start gap-2 rounded-md bg-warn-soft px-4 py-3 text-warn"><x-icon name="clock" class="mt-0.5 shrink-0" />{{ __('credit.waiting') }}</p>@break
  @case('approved')<p role="status" class="flex items-start gap-2 rounded-md bg-ok-soft px-4 py-3 text-ok"><x-icon name="check" class="mt-0.5 shrink-0" />{{ __('credit.ready') }}</p>@break
  @case('rejected')<p role="alert" class="flex items-start gap-2 rounded-md bg-bad-soft px-4 py-3 text-bad"><x-icon name="x-circle" class="mt-0.5 shrink-0" /><span class="min-w-0 break-words">{{ __('credit.refused') }} {{ $approval->decision_note }}</span></p>@break
  @case('expired')<p role="status" class="flex items-start gap-2 rounded-md bg-surface-2 px-4 py-3 text-text-2"><x-icon name="clock" class="mt-0.5 shrink-0" />{{ __('credit.ended') }}</p>@break
@endswitch

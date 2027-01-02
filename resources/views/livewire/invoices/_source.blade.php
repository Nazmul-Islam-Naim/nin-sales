{{-- spec: 030-inbox-and-quotation: where the lines came from and what changed since --}}
@if ($sourceLabel !== '')
  <div class="mb-5 rounded-md bg-primary-soft px-4 py-3 text-primary-ink" data-source>
    <p class="flex items-start gap-2 font-semibold"><x-icon name="inbox" class="mt-0.5 shrink-0" />{{ $sourceLabel }}</p>
    @if ($sourceNotes)<ul class="mt-2 list-disc space-y-1 pl-10 text-[14px] text-text">@foreach ($sourceNotes as $n)<li>{{ $n }}</li>@endforeach</ul>@endif
  </div>
@endif

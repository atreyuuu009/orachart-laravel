@if ($a->needs_reschedule && $a->isOpen())
  <span class="badge text-bg-warning" title="The clinic schedule changed. Please reschedule.">Needs reschedule</span>
@else
  <span class="badge text-bg-{{ $a->status_color }}">{{ $a->status_label }}</span>
  @if ($a->is_emergency)<div class="small fw-semibold text-danger mt-1">Emergency</div>@endif
@endif

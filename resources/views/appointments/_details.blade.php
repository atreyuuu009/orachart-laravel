@php
  $patientView = $patientView ?? false;
  $isNeedsResched = $a->needs_reschedule && $a->isOpen();
  $latestEmail = $isNeedsResched && ! $patientView ? $a->latestRescheduleEmail() : null;
@endphp
<div class="mb-3">
  @if ($isNeedsResched)
    <span class="apt-badge apt-badge-needs-reschedule">Needs reschedule</span>
  @elseif ($a->isOngoing())
    <span class="apt-badge apt-badge-ongoing">On going</span>
  @else
    <span class="apt-badge apt-badge-{{ $a->status }}">{{ $a->status_label }}</span>
  @endif
  @if (! $isNeedsResched && $a->is_emergency)
    <div class="small fw-semibold text-danger mt-1">Emergency</div>
  @endif
</div>
<dl class="row mb-0 small">
  <dt class="col-sm-4 text-secondary">Date &amp; Time</dt>
  <dd class="col-sm-8 fw-semibold">{{ $a->start_at->format('l, M j, Y') }}<br>{{ $a->start_at->format('g:i A') }} – {{ $a->start_at->copy()->addMinutes($a->service->duration_minutes)->format('g:i A') }}</dd>

  @unless ($patientView)
    <dt class="col-sm-4 text-secondary">Patient</dt>
    <dd class="col-sm-8">
      <div class="fw-semibold">{{ $a->patient->full_name }}</div>
      <div class="text-secondary">{{ $a->patient->patient_code }} @if ($a->patient->contact_number)· {{ $a->patient->contact_number }}@endif</div>
    </dd>
  @endunless

  <dt class="col-sm-4 text-secondary">Procedure</dt>
  <dd class="col-sm-8">{{ $a->service->service_name }}@if ($a->visit_number) (Visit #{{ $a->visit_number }})@endif</dd>

  <dt class="col-sm-4 text-secondary">Dentist</dt>
  <dd class="col-sm-8">{{ $a->dentist->name }}</dd>

  @if ($isNeedsResched && ! $patientView)
    <dt class="col-sm-4 text-secondary">Priority</dt>
    <dd class="col-sm-8"><span class="badge text-bg-{{ $a->priority_badge_color }}">{{ $a->priority_order_label }}</span></dd>

    <dt class="col-sm-4 text-secondary">Notification</dt>
    <dd class="col-sm-8">
      @if ($latestEmail && $latestEmail->status === 'sent')
        <span class="badge text-bg-success">Email Sent</span> <span class="text-secondary">{{ $latestEmail->sent_at?->format('M j, Y g:i A') }}</span>
      @elseif ($latestEmail && $latestEmail->status === 'queued')
        <span class="badge text-bg-warning">Email Queued</span>
      @elseif ($latestEmail && $latestEmail->status === 'failed')
        <span class="badge text-bg-danger">Email Failed</span> <span class="text-danger">{{ $latestEmail->error_message }}</span>
      @else
        <span class="badge text-bg-secondary">No Email</span>
      @endif
      @if ($a->hasSecondReminder())
        <div class="mt-1"><span class="badge text-bg-info">2nd Email Sent (Call Pending)</span></div>
      @endif
    </dd>
  @endif

  @if ($a->status === 'cancelled' && ($a->rejection_reason || $a->cancel_reason))
    <dt class="col-sm-4 text-secondary">Reason</dt>
    <dd class="col-sm-8 text-danger">{{ $a->rejection_reason ?: $a->cancel_reason }}</dd>
  @endif

  @if ($a->status === 'rescheduled' && $a->replacement)
    <dt class="col-sm-4 text-secondary">Rescheduled to</dt>
    <dd class="col-sm-8 fw-semibold">{{ $a->replacement->start_at->format('l, M j, Y g:i A') }} <span class="text-secondary fw-normal">(#{{ $a->replacement->appointment_id }} · {{ $a->replacement->status_label }})</span></dd>
  @elseif ($a->rescheduled_from_appointment_id && $a->rescheduledFrom)
    <dt class="col-sm-4 text-secondary">Rescheduled from</dt>
    <dd class="col-sm-8 fw-semibold">{{ $a->rescheduledFrom->start_at->format('l, M j, Y g:i A') }}</dd>
  @endif
</dl>

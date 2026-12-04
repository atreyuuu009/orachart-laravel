@extends('layouts.app')
@section('title', $patient->full_name.' — Patient Record')
@section('page_title', $patient->full_name)
@section('page_subtitle', 'Patient record · '.$patient->patient_code)
@section('page_actions')
  <a class="btn btn-outline-secondary bg-white" href="{{ route('dashboard') }}">Back to dashboard</a>
@endsection
@section('content')
@php
  $hp = $patient->healthProfile;
  $plan = $appointment->treatmentPlan;
  $notes = e($appointment->patient_notes ?? '');
  $notes = preg_replace('/\[emergency\]/i', '<span class="badge text-bg-danger">EMERGENCY</span>', $notes);
  $arrivalTime = $appointment->visitRecord?->created_at;
@endphp

{{-- a. Patient strip --}}
<div class="card mb-3">
  <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="record-avatar">{{ strtoupper(mb_substr($patient->first_name, 0, 1).mb_substr($patient->last_name, 0, 1)) }}</div>
      <div>
        <h2 class="h4 mb-1">{{ $patient->full_name }}</h2>
        <div class="text-secondary small">
          {{ $patient->age }} years old · {{ $patient->patient_code }} ·
          Blood type {{ $hp?->blood_type && $hp->blood_type !== 'unknown' ? $hp->blood_type : 'Unknown' }}
        </div>
      </div>
    </div>
    <div class="d-flex align-items-center gap-2">
      @if ($appointment->isOngoing())
        <span class="apt-badge apt-badge-ongoing fs-6">On going</span>
        @if ($arrivalTime)
          <span class="small text-secondary">Arrived {{ $arrivalTime->format('g:i A') }}</span>
        @endif
      @endif
    </div>
  </div>
</div>

{{-- a. RED health alert: deliberately impossible to miss --}}
<section class="card health-alert border-danger mb-3">
  <div class="card-header bg-danger text-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fs-6"><i class="bi bi-exclamation-triangle-fill me-2"></i>HEALTH ALERT — CHECK BEFORE TREATMENT</span>
    <span class="small fw-normal">
      @if ($hp?->last_reviewed_at)
        Last reviewed {{ $hp->last_reviewed_at->format('M j, Y g:i A') }}
      @else
        Health profile not reviewed yet
      @endif
    </span>
  </div>
  <div class="card-body bg-danger-subtle">
    <div class="row g-3">
      <div class="col-md-4">
        <div class="health-alert-label">Allergies</div>
        <div class="health-alert-value">{{ $hp?->allergies ?: 'None recorded' }}</div>
      </div>
      <div class="col-md-4">
        <div class="health-alert-label">Medical conditions</div>
        <div class="health-alert-value">{{ $hp?->medical_conditions ?: 'None recorded' }}</div>
      </div>
      <div class="col-md-4">
        <div class="health-alert-label">Current medications</div>
        <div class="health-alert-value">{{ $hp?->current_medications ?: 'None recorded' }}</div>
      </div>
    </div>
  </div>
</section>

{{-- b. Today's appointment --}}
<div class="card mb-3">
  <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
    <span><i class="bi bi-calendar-check me-2"></i>Today's appointment</span>
    @if ($plan && $appointment->visit_number)
      <span class="badge text-bg-primary">Visit {{ $appointment->visit_number }} of {{ $plan->planned_visits }}</span>
    @endif
  </div>
  <div class="card-body">
    <div class="row g-3 small">
      <div class="col-md-5">
        <div class="text-secondary fw-semibold">Service</div>
        <div class="fs-6 fw-semibold">{{ $appointment->service?->service_name }}</div>
      </div>
      <div class="col-md-4">
        <div class="text-secondary fw-semibold">Time</div>
        <div class="fs-6 fw-semibold">
          {{ $appointment->start_at->format('g:i A') }}
          @if ($appointment->service)
            – {{ $appointment->start_at->copy()->addMinutes((int) $appointment->service->duration_minutes)->format('g:i A') }}
          @endif
        </div>
      </div>
      <div class="col-md-3">
        <div class="text-secondary fw-semibold">Dentist</div>
        <div class="fs-6 fw-semibold">{{ $appointment->dentist?->name ?? 'Unassigned' }}</div>
      </div>
    </div>

    @if (filled($appointment->patient_notes) || $appointment->is_emergency)
      <div class="alert {{ $appointment->is_emergency ? 'alert-danger' : 'alert-warning' }} mt-3 mb-0">
        <div class="fw-bold mb-1">
          <i class="bi bi-chat-left-text me-1"></i>Patient notes
          @if ($appointment->is_emergency)
            <span class="badge text-bg-danger ms-1">EMERGENCY</span>
          @endif
        </div>
        <div>{!! nl2br($notes ?: 'No notes provided.') !!}</div>
      </div>
    @endif
  </div>
</div>

{{-- c. Past records (excludes the arrival record for this appointment) --}}
<div class="card mb-3">
  <div class="card-header bg-white fw-bold"><i class="bi bi-journal-medical me-2"></i>Past records</div>
  @if ($pastRecords->isEmpty())
    <div class="card-body text-secondary">First visit, no past records</div>
  @else
    <div class="list-group list-group-flush">
      @foreach ($pastRecords as $record)
        <div class="list-group-item">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
              <span class="fw-bold">{{ $record->visit_date?->format('M j, Y') }}</span>
              @if ($record->appointment_id)
                <span class="badge text-bg-light ms-1">Appointment #{{ $record->appointment_id }}</span>
              @endif
            </div>
            <span class="small text-secondary">{{ $record->dentist?->name ?? 'Dentist' }}</span>
          </div>
          <div class="row g-2 small">
            <div class="col-md-4">
              <div class="text-secondary fw-semibold">Diagnosis</div>
              <div>{!! nl2br(e($record->diagnosis ?: '—')) !!}</div>
            </div>
            <div class="col-md-8">
              <div class="text-secondary fw-semibold">Clinical notes</div>
              <div>{!! nl2br(e($record->clinical_notes ?: '—')) !!}</div>
            </div>
          </div>
        </div>
      @endforeach
    </div>
  @endif
</div>

{{-- d. Read-only odontogram summary --}}
<div class="card mb-3">
  <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
    <span><i class="bi bi-grid-3x3-gap me-2"></i>Odontogram summary <span class="fw-normal text-secondary small">(read-only)</span></span>
    @if (auth()->user()->hasRole('admin', 'dentist'))
      <a class="small" href="{{ route('odontogram', ['patient' => $patient->patient_id]) }}">Open odontogram</a>
    @endif
  </div>
  <div class="card-body p-0">
    @if ($findings->isEmpty())
      <div class="p-3 text-secondary">No recorded odontogram findings.</div>
    @else
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 align-middle">
          <thead>
            <tr><th>Tooth</th><th>Surface</th><th>Condition</th></tr>
          </thead>
          <tbody>
            @foreach ($findings as $finding)
              <tr>
                <td class="fw-semibold">{{ $finding->tooth_number }}</td>
                <td>{{ ucfirst($finding->surface) }}</td>
                <td>{{ $finding->condition?->label ?? '—' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
</div>

{{-- e. Start procedure --}}
@if ($canStart && $appointment->isOngoing())
  <div class="card border-primary mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div>
        <div class="fw-bold fs-5">Ready to treat {{ $patient->first_name }}?</div>
        <div class="small text-secondary">The procedure screen opens with notes, odontogram and prescriptions for this visit.</div>
      </div>
      <form method="POST" action="{{ route('appointments.start', $appointment) }}">
        @csrf
        <button class="btn btn-primary btn-lg px-5" type="submit">
          <i class="bi bi-play-circle me-2"></i>Start procedure
        </button>
      </form>
    </div>
  </div>
@elseif ($canStart)
  <div class="alert alert-info mb-4">
    <i class="bi bi-hourglass-split me-2"></i>The procedure screen opens after clinic staff marks the patient as arrived.
  </div>
@else
  <div class="alert alert-secondary mb-4">
    <i class="bi bi-eye me-2"></i>Admin view is read-only. A dentist assigned to this appointment can start the procedure.
  </div>
@endif
@endsection

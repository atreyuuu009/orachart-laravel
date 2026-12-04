@extends('layouts.app')
@section('title', 'Procedure &mdash; '.$patient->full_name)
@section('page_title', 'Procedure')
@section('page_subtitle', ($appointment->service?->service_name ?? 'Treatment').' &middot; '.$appointment->start_at->format('M j, Y g:i A'))
@section('page_actions')
  <a class="btn btn-outline-secondary bg-white" href="{{ route('dashboard') }}">Back to dashboard</a>
@endsection
@section('content')
@php
  $hp = $patient->healthProfile;
  $allergies = trim((string) ($hp?->allergies ?? ''));
  $medicalConditions = trim((string) ($hp?->medical_conditions ?? ''));
  $currentMedications = trim((string) ($hp?->current_medications ?? ''));
  $patientNotes = e($appointment->patient_notes ?? '');
  $patientNotes = preg_replace('/\[emergency\]/i', '<span class="badge text-bg-danger">EMERGENCY</span>', $patientNotes);
  $isFinished = $appointment->status === 'completed';
@endphp

{{-- 1. Sticky patient strip: identity + the same red health alert used on the patient record. --}}
<div class="procedure-sticky mb-3">
  <div class="card border-primary shadow-sm">
    <div class="card-body py-2">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-3">
          <div class="record-avatar">{{ strtoupper(mb_substr($patient->first_name, 0, 1).mb_substr($patient->last_name, 0, 1)) }}</div>
          <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <h2 class="h5 mb-0">{{ $patient->full_name }}</h2>
              @if ($isFinished)
                <span class="badge text-bg-success">Completed</span>
              @else
                <span class="badge apt-badge-ongoing">On going</span>
              @endif
            </div>
            <div class="small text-secondary">
              {{ $patient->age }} years old &middot; {{ $patient->patient_code }} &middot;
              Blood type {{ $hp?->blood_type && $hp->blood_type !== 'unknown' ? $hp->blood_type : 'Unknown' }}
            </div>
          </div>
        </div>
        <div class="small text-secondary text-md-end">
          @if ($visit->created_at)
            Arrived {{ $visit->created_at->format('g:i A') }}
          @endif
        </div>
      </div>

      <div class="alert alert-danger mt-2 mb-0 py-2">
        <div class="fw-bold"><i class="bi bi-exclamation-triangle-fill me-1"></i>Allergies: {{ $allergies !== '' ? $allergies : 'None recorded' }}</div>
        <div class="fw-semibold">Medical conditions: {{ $medicalConditions !== '' ? $medicalConditions : 'None recorded' }}</div>
        @if ($currentMedications !== '')
          <div class="small">Current medications: {{ $currentMedications }}</div>
        @endif
      </div>
    </div>
  </div>
</div>

{{-- 2. Dental information & notes --}}
<div class="card mb-3">
  <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-journal-medical me-2"></i>Dental information &amp; notes</span>
    @if ($readOnly)
      <span class="badge text-bg-secondary">Read-only</span>
    @endif
  </div>
  <div class="card-body">
    <div class="row g-3 small mb-3">
      <div class="col-md-4">
        <div class="text-secondary fw-semibold">Today's service</div>
        <div class="fs-6 fw-semibold">{{ $appointment->service?->service_name ?? '—' }}</div>
      </div>
      <div class="col-md-3">
        <div class="text-secondary fw-semibold">Time</div>
        <div class="fs-6 fw-semibold">
          {{ $appointment->start_at->format('g:i A') }}
          @if ($appointment->service)
            &ndash; {{ $appointment->start_at->copy()->addMinutes((int) $appointment->service->duration_minutes)->format('g:i A') }}
          @endif
        </div>
      </div>
      <div class="col-md-3">
        <div class="text-secondary fw-semibold">Visit</div>
        <div class="fs-6 fw-semibold">Visit {{ $visitNumber }} of {{ $totalVisits }}</div>
      </div>
      <div class="col-md-2">
        <div class="text-secondary fw-semibold">Dentist</div>
        <div class="fs-6 fw-semibold">{{ $appointment->dentist?->name ?? 'Unassigned' }}</div>
      </div>
    </div>

    @if (filled($appointment->patient_notes) || $appointment->is_emergency)
      <div class="alert {{ $appointment->is_emergency ? 'alert-danger' : 'alert-warning' }} py-2">
        <div class="fw-bold mb-1">
          <i class="bi bi-chat-left-text me-1"></i>Patient notes
          @if ($appointment->is_emergency)
            <span class="badge text-bg-danger ms-1">EMERGENCY</span>
          @endif
        </div>
        <div>{!! nl2br($patientNotes ?: 'No notes provided.') !!}</div>
      </div>
    @endif

    <div class="row g-3 mb-3">
      <div class="col-12">
        <div class="border rounded-3 p-3 bg-light">
          <div class="record-section-title mb-2"><i class="bi bi-clock-history me-1"></i>Last visit summary</div>
          @if ($lastVisit)
            <div class="d-flex flex-wrap justify-content-between gap-2 small">
              <div>
                <span class="fw-bold">{{ $lastVisit->visit_date?->format('M j, Y') ?? '—' }}</span>
                <span class="text-secondary ms-2">{{ $lastVisit->dentist?->name ?? 'Dentist' }}</span>
              </div>
              @if ($lastVisit->appointment_id)
                <span class="badge text-bg-light">Appointment #{{ $lastVisit->appointment_id }}</span>
              @endif
            </div>
            <div class="row g-2 small mt-1">
              <div class="col-md-4">
                <div class="text-secondary fw-semibold">Diagnosis</div>
                <div>{!! nl2br(e($lastVisit->diagnosis ?: '—')) !!}</div>
              </div>
              <div class="col-md-8">
                <div class="text-secondary fw-semibold">Clinical notes</div>
                <div>{!! nl2br(e($lastVisit->clinical_notes ?: '—')) !!}</div>
              </div>
            </div>
          @else
            <div class="small text-secondary">No previous visit recorded for this patient.</div>
          @endif
        </div>
      </div>
    </div>

    <div id="notesForm">
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="chief_complaint">Chief complaint</label>
          <textarea class="form-control" id="chief_complaint" name="chief_complaint" rows="2" {{ $readOnly ? 'readonly' : '' }}>{{ $visit->chief_complaint }}</textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="diagnosis">Diagnosis</label>
          <textarea class="form-control" id="diagnosis" name="diagnosis" rows="4" {{ $readOnly ? 'readonly' : '' }}>{{ $visit->diagnosis }}</textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="clinical_notes">Clinical notes</label>
          <textarea class="form-control" id="clinical_notes" name="clinical_notes" rows="4" {{ $readOnly ? 'readonly' : '' }}>{{ $visit->clinical_notes }}</textarea>
        </div>
      </div>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
        <div class="small text-secondary" id="notesStatus">
          @if ($readOnly)
            This procedure is read-only.
          @else
            Notes save automatically when you leave a field.
          @endif
        </div>
        @unless ($readOnly)
          <button type="button" class="btn btn-outline-primary btn-sm" id="saveNotesBtn">
            <i class="bi bi-save me-1"></i>Save draft
          </button>
        @endunless
      </div>
    </div>
  </div>
</div>

{{-- 3. Odontogram (same component/JS as the Digital Odontogram page) --}}
<div class="card mb-3">
  <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-grid-3x3-gap me-2"></i>Odontogram</span>
    <span class="small fw-normal text-secondary">
      @if ($canEdit)
        Findings recorded here are linked to this visit.
      @else
        Read-only. Only the assigned dentist can record findings.
      @endif
    </span>
  </div>
  <div class="card-body">
    @include('partials.odontogram-chart', [
      'canEdit' => $canEdit,
      'conditions' => $conditions,
      'selected' => $patient->patient_id,
      'visitRecordId' => $visit->visit_record_id,
    ])
  </div>
</div>

{{-- Findings added during this visit --}}
<div class="card mb-3" id="todayFindingsCard">
  <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-clipboard-check me-2"></i>Findings added today</span>
    <span class="badge text-bg-primary" id="todayFindingsCount">{{ $todayFindings->count() }}</span>
  </div>
  <div class="card-body py-2" id="todayFindingsBody">
    @if ($todayFindings->isEmpty())
      <div class="text-secondary small">No findings recorded for this visit yet.</div>
    @else
      <ul class="list-unstyled mb-0">
        @foreach ($todayFindings as $finding)
          <li class="d-flex flex-wrap align-items-center gap-2 border-bottom py-1">
            <span class="legend-dot" style="background:{{ $finding->condition?->color_hex ?? '#999' }}"></span>
            <span class="fw-semibold">Tooth {{ $finding->tooth_number }}</span>
            <span>{{ $finding->condition?->label ?? '—' }}</span>
            @if ($finding->surface !== 'whole')
              <span class="text-secondary small">({{ ucfirst($finding->surface) }})</span>
            @endif
            @if ($finding->notes)
              <span class="text-secondary small">&mdash; {{ $finding->notes }}</span>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </div>
</div>

{{-- 4. Prescription --}}
<div class="card mb-3">
  <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-capsule me-2"></i>Prescription</span>
    @unless ($readOnly)
      <span class="small fw-normal text-secondary">Add one row per medication.</span>
    @endunless
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead>
          <tr>
            <th>Medication</th>
            <th>Dosage</th>
            <th>Frequency</th>
            <th>Duration</th>
            <th>Instructions</th>
            @unless ($readOnly)<th class="text-end">Action</th>@endunless
          </tr>
        </thead>
        <tbody id="prescriptionRows">
          @forelse ($prescriptions as $prescription)
            <tr data-prescription-id="{{ $prescription->prescription_id }}">
              <td class="fw-semibold">{{ $prescription->medication_name }}</td>
              <td>{{ $prescription->dosage ?: '—' }}</td>
              <td>{{ $prescription->frequency ?: '—' }}</td>
              <td>{{ $prescription->duration ?: '—' }}</td>
              <td>{{ $prescription->instructions ?: '—' }}</td>
              @unless ($readOnly)
                <td class="text-end">
                  <button type="button" class="btn btn-link text-danger p-0" data-remove-prescription="{{ $prescription->prescription_id }}">Remove</button>
                </td>
              @endunless
            </tr>
          @empty
            <tr data-empty>
              <td colspan="{{ $readOnly ? 5 : 6 }}" class="text-secondary small">No prescriptions for this visit yet.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @unless ($readOnly)
      <form id="prescriptionForm" class="border-top mt-3 pt-3">
        <div class="row g-2 align-items-end">
          <div class="col-md-3">
            <label class="form-label small" for="medication_name">Medication</label>
            <input class="form-control form-control-sm" id="medication_name" name="medication_name" maxlength="150" required>
          </div>
          <div class="col-md-2">
            <label class="form-label small" for="dosage">Dosage</label>
            <input class="form-control form-control-sm" id="dosage" name="dosage" maxlength="100">
          </div>
          <div class="col-md-2">
            <label class="form-label small" for="frequency">Frequency</label>
            <input class="form-control form-control-sm" id="frequency" name="frequency" maxlength="100">
          </div>
          <div class="col-md-2">
            <label class="form-label small" for="duration">Duration</label>
            <input class="form-control form-control-sm" id="duration" name="duration" maxlength="100">
          </div>
          <div class="col-md-3">
            <label class="form-label small" for="instructions">Instructions</label>
            <input class="form-control form-control-sm" id="instructions" name="instructions" maxlength="500">
          </div>
          <div class="col-12">
            <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-plus-lg me-1"></i>Add prescription row</button>
          </div>
        </div>
      </form>
    @endunless
  </div>
</div>

{{-- 5. Coming later tabs --}}
<div class="card mb-3">
  <div class="card-header bg-white p-0">
    <ul class="nav nav-tabs card-header-tabs m-0 px-2 pt-2">
      <li class="nav-item">
        <button class="nav-link active" type="button">Prescription</button>
      </li>
      <li class="nav-item">
        <button class="nav-link disabled" type="button" disabled>
          Lab / Scan request <span class="badge text-bg-secondary ms-1">Coming later</span>
        </button>
      </li>
      <li class="nav-item">
        <button class="nav-link disabled" type="button" disabled>
          Attachments <span class="badge text-bg-secondary ms-1">Coming later</span>
        </button>
      </li>
    </ul>
  </div>
  <div class="card-body py-2 small text-secondary">
    Lab/scan requests and attachments are not part of this release.
  </div>
</div>

{{-- 6. Footer --}}
<div class="card border-primary mb-4">
  <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="small text-secondary">
      @if ($readOnly)
        This procedure has been completed. Billing is now ready for staff.
      @else
        Finish procedure validates diagnosis and clinical notes, then queues the thank-you and recall e-mails.
      @endif
    </div>
    <div class="d-flex flex-wrap gap-2">
      @if ($readOnly)
        <a class="btn btn-primary" href="{{ route('dashboard') }}">Back to dashboard</a>
      @else
        <button type="button" class="btn btn-outline-primary" id="saveDraftFooter">
          <i class="bi bi-save me-1"></i>Save draft
        </button>
        <button type="button" class="btn btn-primary" id="finishBtn">
          <i class="bi bi-check2-circle me-1"></i>Finish procedure
        </button>
      @endif
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.PROCEDURE = {
  appointmentId: {{ (int) $appointment->appointment_id }},
  visitRecordId: {{ (int) $visit->visit_record_id }},
  readOnly: @json($readOnly),
  notesUrl: @json(route('procedure.notes', $appointment)),
  prescriptionsUrl: @json(route('procedure.prescriptions.store', $appointment)),
  finishUrl: @json(route('procedure.finish', $appointment))
};
</script>
<script src="{{ asset('js/procedure.js') }}?v={{ filemtime(public_path('js/procedure.js')) }}"></script>
@endpush

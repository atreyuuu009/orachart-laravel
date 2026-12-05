@extends('layouts.app')
@section('title', 'Procedure &mdash; '.$patient->full_name)
@section('page_title', 'Procedure')
@section('page_subtitle', ($appointment->service?->service_name ?? 'Treatment').' &middot; '.$appointment->start_at->format('M j, Y g:i A'))
@section('page_actions')
  <a class="btn rec-btn-secondary" href="{{ route('dashboard') }}">
    <i class="bi bi-arrow-left me-1"></i>Back to dashboard
  </a>
@endsection
@section('content')
@php
  $hp = $patient->healthProfile;
  $allergies = trim((string) ($hp?->allergies ?? ''));
  $medicalConditions = trim((string) ($hp?->medical_conditions ?? ''));
  $currentMedications = trim((string) ($hp?->current_medications ?? ''));
  $toothFactors = \App\Support\NoteTags::parse($appointment->patient_notes);
  $patientNotes = e(\App\Support\NoteTags::strip($appointment->patient_notes ?? ''));
  $isFinished = $appointment->status === 'completed';
  $bloodType = $hp?->blood_type && $hp->blood_type !== 'unknown' ? $hp->blood_type : 'Unknown';
  $initials = strtoupper(mb_substr($patient->first_name, 0, 1).mb_substr($patient->last_name, 0, 1));
@endphp

{{-- 1. Sticky patient & clinical safety strip --}}
<div class="proc-sticky-wrap mb-3">
  <div class="proc-sticky-card">
    <div class="proc-sticky-top">
      <div class="d-flex align-items-center gap-3">
        <div class="rec-avatar" style="width:46px;height:46px;font-size:.95rem;">{{ $initials }}</div>
        <div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <h2 class="h5 mb-0 fw-bold text-dark">{{ $patient->full_name }}</h2>
            @if ($isFinished)
              <span class="apt-badge apt-badge-completed">Completed</span>
            @else
              <span class="apt-badge apt-badge-ongoing">On going</span>
            @endif
            @if ($readOnly)
              <span class="apt-badge rec-badge-slate">Read-only</span>
            @endif
          </div>
          <div class="rec-meta-chips mt-1">
            <span class="rec-meta-chip">{{ $patient->patient_code }}</span>
            <span class="rec-meta-chip">{{ $patient->age }} years old</span>
            <span class="rec-meta-chip">Blood type: {{ $bloodType }}</span>
          </div>
        </div>
      </div>

      <div class="d-flex flex-wrap align-items-center gap-2 ms-auto small text-secondary">
        @if ($visit->created_at)
          <span class="rec-meta-chip">Arrived {{ $visit->created_at->format('g:i A') }}</span>
        @endif
        <span class="apt-badge rec-badge-indigo">Visit {{ $visitNumber }} of {{ $totalVisits }}</span>
      </div>
    </div>

    <div class="proc-sticky-alert">
      <span><i class="bi bi-exclamation-triangle-fill me-1 text-danger"></i><strong>Allergies:</strong> {{ $allergies !== '' ? $allergies : 'None recorded' }}</span>
      <span><strong>Conditions:</strong> {{ $medicalConditions !== '' ? $medicalConditions : 'None recorded' }}</span>
      @if ($currentMedications !== '')
        <span><strong>Medications:</strong> {{ $currentMedications }}</span>
      @endif
    </div>
  </div>
</div>

{{-- Workspace underline tabs --}}
<div class="apt-status-bar">
  <div class="apt-status-tabs" role="tablist" aria-label="Procedure workspace panels">
    <button type="button" class="apt-status-tab active bg-transparent border-0" data-proc-tab="all">
      <span>All panels</span>
    </button>
    <button type="button" class="apt-status-tab bg-transparent border-0" data-proc-tab="notes">
      <span>Notes &amp; History</span>
    </button>
    <button type="button" class="apt-status-tab bg-transparent border-0" data-proc-tab="odontogram">
      <span>Odontogram</span>
      <span class="apt-tab-count">{{ $todayFindings->count() }}</span>
    </button>
    <button type="button" class="apt-status-tab bg-transparent border-0" data-proc-tab="prescriptions">
      <span>Prescriptions</span>
      <span class="apt-tab-count">{{ $prescriptions->count() }}</span>
    </button>
    <button type="button" class="apt-status-tab bg-transparent border-0" data-proc-tab="labs">
      <span>Lab / Scan requests</span>
      <span class="apt-tab-count">{{ $labRequests->count() }}</span>
    </button>
  </div>
</div>

{{-- 2. Dental information & notes --}}
<section class="rec-card mb-3" data-proc-panel="notes">
  <div class="rec-card-header">
    <span><i class="bi bi-journal-medical me-2"></i>Dental information &amp; notes</span>
    @if ($readOnly)
      <span class="apt-badge rec-badge-slate">Read-only</span>
    @else
      <span class="rec-card-header-meta">{{ $appointment->start_at->format('l, M j') }}</span>
    @endif
  </div>
  <div class="rec-card-body">
    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-md-4">
        <div class="rec-kv-label">Today's service</div>
        <div class="rec-kv-value">{{ $appointment->service?->service_name ?? '—' }}</div>
      </div>
      <div class="col-md-3">
        <div class="rec-kv-label">Time</div>
        <div class="rec-kv-value">
          {{ $appointment->start_at->format('g:i A') }}
          @if ($appointment->treatment_end)
            &ndash; {{ $appointment->treatment_end->format('g:i A') }}
          @endif
        </div>
      </div>
      <div class="col-md-2">
        <div class="rec-kv-label">Visit</div>
        <div class="rec-kv-value">Visit {{ $visitNumber }} of {{ $totalVisits }}</div>
      </div>
      <div class="col-md-3">
        <div class="rec-kv-label">Dentist</div>
        <div class="rec-kv-value">{{ $appointment->dentist?->name ?? 'Unassigned' }}</div>
      </div>
    </div>

    @if (filled($appointment->patient_notes) || $appointment->is_emergency)
      <div class="rec-callout {{ $appointment->is_emergency ? 'rec-callout-emergency' : '' }} mt-0 mb-3">
        <div class="rec-callout-title">
          <i class="bi bi-chat-left-text"></i>
          <span>Patient notes</span>
          @if ($appointment->is_emergency)
            <span class="apt-badge apt-badge-emergency ms-1">Emergency</span>
          @endif
        </div>
        @if (! empty($toothFactors))
          <div class="small mb-1"><span class="apt-badge rec-badge-indigo">Tooth details: {{ \App\Support\NoteTags::describe($toothFactors) }}</span></div>
        @endif
        <div>{!! nl2br($patientNotes ?: 'No notes provided.') !!}</div>
      </div>
    @endif

    <div class="proc-last-visit mb-3">
      <div class="rec-group-title mb-2"><i class="bi bi-clock-history me-1"></i>Last visit summary</div>
      @if ($lastVisit)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small mb-2">
          <div>
            <span class="fw-bold text-dark">{{ $lastVisit->visit_date?->format('M j, Y') ?? '—' }}</span>
            <span class="text-secondary ms-2">{{ $lastVisit->dentist?->name ?? 'Dentist' }}</span>
          </div>
          @if ($lastVisit->appointment_id)
            <span class="apt-badge rec-badge-slate">Appointment #{{ $lastVisit->appointment_id }}</span>
          @endif
        </div>
        <div class="row g-3 small">
          <div class="col-md-4">
            <div class="rec-kv-label">Diagnosis</div>
            <div class="rec-kv-value {{ filled($lastVisit->diagnosis) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($lastVisit->diagnosis ?: '—')) !!}</div>
          </div>
          <div class="col-md-8">
            <div class="rec-kv-label">Clinical notes</div>
            <div class="rec-kv-value {{ filled($lastVisit->clinical_notes) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($lastVisit->clinical_notes ?: '—')) !!}</div>
          </div>
        </div>
      @else
        <div class="small text-secondary">No previous visit recorded for this patient.</div>
      @endif
    </div>

    <div id="notesForm">
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label small" for="chief_complaint">Chief complaint</label>
          <textarea class="form-control rec-input" id="chief_complaint" name="chief_complaint" rows="2" {{ $readOnly ? 'readonly' : '' }} placeholder="Reason for visit or reported symptoms">{{ $visit->chief_complaint }}</textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label small" for="diagnosis">Diagnosis</label>
          <textarea class="form-control rec-input" id="diagnosis" name="diagnosis" rows="4" {{ $readOnly ? 'readonly' : '' }} placeholder="Clinical diagnosis">{{ $visit->diagnosis }}</textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label small" for="clinical_notes">Clinical notes</label>
          <textarea class="form-control rec-input" id="clinical_notes" name="clinical_notes" rows="4" {{ $readOnly ? 'readonly' : '' }} placeholder="Procedure performed, materials used, follow-up instructions">{{ $visit->clinical_notes }}</textarea>
        </div>
      </div>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
        <div class="small text-secondary" id="notesStatus">
          @if ($readOnly)
            This procedure is read-only.
          @else
            Notes save automatically when you leave a field.
          @endif
        </div>
        @unless ($readOnly)
          <button type="button" class="btn btn-sm rec-btn-secondary" id="saveNotesBtn">
            <i class="bi bi-save me-1"></i>Save draft
          </button>
        @endunless
      </div>
    </div>
  </div>
</section>

{{-- 3. Odontogram --}}
<section class="rec-card mb-3" data-proc-panel="odontogram">
  <div class="rec-card-header">
    <span><i class="bi bi-grid-3x3-gap me-2"></i>Odontogram</span>
    <span class="rec-card-header-meta">
      @if ($canEdit)
        Findings recorded here are linked to this visit
      @else
        Read-only &middot; Only the assigned dentist can record findings
      @endif
    </span>
  </div>
  <div class="rec-card-body">
    @include('partials.odontogram-chart', [
      'canEdit' => $canEdit,
      'conditions' => $conditions,
      'selected' => $patient->patient_id,
      'visitRecordId' => $visit->visit_record_id,
    ])
  </div>
</section>

{{-- Findings added during this visit --}}
<section class="rec-card mb-3" id="todayFindingsCard" data-proc-panel="odontogram">
  <div class="rec-card-header">
    <span><i class="bi bi-clipboard-check me-2"></i>Findings added today</span>
    <span class="apt-badge rec-badge-indigo" id="todayFindingsCount">{{ $todayFindings->count() }}</span>
  </div>
  <div class="rec-card-body py-2" id="todayFindingsBody">
    @if ($todayFindings->isEmpty())
      <div class="text-secondary small py-2">No findings recorded for this visit yet.</div>
    @else
      <ul class="list-unstyled mb-0">
        @foreach ($todayFindings as $finding)
          <li class="d-flex flex-wrap align-items-center gap-2 border-bottom py-2">
            <span class="legend-dot" style="background:{{ $finding->condition?->color_hex ?? '#999' }}"></span>
            <span class="fw-semibold text-dark">Tooth {{ $finding->tooth_number }}</span>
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
</section>

{{-- 4. Prescription --}}
<section class="rec-card mb-3" data-proc-panel="prescriptions">
  <div class="rec-card-header">
    <span><i class="bi bi-capsule me-2"></i>Prescription</span>
    @unless ($readOnly)
      <span class="rec-card-header-meta">Add one row per medication</span>
    @endunless
  </div>
  <div class="p-0">
    <div class="table-responsive">
      <table class="table rec-table align-middle">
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
                  <button type="button" class="btn btn-link text-danger p-0 text-decoration-none fw-semibold small" data-remove-prescription="{{ $prescription->prescription_id }}">Remove</button>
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
      <form id="prescriptionForm" class="p-3 bg-light border-top">
        <div class="row g-2 align-items-end">
          <div class="col-md-3">
            <label class="form-label small mb-1" for="medication_name">Medication</label>
            <input class="form-control form-control-sm rec-input" id="medication_name" name="medication_name" maxlength="150" required placeholder="e.g. Amoxicillin">
          </div>
          <div class="col-md-2">
            <label class="form-label small mb-1" for="dosage">Dosage</label>
            <input class="form-control form-control-sm rec-input" id="dosage" name="dosage" maxlength="100" placeholder="500 mg">
          </div>
          <div class="col-md-2">
            <label class="form-label small mb-1" for="frequency">Frequency</label>
            <input class="form-control form-control-sm rec-input" id="frequency" name="frequency" maxlength="100" placeholder="TID">
          </div>
          <div class="col-md-2">
            <label class="form-label small mb-1" for="duration">Duration</label>
            <input class="form-control form-control-sm rec-input" id="duration" name="duration" maxlength="100" placeholder="7 days">
          </div>
          <div class="col-md-3">
            <label class="form-label small mb-1" for="instructions">Instructions</label>
            <input class="form-control form-control-sm rec-input" id="instructions" name="instructions" maxlength="500" placeholder="Take after meals">
          </div>
          <div class="col-12 mt-2">
            <button class="btn btn-sm rec-btn-primary" type="submit"><i class="bi bi-plus-lg me-1"></i>Add prescription row</button>
          </div>
        </div>
      </form>
    @endunless
  </div>
</section>

{{-- 5. Lab / scan requests --}}
<section class="rec-card mb-3" data-proc-panel="labs">
  <div class="rec-card-header">
    <span><i class="bi bi-clipboard2-pulse me-2"></i>Lab / Scan request</span>
    @unless ($readOnly)
      <span class="rec-card-header-meta">What the patient needs for the next appointment</span>
    @endunless
  </div>
  <div class="p-0">
    <div class="table-responsive">
      <table class="table rec-table align-middle">
        <thead>
          <tr>
            <th>Request</th>
            <th>Reason / instructions</th>
            @unless ($readOnly)<th class="text-end">Action</th>@endunless
          </tr>
        </thead>
        <tbody id="labRequestRows">
          @forelse ($labRequests as $labRequest)
            <tr data-lab-request-id="{{ $labRequest->lab_request_id }}">
              <td class="fw-semibold">{{ $labRequest->scan_type }}</td>
              <td>{{ $labRequest->reason ?: '—' }}</td>
              @unless ($readOnly)
                <td class="text-end">
                  <button type="button" class="btn btn-link text-danger p-0 text-decoration-none fw-semibold small" data-remove-lab-request="{{ $labRequest->lab_request_id }}">Remove</button>
                </td>
              @endunless
            </tr>
          @empty
            <tr data-empty>
              <td colspan="{{ $readOnly ? 2 : 3 }}" class="text-secondary small">No lab or scan requests for this visit yet.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @unless ($readOnly)
      <form id="labRequestForm" class="p-3 bg-light border-top">
        <div class="row g-2 align-items-end">
          <div class="col-md-4">
            <label class="form-label small mb-1" for="scan_type">Request</label>
            <input class="form-control form-control-sm rec-input" id="scan_type" name="scan_type" maxlength="100" required list="labRequestSuggestions" placeholder="e.g. Panoramic X-ray, CBCT, Blood test">
            <datalist id="labRequestSuggestions">
              <option value="Panoramic X-ray"></option>
              <option value="Periapical X-ray"></option>
              <option value="CBCT scan"></option>
              <option value="Blood test"></option>
              <option value="Biopsy"></option>
            </datalist>
          </div>
          <div class="col-md-8">
            <label class="form-label small mb-1" for="lab_reason">Reason / instructions</label>
            <input class="form-control form-control-sm rec-input" id="lab_reason" name="reason" maxlength="500" placeholder="e.g. Needed before root canal on the next visit">
          </div>
          <div class="col-12 mt-2">
            <button class="btn btn-sm rec-btn-primary" type="submit"><i class="bi bi-plus-lg me-1"></i>Add lab / scan request</button>
          </div>
        </div>
        <div class="small text-secondary mt-2">Free-text request only &mdash; this does not book the scan or check clinic inventory.</div>
      </form>
    @endunless
  </div>
</section>

{{-- 6. Footer --}}
<div class="rec-cta-card mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="small text-secondary">
      @if ($readOnly)
        This procedure has been completed. Billing is now ready for staff.
      @else
        Finish procedure validates diagnosis and clinical notes, then queues the thank-you and recall e-mails.
      @endif
    </div>
    <div class="d-flex flex-wrap gap-2">
      @if ($readOnly)
        <a class="btn rec-btn-primary" href="{{ route('dashboard') }}">Back to dashboard</a>
      @else
        <button type="button" class="btn rec-btn-secondary" id="saveDraftFooter">
          <i class="bi bi-save me-1"></i>Save draft
        </button>
        <button type="button" class="btn rec-btn-primary" id="finishBtn">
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
  labRequestsUrl: @json(route('procedure.lab-requests.store', $appointment)),
  finishUrl: @json(route('procedure.finish', $appointment))
};

(() => {
  const procTabs = document.querySelectorAll('[data-proc-tab]');
  const procPanels = document.querySelectorAll('[data-proc-panel]');
  procTabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const target = tab.dataset.procTab;
      procTabs.forEach((t) => t.classList.toggle('active', t === tab));
      procPanels.forEach((panel) => {
        panel.classList.toggle('d-none', target !== 'all' && panel.dataset.procPanel !== target);
      });
    });
  });
})();
</script>
<script src="{{ asset('js/procedure.js') }}?v={{ filemtime(public_path('js/procedure.js')) }}"></script>
@endpush

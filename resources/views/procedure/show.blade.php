@extends('layouts.app')
@section('title', 'Procedure &mdash; '.$patient->full_name)
@section('page_title', 'Procedure')
@section('page_subtitle', ($appointment->service?->service_name ?? 'Treatment').' · '.$appointment->start_at->format('M j, Y · g:i A'))
@section('page_actions')
  <a class="proc-btn text-decoration-none" href="{{ route('dashboard') }}">← Back to dashboard</a>
@endsection
@push('head')
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
@endpush
@section('content')
@php
  $hp = $patient->healthProfile;
  $allergies = trim((string) ($hp?->allergies ?? ''));
  $medicalConditions = trim((string) ($hp?->medical_conditions ?? ''));
  $currentMedications = trim((string) ($hp?->current_medications ?? ''));
  $toothFactors = \App\Support\NoteTags::parse($appointment->patient_notes);
  $patientNotes = e(preg_replace('/\[TOOTH[^\]]*\]/i', ' ', (string) ($appointment->patient_notes ?? '')));
  $patientNotes = preg_replace('/\[emergency\]/i', '<span class="proc-emerg-pill">Emergency</span>', $patientNotes);
  $isFinished = $appointment->status === 'completed';
  $bloodType = $hp?->blood_type && $hp->blood_type !== 'unknown' ? $hp->blood_type : 'unknown';
  $initials = strtoupper(mb_substr($patient->first_name, 0, 1).mb_substr($patient->last_name, 0, 1));
@endphp

<div class="proc-page">
  {{-- Patient summary card --}}
  <div class="proc-card proc-patient-card">
    <div class="proc-avatar">{{ $initials }}</div>
    <div class="proc-patient-main">
      <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="proc-patient-name">{{ $patient->full_name }}</span>
        @if ($isFinished)
          <span class="proc-status-pill is-done">Completed</span>
        @else
          <span class="proc-status-pill">On going</span>
        @endif
        @if ($readOnly)
          <span class="proc-status-pill is-readonly">Read-only</span>
        @endif
      </div>
      <div class="proc-patient-meta">
        {{ $patient->patient_code }} · {{ $patient->age }} years old · Blood type {{ $bloodType }}
      </div>
    </div>
    <div class="proc-patient-stats">
      <div>
        <div class="proc-k">Allergies</div>
        <div class="proc-v {{ $allergies !== '' ? 'is-alert' : '' }}">{{ $allergies !== '' ? $allergies : 'None recorded' }}</div>
      </div>
      <div>
        <div class="proc-k">Conditions</div>
        <div class="proc-v">{{ $medicalConditions !== '' ? $medicalConditions : 'None recorded' }}</div>
      </div>
      @if ($currentMedications !== '')
        <div>
          <div class="proc-k">Medications</div>
          <div class="proc-v">{{ $currentMedications }}</div>
        </div>
      @endif
      <div>
        <div class="proc-k">Arrived</div>
        <div class="proc-v">
          @if ($visit->created_at)
            {{ $visit->created_at->format('g:i A') }} ·
          @endif
          Visit {{ $visitNumber }} of {{ $totalVisits }}
        </div>
      </div>
    </div>
  </div>

  {{-- Section navigation pills --}}
  <nav class="proc-nav" aria-label="Procedure sections">
    <a href="#notes" class="is-active" data-proc-link="notes">Notes</a>
    <a href="#odonto" data-proc-link="odonto">Odontogram</a>
    <a href="#rx" data-proc-link="rx">Prescription</a>
    <a href="#lab" data-proc-link="lab">Lab / scan</a>
  </nav>

  {{-- Main 2-column workspace --}}
  <div class="proc-layout">
    <div class="proc-main-col">

      {{-- 1. Notes --}}
      <section id="notes" class="proc-card">
        <div class="proc-hd">
          <h2>Notes</h2>
          <span>{{ $readOnly ? 'Read-only' : $appointment->start_at->format('l, M j') }}</span>
        </div>

        <label class="proc-field" for="chief_complaint">
          <span>Chief complaint</span>
          <textarea class="proc-textarea" id="chief_complaint" name="chief_complaint" rows="2" {{ $readOnly ? 'readonly' : '' }} placeholder="Reason for visit or reported symptoms">{{ $visit->chief_complaint }}</textarea>
        </label>

        <div class="proc-g2">
          <label class="proc-field" for="diagnosis">
            <span>Diagnosis</span>
            <textarea class="proc-textarea" id="diagnosis" name="diagnosis" rows="4" {{ $readOnly ? 'readonly' : '' }} placeholder="Clinical diagnosis">{{ $visit->diagnosis }}</textarea>
          </label>
          <label class="proc-field" for="clinical_notes">
            <span>Clinical notes</span>
            <textarea class="proc-textarea" id="clinical_notes" name="clinical_notes" rows="4" {{ $readOnly ? 'readonly' : '' }} placeholder="Procedure performed, materials used, follow-up instructions">{{ $visit->clinical_notes }}</textarea>
          </label>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top" style="border-color:#E3E6EF !important;">
          <div class="small text-secondary" id="notesStatus">
            @if ($readOnly)
              This procedure is read-only.
            @else
              Notes save automatically when you leave a field.
            @endif
          </div>
          @unless ($readOnly)
            <button type="button" class="proc-btn" style="min-height:38px;padding:0 14px;font-size:14px;" id="saveNotesBtn">Save draft</button>
          @endunless
        </div>
      </section>

      {{-- 2. Odontogram (keeps the 3D odontogram as-is) --}}
      <section id="odonto" class="proc-card">
        <div class="proc-hd">
          <h2>Odontogram</h2>
          <span>
            @if ($canEdit)
              Findings are linked to this visit
            @else
              Read-only · Only the assigned dentist can record findings
            @endif
          </span>
        </div>

        <div class="proc-odonto-embed">
          @include('partials.odontogram-chart', [
            'canEdit' => $canEdit,
            'conditions' => $conditions,
            'selected' => $patient->patient_id,
            'visitRecordId' => $visit->visit_record_id,
          ])
        </div>

        <div class="proc-today-findings" id="todayFindingsCard">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 style="font-size:16px;">Findings added today</h2>
            <span class="proc-status-pill" id="todayFindingsCount">{{ $todayFindings->count() }}</span>
          </div>
          <div id="todayFindingsBody">
            @if ($todayFindings->isEmpty())
              <div class="text-secondary small py-1">No findings recorded for this visit yet.</div>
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
        </div>
      </section>

      {{-- 3. Prescription --}}
      <section id="rx" class="proc-card">
        <div class="proc-hd">
          <h2>Prescription</h2>
          <span>One row per medication</span>
        </div>

        <div class="table-responsive">
          <table class="proc-table">
            <thead class="{{ $prescriptions->isEmpty() ? 'd-none' : '' }}" id="prescriptionHead">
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
                  <td colspan="{{ $readOnly ? 5 : 6 }}" class="proc-empty">No prescriptions for this visit yet.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        @unless ($readOnly)
          <form id="prescriptionForm" class="d-flex flex-column gap-3">
            <div class="proc-g5">
              <label class="proc-field" for="medication_name">
                <span>Medication</span>
                <input class="proc-input" id="medication_name" name="medication_name" maxlength="150" required placeholder="e.g. Amoxicillin">
              </label>
              <label class="proc-field" for="dosage">
                <span>Dosage</span>
                <input class="proc-input" id="dosage" name="dosage" maxlength="100" placeholder="500 mg">
              </label>
              <label class="proc-field" for="frequency">
                <span>Frequency</span>
                <input class="proc-input" id="frequency" name="frequency" maxlength="100" placeholder="TID">
              </label>
              <label class="proc-field" for="duration">
                <span>Duration</span>
                <input class="proc-input" id="duration" name="duration" maxlength="100" placeholder="7 days">
              </label>
              <label class="proc-field" for="instructions">
                <span>Instructions</span>
                <input class="proc-input" id="instructions" name="instructions" maxlength="500" placeholder="Take after meals">
              </label>
            </div>
            <div>
              <button class="proc-btn" type="submit">+ Add prescription row</button>
            </div>
          </form>
        @endunless
      </section>

      {{-- 4. Lab / scan request --}}
      <section id="lab" class="proc-card">
        <div class="proc-hd">
          <h2>Lab / scan request</h2>
          <span>What the patient needs next visit</span>
        </div>

        <div class="table-responsive">
          <table class="proc-table">
            <thead class="{{ $labRequests->isEmpty() ? 'd-none' : '' }}">
              <tr>
                <th>Request</th>
                <th>Reason / instructions</th>
                <th>Status</th>
                @unless ($readOnly)<th class="text-end">Action</th>@endunless
              </tr>
            </thead>
            <tbody id="labRequestRows">
              @forelse ($labRequests as $lab)
                <tr data-lab-id="{{ $lab->lab_request_id }}">
                  <td class="fw-semibold">{{ $lab->scan_type }}</td>
                  <td>{{ $lab->reason ?: '—' }}</td>
                  <td>{{ ucfirst((string) ($lab->status ?: 'requested')) }}</td>
                  @unless ($readOnly)
                    <td class="text-end">
                      <button type="button" class="btn btn-link text-danger p-0 text-decoration-none fw-semibold small" data-remove-lab="{{ $lab->lab_request_id }}">Remove</button>
                    </td>
                  @endunless
                </tr>
              @empty
                <tr data-empty>
                  <td colspan="{{ $readOnly ? 3 : 4 }}" class="proc-empty">No lab or scan requests for this visit yet.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        @unless ($readOnly)
          <form id="labRequestForm" class="d-flex flex-column gap-3">
            <div class="proc-lab-grid">
              <label class="proc-field" for="scan_type">
                <span>Request</span>
                <input class="proc-input" id="scan_type" name="scan_type" maxlength="100" required list="labRequestSuggestions" placeholder="e.g. Panoramic X-ray, CBCT">
                <datalist id="labRequestSuggestions">
                  <option value="Panoramic X-ray"></option>
                  <option value="Periapical X-ray"></option>
                  <option value="CBCT scan"></option>
                  <option value="Blood test"></option>
                  <option value="Biopsy"></option>
                </datalist>
              </label>
              <label class="proc-field" for="lab_reason">
                <span>Reason / instructions</span>
                <input class="proc-input" id="lab_reason" name="reason" maxlength="500" placeholder="e.g. Needed before root canal">
              </label>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
              <button class="proc-btn" type="submit">+ Add lab / scan request</button>
              <span style="font-size:14px;color:#5B647A;">Free text only. Does not book the scan.</span>
            </div>
          </form>
        @endunless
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
          @php $isTreatment = $finding->condition?->category === 'treatment'; @endphp
          <li class="d-flex flex-wrap align-items-center gap-2 border-bottom py-2">
            <span class="legend-dot me-0" style="background:{{ $finding->condition?->color_hex ?? '#999' }}"></span>
            <span class="apt-badge {{ $isTreatment ? 'odo-cat-badge-treatment' : 'odo-cat-badge-condition' }}">
              {{ $isTreatment ? 'Treatment' : 'Condition' }}
            </span>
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

    </div>

    {{-- Right Sidebar --}}
    <aside class="proc-aside">
      <div class="proc-card" style="gap:20px;">
        <h2>Today</h2>
        <div>
          <div class="proc-k">Service</div>
          <div class="proc-v">{{ $appointment->service?->service_name ?? '—' }}</div>
        </div>
        <div>
          <div class="proc-k">Time</div>
          <div class="proc-v">
            {{ $appointment->start_at->format('g:i A') }}
            @if ($appointment->service)
              – {{ $appointment->start_at->copy()->addMinutes((int) $appointment->service->duration_minutes)->format('g:i A') }}
            @endif
          </div>
        </div>
        <div>
          <div class="proc-k">Dentist</div>
          <div class="proc-v">{{ $appointment->dentist?->name ?? 'Unassigned' }}</div>
        </div>
        <div>
          <div class="proc-k">Height (cm)</div>
          @if ($readOnly)
            <div class="proc-v">{{ filled($hp?->height_cm) ? $hp->height_cm : '—' }}</div>
          @else
            <input class="proc-input" id="height_cm" name="height_cm" type="number" step="0.01" min="0" max="999.99" value="{{ old('height_cm', $hp?->height_cm) }}" placeholder="e.g. 170">
          @endif
        </div>
        <div>
          <div class="proc-k">Weight (kg)</div>
          @if ($readOnly)
            <div class="proc-v">{{ filled($hp?->weight_kg) ? $hp->weight_kg : '—' }}</div>
          @else
            <input class="proc-input" id="weight_kg" name="weight_kg" type="number" step="0.01" min="0" max="999.99" value="{{ old('weight_kg', $hp?->weight_kg) }}" placeholder="e.g. 65">
          @endif
        </div>
      </div>

      <div class="proc-card {{ $appointment->is_emergency ? 'proc-emerg-card' : '' }}" style="gap:12px;">
        <div class="d-flex align-items-center gap-2">
          <h2 style="{{ $appointment->is_emergency ? 'color:#8E2222;' : '' }}">Patient notes</h2>
          @if ($appointment->is_emergency)
            <span class="proc-emerg-pill">Emergency</span>
          @endif
        </div>
        @if (! empty($toothFactors))
          <div class="small mb-1"><span class="proc-status-pill">Tooth details: {{ \App\Support\NoteTags::describe($toothFactors) }}</span></div>
        @endif
        <div style="font-size:15px;color:#5B647A;">
          {!! nl2br($patientNotes ?: 'No notes provided.') !!}
        </div>
      </div>

      <div class="proc-card" style="gap:12px;">
        <h2>Last visit</h2>
        @if ($lastVisit)
          <div class="proc-v">{{ $lastVisit->visit_date?->format('M j, Y') ?? '—' }} · {{ $lastVisit->dentist?->name ?? 'Dentist' }}</div>
          @if ($lastVisit->appointment_id)
            <div style="font-size:14px;color:#5B647A;">Appointment #{{ $lastVisit->appointment_id }}</div>
          @endif
          <div style="font-size:14px;color:#5B647A;">
            Diagnosis: {{ $lastVisit->diagnosis ?: '—' }}<br>
            Clinical notes: {{ $lastVisit->clinical_notes ?: '—' }}
          </div>
        @else
          <div style="font-size:14px;color:#5B647A;">No previous visit recorded for this patient.</div>
        @endif
      </div>
    </aside>
  </div>
</div>

{{-- Fixed bottom action bar --}}
<div class="proc-footer-bar">
  <span class="proc-footer-hint">
    @if ($readOnly)
      This procedure has been completed. Billing is now ready for staff.
    @else
      Finishing validates diagnosis and clinical notes, then queues the thank-you and recall e-mails.
    @endif
  </span>
  <div class="proc-footer-actions">
    @if ($readOnly)
      <a class="proc-btn proc-btn-pri text-decoration-none" href="{{ route('dashboard') }}">Back to dashboard</a>
    @else
      <button type="button" class="proc-btn" id="saveDraftFooter">Save draft</button>
      <button type="button" class="proc-btn proc-btn-pri" id="finishBtn">Finish procedure</button>
    @endif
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
  labRequestsUrl: @json(route('procedure.lab_requests.store', $appointment)),
  finishUrl: @json(route('procedure.finish', $appointment))
};

(() => {
  const links = document.querySelectorAll('[data-proc-link]');
  links.forEach((link) => {
    link.addEventListener('click', () => {
      links.forEach((el) => el.classList.toggle('is-active', el === link));
    });
  });

  // Show prescription / lab table header dynamically once a row is added
  const observeBody = (tbodyId) => {
    const tbody = document.getElementById(tbodyId);
    const thead = tbody?.previousElementSibling;
    if (!tbody || !thead) return;
    new MutationObserver(() => {
      const hasRows = !!tbody.querySelector('tr:not([data-empty])');
      thead.classList.toggle('d-none', !hasRows);
    }).observe(tbody, { childList: true });
  };
  observeBody('prescriptionRows');
  observeBody('labRequestRows');
})();
</script>
<script src="{{ asset('js/procedure.js') }}?v={{ filemtime(public_path('js/procedure.js')) }}"></script>
@endpush

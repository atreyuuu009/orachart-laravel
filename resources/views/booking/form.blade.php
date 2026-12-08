
@extends('layouts.app')
@section('title', $mode === 'staff' ? 'Create Appointment' : 'Book appointment')
@section('page_title', $mode === 'staff' ? 'Create Appointment' : 'Book an Appointment')
@section('page_subtitle', $mode === 'staff' ? 'Schedule an appointment for a registered patient or walk-in.' : 'Schedule your dental appointment.')
@section('page_actions')
  @if ($mode === 'staff')
    <div class="d-flex align-items-center gap-2">
      <a class="btn btn-outline-secondary bg-white" href="{{ route('appointments.index') }}"><i class="bi bi-arrow-left me-1"></i>Back to Appointments</a>
      <a class="btn btn-outline-secondary bg-white" href="{{ route('calendar') }}">Calendar View</a>
    </div>
  @else
    <a class="btn btn-outline-secondary bg-white" href="{{ route('appointments.mine') }}"><i class="bi bi-arrow-left me-1"></i>Back to Appointments</a>
  @endif
@endsection

@section('content')
@if ($mode === 'staff')
<form method="POST" action="{{ route('booking.staff.store') }}" id="bookingForm">
  @csrf
  <div class="row g-4 align-items-start">
    <div class="col-lg-8 d-flex flex-column gap-3">
      {{-- 1. Patient Information --}}
      <section class="booking-section-card">
        <div class="booking-section-head">
          <span><i class="bi bi-person-vcard me-2"></i>Patient Information</span>
          <span class="booking-step-pill" id="patientModePill">Registered</span>
        </div>
        <div class="card-body p-4">
          <div class="apt-period-seg mb-3" role="group" aria-label="Patient type">
            <input type="radio" class="btn-check" name="patient_mode" id="pmExisting" value="existing" @checked(old('patient_mode', 'existing') === 'existing')>
            <label class="apt-period-btn mb-0" for="pmExisting" data-pm-btn="existing">Registered patient</label>
            <input type="radio" class="btn-check" name="patient_mode" id="pmNew" value="new" @checked(old('patient_mode') === 'new')>
            <label class="apt-period-btn mb-0" for="pmNew" data-pm-btn="new">New / walk-in patient</label>
          </div>

          <div id="existingBox">
            <div class="apt-search-wrap mb-2">
              <i class="bi bi-search"></i>
              <input type="search" id="patientQuickSearch" class="form-control apt-search-input" placeholder="Search registered patient by name, code, or phone…" aria-label="Search registered patient">
            </div>
            <select name="patient_id" id="patientSelect" class="form-select">
              <option value="">Select a patient…</option>
              @foreach ($patients as $p)
                <option value="{{ $p->patient_id }}"
                  data-name="{{ $p->first_name }} {{ $p->last_name }}"
                  data-code="{{ $p->patient_code }}"
                  data-phone="{{ $p->contact_number }}"
                  data-initials="{{ strtoupper(mb_substr($p->first_name, 0, 1).mb_substr($p->last_name, 0, 1)) }}"
                  @selected((string) old('patient_id') === (string) $p->patient_id)>{{ $p->last_name }}, {{ $p->first_name }} — {{ $p->patient_code }} — {{ $p->contact_number }}</option>
              @endforeach
            </select>
            <div class="small text-secondary mt-1 d-none" id="patientSearchEmpty">No matching registered patients. Try another keyword or switch to Walk-in.</div>

            <div id="selectedPatientPreview" class="booking-patient-chip mt-3 d-none">
              <div class="record-avatar" id="previewAvatar">PT</div>
              <div class="min-w-0 flex-fill">
                <div class="fw-semibold text-dark text-truncate" id="previewName">—</div>
                <div class="small text-secondary text-truncate" id="previewMeta">—</div>
              </div>
              <span class="apt-badge apt-badge-confirmed">Registered</span>
            </div>
          </div>

          <div id="newBox" class="d-none">
            <div class="record-section pt-0 border-0 mt-0">
              <div class="record-section-title">Personal details</div>
              <div class="row g-3">
                <div class="col-md-4"><label class="form-label" for="first_name">First name <span class="text-danger">*</span></label><input id="first_name" name="first_name" class="form-control" value="{{ old('first_name') }}"></div>
                <div class="col-md-4"><label class="form-label" for="middle_name">Middle name</label><input id="middle_name" name="middle_name" class="form-control" value="{{ old('middle_name') }}"></div>
                <div class="col-md-4"><label class="form-label" for="last_name">Last name <span class="text-danger">*</span></label><input id="last_name" name="last_name" class="form-control" value="{{ old('last_name') }}"></div>
                <div class="col-md-6"><label class="form-label" for="birth_date">Date of birth <span class="text-danger">*</span></label><input id="birth_date" name="birth_date" type="date" class="form-control" max="{{ today()->toDateString() }}" value="{{ old('birth_date') }}"></div>
                <div class="col-md-6"><label class="form-label" for="sex">Sex</label><select id="sex" name="sex" class="form-select"><option value="">Not specified</option>@foreach (['male', 'female', 'other'] as $s)<option value="{{ $s }}" @selected(old('sex') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
              </div>
            </div>
            <div class="record-section">
              <div class="record-section-title">Contact details</div>
              <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="contact_number">Contact number <span class="text-danger">*</span></label><input id="contact_number" name="contact_number" type="tel" class="form-control" value="{{ old('contact_number') }}" placeholder="09XXXXXXXXX"></div>
                <div class="col-md-6"><label class="form-label" for="email">Email <span class="fw-normal text-secondary">(optional, for confirmations)</span></label><input id="email" name="email" type="email" class="form-control" value="{{ old('email') }}" placeholder="patient@example.com"></div>
              </div>
            </div>
          </div>
        </div>
      </section>

      {{-- 2. Procedure --}}
      <section class="booking-section-card">
        <div class="booking-section-head">
          <span><i class="bi bi-clipboard2-pulse me-2"></i>Procedure &amp; Duration</span>
          <span class="booking-step-pill">Required</span>
        </div>
        <div class="card-body p-4">
          <input type="hidden" name="service_id" id="serviceId" value="{{ old('service_id') }}">
          <button type="button" class="booking-proc-trigger" data-bs-toggle="modal" data-bs-target="#procModal" id="procBtn">
            <span class="d-flex align-items-center gap-3 min-w-0">
              <span class="booking-proc-icon"><i class="bi bi-clipboard2-check"></i></span>
              <span class="min-w-0">
                <span class="d-block fw-semibold text-dark text-truncate" id="procTitle">Select a procedure…</span>
                <span class="d-block small text-secondary" id="procMeta">Browse dental services to set appointment duration &amp; price</span>
              </span>
            </span>
            <span class="btn btn-sm btn-outline-primary flex-none" id="procActionLabel">Browse</span>
          </button>
          @include('booking._duration_factors', ['mode' => $mode])
        </div>
      </section>

      {{-- 3. Schedule --}}
      <section class="booking-section-card booking-section-card--overflow">
        <div class="booking-section-head">
          <span><i class="bi bi-calendar2-check me-2"></i>Dentist &amp; Schedule</span>
          <span class="booking-step-pill">Slot Lock</span>
        </div>
        <div class="card-body p-4">
          @include('booking._picker', ['dentists' => $dentists])
        </div>
      </section>

      {{-- 4. Notes --}}
      <section class="booking-section-card">
        <div class="booking-section-head">
          <span><i class="bi bi-journal-text me-2"></i>Reason &amp; Clinical Notes</span>
          <span class="small fw-normal text-secondary" id="notesCount">0 / 500</span>
        </div>
        <div class="card-body p-4">
          <textarea name="notes" class="form-control" rows="3" maxlength="500" id="notes" placeholder="Describe the patient's concern, symptoms, or front-desk notes…">{{ old('notes') }}</textarea>
          <div class="small text-danger mt-2 d-none" id="urgentHint">Swelling or bleeding can be urgent. Consider ticking the emergency box above.</div>
        </div>
      </section>
    </div>

    {{-- Sticky Summary Sidebar --}}
    <div class="col-lg-4">
      <aside class="booking-section-card booking-summary-sticky">
        <div class="apt-date-header">
          <span><i class="bi bi-receipt-cutoff me-1"></i> Appointment Summary</span>
          <span class="apt-badge apt-badge-confirmed">Confirmed</span>
        </div>
        <div class="card-body p-4">
          <div class="booking-summary-list">
            <div class="booking-summary-row">
              <div class="booking-summary-label">Patient</div>
              <div class="booking-summary-value" id="summaryPatient">Not selected yet</div>
              <div class="booking-summary-sub" id="summaryPatientSub">Choose a registered patient or enter walk-in details</div>
            </div>
            <div class="booking-summary-row">
              <div class="booking-summary-label">Procedure</div>
              <div class="booking-summary-value" id="summaryProc">Not selected yet</div>
              <div class="booking-summary-sub" id="summaryProcSub">Duration and price appear after selection</div>
            </div>
            <div class="booking-summary-row">
              <div class="booking-summary-label">Dentist</div>
              <div class="booking-summary-value" id="summaryDentist">No preference – assign available</div>
            </div>
            <div class="booking-summary-row">
              <div class="booking-summary-label">Date &amp; Time</div>
              <div class="booking-summary-value" id="summaryWhen">Pick a date and available slot</div>
              <div class="mt-1 d-none" id="summaryEmergencyBadge"><span class="apt-badge apt-badge-emergency">Emergency priority</span></div>
            </div>
          </div>

          <div class="small text-secondary bg-light border rounded-3 p-2 mt-3">
            Staff-created appointments are immediately marked <strong>Confirmed</strong> and trigger confirmation &amp; reminder notices.
          </div>

          <div class="d-grid gap-2 mt-3">
            <button class="btn btn-primary py-2" id="submitBtn"><i class="bi bi-check2-circle me-1"></i> Create appointment</button>
            <a class="btn btn-light border" href="{{ route('appointments.index') }}">Cancel</a>
          </div>
        </div>
      </aside>
    </div>
  </div>
</form>
@else
<form method="POST" action="{{ route('booking.store') }}" id="bookingForm" class="card"><div class="card-body p-4">@csrf

  <h5 class="mb-3">Procedure</h5>
  <input type="hidden" name="service_id" id="serviceId" value="{{ old('service_id') }}">
  <button type="button" class="btn btn-outline-primary booking-compact-field text-start mb-1" data-bs-toggle="modal" data-bs-target="#procModal" id="procBtn">Select a procedure…</button>
  <div class="small text-secondary mb-4" id="procMeta"></div>
  @include('booking._duration_factors', ['mode' => $mode])

  <h5 class="mb-3">Schedule</h5>
  @include('booking._picker', ['dentists' => $dentists])

  <div class="mt-4"><label class="form-label">Reason / additional notes</label>
    <textarea name="notes" class="form-control" rows="3" maxlength="500" id="notes" placeholder="Describe your concern or symptoms…">{{ old('notes') }}</textarea>
    <div class="small text-danger d-none" id="urgentHint">Swelling or bleeding can be urgent. Consider ticking the emergency box above.</div></div>

  @php
    $hp = $healthProfile ?? $patient->healthProfile;
    $reportedAllergies = $hp?->reported_allergies ?: $hp?->allergies;
    $reportedConditions = $hp?->reported_medical_conditions ?: $hp?->medical_conditions;
    $reportedMedications = $hp?->reported_current_medications ?: $hp?->current_medications;
    $answerFor = function ($value) {
        if (blank($value)) return '';
        return strtolower(trim((string) $value)) === 'none' ? 'none' : 'details';
    };
    $healthAnswers = [
        'allergies' => old('allergies_answer', $answerFor($reportedAllergies)),
        'medical_conditions' => old('medical_conditions_answer', $answerFor($reportedConditions)),
        'current_medications' => old('current_medications_answer', $answerFor($reportedMedications)),
    ];
    $healthStatus = old('health_status', $requiresInitialHealthForms ? 'changed' : '');
    $healthFieldsVisible = $healthStatus === 'changed';
  @endphp

  <details class="health-review-card border rounded-3 p-3 mt-4" open>
    <summary class="d-flex justify-content-between align-items-center" style="cursor:pointer;list-style:none"><strong>Health &amp; medication review</strong><i class="bi bi-chevron-down"></i></summary>

    @if($requiresInitialHealthForms)
      <p class="small text-secondary mt-2">Please complete your health review before booking your first appointment.</p>
      <input type="hidden" name="health_status" value="changed">
    @else
      <p class="small text-secondary mt-2">
        @if($healthReviewDue)
          Your health forms were last reviewed on {{ $lastHealthReviewAt?->format('M j, Y') ?? 'an unknown date' }}. Please confirm they are still up to date, or update anything that has changed.
        @elseif($lastHealthReviewAt)
          Last reviewed {{ $lastHealthReviewAt->format('M j, Y') }}. You may confirm this is still accurate or update your health forms.
        @endif
      </p>
      <div class="mb-2">
        <div class="form-label fw-semibold">Have your health forms changed?</div>
        <div class="form-check">
          <input class="form-check-input" type="radio" name="health_status" id="healthStatusUnchanged" value="unchanged" @checked($healthStatus === 'unchanged') @required($healthReviewDue)>
          <label class="form-check-label" for="healthStatusUnchanged">No — I reviewed my health forms and they are up to date.</label>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="radio" name="health_status" id="healthStatusChanged" value="changed" @checked($healthStatus === 'changed') @required($healthReviewDue)>
          <label class="form-check-label" for="healthStatusChanged">Yes — my health information has changed. Let me update my forms.</label>
        </div>
        @error('health_status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
      </div>
    @endif

    <div id="healthFormFields" class="{{ $healthFieldsVisible ? '' : 'd-none' }}">
      <div class="mt-2 row g-2">
        <div class="row g-3"><div class="col-12"><h6>Allergies</h6></div>
        @foreach(['allergies'=>'Allergies','medical_conditions'=>'Medical conditions','current_medications'=>'Current medications'] as $field=>$label)
          <div class="col-md-4"><label class="form-label small">{{ $label }} <span class="text-danger">*</span></label><select class="form-select health-answer" data-field="{{ $field }}" name="{{ $field }}_answer" required><option value="">Choose an answer…</option><option value="details" @selected($healthAnswers[$field] === 'details')>Has {{ strtolower($label) }}</option><option value="none" @selected($healthAnswers[$field] === 'none')>None</option></select><textarea name="{{ $field }}" class="form-control mt-2 health-details d-none" rows="2" placeholder="Please specify (required)" disabled>{{ old($field, $field === 'allergies' ? $reportedAllergies : ($field === 'medical_conditions' ? $reportedConditions : $reportedMedications)) }}</textarea>
            @error($field)<div class="text-danger small">{{ $message }}</div>@enderror
          </div>
        @endforeach</div>
        @include('booking._health_intake', ['intake' => $hp?->reported_intake_data ?: $hp?->intake_data ?: []])
      </div>
      <div id="healthChangesPreview" class="alert alert-light border mt-3 d-none" aria-live="polite"><strong>Review your changes</strong><div class="small mt-1" id="healthChangesText"></div></div>
    </div>
  </details>

  @if($isMinor)
  <details class="health-review-card border rounded-3 p-3 mt-4" open>
    <summary class="d-flex justify-content-between align-items-center" style="cursor:pointer;list-style:none"><strong>Parent / guardian consent</strong><i class="bi bi-chevron-down"></i></summary>
    <p class="small text-secondary mt-2">Because {{ $patient->first_name }} is under 18, a parent or legal guardian must consent to the assessment and treatment.</p>
    <div class="row g-2">
      <div class="col-md-6">
        <label class="form-label small">Parent/guardian name <span class="text-danger">*</span></label>
        <input name="guardian_name" class="form-control" value="{{ old('guardian_name', $hp?->guardian_name ?? $patient->guardian_name) }}" required>
        @error('guardian_name')<div class="text-danger small">{{ $message }}</div>@enderror
      </div>
      <div class="col-md-6">
        <label class="form-label small">Relationship <span class="text-danger">*</span></label>
        <input name="guardian_relationship" class="form-control" value="{{ old('guardian_relationship', $hp?->guardian_relationship ?? $patient->guardian_relationship) }}" required>
        @error('guardian_relationship')<div class="text-danger small">{{ $message }}</div>@enderror
      </div>
      <div class="col-12 form-check ms-2">
        <input class="form-check-input" type="checkbox" name="guardian_confirmed" id="guardianConfirmed" value="1" @checked(old('guardian_confirmed')) required>
        <label class="form-check-label" for="guardianConfirmed">I am the parent or legal guardian and I consent to the assessment and treatment of {{ $patient->first_name }}. <span class="text-danger">*</span></label>
        @error('guardian_confirmed')<div class="text-danger small">{{ $message }}</div>@enderror
      </div>
    </div>
  </details>
  @endif

  <div class="d-flex justify-content-end gap-2 mt-4">
    <a class="btn btn-light" href="{{ route('dashboard') }}">Cancel</a>
    <button class="btn btn-primary px-4" id="submitBtn">Request appointment</button>
  </div>
</div></form>
@endif

<div class="modal fade" id="procModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><div><h5 class="modal-title">Select a dental procedure</h5><small class="text-secondary">The appointment length is automatically set by the procedure.</small></div><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="apt-search-wrap mb-3">
      <i class="bi bi-search"></i>
      <input type="search" id="procSearch" class="form-control apt-search-input" placeholder="Search procedures…">
    </div>
    @foreach ($categories as $c)
      <div class="proc-group mb-3"><div class="fw-bold text-primary mb-2">{{ $c->category_name }}</div>
        @foreach ($c->services as $s)
          <label class="proc-option mb-2" data-name="{{ strtolower($s->service_name) }}">
            <input type="radio" name="proc_pick" value="{{ $s->service_id }}" data-name="{{ $s->service_name }}" data-duration="{{ $s->duration_label }}" data-price="{{ $s->price_label }}" data-has-rules="{{ $s->has_duration_rules ? '1' : '0' }}">
            <span class="flex-fill"><strong>{{ $s->service_name }}</strong><br><small class="text-secondary">{{ $s->duration_label }} · {{ $s->price_label }}</small></span>
          </label>
        @endforeach
      </div>
    @endforeach
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" id="procOk" data-bs-dismiss="modal">Select</button></div>
</div></div></div>
@endsection

@push('scripts')

<script>
window.BOOKING = {
    slotsUrl: @json(route('booking.slots')),
    availableDatesUrl: @json(route('booking.available-dates')),
    holdUrl: @json(route('booking.hold')),
    toothSuggestionUrl: @json(route('booking.tooth-suggestion')),
    durationRules: @json($durationRules ?? []),
    exclude: null,
    mode: @json($mode)
};
</script>

<script>
document.addEventListener('invalid', e => {
    const card = e.target.closest('details.health-review-card');
    if (card) card.open = true;
}, true);

const healthFormFields = document.getElementById('healthFormFields');
const healthStatusInputs = document.querySelectorAll('input[name="health_status"]');

const syncHealthAnswer = (select, clear = true) => {
    const details = select.parentElement.querySelector('.health-details');
    if (!details) return;

    const formVisible = !healthFormFields || !healthFormFields.classList.contains('d-none');
    const show = formVisible && select.value === 'details';

    details.classList.toggle('d-none', !show);
    details.disabled = !show;
    details.required = show;
    if (!show && clear) details.value = '';
};

document.querySelectorAll('.health-answer').forEach(select => {
    select.addEventListener('change', () => syncHealthAnswer(select, true));
    syncHealthAnswer(select, false);
});

const syncHealthStatus = () => {
    if (!healthFormFields) return;

    // New patients get a single hidden "changed" input instead of radios, and
    // hidden inputs never report :checked. Fall back to the hidden value so the
    // full health forms stay visible for them.
    const radios = [...healthStatusInputs].filter(input => input.type === 'radio');
    const checked = radios.find(input => input.checked);
    const hidden = [...healthStatusInputs].find(input => input.type === 'hidden');
    const changed = radios.length ? checked?.value === 'changed' : hidden?.value === 'changed';

    healthFormFields.classList.toggle('d-none', !changed);
    healthFormFields.querySelectorAll('input, select, textarea').forEach(el => {
        if (el.classList.contains('health-details')) return;
        el.disabled = !changed;
    });
    healthFormFields.querySelectorAll('.health-answer').forEach(select => syncHealthAnswer(select, false));
};

healthStatusInputs.forEach(input => input.addEventListener('change', syncHealthStatus));
syncHealthStatus();

const hf = document.querySelector('#bookingForm:not([action*="appointments"])');

if (hf) {
    const preview = document.getElementById('healthChangesPreview');
    const out = document.getElementById('healthChangesText');

    const old = @json([
        'allergies' => $mode === 'patient' ? ($patient->healthProfile?->reported_allergies ?: $patient->healthProfile?->allergies ?: '') : '',
        'medical_conditions' => $mode === 'patient' ? ($patient->healthProfile?->reported_medical_conditions ?: $patient->healthProfile?->medical_conditions ?: '') : '',
        'current_medications' => $mode === 'patient' ? ($patient->healthProfile?->reported_current_medications ?: $patient->healthProfile?->current_medications ?: '') : ''
    ]);

    const oldIntake = @json($mode === 'patient' ? ($patient->healthProfile?->reported_intake_data ?: $patient->healthProfile?->intake_data ?: []) : []);

    const labels = {
        allergies: 'Allergies',
        medical_conditions: 'Conditions',
        current_medications: 'Medications'
    };

    const refresh = () => {
        const changes = [];

        Object.entries(labels).forEach(([f, label]) => {
            const sel = hf.elements[f + '_answer'];
            if (!sel || !sel.value) return;

            const next = sel.value === 'none' ? 'None' : hf.elements[f].value.trim();

            if (next !== String(old[f] || '')) {
                changes.push(label + ': ' + (old[f] || 'Blank') + ' → ' + (next || 'Blank'));
            }
        });

        const seen = new Set();

        hf.querySelectorAll('[name^="intake["]').forEach(el => {
            const m = el.name.match(/^intake\[([^\]]+)\]/);
            if (!m) return;

            const key = m[1];
            if (seen.has(key)) return;
            seen.add(key);

            let next;

            if (el.type === 'checkbox') {
                next = [...hf.querySelectorAll('[name="intake[conditions][]"]:checked')]
                    .map(x => x.value)
                    .sort();
            } else {
                next = String(el.value || '').trim();
            }

            let before = oldIntake[key] ?? '';

            if (Array.isArray(before)) before = [...before].sort();

            const a = JSON.stringify(before);
            const b = JSON.stringify(next);

            if (a !== b) {
                const fmt = v => Array.isArray(v)
                    ? (v.join(', ') || 'None')
                    : (String(v || '').trim() || 'Blank');

                changes.push(
                    key.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase()) +
                    ': ' + fmt(before) + ' → ' + fmt(next)
                );
            }
        });

        out.textContent = changes.join(' · ');
        preview.classList.toggle('d-none', !changes.length);
    };

    hf.querySelectorAll('.health-answer,.health-details,[name^="intake["]')
        .forEach(e => {
            e.addEventListener('input', refresh);
            e.addEventListener('change', refresh);
        });
}
</script>

<script defer src="{{ asset('js/booking.js') }}?v={{ filemtime(public_path('js/booking.js')) }}"></script>

@endpush

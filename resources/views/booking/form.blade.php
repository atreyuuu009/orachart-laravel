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
      <section class="booking-section-card">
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

  <div class="alert alert-light border">Booking as <strong>{{ $patient->full_name }}</strong> ({{ $patient->patient_code }}). Bookings need at least {{ $noticeHours }} hours' notice unless marked as an emergency.</div>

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

  <div class="border rounded-3 p-3 mt-4">
    <strong>Health &amp; medication review</strong>
    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="health_changed" id="hChanged" value="1" @checked(old('health_changed'))><label class="form-check-label" for="hChanged">My health condition or medication has changed</label></div>
    <div id="healthBox" class="d-none mt-2 row g-2">
      @php $hp = $patient->healthProfile; @endphp
      <div class="col-md-4"><label class="form-label small">Allergies</label><textarea name="allergies" class="form-control" rows="2">{{ old('allergies', $hp->allergies ?? '') }}</textarea></div>
      <div class="col-md-4"><label class="form-label small">Medical conditions</label><textarea name="medical_conditions" class="form-control" rows="2">{{ old('medical_conditions', $hp->medical_conditions ?? '') }}</textarea></div>
      <div class="col-md-4"><label class="form-label small">Current medications</label><textarea name="current_medications" class="form-control" rows="2">{{ old('current_medications', $hp->current_medications ?? '') }}</textarea></div>
    </div>
    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="health_reviewed" id="hRev" value="1" required><label class="form-check-label" for="hRev">I reviewed my health information and confirm it is up to date.</label></div>
  </div>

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
  <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="procOk" data-bs-dismiss="modal">Select</button></div>
</div></div></div>
@endsection
@push('scripts')
<script>window.BOOKING = {slotsUrl: @json(route('booking.slots')), holdUrl: @json(route('booking.hold')), toothSuggestionUrl: @json(route('booking.tooth-suggestion')), durationRules: @json($durationRules ?? []), exclude: null, mode: @json($mode)};</script>
<script src="{{ asset('js/booking.js') }}?v={{ filemtime(public_path('js/booking.js')) }}"></script>
@endpush

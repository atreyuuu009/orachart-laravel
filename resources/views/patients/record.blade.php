@extends('layouts.app')
@section('title', $patient->full_name.' — Patient Record')
@section('page_title', $patient->full_name)
@section('page_subtitle', 'Patient record · '.$patient->patient_code)
@section('page_actions')
  <a class="btn rec-btn-secondary" href="{{ route('dashboard') }}">
    <i class="bi bi-arrow-left me-1"></i>Back to dashboard
  </a>
@endsection
@section('content')
@php
  $hp = $patient->healthProfile;
  $healthChecklist = [
    'heart_condition' => 'Heart condition',
    'high_blood_pressure' => 'High blood pressure',
    'diabetes' => 'Diabetes',
    'asthma' => 'Asthma',
    'bleeding_disorder' => 'Bleeding disorder',
    'medication_allergy' => 'Medication allergy',
    'pregnancy' => 'Pregnancy',
    'smoking' => 'Smoking',
    'other' => 'Other',
  ];
  $storedChecklist = $hp?->structured_checklist ?? [];
  $selectedChecklist = array_is_list($storedChecklist) ? $storedChecklist : ($storedChecklist['items'] ?? []);
  $selectedChecklist = old('checklist', $selectedChecklist);
  $otherDetails = old('checklist_other', array_is_list($storedChecklist) ? '' : ($storedChecklist['other_details'] ?? ''));
  $plan = $appointment->treatmentPlan;
  $toothFactors = \App\Support\NoteTags::parse($appointment->patient_notes);
  $notes = e(\App\Support\NoteTags::strip($appointment->patient_notes ?? ''));
  $arrivalTime = $appointment->visitRecord?->created_at;
  $bloodType = $hp?->blood_type && $hp->blood_type !== 'unknown' ? $hp->blood_type : 'Unknown';
  $initials = strtoupper(mb_substr($patient->first_name, 0, 1).mb_substr($patient->last_name, 0, 1));
@endphp

{{-- Patient hero strip --}}
<div class="rec-hero-card mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="rec-avatar">{{ $initials }}</div>
      <div>
        <h2 class="rec-hero-name">{{ $patient->full_name }}</h2>
        <div class="rec-meta-chips">
          <span class="rec-meta-chip">{{ $patient->patient_code }}</span>
          <span class="rec-meta-chip">{{ $patient->age }} years old</span>
          @if (filled($patient->sex))
            <span class="rec-meta-chip">{{ ucfirst($patient->sex) }}</span>
          @endif
          <span class="rec-meta-chip">Blood type: {{ $bloodType }}</span>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
      @if ($appointment->isOngoing())
        <span class="apt-badge apt-badge-ongoing">On going</span>
        @if ($arrivalTime)
          <span class="small text-secondary">Arrived {{ $arrivalTime->format('g:i A') }}</span>
        @endif
      @endif
      @if ($canStart && $appointment->isOngoing())
        <form method="POST" action="{{ route('appointments.start', $appointment) }}" class="ms-sm-2">
          @csrf
          <button class="btn btn-sm rec-btn-primary" type="submit">
            <i class="bi bi-play-circle me-1"></i>Start procedure
          </button>
        </form>
      @endif
    </div>
  </div>
</div>

{{-- Clinical safety alert strip --}}
<section class="rec-alert-card mb-3" aria-label="Health alert">
  <div class="rec-alert-head">
    <span class="rec-alert-title">
      <i class="bi bi-exclamation-triangle-fill"></i>
      <span>Health alert &mdash; check before treatment</span>
    </span>
    @if ($hp?->last_reviewed_at)
      <span class="apt-badge rec-badge-reviewed">
        Reviewed {{ $hp->last_reviewed_at->format('M j, Y g:i A') }}
      </span>
    @else
      <span class="apt-badge rec-badge-unreviewed">
        Health profile not reviewed yet
      </span>
    @endif
  </div>
  <div class="rec-alert-grid">
    <div class="rec-alert-cell">
      <div class="rec-alert-label">Allergies</div>
      <div class="rec-alert-value {{ filled($hp?->allergies) ? '' : 'rec-alert-empty' }}">
        {{ $hp?->allergies ?: 'None recorded' }}
      </div>
    </div>
    <div class="rec-alert-cell">
      <div class="rec-alert-label">Medical conditions</div>
      <div class="rec-alert-value {{ filled($hp?->medical_conditions) ? '' : 'rec-alert-empty' }}">
        {{ $hp?->medical_conditions ?: 'None recorded' }}
      </div>
    </div>
    <div class="rec-alert-cell">
      <div class="rec-alert-label">Current medications</div>
      <div class="rec-alert-value {{ filled($hp?->current_medications) ? '' : 'rec-alert-empty' }}">
        {{ $hp?->current_medications ?: 'None recorded' }}
      </div>
    </div>
  </div>
</section>

{{-- Balanced main clinical overview: Visit + Identity on left, Health Profile on right --}}
<div class="row g-3 align-items-start mb-3">
  <div class="col-lg-7 d-flex flex-column gap-3">
    {{-- Today's appointment --}}
    <section class="rec-card">
      <div class="rec-card-header">
        <span><i class="bi bi-calendar-check me-2"></i>Today's appointment</span>
        @if ($plan && $appointment->visit_number)
          <span class="apt-badge rec-badge-indigo">Visit {{ $appointment->visit_number }} of {{ $plan->planned_visits }}</span>
        @else
          <span class="rec-card-header-meta">{{ $appointment->start_at->format('l, M j') }}</span>
        @endif
      </div>
      <div class="rec-card-body">
        <div class="rec-kv-grid">
          <div>
            <div class="rec-kv-label">Service</div>
            <div class="rec-kv-value">{{ $appointment->service?->service_name ?? '—' }}</div>
          </div>
          <div>
            <div class="rec-kv-label">Time</div>
            <div class="rec-kv-value">
              {{ $appointment->start_at->format('g:i A') }}
              @if ($appointment->treatment_end)
                – {{ $appointment->treatment_end->format('g:i A') }}
              @endif
            </div>
          </div>
          <div>
            <div class="rec-kv-label">Dentist</div>
            <div class="rec-kv-value">{{ $appointment->dentist?->name ?? 'Unassigned' }}</div>
          </div>
        </div>

        @if (filled($appointment->patient_notes) || $appointment->is_emergency)
          <div class="rec-callout {{ $appointment->is_emergency ? 'rec-callout-emergency' : '' }}">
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
            <div>{!! nl2br($notes ?: 'No notes provided.') !!}</div>
          </div>
        @endif
      </div>
    </section>

    {{-- Identity & contact --}}
    <section class="rec-card">
      <div class="rec-card-header">
        <span><i class="bi bi-person-vcard me-2"></i>Identity and contact</span>
        <span class="rec-card-header-meta">{{ $patient->patient_code }}</span>
      </div>

      <div class="rec-group">
        <div class="rec-group-title">Personal details</div>
        <div class="rec-kv-grid">
          <div>
            <div class="rec-kv-label">Full name</div>
            <div class="rec-kv-value">{{ trim(collect([$patient->first_name, $patient->middle_name, $patient->last_name])->filter()->join(' ')) ?: '—' }}</div>
          </div>
          <div>
            <div class="rec-kv-label">Date of birth</div>
            <div class="rec-kv-value {{ $patient->birth_date ? '' : 'rec-kv-muted' }}">
              {{ $patient->birth_date?->format('M j, Y') ?? '—' }}
              @if ($patient->age)
                <span class="text-secondary fw-normal">({{ $patient->age }} yrs)</span>
              @endif
            </div>
          </div>
          <div>
            <div class="rec-kv-label">Sex</div>
            <div class="rec-kv-value {{ filled($patient->sex) ? '' : 'rec-kv-muted' }}">{{ filled($patient->sex) ? ucfirst($patient->sex) : '—' }}</div>
          </div>
        </div>
      </div>

      <div class="rec-group">
        <div class="rec-group-title">Contact</div>
        <div class="rec-kv-grid">
          <div>
            <div class="rec-kv-label">Contact number</div>
            <div class="rec-kv-value {{ filled($patient->contact_number) ? '' : 'rec-kv-muted' }}">{{ $patient->contact_number ?: '—' }}</div>
          </div>
          <div>
            <div class="rec-kv-label">Email</div>
            <div class="rec-kv-value {{ filled($patient->email) ? '' : 'rec-kv-muted' }}">{{ $patient->email ?: '—' }}</div>
          </div>
          <div>
            <div class="rec-kv-label">Address</div>
            <div class="rec-kv-value {{ filled($patient->address) ? '' : 'rec-kv-muted' }}">{{ $patient->address ?: '—' }}</div>
          </div>
        </div>
      </div>

      <div class="rec-group">
        <div class="rec-group-title">Emergency, guardian &amp; account</div>
        <div class="rec-kv-grid">
          <div>
            <div class="rec-kv-label">Emergency contact</div>
            <div class="rec-kv-value {{ filled($patient->emergency_contact_name) ? '' : 'rec-kv-muted' }}">
              {{ $patient->emergency_contact_name ?: '—' }}
              @if (filled($patient->emergency_contact_relationship) || filled($patient->emergency_contact_number))
                <div class="small text-secondary fw-normal mt-1">
                  {{ collect([$patient->emergency_contact_relationship, $patient->emergency_contact_number])->filter()->join(' · ') }}
                </div>
              @endif
            </div>
          </div>
          <div>
            <div class="rec-kv-label">Guardian</div>
            <div class="rec-kv-value {{ filled($patient->guardian_name) ? '' : 'rec-kv-muted' }}">
              {{ $patient->guardian_name ?: '—' }}
              @if (filled($patient->guardian_relationship))
                <div class="small text-secondary fw-normal mt-1">{{ $patient->guardian_relationship }}</div>
              @endif
            </div>
          </div>
          <div>
            <div class="rec-kv-label">Linked account</div>
            <div class="rec-kv-value {{ filled($patient->user?->email) ? '' : 'rec-kv-muted' }}">{{ $patient->user?->email ?? '—' }}</div>
          </div>
        </div>
      </div>
    </section>
  </div>

  {{-- Health profile --}}
  <div class="col-lg-5">
    <section class="rec-card">
      <div class="rec-card-header">
        <span><i class="bi bi-heart-pulse me-2"></i>Health profile</span>
        @if ($hp?->last_reviewed_at)
          <span class="rec-card-header-meta">
            Reviewed {{ $hp->last_reviewed_at->format('M j, Y') }}
            @if ($hp->updatedBy) · {{ $hp->updatedBy->name }} @endif
          </span>
        @endif
      </div>
      <div class="rec-card-body small">
        @if ($canEditHealth)
          <form method="POST" action="{{ route('patients.health', $patient) }}">
            @csrf @method('PUT')
            <div class="rec-field-group">
              <div class="rec-group-title">Medical alerts</div>
              <div class="mb-2">
                <label class="form-label small mb-1" for="record-blood-type">Blood type</label>
                <select id="record-blood-type" class="form-select form-select-sm rec-input" name="blood_type">
                  @foreach (['unknown','A+','A-','B+','B-','AB+','AB-','O+','O-'] as $blood)
                    <option value="{{ $blood }}" @selected(old('blood_type', $hp?->blood_type ?? 'unknown') === $blood)>
                      {{ $blood === 'unknown' ? 'Unknown' : $blood }}
                    </option>
                  @endforeach
                </select>
              </div>
              @foreach (['allergies' => 'Allergies', 'medical_conditions' => 'Medical conditions', 'current_medications' => 'Current medications'] as $field => $label)
                <div class="mb-2">
                  <label class="form-label small mb-1" for="record-{{ $field }}">{{ $label }}</label>
                  <textarea id="record-{{ $field }}" class="form-control form-control-sm rec-input" rows="2" name="{{ $field }}" placeholder="None recorded">{{ old($field, $hp?->$field) }}</textarea>
                </div>
              @endforeach
            </div>

            <div class="rec-field-group">
              <div class="rec-group-title">Height and weight</div>
              <div class="row g-2">
                <div class="col-6">
                  <label class="form-label small mb-1" for="record-height-cm">Height (cm)</label>
                  <input id="record-height-cm" type="number" step="0.01" min="0" max="999.99" class="form-control form-control-sm rec-input" name="height_cm" value="{{ old('height_cm', $hp?->height_cm) }}" placeholder="e.g. 170">
                </div>
                <div class="col-6">
                  <label class="form-label small mb-1" for="record-weight-kg">Weight (kg)</label>
                  <input id="record-weight-kg" type="number" step="0.01" min="0" max="999.99" class="form-control form-control-sm rec-input" name="weight_kg" value="{{ old('weight_kg', $hp?->weight_kg) }}" placeholder="e.g. 65">
                </div>
              </div>
            </div>

            <div class="rec-field-group">
              <div class="rec-group-title">Dental history</div>
              <label class="form-label small mb-1" for="record-oral-history">Oral / dental history</label>
              <textarea id="record-oral-history" class="form-control form-control-sm rec-input" rows="2" name="oral_history" placeholder="Previous procedures, sensitivity, or notes">{{ old('oral_history', $hp?->oral_history) }}</textarea>
            </div>

            <div class="rec-field-group">
              <div class="rec-group-title">Screening checklist</div>
              <div class="rec-check-grid">
                @foreach ($healthChecklist as $key => $label)
                  <label class="rec-check-chip" for="record-checklist-{{ $key }}">
                    <input id="record-checklist-{{ $key }}" type="checkbox" name="checklist[]" value="{{ $key }}" @checked(in_array($key, $selectedChecklist, true))>
                    <span>{{ $label }}</span>
                  </label>
                @endforeach
              </div>
              <div id="record-checklist-other-details" class="mt-2 {{ in_array('other', $selectedChecklist, true) ? '' : 'd-none' }}">
                <label for="record-checklist-other-text" class="form-label small mb-1">Please specify other condition</label>
                <input id="record-checklist-other-text" type="text" name="checklist_other" class="form-control form-control-sm rec-input" maxlength="1000" value="{{ $otherDetails }}" placeholder="Describe the condition">
              </div>
            </div>

            <div class="mt-3 pt-2 border-top d-flex justify-content-end">
              <button class="btn btn-sm rec-btn-primary" type="submit">
                <i class="bi bi-check2 me-1"></i>Save health profile
              </button>
            </div>
          </form>
        @else
          <div class="rec-field-group">
            <div class="rec-group-title">Medical alerts</div>
            <div class="mb-2">
              <div class="rec-kv-label">Blood type</div>
              <div class="rec-kv-value">{{ $bloodType }}</div>
            </div>
            @foreach (['allergies' => 'Allergies', 'medical_conditions' => 'Medical conditions', 'current_medications' => 'Current medications'] as $field => $label)
              <div class="mb-2">
                <div class="rec-kv-label">{{ $label }}</div>
                <div class="rec-kv-value {{ filled($hp?->$field) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($hp?->$field ?: '—')) !!}</div>
              </div>
            @endforeach
          </div>
          <div class="rec-field-group">
            <div class="rec-group-title">Height and weight</div>
            <div class="row g-2">
              <div class="col-6">
                <div class="rec-kv-label">Height</div>
                <div class="rec-kv-value {{ filled($hp?->height_cm) ? '' : 'rec-kv-muted' }}">{{ filled($hp?->height_cm) ? $hp->height_cm.' cm' : '—' }}</div>
              </div>
              <div class="col-6">
                <div class="rec-kv-label">Weight</div>
                <div class="rec-kv-value {{ filled($hp?->weight_kg) ? '' : 'rec-kv-muted' }}">{{ filled($hp?->weight_kg) ? $hp->weight_kg.' kg' : '—' }}</div>
              </div>
            </div>
          </div>
          <div class="rec-field-group">
            <div class="rec-group-title">Dental history</div>
            <div class="rec-kv-value {{ filled($hp?->oral_history) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($hp?->oral_history ?: '—')) !!}</div>
          </div>
          <div class="rec-field-group">
            <div class="rec-group-title">Screening checklist</div>
            @if (count($selectedChecklist))
              <div class="d-flex flex-wrap gap-1">
                @foreach ($selectedChecklist as $item)
                  <span class="apt-badge rec-badge-indigo">{{ $healthChecklist[$item] ?? $item }}</span>
                @endforeach
              </div>
            @else
              <span class="rec-kv-muted">None recorded</span>
            @endif
            @if (filled($otherDetails))
              <div class="mt-2 small text-secondary">Other: <span class="text-dark fw-semibold">{{ $otherDetails }}</span></div>
            @endif
          </div>
        @endif
      </div>
    </section>
  </div>
</div>

{{-- Clinical records & odontogram filter bar --}}
<div class="apt-status-bar">
  <div class="apt-status-tabs" role="tablist" aria-label="Clinical history filter">
    <button type="button" class="apt-status-tab active bg-transparent border-0" data-rec-tab="all">
      <span>All clinical records</span>
      <span class="apt-tab-count">{{ $pastRecords->count() + $findings->count() }}</span>
    </button>
    <button type="button" class="apt-status-tab bg-transparent border-0" data-rec-tab="past">
      <span>Past records</span>
      <span class="apt-tab-count">{{ $pastRecords->count() }}</span>
    </button>
    <button type="button" class="apt-status-tab bg-transparent border-0" data-rec-tab="odontogram">
      <span>Odontogram summary</span>
      <span class="apt-tab-count">{{ $findings->count() }}</span>
    </button>
  </div>
</div>

{{-- Past records (excludes the arrival record for this appointment) --}}
<section class="rec-card mb-3" data-rec-panel="past">
  <div class="rec-card-header">
    <span><i class="bi bi-journal-medical me-2"></i>Past records</span>
    <span class="rec-card-header-meta">{{ $pastRecords->count() }} {{ \Illuminate\Support\Str::plural('visit', $pastRecords->count()) }}</span>
  </div>
  @if ($pastRecords->isEmpty())
    <div class="rec-card-body text-secondary small">First visit, no past records.</div>
  @else
    @foreach ($pastRecords as $record)
      <div class="rec-visit-row">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="fw-bold text-dark">{{ $record->visit_date?->format('M j, Y') }}</span>
            @if ($record->appointment_id)
              <span class="apt-badge rec-badge-slate">Appointment #{{ $record->appointment_id }}</span>
            @endif
          </div>
          <span class="small text-secondary fw-medium">{{ $record->dentist?->name ?? 'Dentist' }}</span>
        </div>
        <div class="rec-kv-grid small">
          <div>
            <div class="rec-kv-label">Chief complaint</div>
            <div class="rec-kv-value {{ filled($record->chief_complaint) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($record->chief_complaint ?: '—')) !!}</div>
          </div>
          <div>
            <div class="rec-kv-label">Diagnosis</div>
            <div class="rec-kv-value {{ filled($record->diagnosis) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($record->diagnosis ?: '—')) !!}</div>
          </div>
          <div>
            <div class="rec-kv-label">Clinical notes</div>
            <div class="rec-kv-value {{ filled($record->clinical_notes) ? '' : 'rec-kv-muted' }}">{!! nl2br(e($record->clinical_notes ?: '—')) !!}</div>
          </div>
          <div>
            <div class="rec-kv-label">Blood pressure</div>
            <div class="rec-kv-value {{ filled($record->blood_pressure) ? '' : 'rec-kv-muted' }}">{{ $record->blood_pressure ?: '—' }}</div>
          </div>
          <div>
            <div class="rec-kv-label">Pulse</div>
            <div class="rec-kv-value {{ $record->pulse ? '' : 'rec-kv-muted' }}">{{ $record->pulse ? $record->pulse.' bpm' : '—' }}</div>
          </div>
          <div>
            <div class="rec-kv-label">Last X-ray</div>
            <div class="rec-kv-value {{ $record->last_xray_date ? '' : 'rec-kv-muted' }}">{{ $record->last_xray_date?->format('M j, Y') ?? '—' }}</div>
          </div>
        </div>
        @if ($record->prescriptions->isNotEmpty() || $record->labRequests->isNotEmpty())
          <div class="mt-2 pt-2 border-top d-flex flex-column gap-1 small">
            @foreach ($record->prescriptions as $rx)
              <div>
                <span class="apt-badge rec-badge-indigo me-1">Rx</span>
                <span class="fw-semibold text-dark">{{ $rx->medication_name }}</span>
                <span class="text-secondary">{{ collect([$rx->dosage, $rx->frequency, $rx->duration])->filter()->join(' · ') }}@if($rx->instructions) — {{ $rx->instructions }}@endif</span>
              </div>
            @endforeach
            @foreach ($record->labRequests as $lab)
              <div>
                <span class="apt-badge rec-badge-slate me-1">Lab / Scan</span>
                <span class="fw-semibold text-dark">{{ $lab->scan_type }}</span>
                <span class="text-secondary">· {{ ucfirst($lab->status) }}@if($lab->reason) — {{ $lab->reason }}@endif</span>
              </div>
            @endforeach
          </div>
        @endif
      </div>
    @endforeach
  @endif
</section>

{{-- Read-only odontogram summary --}}
@php
  $odoConditions = $findings->filter(fn ($f) => $f->condition?->category === 'condition');
  $odoTreatments = $findings->filter(fn ($f) => $f->condition?->category === 'treatment');
@endphp
<section class="rec-card mb-3" data-rec-panel="odontogram">
  <div class="rec-card-header">
    <span><i class="bi bi-grid-3x3-gap me-2"></i>Odontogram summary <span class="fw-normal opacity-75">(read-only)</span></span>
    @if (auth()->user()->hasRole('dentist'))
      <a class="rec-card-header-meta text-decoration-none" href="{{ route('odontogram', ['patient' => $patient->patient_id]) }}">
        Open odontogram <i class="bi bi-box-arrow-up-right ms-1"></i>
      </a>
    @endif
  </div>
  @if ($findings->isEmpty())
    <div class="rec-card-body text-secondary small">No recorded odontogram conditions or treatments.</div>
  @else
    <div class="rec-card-body">
      <div class="row g-3">
        <div class="col-md-6">
          <div class="odo-section h-100">
            <div class="odo-section-head odo-section-head-condition">
              <span><i class="bi bi-exclamation-circle me-1"></i>Conditions</span>
              <span class="apt-badge odo-cat-badge-condition">{{ $odoConditions->count() }}</span>
            </div>
            @if ($odoConditions->isEmpty())
              <div class="odo-section-body small text-secondary">No recorded conditions.</div>
            @else
              <div class="table-responsive">
                <table class="table rec-table align-middle">
                  <thead>
                    <tr><th>Tooth</th><th>Surface</th><th>Condition</th></tr>
                  </thead>
                  <tbody>
                    @foreach ($odoConditions as $finding)
                      <tr>
                        <td><span class="apt-badge rec-badge-indigo">Tooth {{ $finding->tooth_number }}</span></td>
                        <td>{{ ucfirst($finding->surface) }}</td>
                        <td>
                          <span class="d-inline-flex align-items-center gap-2">
                            <span class="legend-dot me-0" style="background:{{ $finding->condition?->color_hex ?? '#94a3b8' }}"></span>
                            <span class="fw-medium">{{ $finding->condition?->label ?? '—' }}</span>
                          </span>
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif
          </div>
        </div>
        <div class="col-md-6">
          <div class="odo-section h-100">
            <div class="odo-section-head odo-section-head-treatment">
              <span><i class="bi bi-bandaid me-1"></i>Treatments</span>
              <span class="apt-badge odo-cat-badge-treatment">{{ $odoTreatments->count() }}</span>
            </div>
            @if ($odoTreatments->isEmpty())
              <div class="odo-section-body small text-secondary">No recorded treatments.</div>
            @else
              <div class="table-responsive">
                <table class="table rec-table align-middle">
                  <thead>
                    <tr><th>Tooth</th><th>Surface</th><th>Treatment</th></tr>
                  </thead>
                  <tbody>
                    @foreach ($odoTreatments as $finding)
                      <tr>
                        <td><span class="apt-badge rec-badge-indigo">Tooth {{ $finding->tooth_number }}</span></td>
                        <td>{{ ucfirst($finding->surface) }}</td>
                        <td>
                          <span class="d-inline-flex align-items-center gap-2">
                            <span class="legend-dot me-0" style="background:{{ $finding->condition?->color_hex ?? '#94a3b8' }}"></span>
                            <span class="fw-medium">{{ $finding->condition?->label ?? '—' }}</span>
                          </span>
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif
          </div>
        </div>
      </div>
    </div>
  @endif
</section>

{{-- Start procedure CTA --}}
@if ($canStart && $appointment->isOngoing())
  <div class="rec-cta-card mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div>
        <div class="fw-bold fs-5 text-dark">Ready to treat {{ $patient->first_name }}?</div>
        <div class="small text-secondary">The procedure screen opens with clinical notes, odontogram and prescriptions for this visit.</div>
      </div>
      <form method="POST" action="{{ route('appointments.start', $appointment) }}">
        @csrf
        <button class="btn btn-lg rec-btn-primary px-4" type="submit">
          <i class="bi bi-play-circle me-2"></i>Start procedure
        </button>
      </form>
    </div>
  </div>
@elseif ($canStart)
  <div class="rec-callout mb-4" style="border-color:#d2e0fc;border-left-color:#243b8f;background:#f8faff;color:#1e3a8a;">
    <div class="rec-callout-title"><i class="bi bi-hourglass-split"></i><span>Waiting for arrival</span></div>
    <div>The procedure screen opens after clinic staff marks the patient as arrived.</div>
  </div>
@else
  <div class="rec-callout mb-4" style="border-color:#e2e8f0;border-left-color:#64748b;background:#f8fafc;color:#475569;">
    <div class="rec-callout-title"><i class="bi bi-eye"></i><span>Read-only view</span></div>
    <div>Admin view is read-only. The dentist assigned to this appointment can start the procedure.</div>
  </div>
@endif
@endsection

@push('scripts')
<script>
  const otherChecklist = document.getElementById('record-checklist-other');
  const otherDetails = document.getElementById('record-checklist-other-details');
  const otherText = document.getElementById('record-checklist-other-text');
  if (otherChecklist && otherDetails) {
    const syncOtherDetails = () => {
      otherDetails.classList.toggle('d-none', !otherChecklist.checked);
      if (otherText) otherText.required = otherChecklist.checked;
    };
    otherChecklist.addEventListener('change', syncOtherDetails);
    syncOtherDetails();
  }

  const recTabs = document.querySelectorAll('[data-rec-tab]');
  const recPanels = document.querySelectorAll('[data-rec-panel]');
  recTabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const target = tab.dataset.recTab;
      recTabs.forEach((t) => t.classList.toggle('active', t === tab));
      recPanels.forEach((panel) => {
        panel.classList.toggle('d-none', target !== 'all' && panel.dataset.recPanel !== target);
      });
    });
  });
</script>
@endpush

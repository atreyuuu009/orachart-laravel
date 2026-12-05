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
  $healthChecklist = ['heart_condition'=>'Heart condition','high_blood_pressure'=>'High blood pressure','diabetes'=>'Diabetes','asthma'=>'Asthma','bleeding_disorder'=>'Bleeding disorder','medication_allergy'=>'Medication allergy','pregnancy'=>'Pregnancy','smoking'=>'Smoking','other'=>'Other'];
  $storedChecklist = $hp?->structured_checklist ?? [];
  $selectedChecklist = array_is_list($storedChecklist) ? $storedChecklist : ($storedChecklist['items'] ?? []);
  $selectedChecklist = old('checklist', $selectedChecklist);
  $otherDetails = old('checklist_other', array_is_list($storedChecklist) ? '' : ($storedChecklist['other_details'] ?? ''));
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

{{-- Full chart details, available directly from the arrival screen. --}}
<div class="row g-3 mb-3">
  <div class="col-lg-7"><section class="card h-100">
    <div class="card-header bg-white fw-bold"><i class="bi bi-person-vcard me-2"></i>Identity and contact</div>
    <div class="card-body"><div class="row g-3 small">
      @foreach ([
        'First name' => $patient->first_name, 'Middle name' => $patient->middle_name,
        'Last name' => $patient->last_name, 'Date of birth' => $patient->birth_date?->format('M j, Y'),
        'Age' => $patient->age.' years', 'Sex' => ucfirst($patient->sex ?? ''),
        'Contact number' => $patient->contact_number, 'Email' => $patient->email,
        'Address' => $patient->address, 'Emergency contact' => $patient->emergency_contact_name,
        'Relationship' => $patient->emergency_contact_relationship, 'Emergency phone' => $patient->emergency_contact_number,
        'Guardian' => $patient->guardian_name, 'Guardian relationship' => $patient->guardian_relationship,
        'Linked account' => $patient->user?->email,
      ] as $label => $value)
        <div class="col-sm-6"><div class="text-secondary">{{ $label }}</div><div class="fw-semibold">{{ filled($value) ? $value : '—' }}</div></div>
      @endforeach
    </div></div>
  </section></div>
  <div class="col-lg-5"><section class="card h-100">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-start gap-2"><span><i class="bi bi-heart-pulse me-2"></i>Health profile</span>@if($hp?->last_reviewed_at)<span class="small fw-normal text-secondary text-end">Reviewed {{ $hp->last_reviewed_at->format('M j, Y') }}@if($hp->updatedBy)<br>by {{ $hp->updatedBy->name }}@endif</span>@endif</div>
    <div class="card-body small">
      @if($canEditHealth)
        <form method="POST" action="{{ route('patients.health', $patient) }}">
          @csrf @method('PUT')
          <div class="text-uppercase text-secondary fw-semibold small mb-2">Medical alerts</div>
          <div class="mb-2"><label class="form-label small">Blood type</label><select class="form-select form-select-sm" name="blood_type">@foreach(['unknown','A+','A-','B+','B-','AB+','AB-','O+','O-'] as $blood)<option value="{{ $blood }}" @selected(old('blood_type',$hp?->blood_type ?? 'unknown')===$blood)>{{ $blood === 'unknown' ? 'Unknown' : $blood }}</option>@endforeach</select></div>
          @foreach(['allergies'=>'Allergies','medical_conditions'=>'Medical conditions','current_medications'=>'Current medications'] as $field=>$label)
            <div class="mb-2"><label class="form-label small">{{ $label }}</label><textarea class="form-control form-control-sm" rows="2" name="{{ $field }}">{{ old($field,$hp?->$field) }}</textarea></div>
          @endforeach
          <hr class="my-2">
          <div class="text-uppercase text-secondary fw-semibold small mb-2">Dental history</div>
          <div class="mb-2"><label class="form-label small">Oral / dental history</label><textarea class="form-control form-control-sm" rows="2" name="oral_history">{{ old('oral_history',$hp?->oral_history) }}</textarea></div>
          <hr class="my-2">
          <div class="text-uppercase text-secondary fw-semibold small mb-2">Screening checklist</div>
          <div class="d-flex flex-wrap gap-2">@foreach($healthChecklist as $key=>$label)<label class="form-check form-check-inline small me-1"><input id="record-checklist-{{ $key }}" class="form-check-input" type="checkbox" name="checklist[]" value="{{ $key }}" @checked(in_array($key,$selectedChecklist,true))> <span class="form-check-label">{{ $label }}</span></label>@endforeach</div>
          <div id="record-checklist-other-details" class="mt-2 {{ in_array('other',$selectedChecklist,true)?'':'d-none' }}"><label for="record-checklist-other-text" class="form-label small">Please specify other condition</label><input id="record-checklist-other-text" type="text" name="checklist_other" class="form-control form-control-sm" maxlength="1000" value="{{ $otherDetails }}" placeholder="Describe the condition"></div>
          <button class="btn btn-sm btn-primary mt-3">Save health profile</button>
        </form>
      @else
        <div class="text-secondary">Blood type</div><div class="mb-2">{{ $hp?->blood_type && $hp->blood_type !== 'unknown' ? $hp->blood_type : 'Unknown' }}</div>
        @foreach(['allergies'=>'Allergies','medical_conditions'=>'Medical conditions','current_medications'=>'Current medications'] as $field=>$label)<div class="text-secondary">{{ $label }}</div><div class="mb-2">{!! nl2br(e($hp?->$field ?: '—')) !!}</div>@endforeach
        <div class="text-secondary">Dental history</div><div class="mb-3">{!! nl2br(e($hp?->oral_history ?: '—')) !!}</div>
        <div class="text-secondary">Screening checklist</div><div class="mb-2">{{ count($selectedChecklist) ? collect($selectedChecklist)->map(fn ($item) => $healthChecklist[$item] ?? $item)->join(', ') : 'None recorded' }}</div>
        <div class="text-secondary">Other health details</div><div>{!! nl2br(e($otherDetails ?: '—')) !!}</div>
      @endif
    </div>
  </section></div>
</div>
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
            <div class="col-md-4"><div class="text-secondary fw-semibold">Chief complaint</div><div>{!! nl2br(e($record->chief_complaint ?: '—')) !!}</div></div>
            <div class="col-md-4"><div class="text-secondary fw-semibold">Diagnosis</div><div>{!! nl2br(e($record->diagnosis ?: '—')) !!}</div></div>
            <div class="col-md-4"><div class="text-secondary fw-semibold">Clinical notes</div><div>{!! nl2br(e($record->clinical_notes ?: '—')) !!}</div></div>
            <div class="col-md-4"><div class="text-secondary fw-semibold">Blood pressure</div><div>{{ $record->blood_pressure ?: '—' }}</div></div>
            <div class="col-md-4"><div class="text-secondary fw-semibold">Pulse</div><div>{{ $record->pulse ? $record->pulse.' bpm' : '—' }}</div></div>
            <div class="col-md-4"><div class="text-secondary fw-semibold">Last X-ray</div><div>{{ $record->last_xray_date?->format('M j, Y') ?? '—' }}</div></div>
            @foreach ($record->prescriptions as $rx)
              <div class="col-12"><div class="text-secondary fw-semibold">Prescription</div><div>{{ $rx->medication_name }} {{ $rx->dosage }} · {{ $rx->frequency }} · {{ $rx->duration }}@if($rx->instructions) — {{ $rx->instructions }}@endif</div></div>
            @endforeach
            @foreach ($record->labRequests as $lab)
              <div class="col-12"><div class="text-secondary fw-semibold">Lab / scan</div><div>{{ $lab->scan_type }} · {{ ucfirst($lab->status) }}@if($lab->reason) — {{ $lab->reason }}@endif</div></div>
            @endforeach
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
</script>
@endpush

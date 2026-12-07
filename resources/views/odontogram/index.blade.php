@extends('layouts.app')
@section('title', 'Digital Odontogram')
@section('page_title', 'Digital Odontogram')
@section('page_subtitle', $canEdit ? 'Click a tooth or its FDI label in the 3D chart to record conditions and treatments separately. Drag to rotate, scroll to zoom.' : 'Read-only 3D chart. Only dentists can record conditions and treatments.')
@section('content')
<section class="rec-card mb-3">
  <div class="rec-card-header">
    <span><i class="bi bi-person-lines-fill me-2"></i>Select patient</span>
    <span class="rec-card-header-meta">{{ $patients->count() }} {{ \Illuminate\Support\Str::plural('patient', $patients->count()) }}</span>
  </div>
  <div class="rec-card-body">
    <div class="row g-3 align-items-end">
      <div class="col-md-8 col-lg-6">
        <label class="form-label small mb-1" for="patientSelect">Patient</label>
        <select id="patientSelect" class="form-select rec-input">
          <option value="">Select a patient&hellip;</option>
          @foreach ($patients as $p)
            <option value="{{ $p->patient_id }}" @selected($selected === $p->patient_id)>{{ $p->last_name }}, {{ $p->first_name }} &mdash; {{ $p->patient_code }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4 col-lg-6 text-md-end">
        <div class="small text-secondary"><i class="bi bi-info-circle me-1"></i>Choose a patient to load their 3D chart, conditions, and treatments.</div>
      </div>
    </div>
  </div>
</section>

@include('partials.odontogram-chart', [
  'canEdit' => $canEdit,
  'conditions' => $conditions,
  'selected' => $selected,
  'visitRecordId' => null,
])
@endsection

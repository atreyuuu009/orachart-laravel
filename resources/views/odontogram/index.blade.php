@extends('layouts.app')
@section('title', 'Digital Odontogram')
@section('page_title', 'Digital Odontogram')
@section('page_subtitle', $canEdit ? 'Click a tooth or its FDI label in the 3D chart to record or review findings. Drag to rotate, scroll to zoom.' : 'Read-only 3D chart. Only dentists can record findings.')
@section('content')
<div class="card mb-3">
  <div class="card-body row g-3 align-items-end">
    <div class="col-md-8">
      <label class="form-label" for="patientSelect">Patient</label>
      <select id="patientSelect" class="form-select">
        <option value="">Select a patient&hellip;</option>
        @foreach ($patients as $p)
          <option value="{{ $p->patient_id }}" @selected($selected === $p->patient_id)>{{ $p->last_name }}, {{ $p->first_name }} &mdash; {{ $p->patient_code }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-md-4 text-md-end">
      <div class="small text-secondary">Choose a patient to load their chart.</div>
    </div>
  </div>
</div>

@include('partials.odontogram-chart', [
  'canEdit' => $canEdit,
  'conditions' => $conditions,
  'selected' => $selected,
  'visitRecordId' => null,
])
@endsection

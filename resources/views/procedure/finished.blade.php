@extends('layouts.app')
@section('title', 'Procedure finished')
@section('page_title', 'Procedure finished')
@section('page_subtitle', $appointment->patient->full_name.' &middot; '.$appointment->service?->service_name)
@section('content')
<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="rec-card">
      <div class="rec-card-header">
        <span><i class="bi bi-check2-circle me-2"></i>Procedure summary</span>
        <span class="apt-badge apt-badge-completed">Completed</span>
      </div>
      <div class="rec-card-body text-center p-4 p-lg-5">
        <div class="display-5 text-success mb-3"><i class="bi bi-check-circle-fill"></i></div>
        <h2 class="h3 fw-bold text-dark mb-2">Procedure finished</h2>
        <p class="text-secondary mb-1">
          {{ $appointment->patient->full_name }} &middot; {{ $appointment->service?->service_name }}
        </p>
        <p class="text-secondary small mb-4">
          {{ $appointment->start_at->format('l, F j, Y g:i A') }} &middot; {{ $appointment->dentist?->name }}
        </p>

        <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill mb-4" style="background:#dcfce7;color:#15803d;">
          <i class="bi bi-receipt"></i>
          <span class="fw-semibold small">Billing is now ready for staff</span>
        </div>

        <div class="d-flex flex-wrap justify-content-center gap-2">
          <a class="btn rec-btn-primary" href="{{ route('dashboard') }}">Back to dashboard</a>
          <a class="btn rec-btn-secondary" href="{{ route('procedure.show', $appointment) }}">View procedure (read-only)</a>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

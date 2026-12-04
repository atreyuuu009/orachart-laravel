@extends('layouts.app')
@section('title', 'Procedure finished')
@section('page_title', 'Procedure finished')
@section('page_subtitle', $appointment->patient->full_name.' &middot; '.$appointment->service?->service_name)
@section('content')
<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="card border-success shadow-sm">
      <div class="card-body text-center p-4 p-lg-5">
        <div class="display-5 text-success mb-3"><i class="bi bi-check-circle-fill"></i></div>
        <h2 class="h3 fw-bold mb-2">Procedure finished</h2>
        <p class="text-secondary mb-1">
          {{ $appointment->patient->full_name }} &middot; {{ $appointment->service?->service_name }}
        </p>
        <p class="text-secondary small mb-4">
          {{ $appointment->start_at->format('l, F j, Y g:i A') }} &middot; {{ $appointment->dentist?->name }}
        </p>

        <div class="alert alert-success d-inline-flex align-items-center gap-2 mb-4">
          <i class="bi bi-receipt"></i>
          <span class="fw-semibold">Billing is now ready for staff</span>
        </div>

        <div class="d-flex flex-wrap justify-content-center gap-2">
          <a class="btn btn-primary" href="{{ route('dashboard') }}">Back to dashboard</a>
          <a class="btn btn-outline-primary" href="{{ route('procedure.show', $appointment) }}">View procedure (read-only)</a>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

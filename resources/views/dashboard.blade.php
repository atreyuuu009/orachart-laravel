@extends('layouts.app')
@section('title', 'Dashboard')
@php $isPatient = $user->hasRole('patient'); @endphp
@section('page_title', $isPatient ? 'Home' : 'Dashboard')
@section('page_subtitle', $isPatient ? 'Welcome to Guda & Soriano Dental Clinic' : 'Overview of clinic activities.')
@section('page_actions')
  @if ($isPatient)<a class="btn btn-primary" href="{{ route('booking.create') }}">Book Appointment</a>
  @elseif ($user->hasRole('admin', 'clinic_staff'))<a class="btn btn-primary" href="{{ route('booking.staff') }}">Create Appointment</a>@endif
@endsection
@section('content')
@php
  $appointmentListUrl = $isPatient ? route('appointments.mine') : route('appointments.index');
  $statusUrl = fn ($status) => $isPatient ? null : route('appointments.index', ['status' => $status]);
  $statCards = [
    ['Total', $stats['total'], 'total', 'bi-calendar3', $appointmentListUrl],
    ['Pending', $stats['pending'], 'pending', 'bi-hourglass-split', $statusUrl('pending')],
    ['Confirmed', $stats['confirmed'], 'confirmed', 'bi-calendar-check', $statusUrl('confirmed')],
    ['Completed', $stats['completed'], 'completed', 'bi-check2-circle', $statusUrl('completed')],
    ['Cancelled', $stats['cancelled'], 'cancelled', 'bi-calendar-x', $statusUrl('cancelled')],
  ];
  if ($patientCount !== null) $statCards[] = ['Patients', $patientCount, 'patients', 'bi-people', route('patients.index')];
  if ($needsBillingCount !== null) $statCards[] = ['Needs Billing', $needsBillingCount, 'billing', 'bi-receipt', route('billing.index')];
  if (! $isPatient) $statCards[] = ['Needs Reschedule', $needsReschedule, 'reschedule', 'bi-calendar2-week', route('appointments.index', ['status' => 'needs_reschedule'])];
@endphp
@if($installmentDue)
  <div class="alert {{ $installmentDue->status === 'overdue' ? 'alert-danger' : 'alert-warning' }} d-flex justify-content-between align-items-center flex-wrap gap-2"><span><strong>Installment payment {{ $installmentDue->status === 'overdue' ? 'overdue' : 'due soon' }}:</strong> ₱{{ number_format($installmentDue->amount_due,2) }} due {{ $installmentDue->due_date->format('M j, Y') }}.</span><a class="btn btn-sm btn-primary" href="{{ route('installments.mine') }}">View My Installments</a></div>
@endif
<section class="dashboard-overview" aria-labelledby="appointmentOverviewTitle">
  <div class="dashboard-overview-heading"><h2 class="h5 fw-bold text-dark mb-0" id="appointmentOverviewTitle">Appointment Overview</h2><span class="small text-secondary">Appointment statistics</span></div>
  <div class="dashboard-stat-grid row g-3 mb-4" style="--stat-columns: {{ min(count($statCards), 8) }}">
    @foreach ($statCards as [$label, $value, $tone, $icon, $url])
      <div class="dashboard-stat-column col-6 col-md-3 col-xxl">
      @if ($url)
        <a class="card dashboard-stat-card dashboard-stat-{{ $tone }} h-100 text-decoration-none" href="{{ $url }}" aria-label="{{ $label }}: {{ $value }}">
      @else
        <div class="card dashboard-stat-card dashboard-stat-{{ $tone }} h-100" aria-label="{{ $label }}: {{ $value }}">
      @endif
        <div class="dashboard-stat-label d-flex align-items-center gap-2 fw-semibold text-secondary"><span class="dashboard-stat-icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span><span>{{ $label }}</span></div>
        <div class="stat-value fw-bold fs-3">{{ $value }}</div>
      @if ($url)</a>@else</div>@endif
      </div>
    @endforeach
  </div>

  @if ($needsReschedule > 0)
    <div class="reschedule-notice mb-4" role="status">
      <span class="reschedule-notice-icon"><i class="bi bi-calendar2-week" aria-hidden="true"></i></span>
      <div class="reschedule-notice-copy">
        <strong>{{ $needsReschedule }} {{ $needsReschedule === 1 ? 'Appointment Requires' : 'Appointments Require' }} Rescheduling</strong>
        <span>Appointments affected by clinic closures or schedule adjustments are awaiting resolution.</span>
      </div>
      <a href="{{ route('appointments.index', ['status' => 'needs_reschedule']) }}" class="btn btn-outline-primary btn-sm fw-semibold reschedule-notice-action">Open Reschedule Queue ({{ $needsReschedule }})</a>
    </div>
  @endif
</section>

@if ($ongoingArrivals->isNotEmpty())
  <div class="alert alert-info border-info shadow-sm mb-4">
    <div class="fw-bold mb-2"><i class="bi bi-person-check-fill me-2"></i>Patients waiting for you today</div>
    <div class="d-flex flex-column gap-2">
      @foreach ($ongoingArrivals as $arrival)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <strong>{{ $arrival->patient->full_name }}</strong> has arrived
            ({{ $arrival->visitRecord?->created_at?->format('H:i') ?? $arrival->start_at->format('H:i') }}).
            <span class="text-secondary small">{{ $arrival->service?->service_name }}</span>
          </div>
          <a class="btn btn-sm btn-primary"
             href="{{ route('patients.record', ['patient' => $arrival->patient_id, 'appointment' => $arrival->appointment_id]) }}">
            Open records
          </a>
        </div>
      @endforeach
    </div>
  </div>
@endif

@unless ($isPatient)
  <div class="card mb-4"><div class="card-header bg-white fw-bold">Today's appointments ({{ now()->format('M j') }})</div>
    @include('appointments._table', ['rows' => $today, 'actions' => false, 'empty' => 'No open appointments today.'])</div>
@endunless

@if ($needsBillingCount !== null && $needsBillingCount > 0)
  <div class="card mb-4">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
      <span><i class="bi bi-cash-coin me-2"></i>Needs billing ({{ $needsBillingCount }})</span>
      <a class="small" href="{{ route('billing.index') }}">View all</a>
    </div>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Date</th><th>Patient</th><th>Service</th><th>Dentist</th><th class="text-end"></th></tr></thead>
        <tbody>
          @foreach ($needsBilling as $billable)
            <tr>
              <td class="text-nowrap">{{ $billable->start_at->format('M j, Y') }}</td>
              <td>{{ $billable->patient?->full_name }}</td>
              <td>{{ $billable->service?->service_name }}</td>
              <td>{{ $billable->dentist?->name }}</td>
              <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('billing.show', $billable) }}">Bill</a></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
@endif

<div class="card mb-4"><div class="card-header bg-white fw-bold">{{ $isPatient ? 'Your upcoming appointments' : 'Upcoming appointments' }}</div>
  @include('appointments._table', ['rows' => $upcoming, 'actions' => false, 'empty' => 'Nothing scheduled.'])</div>

<div class="card mb-4"><div class="card-header bg-white fw-bold d-flex justify-content-between">Recent activity
  <a class="small" href="{{ route($isPatient ? 'appointments.mine' : 'appointments.index') }}">View all</a></div>
  @include('appointments._table', ['rows' => $recent, 'actions' => false, 'empty' => 'No appointments yet.'])</div>

@endsection

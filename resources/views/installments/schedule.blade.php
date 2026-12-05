@extends('layouts.app')
@section('title', 'Manage installment schedule')
@section('page_title', 'Manage installment schedule')
@section('page_subtitle', $plan->patient->full_name.' · '.$plan->service->service_name)
@section('page_actions')
  <a class="btn rec-btn-secondary" href="{{ route('installments.index') }}">
    <i class="bi bi-arrow-left me-1"></i>Back
  </a>
@endsection

@section('content')
<div class="rec-hero-card mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h2 class="h5 fw-bold text-dark mb-1">{{ $plan->patient->full_name }} &middot; {{ $plan->service->service_name }}</h2>
      <div class="rec-meta-chips">
        <span class="rec-meta-chip">Remaining balance: ₱{{ number_format($plan->net_amount, 2) }}</span>
        <span class="rec-meta-chip">{{ $plan->number_of_installments }} payments</span>
      </div>
    </div>
    <span class="apt-badge {{ $plan->status === 'active' ? 'apt-badge-ongoing' : 'apt-badge-pending' }}">
      {{ ucfirst($plan->status) }}
    </span>
  </div>
</div>

<div class="rec-callout mb-3" style="border-color:#d2e0fc;border-left-color:#243b8f;background:#f8faff;color:#1e3a8a;">
  <div class="rec-callout-title"><i class="bi bi-info-circle"></i><span>Schedule adjustments</span></div>
  <div>You can move an unpaid due date, split an unpaid amount into two payments, or extend the plan by splitting its last unpaid amount over one additional month. Changes are recorded in the audit log.</div>
</div>

<section class="rec-card mb-3">
  <div class="rec-card-header">
    <span><i class="bi bi-calendar3 me-2"></i>Installment schedule</span>
    <span class="rec-card-header-meta">{{ $plan->payments->count() }} {{ \Illuminate\Support\Str::plural('payment', $plan->payments->count()) }}</span>
  </div>
  <div class="table-responsive">
    <table class="table rec-table align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Due</th>
          <th>Amount</th>
          <th>Status</th>
          <th>Adjust</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($plan->payments as $row)
          @php
            $rowBadge = match ($row->status) {
              'verified' => 'apt-badge-completed',
              'proof_submitted' => 'apt-badge-ongoing',
              'overdue', 'rejected' => 'apt-badge-cancelled',
              default => 'apt-badge-pending',
            };
          @endphp
          <tr>
            <td><span class="apt-badge rec-badge-indigo">Month {{ $row->installment_number }}</span></td>
            <td>{{ $row->due_date->format('M j, Y') }}</td>
            <td>
              <div class="fw-semibold">₱{{ number_format($row->amount_due, 2) }}</div>
              @if ($row->late_fee_amount > 0)
                <div class="small text-danger">Includes ₱{{ number_format($row->late_fee_amount, 2) }} late fee</div>
              @endif
            </td>
            <td><span class="apt-badge {{ $rowBadge }}">{{ str_replace('_', ' ', ucfirst($row->status)) }}</span></td>
            <td>
              @if (in_array($row->status, ['unpaid', 'overdue', 'rejected']))
                <div class="d-flex flex-wrap gap-2">
                  <form method="POST" action="{{ route('installments.schedule.move', $row) }}" class="d-flex gap-1">
                    @csrf
                    <input class="form-control form-control-sm rec-input" type="date" name="due_date" min="{{ today()->toDateString() }}" value="{{ $row->due_date->toDateString() }}" required aria-label="New due date">
                    <button class="btn btn-sm rec-btn-secondary py-1 px-2">Move date</button>
                  </form>
                  <form method="POST" action="{{ route('installments.schedule.split', $row) }}" class="d-flex gap-1">
                    @csrf
                    <input class="form-control form-control-sm rec-input" type="date" name="second_due_date" min="{{ today()->toDateString() }}" value="{{ max(today()->toDateString(), $row->due_date->copy()->addDays(10)->toDateString()) }}" required aria-label="Second payment due date">
                    <button class="btn btn-sm rec-btn-secondary py-1 px-2">Split in two</button>
                  </form>
                </div>
              @else
                <span class="text-secondary">—</span>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>

<form method="POST" action="{{ route('installments.schedule.extend', $plan) }}">
  @csrf
  <button class="btn rec-btn-primary" @disabled(!$plan->payments->contains(fn ($payment) => in_array($payment->status, ['unpaid', 'overdue', 'rejected'])))>
    <i class="bi bi-calendar-plus me-1"></i>Extend plan by one month
  </button>
</form>
@endsection

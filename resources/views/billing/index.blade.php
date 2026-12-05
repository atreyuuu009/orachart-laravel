@extends('layouts.app')

@section('title', 'Billing')
@section('page_title', 'Billing')
@section('page_subtitle', 'Completed procedures waiting for a bill, plus recently issued receipts.')

@section('content')
<div class="card mb-4">
  <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
    <span><i class="bi bi-hourglass-split me-2"></i>Needs billing ({{ $needsBilling->total() }})</span>
    <a class="small" href="{{ route('dashboard') }}">Back to dashboard</a>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th>Date</th>
          <th>Patient</th>
          <th>Service</th>
          <th>Dentist</th>
          <th class="text-end"></th>
        </tr>
      </thead>
      <tbody>
        @forelse ($needsBilling as $appointment)
          <tr>
            <td class="text-nowrap">
              <div class="fw-semibold">{{ $appointment->start_at->format('M j, Y') }}</div>
              <div class="small text-secondary">{{ $appointment->start_at->format('g:i A') }}</div>
            </td>
            <td>
              <div class="fw-semibold">{{ $appointment->patient?->full_name }}</div>
              <div class="small text-secondary">{{ $appointment->patient?->patient_code }}</div>
            </td>
            <td>
              <div>{{ $appointment->service?->service_name }}</div>
              <div class="small text-secondary">{{ $appointment->service?->price_label }}</div>
            </td>
            <td>{{ $appointment->dentist?->name ?? '—' }}</td>
            <td class="text-end">
              <a class="btn btn-sm btn-primary" href="{{ route('billing.show', $appointment) }}"><i class="bi bi-receipt me-1"></i>Bill</a>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="text-center text-secondary py-5">No completed procedures are waiting for a bill.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="mt-3 mb-4">{{ $needsBilling->links('pagination::bootstrap-5') }}</div>

<div class="card">
  <div class="card-header bg-white fw-bold"><i class="bi bi-receipt-cutoff me-2"></i>Recently billed appointments</div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th>Date</th>
          <th>Patient</th>
          <th>Service</th>
          <th class="text-end">Total</th>
          <th class="text-end">Paid</th>
          <th class="text-end">Balance</th>
          <th>Receipt</th>
          <th class="text-end"></th>
        </tr>
      </thead>
      <tbody>
        @forelse ($recentPayments as $payment)
          <tr>
            <td class="text-nowrap">{{ $payment->payment_date?->format('M j, Y') }}</td>
            <td>{{ $payment->patient?->full_name }}</td>
            <td>{{ $payment->appointment?->service?->service_name ?? '—' }}</td>
            <td class="text-end">₱{{ number_format((float) $payment->total_amount, 2) }}</td>
            <td class="text-end">₱{{ number_format((float) $payment->amount_paid, 2) }}</td>
            <td class="text-end {{ $payment->balance_amount > 0 ? 'text-danger fw-semibold' : 'text-success' }}">₱{{ number_format((float) $payment->balance_amount, 2) }}</td>
            <td>{{ $payment->receipt?->receipt_number ?? '—' }}</td>
            <td class="text-end">
              @if ($payment->appointment)
                <a class="btn btn-sm btn-outline-primary" href="{{ route('billing.receipt', $payment->appointment) }}">View receipt</a>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="8" class="text-center text-secondary py-4">No appointments have been billed yet.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection

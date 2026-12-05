@extends('layouts.app')
@section('title', 'My Installments')
@section('page_title', 'My Installments')
@section('page_subtitle', 'Review your installment plans, upcoming due dates, and online GCash payments.')

@section('content')
@forelse ($plans as $plan)
  @php
    $planStatusBadge = match ($plan->status) {
      'completed' => 'apt-badge-completed',
      'active' => 'apt-badge-ongoing',
      'approved' => 'apt-badge-pending',
      default => 'rec-badge-slate',
    };
    $totalPayments = $plan->payments->count();
    $verifiedCount = $plan->payments->where('status', 'verified')->count();
    $progressPct = $totalPayments > 0 ? round(($verifiedCount / $totalPayments) * 100) : 0;
  @endphp

  <section class="rec-card mb-4">
    <div class="rec-card-header">
      <div class="d-flex flex-wrap align-items-center gap-2">
        <span><i class="bi bi-credit-card me-2"></i>{{ $plan->service->service_name }}</span>
        <span class="rec-card-header-meta">&middot; {{ $plan->number_of_installments }} months</span>
      </div>
      <span class="apt-badge {{ $planStatusBadge }}">{{ str_replace('_', ' ', ucfirst($plan->status)) }}</span>
    </div>

    {{-- Top financial summary --}}
    <div class="inst-summary-grid">
      <div class="inst-summary-cell">
        <div class="inst-summary-label">Treatment total</div>
        <div class="inst-summary-value">₱{{ number_format($plan->total_amount, 2) }}</div>
      </div>
      <div class="inst-summary-cell">
        <div class="inst-summary-label">Down payment paid at clinic ({{ number_format($plan->downpayment_percent, 2) }}%)</div>
        <div class="inst-summary-value">₱{{ number_format($plan->downpayment_amount, 2) }}</div>
      </div>
      <div class="inst-summary-cell">
        <div class="inst-summary-label">Remaining balance to pay online</div>
        <div class="inst-summary-value inst-summary-value-accent">₱{{ number_format($plan->net_amount, 2) }}</div>
      </div>
    </div>

    {{-- Progress indicator --}}
    @if ($totalPayments > 0)
      <div class="inst-progress-wrap">
        <div class="d-flex justify-content-between align-items-center small">
          <span class="fw-semibold text-dark">Installment progress</span>
          <span class="text-secondary fw-medium">{{ $verifiedCount }} of {{ $totalPayments }} {{ \Illuminate\Support\Str::plural('payment', $totalPayments) }} verified</span>
        </div>
        <div class="inst-progress-track">
          <div class="inst-progress-fill {{ $progressPct === 100 ? 'is-complete' : '' }}" style="width: {{ $progressPct }}%"></div>
        </div>
      </div>
    @endif

    @if (filled($plan->terms_note))
      <div class="px-3 py-2 border-bottom bg-light small text-secondary">
        <i class="bi bi-journal-text me-1"></i><strong class="text-dark">Clinic note:</strong> {{ $plan->terms_note }}
      </div>
    @endif

    @if ($plan->status === 'approved')
      <div class="p-3">
        <div class="rec-callout mt-0 mb-3" style="border-color:#d2e0fc;border-left-color:#243b8f;background:#f8faff;color:#1e3a8a;">
          <div class="rec-callout-title"><i class="bi bi-info-circle"></i><span>Plan pending finalization</span></div>
          <div>Your clinic is finalizing this older installment plan. Please contact the clinic for the payment schedule.</div>
        </div>
        <div class="table-responsive">
          <table class="table rec-table align-middle">
            <thead><tr><th>#</th><th>Due date</th><th>Amount</th></tr></thead>
            <tbody>
              @foreach ($plan->payments as $row)
                <tr>
                  <td><span class="apt-badge rec-badge-indigo">Month {{ $row->installment_number }}</span></td>
                  <td>{{ $row->due_date->format('M j, Y') }}</td>
                  <td class="fw-semibold">₱{{ number_format($row->amount_due, 2) }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @elseif ($plan->payments->isNotEmpty())
      <div class="table-responsive">
        <table class="table rec-table align-middle">
          <thead>
            <tr>
              <th>#</th>
              <th>Due date</th>
              <th>Amount</th>
              <th>Status</th>
              <th class="text-end">Payment</th>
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
                <td>
                  <div class="inst-primary">{{ $row->due_date->format('M j, Y') }}</div>
                  <div class="inst-sub">{{ $row->due_date->format('l') }}</div>
                </td>
                <td>
                  <div class="inst-primary">₱{{ number_format($row->amount_due, 2) }}</div>
                  @if ($row->late_fee_amount > 0)
                    <div class="inst-sub text-danger">Includes ₱{{ number_format($row->late_fee_amount, 2) }} late fee</div>
                  @endif
                </td>
                <td>
                  <span class="apt-badge {{ $rowBadge }}">{{ str_replace('_', ' ', ucfirst($row->status)) }}</span>
                  @if ($row->rejection_reason)
                    <div class="small text-danger mt-1">{{ $row->rejection_reason }}</div>
                  @endif
                </td>
                <td class="text-end">
                  @if ($plan->status === 'active' && in_array($row->status, ['unpaid', 'overdue', 'rejected']))
                    <button type="button" class="btn btn-sm rec-btn-primary py-1 px-3" data-bs-toggle="modal" data-bs-target="#pay{{ $row->installment_payment_id }}">
                      Pay now
                    </button>

                    <div class="modal fade text-start" id="pay{{ $row->installment_payment_id }}" tabindex="-1" aria-hidden="true">
                      <div class="modal-dialog">
                        <div class="modal-content border-0 shadow">
                          <form method="POST" enctype="multipart/form-data" action="{{ route('installments.pay', $row) }}">
                            @csrf
                            <div class="modal-header border-bottom">
                              <h5 class="modal-title fw-bold">Pay installment {{ $row->installment_number }}</h5>
                              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                              <p class="mb-2">Pay exactly <strong>₱{{ number_format($row->amount_due, 2) }}</strong> through GCash, then upload the receipt screenshot.</p>
                              <div class="inst-qr-box mb-3">
                                <div class="small fw-semibold text-dark mb-2">
                                  {{ \App\Support\Settings::get('gcash_account_name') }} &middot; {{ \App\Support\Settings::get('gcash_account_number') }}
                                </div>
                                @if (\App\Support\Settings::get('gcash_qr_path'))
                                  <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url(\App\Support\Settings::get('gcash_qr_path')) }}" alt="Clinic GCash QR" width="240" height="240" loading="lazy" class="img-fluid rounded" style="max-height:240px;">
                                @else
                                  <div class="alert alert-warning mb-0 small">GCash QR is not configured yet. Please contact the clinic.</div>
                                @endif
                              </div>
                              <div class="mb-3">
                                <label class="form-label small" for="ref{{ $row->installment_payment_id }}">GCash reference number (optional)</label>
                                <input id="ref{{ $row->installment_payment_id }}" class="form-control rec-input" name="reference_number" maxlength="100" placeholder="Enter reference number">
                              </div>
                              <div>
                                <label class="form-label small" for="proofInput{{ $row->installment_payment_id }}">Proof (JPG or PNG; max 5 MB)</label>
                                <input id="proofInput{{ $row->installment_payment_id }}" class="form-control rec-input" name="proof" type="file" accept="image/jpeg,image/png" required>
                              </div>
                            </div>
                            <div class="modal-footer border-top">
                              <button type="button" class="btn rec-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                              <button class="btn rec-btn-primary">Upload proof</button>
                            </div>
                          </form>
                        </div>
                      </div>
                    </div>
                  @elseif ($row->status === 'proof_submitted' && $row->proof_file_path)
                    <button type="button" class="btn btn-sm rec-btn-secondary py-1 px-3" data-bs-toggle="modal" data-bs-target="#proof{{ $row->installment_payment_id }}">
                      View proof
                    </button>

                    <div class="modal fade text-start" id="proof{{ $row->installment_payment_id }}" tabindex="-1" aria-hidden="true">
                      <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content border-0 shadow">
                          <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold">Payment proof &middot; installment {{ $row->installment_number }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                          </div>
                          <div class="modal-body text-center">
                            @if (strtolower(pathinfo($row->proof_file_path, PATHINFO_EXTENSION)) === 'pdf')
                              <iframe src="{{ route('installments.proof', $row) }}" title="Payment proof PDF" style="width:100%;height:70vh;border:0"></iframe>
                            @else
                              <img src="{{ route('installments.proof', $row) }}" alt="Submitted payment proof" width="640" height="480" loading="lazy" class="img-fluid rounded">
                            @endif
                          </div>
                        </div>
                      </div>
                    </div>
                  @else
                    <span class="text-secondary small">—</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
@empty
  <div class="rec-card">
    <div class="rec-card-body text-center py-5">
      <div class="fs-2 text-secondary mb-2"><i class="bi bi-credit-card"></i></div>
      <div class="fw-semibold text-dark mb-1">No installment plans yet</div>
      <div class="text-secondary small">You do not have any installment plans yet. Ask the clinic after your consultation to set one up.</div>
    </div>
  </div>
@endforelse
@endsection

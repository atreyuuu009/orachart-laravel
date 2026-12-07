@extends('layouts.app')
@section('title', 'Installments')
@section('page_title', 'Installments')
@section('page_subtitle', 'Track active payment plans and verify online installment proofs.')
@section('page_actions')
  @if (auth()->user()->hasRole('admin', 'dentist'))
    <a class="btn rec-btn-primary" href="{{ route('installments.create-for-patient') }}">
      <i class="bi bi-plus-lg me-1"></i>Create installment plan
    </a>
  @endif
@endsection

@section('content')
@php
  $canVerifyProofs = auth()->user()->hasRole('admin', 'clinic_staff');
  $defaultTab = auth()->user()->hasRole('clinic_staff') ? 'proofs' : 'plans';
  $activeCount = $plans->where('status', 'active')->count();
  $completedCount = $plans->where('status', 'completed')->count();
@endphp

<div class="apt-toolbar">
  <div class="apt-search-wrap">
    <i class="bi bi-search"></i>
    <input type="search" id="instSearchInput" class="form-control apt-search-input" placeholder="Search patient name, code or treatment" aria-label="Search installment plans">
  </div>

  <div class="apt-period-seg" role="group" aria-label="Plan status filter">
    <button type="button" class="apt-period-btn active" data-inst-status="all">All</button>
    <button type="button" class="apt-period-btn" data-inst-status="active">Active ({{ $activeCount }})</button>
    <button type="button" class="apt-period-btn" data-inst-status="completed">Completed ({{ $completedCount }})</button>
  </div>
</div>

<div class="apt-status-bar">
  <div class="apt-status-tabs" role="tablist" aria-label="Installments sections">
    <button type="button"
            class="apt-status-tab bg-transparent border-0 {{ $defaultTab === 'plans' ? 'active' : '' }}"
            data-inst-tab="plans">
      <span>Plans</span>
      <span class="apt-tab-count">{{ $plans->count() }}</span>
    </button>
    @if ($canVerifyProofs)
      <button type="button"
              class="apt-status-tab bg-transparent border-0 {{ $defaultTab === 'proofs' ? 'active' : '' }}"
              data-inst-tab="proofs">
        <span>Proofs to verify</span>
        <span class="apt-tab-count {{ $proofs->count() > 0 ? 'apt-tab-count-warning' : '' }}">{{ $proofs->count() }}</span>
      </button>
    @endif
  </div>
</div>

{{-- Plans panel --}}
<section class="rec-card {{ $defaultTab === 'plans' ? '' : 'd-none' }}" data-inst-panel="plans">
  <div class="rec-card-header">
    <span><i class="bi bi-credit-card me-2"></i>Installment plans</span>
    <span class="rec-card-header-meta" id="instPlansCount">
      {{ $plans->count() }} {{ \Illuminate\Support\Str::plural('plan', $plans->count()) }}
    </span>
  </div>

  @if ($plans->isEmpty())
    <div class="rec-card-body text-center text-secondary py-5 small">No installment plans yet.</div>
  @else
    <div id="instPlansList">
      @foreach ($plans as $plan)
        @php
          $statusBadge = match ($plan->status) {
            'completed' => 'apt-badge-completed',
            'active' => 'apt-badge-ongoing',
            'approved' => 'apt-badge-pending',
            default => 'rec-badge-slate',
          };
          $searchText = strtolower(trim(($plan->patient?->full_name ?? '').' '.($plan->patient?->patient_code ?? '').' '.($plan->service?->service_name ?? '')));
        @endphp
        <div class="inst-plan-row {{ $plan->status === 'active' ? 'inst-plan-active' : ($plan->status === 'completed' ? 'inst-plan-completed' : '') }}"
             data-inst-row
             data-status="{{ $plan->status }}"
             data-search="{{ $searchText }}">
          <div class="inst-col-patient">
            <div class="inst-primary">{{ $plan->patient->full_name }}</div>
            @if ($plan->patient->patient_code)
              <div class="inst-sub">{{ $plan->patient->patient_code }}</div>
            @endif
          </div>

          <div class="inst-col-treatment">
            <div class="inst-primary">{{ $plan->service->service_name }}</div>
            <div class="inst-sub">Total ₱{{ number_format($plan->total_amount, 2) }}</div>
          </div>

          <div class="inst-col-down">
            <div class="inst-primary">₱{{ number_format($plan->downpayment_amount, 2) }}</div>
            <div class="inst-sub">Down payment ({{ number_format($plan->downpayment_percent, 2) }}%)</div>
          </div>

          <div class="inst-col-balance">
            <div class="inst-primary">₱{{ number_format($plan->net_amount, 2) }}</div>
            <div class="inst-sub">Remaining online balance</div>
          </div>

          <div class="inst-col-term">
            <div class="inst-primary">{{ $plan->number_of_installments }} months</div>
            <div class="inst-sub">Term</div>
          </div>

          <div class="inst-col-actions d-flex flex-wrap align-items-center justify-content-lg-end gap-2">
            <span class="apt-badge {{ $statusBadge }}">{{ ucfirst($plan->status) }}</span>
            @if (auth()->user()->hasRole('admin') && $plan->status === 'active')
              <a class="btn btn-sm rec-btn-secondary py-1 px-2" href="{{ route('installments.schedule', $plan) }}">
                Manage schedule
              </a>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    <div id="instPlansEmptyFilter" class="rec-card-body text-center text-secondary py-5 small d-none">
      No installment plans match your search or filter.
    </div>
  @endif
</section>

{{-- Proofs to verify panel --}}
@if ($canVerifyProofs)
  <section class="{{ $defaultTab === 'proofs' ? '' : 'd-none' }}" data-inst-panel="proofs">
    <div class="rec-callout mb-3" style="border-color:#d2e0fc;border-left-color:#243b8f;background:#f8faff;color:#1e3a8a;">
      <div class="rec-callout-title"><i class="bi bi-info-circle"></i><span>GCash verification checklist</span></div>
      <div>Reconcile each screenshot with the clinic GCash transaction history. Match amount, date and time, sender, and reference number.</div>
    </div>

    <div class="rec-card">
      <div class="rec-card-header">
        <span><i class="bi bi-receipt-cutoff me-2"></i>Proofs awaiting review</span>
        <span class="rec-card-header-meta">{{ $proofs->count() }} {{ \Illuminate\Support\Str::plural('proof', $proofs->count()) }}</span>
      </div>

      @if ($proofs->isEmpty())
        <div class="rec-card-body text-center text-secondary py-5 small">No proofs awaiting review.</div>
      @else
        <div class="table-responsive">
          <table class="table rec-table align-middle">
            <thead>
              <tr>
                <th>Patient</th>
                <th>Treatment</th>
                <th>Month</th>
                <th>Amount</th>
                <th>Reference</th>
                <th>Proof</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($proofs as $row)
                @php
                  $proofSearch = strtolower(trim(($row->plan->patient?->full_name ?? '').' '.($row->plan->patient?->patient_code ?? '').' '.($row->plan->service?->service_name ?? '')));
                @endphp
                <tr data-inst-proof-row data-search="{{ $proofSearch }}">
                  <td>
                    <div class="inst-primary">{{ $row->plan->patient->full_name }}</div>
                    @if ($row->plan->patient->patient_code)
                      <div class="inst-sub">{{ $row->plan->patient->patient_code }}</div>
                    @endif
                  </td>
                  <td>{{ $row->plan->service->service_name }}</td>
                  <td><span class="apt-badge rec-badge-indigo">Month {{ $row->installment_number }}</span></td>
                  <td class="fw-semibold">₱{{ number_format($row->amount_due, 2) }}</td>
                  <td class="text-secondary">{{ $row->reference_number ?: '—' }}</td>
                  <td>
                    <a class="btn btn-sm rec-btn-secondary py-1 px-2" href="{{ route('installments.proof.view', $row) }}" target="_blank" rel="noopener">
                      <i class="bi bi-image me-1"></i>View proof
                    </a>
                  </td>
                  <td class="text-end">
                    <div class="d-inline-flex gap-1">
                      <form method="POST" action="{{ route('installments.verify', $row) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-success rounded-3 fw-semibold">Verify</button>
                      </form>
                      <button type="button" class="btn btn-sm btn-outline-danger rounded-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#reject{{ $row->installment_payment_id }}">Reject</button>
                    </div>

                    <div class="modal fade text-start" id="reject{{ $row->installment_payment_id }}" tabindex="-1" aria-hidden="true">
                      <div class="modal-dialog">
                        <div class="modal-content border-0 shadow">
                          <form method="POST" action="{{ route('installments.proof.reject', $row) }}">
                            @csrf
                            <div class="modal-header border-bottom">
                              <h5 class="modal-title fw-bold">Reject payment proof</h5>
                              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                              <label class="form-label small" for="rejectReason{{ $row->installment_payment_id }}">Reason required</label>
                              <textarea id="rejectReason{{ $row->installment_payment_id }}" name="reason" class="form-control rec-input" rows="3" required maxlength="500" placeholder="Explain why the proof could not be verified"></textarea>
                            </div>
                            <div class="modal-footer border-top">
                              <button type="button" class="btn rec-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                              <button class="btn btn-danger rounded-3 fw-semibold">Reject proof</button>
                            </div>
                          </form>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </section>
@endif
@endsection

@push('scripts')
<script>
(() => {
  const tabs = document.querySelectorAll('[data-inst-tab]');
  const panels = document.querySelectorAll('[data-inst-panel]');
  const statusBtns = document.querySelectorAll('[data-inst-status]');
  const searchInput = document.getElementById('instSearchInput');
  const planRows = document.querySelectorAll('[data-inst-row]');
  const proofRows = document.querySelectorAll('[data-inst-proof-row]');
  const emptyFilter = document.getElementById('instPlansEmptyFilter');
  const countLabel = document.getElementById('instPlansCount');
  let activeStatus = 'all';

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const target = tab.dataset.instTab;
      tabs.forEach((t) => t.classList.toggle('active', t === tab));
      panels.forEach((panel) => panel.classList.toggle('d-none', panel.dataset.instPanel !== target));
    });
  });

  function applyFilters() {
    const q = (searchInput?.value || '').trim().toLowerCase();
    let visiblePlans = 0;

    planRows.forEach((row) => {
      const matchesStatus = activeStatus === 'all' || row.dataset.status === activeStatus;
      const matchesQuery = !q || (row.dataset.search || '').includes(q);
      const show = matchesStatus && matchesQuery;
      row.classList.toggle('d-none', !show);
      if (show) visiblePlans++;
    });

    if (emptyFilter) emptyFilter.classList.toggle('d-none', visiblePlans > 0 || planRows.length === 0);
    if (countLabel) countLabel.textContent = `${visiblePlans} ${visiblePlans === 1 ? 'plan' : 'plans'}`;

    proofRows.forEach((row) => {
      const matchesQuery = !q || (row.dataset.search || '').includes(q);
      row.classList.toggle('d-none', !matchesQuery);
    });
  }

  statusBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeStatus = btn.dataset.instStatus;
      statusBtns.forEach((b) => b.classList.toggle('active', b === btn));
      applyFilters();
    });
  });

  if (searchInput) {
    searchInput.addEventListener('input', applyFilters);
  }
})();
</script>
@endpush

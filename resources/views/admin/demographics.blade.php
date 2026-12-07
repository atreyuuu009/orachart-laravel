@extends('layouts.app')
@section('title', 'Patient Demographics')
@section('page_title', 'Patient Demographics')
@section('page_subtitle', 'Appointment performance and patient recall')

@section('content')
<div id="demographics-dashboard" data-endpoint="{{ route('admin.demographics.data') }}" data-recall-url="{{ url('/admin/demographics/recall') }}" class="analytics-dashboard">
  <div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label" for="range">Period</label><select id="range" class="form-select"><option value="last7">Last 7 days</option><option value="this_month" selected>This month</option><option value="last_month">Last month</option><option value="this_year">This year</option><option value="custom">Custom</option></select></div>
    <div class="col-md-3"><label class="form-label" for="type">Patient type</label><select id="type" class="form-select"><option value="all">All</option><option value="online">Registered online account</option><option value="walkin">Walk-in</option></select></div>
    <div class="col-md-2"><button id="apply" class="btn btn-primary w-100">Apply filters</button></div>
    <div class="col-md-3 d-none" id="custom-start-wrap"><label class="form-label" for="custom-start">From</label><input id="custom-start" class="form-control" type="date"></div>
    <div class="col-md-3 d-none" id="custom-end-wrap"><label class="form-label" for="custom-end">To</label><input id="custom-end" class="form-control" type="date"></div>
    <div class="col-md-4 d-flex justify-content-md-end align-items-center"><div class="text-md-end" aria-live="polite"><div class="small text-secondary">Showing</div><div class="fw-semibold" id="filter-summary">All patient types · This month</div></div></div>
  </div></div>

  @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
  @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <div class="alert alert-danger d-none" id="error" role="alert"></div>

  <div class="row g-3" id="kpis" aria-live="polite"></div>

  <div class="row g-3 mt-1">
    <div class="col-lg-6"><section class="card h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-start gap-3 mb-3"><div><h2 class="h5 mb-1">Appointments + completion</h2><div id="appointment-summary" class="text-secondary small"></div></div><div id="appointment-trend" class="small text-nowrap"></div></div>
      <div class="chart-wrap"><canvas id="appointments-chart" role="img" aria-label="Weekly appointments with completed appointments shown as the filled portion"></canvas></div>
    </div></section></div>
    <div class="col-lg-6"><section class="card h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-start gap-3 mb-3"><div><h2 class="h5 mb-1">No-show + cancellation</h2><div id="outcome-summary" class="text-secondary small"></div></div><div class="small text-secondary text-end">Changes vs previous period</div></div>
      <div class="chart-wrap"><canvas id="outcomes-chart" role="img" aria-label="Monthly stacked appointment outcomes: completed, no-show, cancelled, and upcoming"></canvas></div>
      <p class="small text-secondary mb-0 mt-2">Declined requests with a rejection reason are excluded from cancellation counts.</p>
    </div></section></div>
  </div>

  <section class="card mt-3"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-3"><div><h2 class="h5 mb-1">Recall due</h2><div id="recall-summary" class="text-secondary small"></div></div><span class="badge text-bg-warning" id="recall-priority"></span></div>
    <div class="row g-3 align-items-center"><div class="col-lg-8"><div class="chart-wrap recall-chart-wrap"><canvas id="recall-chart" role="img" aria-label="Patients overdue for recall by time since last visit"></canvas></div></div>
      <div class="col-lg-4"><div class="recall-breakdown"><h3 class="h6 text-secondary mb-3">Overdue by time away</h3><div class="recall-breakdown-row"><span><i class="recall-dot recall-dot-blue"></i>6–9 months</span><strong id="recall-count-6-9">0</strong></div><div class="recall-breakdown-row"><span><i class="recall-dot recall-dot-amber"></i>9–12 months</span><strong id="recall-count-9-12">0</strong></div><div class="recall-breakdown-row"><span><i class="recall-dot recall-dot-red"></i>12+ months</span><strong id="recall-count-12-plus">0</strong></div><p class="small text-secondary mt-3 mb-0">Patients overdue the longest should be contacted first.</p></div></div>
    </div>
    <details class="recall-patient-list mt-3"><summary class="recall-dropdown-toggle" id="recall-patients-toggle"><span>View overdue patients</span><span class="recall-dropdown-count"></span></summary><div class="table-responsive mt-3"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden">Patients overdue for recall and e-mail action</caption><thead><tr><th scope="col">Patient</th><th scope="col">Last visit</th><th scope="col">Contact</th><th scope="col" class="text-end">Action</th></tr></thead><tbody id="recall-patients"></tbody></table><p id="recall-empty" class="text-secondary small mb-0 d-none">No patients currently meet the recall threshold.</p><p class="text-secondary small mb-0 mt-2">Showing up to 100 patients. Patients without an e-mail address need a phone call.</p></div></details>
  </div></section>

  <div class="row g-3 mt-1"><div class="col-12"><section class="card"><div class="card-body"><h2 class="h5">New patients by month</h2><div class="chart-wrap"><canvas id="new-chart" role="img" aria-label="New patients by month, split into online and walk-in"></canvas></div></div></section></div></div>

  <details class="card mt-3"><summary class="card-header">How these numbers are calculated</summary><div class="card-body">Appointment trends follow the selected period and patient filters. Superseded rescheduled records and declined requests with a rejection reason are excluded. No-show and cancellation rates use eligible appointments in the selected period. Recall is based on each patient's last recorded visit and the clinic's configured recall interval.</div></details>
</div>
@endsection

@push('styles')<style>
.chart-wrap{position:relative;height:270px}.recall-chart-wrap{height:220px}
.analytics-kpi{height:100%}.analytics-kpi .h3{font-variant-numeric:tabular-nums}
#recall-patients form{display:inline-block}
.recall-patient-list summary{cursor:pointer;list-style:none}.recall-patient-list summary::-webkit-details-marker{display:none}
.recall-dropdown-toggle{display:flex;align-items:center;justify-content:space-between;gap:1rem;width:min(100%,360px);min-height:42px;padding:.5rem .85rem;border:1px solid var(--bs-border-color);border-radius:var(--bs-border-radius);background:var(--bs-body-bg);color:var(--bs-body-color)}
.recall-dropdown-toggle::after{content:"";width:.55rem;height:.55rem;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg) translateY(-2px);transition:transform .15s ease}.recall-patient-list[open] .recall-dropdown-toggle::after{transform:rotate(225deg) translate(-2px,-1px)}
.recall-breakdown{max-width:380px;margin-left:auto}.recall-breakdown-row{display:flex;justify-content:space-between;align-items:center;padding:.65rem 0;border-bottom:1px solid var(--bs-border-color);font-size:.95rem}.recall-breakdown-row strong{font-size:1.1rem;font-variant-numeric:tabular-nums}.recall-dot{display:inline-block;width:.65rem;height:.65rem;border-radius:50%;margin-right:.55rem}.recall-dot-blue{background:#79bce8}.recall-dot-amber{background:#ef9b20}.recall-dot-red{background:#cf5964}
</style>@endpush
@push('scripts')<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script><script src="{{ asset('js/demographics.js') }}"></script>@endpush

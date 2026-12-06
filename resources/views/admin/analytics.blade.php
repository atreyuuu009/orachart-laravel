@extends('layouts.app')
@section('title', 'Patient Demographics')
@section('page_title', 'Patient Demographics')
@section('page_subtitle', 'Active period: '.$filters['period_label'].' · Last updated '.$generated_at)
@section('page_actions')
  <a class="btn btn-outline-primary text-nowrap" href="{{ route('admin.analytics.export', request()->query()) }}">
    <i class="bi bi-download"></i> Export CSV
  </a>
@endsection

@php
  $allQuery = request()->query();
  $periodChipQuery = $allQuery;
  unset($periodChipQuery['period'], $periodChipQuery['from'], $periodChipQuery['to']);
  $dentistChipQuery = $allQuery;
  unset($dentistChipQuery['dentist']);
  $typeChipQuery = $allQuery;
  unset($typeChipQuery['type']);
  $ageN = array_sum($charts['age']['online']) + array_sum($charts['age']['walkin']);
  $monthCount = count($charts['months']['labels']);
@endphp

@push('head')
  <link href="{{ asset('css/analytics.css') }}?v={{ filemtime(public_path('css/analytics.css')) }}" rel="stylesheet">
@endpush

@section('content')
  @if ($error)
    <div class="alert alert-danger" role="alert">
      <strong>Analytics unavailable.</strong> {{ $error }}
    </div>
  @endif

  {{-- ------------------------------------------------------------ filters --}}
  <form method="GET" action="{{ route('admin.analytics') }}" class="card analytics-filter mb-3" id="analyticsFilters">
    <div class="card-body">
      <div class="row g-3 align-items-end">
        <div class="col-12 col-md-6 col-lg-3">
          <label class="form-label" for="period">Period</label>
          <select class="form-select" id="period" name="period">
            @foreach ([
              'this_month' => 'This month',
              'last_3_months' => 'Last 3 months',
              'last_12_months' => 'Last 12 months',
              'all_time' => 'All time',
              'custom' => 'Custom range',
            ] as $value => $label)
              <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </div>

        <div class="col-12 col-md-6 col-lg-3">
          <label class="form-label" for="dentist" title="Patients with an appointment or visit with this dentist in the selected period.">Dentist</label>
          <select class="form-select" id="dentist" name="dentist">
            <option value="all">All dentists</option>
            @foreach ($dentists as $dentist)
              <option value="{{ $dentist['id'] }}" @selected($filters['dentist_id'] === $dentist['id'])>{{ $dentist['name'] }}</option>
            @endforeach
          </select>
        </div>

        <div class="col-12 col-md-6 col-lg-3">
          <label class="form-label" for="type">Patient type</label>
          <select class="form-select" id="type" name="type">
            <option value="all" @selected($filters['type'] === 'all')>All patients</option>
            <option value="online" @selected($filters['type'] === 'online')>Online</option>
            <option value="walkin" @selected($filters['type'] === 'walkin')>Walk-in</option>
          </select>
        </div>

        <div class="col-12 col-lg-auto ms-lg-auto d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-funnel"></i> Apply filters
          </button>
          <a href="{{ route('admin.analytics') }}" class="btn btn-outline-secondary">Reset</a>
        </div>

        <div class="col-12">
          <div class="row g-3" id="customDates" @if ($filters['period'] !== 'custom') hidden @endif>
            <div class="col-12 col-md-3">
              <label class="form-label" for="from">From</label>
              <input type="date" class="form-control" id="from" name="from"
                value="{{ $filters['custom_from'] ?? '' }}" max="{{ now()->toDateString() }}">
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label" for="to">To</label>
              <input type="date" class="form-control" id="to" name="to"
                value="{{ $filters['custom_to'] ?? '' }}" max="{{ now()->toDateString() }}">
            </div>
          </div>
        </div>
      </div>
    </div>
  </form>

  {{-- --------------------------------------------------------- filter chips --}}
  <div class="filter-chips mb-3" aria-label="Active filters">
    <a class="filter-chip" href="{{ route('admin.analytics', $periodChipQuery) }}" title="Remove period filter">
      Period: {{ $filters['period_label'] }} <span aria-hidden="true">&times;</span><span class="visually-hidden"> (remove)</span>
    </a>
    @if ($filters['dentist_id'])
      <a class="filter-chip" href="{{ route('admin.analytics', $dentistChipQuery) }}" title="Remove dentist filter">
        Dentist: {{ $filters['dentist_label'] }} <span aria-hidden="true">&times;</span><span class="visually-hidden"> (remove)</span>
      </a>
    @endif
    @if ($filters['type'] !== 'all')
      <a class="filter-chip" href="{{ route('admin.analytics', $typeChipQuery) }}" title="Remove patient type filter">
        Type: {{ $filters['type_label'] }} <span aria-hidden="true">&times;</span><span class="visually-hidden"> (remove)</span>
      </a>
    @endif
    @if ($filters['dentist_id'] === null && $filters['type'] === 'all')
      <span class="analytics-muted small">All dentists · All patients</span>
    @endif
  </div>

  {{-- ------------------------------------------------------------ KPI cards --}}
  <div class="row row-cols-2 row-cols-md-4 g-3 mb-4">
    @foreach ($kpis as $kpi)
      <div class="col">
        <div class="card kpi-card h-100">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div class="kpi-label">{{ $kpi['label'] }}</div>
              <button type="button" class="kpi-info" data-bs-toggle="tooltip" data-bs-placement="top"
                title="{{ $kpi['definition'] }}{{ $kpi['note'] ? ' '.$kpi['note'] : '' }}"
                aria-label="About {{ $kpi['label'] }}: {{ $kpi['definition'] }}{{ $kpi['note'] ? ' '.$kpi['note'] : '' }}">i</button>
            </div>
            <div class="kpi-value">{{ $kpi['display'] }}</div>
            @if ($kpi['delta'] === null)
              <div class="kpi-delta"><span class="analytics-muted">—</span></div>
            @else
              <div class="kpi-delta">
                @if ($kpi['delta'] > 0)
                  <span class="delta-arrow" aria-hidden="true">&#9650;</span> +{{ number_format(abs($kpi['delta']), $kpi['decimals']) }}
                @elseif ($kpi['delta'] < 0)
                  <span class="delta-arrow" aria-hidden="true">&#9660;</span> &minus;{{ number_format(abs($kpi['delta']), $kpi['decimals']) }}
                @else
                  0
                @endif
                <span class="analytics-muted">vs previous period</span>
              </div>
            @endif
          </div>
        </div>
      </div>
    @endforeach
  </div>

  {{-- --------------------------------------------------------------- charts --}}
  <div class="analytics-charts">
    {{-- Age groups --}}
    <section class="card chart-card" aria-labelledby="ageChartTitle">
      <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
        <h2 class="h6 mb-0" id="ageChartTitle">Patients by age group</h2>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-table-toggle="age" aria-expanded="false" aria-controls="age-table">Show table</button>
      </div>
      <div class="card-body">
        <div class="chart-legend">
          <span class="legend-item"><span class="legend-swatch" style="background:#243b8f"></span>Online</span>
          <span class="legend-item"><span class="legend-swatch" style="background:#5fa8d3"></span>Walk-in</span>
        </div>
        <div class="chart-wrap">
          <canvas id="ageChart" role="img" aria-label="Grouped bar chart of patients by age group, split into Online and Walk-in."></canvas>
          @if (! $has_cohort)
            <div class="chart-empty">No patients in this period</div>
          @endif
          <div class="chart-skeleton" aria-hidden="true"></div>
        </div>
        <p class="chart-note analytics-muted small mb-0">Age at {{ $filters['range_end']->format('M j, Y') }} · N = {{ $ageN }} patients with a recorded birth date.</p>
      </div>
      <div class="data-table" id="age-table" hidden>
        <table class="table table-sm align-middle mb-0">
          <caption class="visually-hidden">Patients by age group and patient type</caption>
          <thead><tr><th scope="col">Age group</th><th scope="col" class="text-end">Online</th><th scope="col" class="text-end">Walk-in</th><th scope="col" class="text-end">Total</th></tr></thead>
          <tbody>
            @foreach ($charts['age']['labels'] as $i => $label)
              @php $online = $charts['age']['online'][$i]; $walkin = $charts['age']['walkin'][$i]; @endphp
              <tr><th scope="row">{{ $label }}</th><td class="text-end">{{ $online }}</td><td class="text-end">{{ $walkin }}</td><td class="text-end">{{ $online + $walkin }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>

    {{-- Sex --}}
    <section class="card chart-card" aria-labelledby="sexChartTitle">
      <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
        <h2 class="h6 mb-0" id="sexChartTitle">Sex distribution</h2>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-table-toggle="sex" aria-expanded="false" aria-controls="sex-table">Show table</button>
      </div>
      <div class="card-body">
        <div class="chart-legend">
          <span class="legend-item"><span class="legend-swatch" style="background:#243b8f"></span>Male</span>
          <span class="legend-item"><span class="legend-swatch" style="background:#b5487a"></span>Female</span>
          <span class="legend-item"><span class="legend-swatch" style="background:#7a86b8"></span>Other</span>
          <span class="legend-item"><span class="legend-swatch" style="background:#adb5bd"></span>Not specified</span>
        </div>
        <div class="chart-wrap chart-wrap--donut">
          <canvas id="sexChart" role="img" aria-label="Doughnut chart of patients by sex. Total patients are shown in the centre."></canvas>
          @if (! $has_cohort)
            <div class="chart-empty">No patients in this period</div>
          @endif
          <div class="chart-skeleton" aria-hidden="true"></div>
        </div>
        <p class="chart-note analytics-muted small mb-0">N = {{ $charts['sex']['total'] }} patients. “Not specified” means the sex field is empty.</p>
      </div>
      <div class="data-table" id="sex-table" hidden>
        <table class="table table-sm align-middle mb-0">
          <caption class="visually-hidden">Patients by sex</caption>
          <thead><tr><th scope="col">Sex</th><th scope="col" class="text-end">Patients</th><th scope="col" class="text-end">% of total</th></tr></thead>
          <tbody>
            @foreach ($charts['sex']['labels'] as $i => $label)
              @php $n = $charts['sex']['counts'][$i]; @endphp
              <tr><th scope="row">{{ $label }}</th><td class="text-end">{{ $n }}</td><td class="text-end">{{ $charts['sex']['total'] > 0 ? number_format($n / $charts['sex']['total'] * 100, 1).'%' : '—' }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>

    {{-- New patients by month --}}
    <section class="card chart-card" aria-labelledby="monthChartTitle">
      <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
        <h2 class="h6 mb-0" id="monthChartTitle">New patients by month</h2>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-table-toggle="months" aria-expanded="false" aria-controls="months-table">Show table</button>
      </div>
      <div class="card-body">
        <div class="chart-legend">
          <span class="legend-item"><span class="legend-swatch" style="background:#243b8f"></span>Online</span>
          <span class="legend-item"><span class="legend-swatch" style="background:#5fa8d3"></span>Walk-in</span>
        </div>
        <div class="chart-wrap">
          <canvas id="monthChart" role="img" aria-label="Grouped bar chart of new patients per month, split into Online and Walk-in."></canvas>
          @if ($charts['months']['total'] === 0)
            <div class="chart-empty">No new patients in this period</div>
          @endif
          <div class="chart-skeleton" aria-hidden="true"></div>
        </div>
        <p class="chart-note analytics-muted small mb-0">{{ $monthCount }} month{{ $monthCount === 1 ? '' : 's' }} in the selected range, including months with zero new patients.</p>
      </div>
      <div class="data-table" id="months-table" hidden>
        <table class="table table-sm align-middle mb-0">
          <caption class="visually-hidden">New patients by month and patient type</caption>
          <thead><tr><th scope="col">Month</th><th scope="col" class="text-end">Online</th><th scope="col" class="text-end">Walk-in</th><th scope="col" class="text-end">Total</th></tr></thead>
          <tbody>
            @foreach ($charts['months']['labels'] as $i => $label)
              @php $online = $charts['months']['online'][$i]; $walkin = $charts['months']['walkin'][$i]; @endphp
              <tr><th scope="row">{{ $label }}</th><td class="text-end">{{ $online }}</td><td class="text-end">{{ $walkin }}</td><td class="text-end">{{ $online + $walkin }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>

    {{-- Blood type --}}
    <section class="card chart-card" aria-labelledby="bloodChartTitle">
      <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
        <h2 class="h6 mb-0" id="bloodChartTitle">Blood type</h2>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-table-toggle="blood" aria-expanded="false" aria-controls="blood-table">Show table</button>
      </div>
      <div class="card-body">
        <div class="chart-legend">
          <span class="legend-item"><span class="legend-swatch" style="background:#243b8f"></span>Known type</span>
          <span class="legend-item"><span class="legend-swatch" style="background:#adb5bd"></span>Unknown</span>
        </div>
        <div class="chart-wrap">
          <canvas id="bloodChart" role="img" aria-label="Bar chart of patients by blood type, with Unknown shown separately."></canvas>
          @if (! $has_cohort)
            <div class="chart-empty">No patients in this period</div>
          @endif
          <div class="chart-skeleton" aria-hidden="true"></div>
        </div>
        <p class="chart-note analytics-muted small mb-0">
          Coverage: {{ $charts['blood']['known'] }} of {{ $charts['blood']['total'] }} patients recorded.
          @if ($charts['blood']['total'] > 0)
            Unknown is a data-quality gap, not a blood type.
          @endif
        </p>
      </div>
      <div class="data-table" id="blood-table" hidden>
        <table class="table table-sm align-middle mb-0">
          <caption class="visually-hidden">Patients by blood type</caption>
          <thead><tr><th scope="col">Blood type</th><th scope="col" class="text-end">Patients</th><th scope="col" class="text-end">% of total</th></tr></thead>
          <tbody>
            @foreach ($charts['blood']['labels'] as $i => $label)
              @php $n = $charts['blood']['counts'][$i]; @endphp
              <tr><th scope="row">{{ $label }}</th><td class="text-end">{{ $n }}</td><td class="text-end">{{ $charts['blood']['total'] > 0 ? number_format($n / $charts['blood']['total'] * 100, 1).'%' : '—' }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
  <script type="application/json" id="analytics-data">{!! json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
  <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
  <script defer src="{{ asset('js/analytics.js') }}?v={{ filemtime(public_path('js/analytics.js')) }}"></script>
@endpush

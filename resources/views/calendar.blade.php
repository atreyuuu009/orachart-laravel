@extends('layouts.app')
@section('title', 'Calendar')
@section('page_title', auth()->user()->hasRole('dentist') ? 'My Schedule' : 'Appointment Calendar')
@section('page_subtitle', 'Select a day to view appointments by dentist. Drag a future pending or confirmed appointment to reschedule.')
@section('page_actions')
  <a class="btn btn-outline-secondary bg-white" href="{{ route('appointments.index') }}"><i class="bi bi-arrow-left me-1"></i>Back to Appointments</a>
@endsection
@section('content')
@php
  $prev = $month->copy()->subMonth()->format('Y-m'); $next = $month->copy()->addMonth()->format('Y-m');
  $list = $byDay[$selected->toDateString()] ?? collect();
  $dentists = $dentists ?? collect();
  $startMinute = $clinicStart ?? 8 * 60; $endMinute = $clinicEnd ?? 18 * 60; $step = $slotInterval ?? 30;
  $slotMinutes = range($startMinute, max($startMinute, $endMinute - $step), $step);
@endphp
<div class="row g-4" id="calendar-app" data-day-url="{{ route('calendar.day-data') }}" data-slots-url="{{ route('booking.slots') }}" data-reschedule-url="{{ url('/calendar/reschedule') }}" data-calendar-url="{{ route('calendar') }}" data-csrf="{{ csrf_token() }}" data-selected="{{ $selected->toDateString() }}">
  <div class="col-12"><div id="calendar-notice" class="alert d-none mb-0" role="status" aria-live="polite"></div></div>
  <div class="col-xl-7"><div class="card"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <a class="btn btn-outline-primary btn-sm" href="{{ route('calendar', ['month' => $prev]) }}">&laquo; Prev</a>
      <h2 class="h5 mb-0">{{ $month->format('F Y') }}</h2>
      <a class="btn btn-outline-primary btn-sm" href="{{ route('calendar', ['month' => $next]) }}">Next &raquo;</a>
    </div>
    <div class="cal-grid" id="calendar-month-grid">
      @foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $d)<div class="cal-head">{{ $d }}</div>@endforeach
      @for ($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay())
        @php $key = $day->toDateString(); $items = $byDay[$key] ?? collect(); $isClosed = in_array($day->dayOfWeek, $closedDow) || in_array($key, $closedDates); @endphp
        <a href="{{ route('calendar', ['month' => $month->format('Y-m'), 'date' => $key]) }}" data-drop-date="{{ $key }}" class="cal-cell calendar-date {{ $day->month !== $month->month ? 'muted' : '' }} {{ $isClosed ? 'closed' : '' }} {{ $day->isToday() ? 'today' : '' }} {{ $key === $selected->toDateString() ? 'selected' : '' }}">
          <span class="cal-num">{{ $day->day }}</span>
          @if ($items->count())<div><span class="badge text-bg-primary">{{ $items->count() }} appt</span></div>@endif
          @if ($isClosed)<div class="small text-secondary">Closed</div>@endif
        </a>
      @endfor
    </div>
  </div></div></div>
  <div class="col-xl-5"><div class="card"><div class="card-header bg-white fw-bold">{{ $selected->format('l, F j, Y') }}</div>
    <div class="card-body p-0">
      @if ($dentists->isEmpty()) <p class="p-3 text-secondary mb-0">No dentists are available.</p>
      @else
        <div class="calendar-day-wrap"><div class="calendar-time-grid" style="--calendar-rows: {{ count($slotMinutes) }}">
          <div class="calendar-time-labels">@foreach ($slotMinutes as $minute)<div>{{ \Carbon\Carbon::createFromTime(0,0)->addMinutes($minute)->format('g:i A') }}</div>@endforeach</div>
          @foreach ($dentists as $dentist)
            <section class="calendar-dentist-column" data-dentist-column="{{ $dentist->dentist_id }}">
              <h3>{{ $dentist->name }}</h3><div class="calendar-slots">
                @foreach ($slotMinutes as $minute)<div class="calendar-slot" data-minute="{{ $minute }}" data-date="{{ $selected->toDateString() }}" data-dentist="{{ $dentist->dentist_id }}"></div>@endforeach
                @foreach ($list->where('assigned_dentist_id', $dentist->dentist_id) as $a)
                  @php $top = max(0, (int) floor(($a->start_at->hour * 60 + $a->start_at->minute - $startMinute) / $step)); $height = max(1, (int) ceil(($a->treatment_minutes ?: 30) / $step)); $canMove = in_array($a->status, ['pending','confirmed'], true) && $a->start_at->isFuture() && (!auth()->user()->hasRole('dentist') || (int)auth()->user()->dentist?->dentist_id === (int)$a->assigned_dentist_id); @endphp
                  <article class="calendar-appointment status-{{ $a->status }} {{ $canMove ? 'is-draggable' : '' }}" style="--apt-top: {{ $top }}; --apt-height: {{ $height }}" data-appointment="{{ $a->appointment_id }}" data-date="{{ $a->start_at->toDateString() }}" data-time="{{ $a->start_at->format('H:i') }}" data-dentist="{{ $a->assigned_dentist_id }}" data-service="{{ $a->service_id }}" data-duration="{{ $a->treatment_minutes ?: 30 }}" data-patient="{{ $a->patient->full_name }}" data-code="{{ $a->patient->patient_code }}" data-service-name="{{ $a->service->service_name }}" data-dentist-name="{{ $a->dentist->name }}" data-status="{{ $a->status }}" data-emergency="{{ $a->is_emergency ? '1' : '0' }}" data-needs-reschedule="{{ $a->needs_reschedule ? '1' : '0' }}" data-visit="{{ $a->visit_number }}" data-multi="{{ $a->treatment_plan_id || $a->service->is_multi_visit ? '1' : '0' }}" data-notes="{{ $a->patient_notes }}" draggable="{{ $canMove ? 'true' : 'false' }}">
                    <strong>{{ $a->start_at->format('g:i A') }} · {{ $a->patient->full_name }}</strong><span>{{ $a->service->service_name }} · {{ $a->status }}</span>
                    @if ($canMove)<div class="calendar-appointment-actions"><button type="button" class="btn btn-sm btn-light" data-calendar-reschedule>Reschedule</button></div>@endif
                  </article>
                @endforeach
              </div>
            </section>
          @endforeach
        </div></div>
      @endif
    </div>
    <div class="list-group list-group-flush calendar-fallback-list">
      @foreach ($list as $a)<div class="list-group-item d-flex justify-content-between"><span>{{ $a->start_at->format('g:i A') }} · {{ $a->patient->full_name }} · {{ $a->service->service_name }} · {{ $a->dentist->name }}</span><span class="badge text-bg-secondary">{{ $a->status }}</span></div>@endforeach
    </div>
  </div></div>
</div>
<div class="modal fade" id="calendar-reschedule-modal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title fs-5">Confirm reschedule</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div id="calendar-reschedule-summary" class="small mb-3"></div><div id="calendar-slot-message" class="alert alert-info d-none"></div>
    <label class="form-label" for="calendar-slot-select">Available time</label><select id="calendar-slot-select" class="form-select" required></select>
    <label class="form-label mt-3" for="calendar-dentist-select">Dentist</label><select id="calendar-dentist-select" class="form-select"></select>
    <label class="form-label mt-3" for="calendar-reason">Reason (optional)</label><textarea id="calendar-reason" class="form-control" maxlength="500" rows="2"></textarea>
    <p class="fw-semibold mt-3 mb-0" id="calendar-confirm-question"></p><div class="text-danger small mt-2" id="calendar-error" role="alert"></div>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" id="calendar-confirm">Confirm reschedule</button></div>
</div></div></div>
@include('appointments._modals')
@endsection

@push('scripts')
<script defer src="{{ asset('js/calendar.js') }}?v={{ filemtime(public_path('js/calendar.js')) }}"></script>
@endpush

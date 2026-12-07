{{-- Shared date + slot picker. Expects: $dentists, optional $fixedDentist, $dentistValue --}}
<div class="row g-3">
  <div class="col-md-6">
    <label class="form-label" for="dentistSelect">Preferred dentist</label>
    <select name="dentist_id" id="dentistSelect" class="form-select booking-compact-field">
      <option value="">No preference – assign available dentist</option>
      @foreach ($dentists as $d)
        <option value="{{ $d->dentist_id }}" @selected((string) old('dentist_id', $dentistValue ?? '') === (string) $d->dentist_id)>{{ $d->name }} ({{ $d->specialty_label }})</option>
      @endforeach
    </select>
  </div>
  <div class="col-md-6">
    <label class="form-label" for="dateTrigger">Preferred date</label>
    <div class="booking-date-wrap booking-compact-field" id="datePickerWrap" data-today="{{ today()->toDateString() }}">
      <input type="hidden" name="date" id="dateInput" value="{{ old('date') }}">
      <button type="button" id="dateTrigger" class="form-control booking-date-trigger" aria-haspopup="dialog" aria-expanded="false" aria-controls="dateCalendarPopover">
        <span id="dateDisplay" class="booking-date-display is-placeholder">Select a date</span>
        <i class="bi bi-calendar3 text-secondary" aria-hidden="true"></i>
      </button>
      <div id="dateCalendarPopover" class="booking-cal-popover d-none" role="dialog" aria-label="Choose preferred date">
        <div class="booking-cal-header">
          <button type="button" class="booking-cal-nav" id="calPrevMonth" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
          <span class="booking-cal-month" id="calMonthLabel"></span>
          <button type="button" class="booking-cal-nav" id="calNextMonth" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="booking-cal-weekdays" aria-hidden="true">
          <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
        </div>
        <div class="booking-cal-grid" id="calDaysGrid"></div>
        <div class="booking-cal-footer">
          <span class="booking-cal-status" id="calStatusText">Unavailable dates have no open times.</span>
          <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="calClearBtn">Clear</button>
        </div>
      </div>
    </div>
  </div>
  <div class="col-12">
    <div class="booking-emergency-card" id="emergencyCard">
      <div class="form-check mb-0">
        <input class="form-check-input" type="checkbox" name="emergency" id="emergency" value="1" @checked(old('emergency'))>
        <label class="form-check-label fw-semibold" for="emergency">
          <i class="bi bi-exclamation-triangle text-danger me-1"></i>This is an emergency <span class="fw-normal text-secondary">(severe pain, swelling, or bleeding)</span>
        </label>
      </div>
      <div id="emergencyBox" class="mt-2 d-none">
        <textarea name="emergency_details" id="emergencyDetails" class="form-control" rows="2" maxlength="400" placeholder="Describe the symptoms and when they started">{{ old('emergency_details') }}</textarea>
        <div class="form-text text-danger">If symptoms are severe or life-threatening, seek emergency medical care immediately.</div>
      </div>
    </div>
  </div>
  <div class="col-12">
    <label class="form-label">Available times</label>
    <div id="slotMsg" class="text-secondary small mb-2">Choose a procedure and a date to see available times.</div>
    <div id="slotGrid" class="slot-grid"></div>
    <input type="hidden" name="time" id="timeInput" value="">
    <div id="holdBox" class="alert alert-info py-2 mt-3 d-none mb-0"></div>
  </div>
</div>
@push('head')
<style>
  .booking-compact-field{width:100%;max-width:640px}
  .booking-date-wrap{position:relative}
  .booking-date-trigger{display:flex;align-items:center;justify-content:space-between;gap:.5rem;text-align:left;background:#fff;cursor:pointer}
  .booking-date-trigger:focus-visible{border-color:#86b7fe;box-shadow:0 0 0 .25rem rgba(13,110,253,.25);outline:0}
  .booking-date-display.is-placeholder{color:#6c757d}
  .booking-cal-popover{position:absolute;top:calc(100% + 6px);left:0;z-index:1060;width:300px;max-width:100%;background:#fff;border:1px solid #dee2e6;border-radius:.75rem;box-shadow:0 12px 32px rgba(15,23,42,.12);padding:.85rem}
  .booking-cal-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:.65rem}
  .booking-cal-month{font-weight:600;font-size:.95rem;color:#1e293b}
  .booking-cal-nav{width:30px;height:30px;border:1px solid #e2e6ea;border-radius:.5rem;background:#fff;color:#334155;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:background-color .15s,border-color .15s}
  .booking-cal-nav:hover:not(:disabled){background:#f1f5f9;border-color:#cbd5e1}
  .booking-cal-nav:disabled{opacity:.4;cursor:not-allowed}
  .booking-cal-weekdays,.booking-cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:3px;text-align:center}
  .booking-cal-weekdays{margin-bottom:.35rem;font-size:.75rem;font-weight:600;color:#64748b}
  .booking-cal-day{height:34px;border:1px solid transparent;border-radius:.5rem;background:#fff;color:#0f172a;font-size:.85rem;font-weight:500;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:background-color .12s,border-color .12s,color .12s}
  .booking-cal-day:hover:not(:disabled){background:#e7f1ff;border-color:#b6d4fe;color:#0a58ca}
  .booking-cal-day.is-today:not(.is-selected){border-color:#94a3b8}
  .booking-cal-day.is-selected{background:#0d6efd;border-color:#0d6efd;color:#fff;font-weight:600}
  .booking-cal-day.is-unavailable,.booking-cal-day:disabled{background:#f8fafc;color:#cbd5e1;cursor:not-allowed;pointer-events:none;text-decoration:line-through}
  .booking-cal-day.is-outside{background:transparent;border-color:transparent;color:transparent;cursor:default;pointer-events:none;text-decoration:none}
  .booking-cal-footer{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-top:.65rem;padding-top:.55rem;border-top:1px solid #f1f5f9}
  .booking-cal-status{font-size:.74rem;color:#64748b}
</style>
@endpush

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
    <label class="form-label" for="dateInput">Preferred date</label>
    <input type="date" name="date" id="dateInput" class="form-control booking-compact-field" min="{{ today()->toDateString() }}" value="{{ old('date') }}" required>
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
</style>
@endpush

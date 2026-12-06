{{-- Optional tooth details used to estimate the appointment length. Expects: $mode --}}
@php $isStaff = ($mode ?? 'patient') === 'staff'; @endphp
<div id="durationFactors" class="border rounded-3 p-3 mt-3 d-none">
  <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
    <div class="fw-semibold"><i class="bi bi-ruler me-1"></i> Help us estimate the time</div>
    <span class="small text-secondary">Optional</span>
  </div>

  <div class="row g-3">
    <div class="col-md-6" data-factor="tooth_group">
      <label class="form-label small mb-1" for="toothGroup">Which kind of tooth?</label>
      <select name="tooth_group" id="toothGroup" class="form-select form-select-sm">
        <option value="">Not sure</option>
        <option value="incisor" @selected(old('tooth_group') === 'incisor')>Front tooth</option>
        <option value="canine" @selected(old('tooth_group') === 'canine')>Canine (eye tooth)</option>
        <option value="premolar" @selected(old('tooth_group') === 'premolar')>Premolar</option>
        <option value="molar" @selected(old('tooth_group') === 'molar')>Molar</option>
      </select>
    </div>

    <div class="col-md-6" data-factor="condition">
      <label class="form-label small mb-1" for="conditionSelect">Condition</label>
      <select name="condition" id="conditionSelect" class="form-select form-select-sm">
        <option value="">Not sure</option>
        <option value="none" @selected(old('condition') === 'none')>Normal / not broken</option>
        <option value="fractured" @selected(old('condition') === 'fractured')>Broken or fractured</option>
        <option value="impacted" @selected(old('condition') === 'impacted')>Impacted (under the gum)</option>
        <option value="bony_impacted" @selected(old('condition') === 'bony_impacted')>Impacted in the bone</option>
      </select>
    </div>

    <div class="col-md-3" data-factor="teeth">
      <label class="form-label small mb-1" for="teethCount">How many teeth?</label>
      <input type="number" name="teeth" id="teethCount" class="form-control form-control-sm" min="1" max="32" value="{{ old('teeth', 1) }}">
    </div>

    <div class="col-md-3" data-factor="surfaces">
      <label class="form-label small mb-1" for="surfacesCount">How many surfaces?</label>
      <input type="number" name="surfaces" id="surfacesCount" class="form-control form-control-sm" min="1" max="8" value="{{ old('surfaces', 1) }}">
    </div>

    <div class="col-md-3" data-factor="canals">
      <label class="form-label small mb-1" for="canalsCount">How many canals?</label>
      <input type="number" name="canals" id="canalsCount" class="form-control form-control-sm" min="1" max="4" value="{{ old('canals', 1) }}">
    </div>

    <div class="col-md-3" data-factor="units">
      <label class="form-label small mb-1" for="unitsCount">How many teeth/units?</label>
      <input type="number" name="units" id="unitsCount" class="form-control form-control-sm" min="1" max="16" value="{{ old('units', 1) }}">
    </div>

    @if ($isStaff)
      <div class="col-md-3" data-factor="fdi_tooth">
        <label class="form-label small mb-1" for="fdiTooth">FDI tooth number <span class="fw-normal text-secondary">(optional)</span></label>
        <input type="number" name="fdi_tooth" id="fdiTooth" class="form-control form-control-sm" min="11" max="85" value="{{ old('fdi_tooth') }}" placeholder="e.g. 36">
      </div>
      <div class="col-12 d-none" id="toothSuggestionHint">
        <div class="small text-info"><i class="bi bi-info-circle me-1"></i><span id="toothSuggestionText"></span></div>
      </div>
    @endif
  </div>

  <div class="mt-3 fw-semibold text-primary" id="durationEstimate">Estimated time: —</div>
  <div class="small text-secondary">Optional. “Not sure” is fine — the clinic will confirm the final length.</div>
</div>

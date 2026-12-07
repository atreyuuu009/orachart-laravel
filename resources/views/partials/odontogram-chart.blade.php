@php
  $jumpGroups = [
    'Upper right' => [18, 17, 16, 15, 14, 13, 12, 11],
    'Upper left' => [21, 22, 23, 24, 25, 26, 27, 28],
    'Lower right' => [48, 47, 46, 45, 44, 43, 42, 41],
    'Lower left' => [31, 32, 33, 34, 35, 36, 37, 38],
    'Baby upper right' => [55, 54, 53, 52, 51],
    'Baby upper left' => [61, 62, 63, 64, 65],
    'Baby lower right' => [85, 84, 83, 82, 81],
    'Baby lower left' => [71, 72, 73, 74, 75],
  ];
  $canEdit = (bool) ($canEdit ?? false);
  $selected = (int) ($selected ?? 0);
  $visitRecordId = $visitRecordId ?? null;
  $conditionCodes = $conditions->where('category', 'condition')->values();
  $treatmentCodes = $conditions->where('category', 'treatment')->values();
  $catalog = $conditions->map(fn ($c) => [
    'id' => (int) $c->condition_code_id,
    'code' => $c->code,
    'label' => $c->label,
    'category' => $c->category,
    'applies_to' => $c->applies_to,
    'color' => $c->color_hex,
  ])->values();
@endphp

<div class="odo-patient-bar mb-3">
  <div id="patientInfo" class="text-secondary small">Select a patient to load the chart.</div>
  <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
    <div id="chartSummaryBadges" class="d-none d-flex align-items-center gap-2">
      <span class="apt-badge odo-cat-badge-condition" id="chartCondCount">0 Conditions</span>
      <span class="apt-badge odo-cat-badge-treatment" id="chartTreatCount">0 Treatments</span>
    </div>
    <button class="btn btn-sm rec-btn-secondary" id="historyBtn" type="button" disabled>
      <i class="bi bi-clock-history me-1"></i>View history
    </button>
  </div>
</div>

<div class="row g-4 align-items-start">
  <div class="col-xl-8">
    <section class="rec-card">
      <div class="rec-card-header">
        <span><i class="bi bi-grid-3x3-gap me-2"></i>Interactive 3D Dental Chart</span>
        <a class="rec-card-header-meta text-decoration-none" href="{{ asset('odontogram-viewer/index.html') }}" target="_blank" rel="noopener">
          <i class="bi bi-arrows-fullscreen me-1"></i>Open full-screen viewer
        </a>
      </div>
      <div class="rec-card-body">
        <div class="odo-viewer-toolbar">
          <label for="toothJump" class="form-label small mb-0">Jump to tooth</label>
          <select id="toothJump" class="form-select form-select-sm rec-input w-auto">
            <option value="">Select tooth&hellip;</option>
            @foreach ($jumpGroups as $label => $teeth)
              <optgroup label="{{ $label }}">
                @foreach ($teeth as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
              </optgroup>
            @endforeach
          </select>
          <button type="button" id="clearToothBtn" class="btn btn-sm rec-btn-secondary d-none">
            <i class="bi bi-x-lg me-1"></i>Clear
          </button>
          <span class="small text-secondary ms-auto" id="selectedToothLabel"></span>
        </div>

        <div class="odonto-viewer-frame">
          <iframe id="odontoFrame" class="odonto-3d-frame" src="{{ asset('odontogram-viewer/index.html') }}"
                  title="Interactive 3D dental chart with FDI labels" loading="eager"></iframe>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 small text-secondary">
          <span><i class="bi bi-info-circle me-1"></i>Use the viewer controls for FDI labels, jaw filter, jaw opening, and gums.</span>
          <span>Conditions show as badge dots; treatments show as tooth rings &amp; 3D overlays.</span>
        </div>

        <div class="row g-3 mt-2">
          <div class="col-md-6">
            <div class="odo-legend-box h-100">
              <div class="odo-legend-title odo-legend-title-condition">
                <span><i class="bi bi-exclamation-circle me-1"></i>Conditions</span>
                <span>{{ $conditionCodes->count() }}</span>
              </div>
              <div class="odo-legend-items">
                @foreach ($conditionCodes as $c)
                  <span class="odo-legend-item"><span class="legend-dot me-0" style="background:{{ $c->color_hex }}"></span>{{ $c->label }}</span>
                @endforeach
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="odo-legend-box h-100">
              <div class="odo-legend-title odo-legend-title-treatment">
                <span><i class="bi bi-bandaid me-1"></i>Treatments</span>
                <span>{{ $treatmentCodes->count() }}</span>
              </div>
              <div class="odo-legend-items">
                @foreach ($treatmentCodes as $c)
                  <span class="odo-legend-item"><span class="legend-dot me-0" style="background:{{ $c->color_hex }}"></span>{{ $c->label }}</span>
                @endforeach
              </div>
            </div>
          </div>
        </div>

        <div class="small text-secondary mt-3 pt-2 border-top">
          3D model: &ldquo;Teeth&rdquo; by <a href="https://sketchfab.com/dewa" target="_blank" rel="noopener">dewa</a>,
          licensed under <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>.
          Select any tooth to inspect its root through the gum window.
        </div>
      </div>
    </section>
  </div>

  <div class="col-xl-4">
    <section class="rec-card odo-inspector-card">
      <div class="rec-card-header">
        <div>
          <span id="toothTitle">Tooth details</span>
          <div id="toothSubtitle" class="small fw-normal text-secondary d-none"></div>
        </div>
        <span id="toothTypeBadge" class="apt-badge rec-badge-slate d-none"></span>
      </div>
      <div class="rec-card-body">
        <div id="toothFindings">
          <div id="toothEmptyState" class="odo-empty-state">
            <div class="odo-empty-icon"><i class="bi bi-cursor"></i></div>
            <div class="fw-semibold text-dark mb-1" id="toothEmptyTitle">Select a patient first</div>
            <div class="small" id="toothEmptyHint">Choose a patient above to load their dental chart.</div>
          </div>

          <div id="toothInspector" class="d-none">
            <div class="odo-section" id="toothConditionsWrap">
              <div class="odo-section-head odo-section-head-condition">
                <span><i class="bi bi-exclamation-circle me-1"></i>Conditions</span>
                <span class="apt-badge odo-cat-badge-condition" id="toothCondCount">0</span>
              </div>
              <div class="odo-section-body" id="toothConditionsList"></div>
            </div>

            <div class="odo-section" id="toothTreatmentsWrap">
              <div class="odo-section-head odo-section-head-treatment">
                <span><i class="bi bi-bandaid me-1"></i>Treatments</span>
                <span class="apt-badge odo-cat-badge-treatment" id="toothTreatmentsCount">0</span>
              </div>
              <div class="odo-section-body" id="toothTreatmentsList"></div>
            </div>
          </div>
        </div>

        @if ($canEdit)
          <form id="findingForm" class="d-none border-top mt-3 pt-3">
            <input type="hidden" id="findingId">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <span class="rec-group-title mb-0" id="findingFormHeading">Add entry</span>
            </div>

            <div class="odo-mode-seg mb-3" role="tablist" aria-label="Entry type">
              <button type="button" class="odo-mode-btn active" data-entry-category="condition" aria-selected="true">
                <i class="bi bi-exclamation-circle"></i><span>Condition</span>
              </button>
              <button type="button" class="odo-mode-btn" data-entry-category="treatment" aria-selected="false">
                <i class="bi bi-bandaid"></i><span>Treatment</span>
              </button>
            </div>

            <div class="mb-2">
              <label class="form-label small mb-1" for="condSelect" id="condLabel">Condition</label>
              <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><span class="legend-dot me-0" id="condColorPreview"></span></span>
                <select id="condSelect" class="form-select rec-input"></select>
              </div>
            </div>

            <div class="mb-2" id="surfaceWrap">
              <label class="form-label small mb-1" for="surfaceSelect">Surface</label>
              <select id="surfaceSelect" class="form-select form-select-sm rec-input d-none">
                @foreach (['mesial','distal','occlusal','buccal','lingual'] as $s)
                  <option value="{{ $s }}">{{ ucfirst($s) }}</option>
                @endforeach
              </select>
              <div class="odo-surface-pills" id="surfacePills" role="group" aria-label="Tooth surface">
                @foreach (['mesial','distal','occlusal','buccal','lingual'] as $s)
                  <button type="button" class="odo-surface-pill {{ $s === 'mesial' ? 'active' : '' }}" data-surface="{{ $s }}">{{ ucfirst($s) }}</button>
                @endforeach
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label small mb-1" for="notesInput">Clinical notes</label>
              <textarea id="notesInput" class="form-control form-control-sm rec-input" rows="2" maxlength="500" placeholder="Optional details for this tooth"></textarea>
            </div>

            <div class="d-flex gap-2">
              <button class="btn btn-sm rec-btn-primary flex-grow-1" id="saveFinding" type="submit">Add condition</button>
              <button type="button" class="btn btn-sm rec-btn-secondary d-none" id="cancelEdit">Cancel</button>
            </div>
          </form>
        @else
          <div id="readOnlyNotice" class="alert alert-secondary small mt-3 mb-0">
            <i class="bi bi-eye me-1"></i>Read-only chart. Only the assigned dentist can record conditions or treatments.
          </div>
        @endif
      </div>
    </section>
  </div>
</div>

<section class="rec-card mt-4 d-none" id="chartOverviewCard">
  <div class="rec-card-header">
    <span><i class="bi bi-card-checklist me-2"></i>Chart overview &mdash; Conditions vs. Treatments</span>
    <span class="rec-card-header-meta">Click any item to inspect that tooth</span>
  </div>
  <div class="rec-card-body">
    <div class="row g-3">
      <div class="col-md-6">
        <div class="odo-section h-100">
          <div class="odo-section-head odo-section-head-condition">
            <span><i class="bi bi-exclamation-circle me-1"></i>Recorded Conditions</span>
            <span class="apt-badge odo-cat-badge-condition" id="overviewCondCount">0</span>
          </div>
          <div class="odo-section-body d-flex flex-wrap gap-2" id="chartConditionsSummary"></div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="odo-section h-100">
          <div class="odo-section-head odo-section-head-treatment">
            <span><i class="bi bi-bandaid me-1"></i>Recorded Treatments</span>
            <span class="apt-badge odo-cat-badge-treatment" id="overviewTreatCount">0</span>
          </div>
          <div class="odo-section-body d-flex flex-wrap gap-2" id="chartTreatmentsSummary"></div>
        </div>
      </div>
    </div>
  </div>
</section>

<div class="modal fade" id="historyModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="historyModalTitle">Change history</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="historyBody"></div>
    </div>
  </div>
</div>

@push('scripts')
<script>
window.ODONTO = {
  canEdit: @json($canEdit),
  findingsUrl: @json(url('/odontogram')),
  selected: {{ $selected }},
  visitRecordId: @json($visitRecordId ? (int) $visitRecordId : null),
  catalog: @json($catalog)
};
</script>
<script src="{{ asset('js/odontogram.js') }}?v={{ filemtime(public_path('js/odontogram.js')) }}"></script>
@endpush

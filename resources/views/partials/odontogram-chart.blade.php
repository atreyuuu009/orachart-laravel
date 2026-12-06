@php
  $jumpGroups = [
    'Upper right' => [18, 17, 16, 15, 14, 13, 12, 11],
    'Upper left' => [21, 22, 23, 24, 25, 26, 27, 28],
    'Lower right' => [48, 47, 46, 45, 44, 43, 42, 41],
    'Lower left' => [31, 32, 33, 34, 35, 36, 37, 38],
  ];
  $canEdit = (bool) ($canEdit ?? false);
  $selected = (int) ($selected ?? 0);
  $visitRecordId = $visitRecordId ?? null;
  $patientReadOnly = (bool) ($patientReadOnly ?? false);
  $findingsEndpoint = $findingsEndpoint ?? null;
  $initialFindings = $initialFindings ?? null;
  $patientMeta = $patientMeta ?? null;
  $hideHistory = (bool) ($hideHistory ?? false);
@endphp

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div id="patientInfo" class="text-secondary flex-grow-1">Select a patient to load the chart.</div>
  <div class="form-check form-switch mb-0">
    <input class="form-check-input" type="checkbox" role="switch" id="showPrimary">
    <label class="form-check-label small" for="showPrimary">Show primary (baby) teeth</label>
  </div>
  @unless($hideHistory)<button class="btn btn-outline-primary btn-sm {{ $patientReadOnly ? 'd-none' : '' }}" id="historyBtn" type="button" disabled>View history</button>@endunless
</div>

<div class="row g-4">
  <div class="col-xl-8">
    <div class="card">
      <div class="card-body">
        <div class="odonto-viewer-frame">
          <iframe id="odontoFrame" class="odonto-3d-frame" src="{{ asset('odontogram-viewer/index.html') }}"
                  title="Interactive 3D dental chart with FDI labels" loading="eager"></iframe>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 small text-secondary">
          <span><i class="bi bi-info-circle"></i> Labels, gum window, jaw opening and Gums controls are inside the viewer.</span>
          <a class="ms-auto" href="{{ asset('odontogram-viewer/index.html') }}" target="_blank" rel="noopener">Open full-screen viewer</a>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
          <label for="toothJump" class="form-label small mb-0">Jump to tooth</label>
          <select id="toothJump" class="form-select form-select-sm w-auto">
            <option value="">Select&hellip;</option>
            @foreach ($jumpGroups as $label => $teeth)
              <optgroup label="{{ $label }}">
                @foreach ($teeth as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
              </optgroup>
            @endforeach
          </select>
          <span class="small text-secondary ms-auto" id="selectedToothLabel"></span>
        </div>

        <div id="primaryWrap" class="d-none mt-3">
          <hr>
          <div class="small text-secondary mb-2">Primary (baby) teeth &mdash; 2D reference (not part of the 3D model)</div>
          <div class="odonto-scroll">
            <div class="text-center small text-secondary">Upper (right &rarr; left)</div>
            <div class="tooth-row mb-2" id="rowUpperP"></div>
            <div class="tooth-row mb-3" id="rowLowerP"></div>
            <div class="text-center small text-secondary">Lower</div>
          </div>
        </div>

        <hr>
        <div class="d-flex flex-wrap gap-3 small">
          @foreach ($conditions as $c)<span><span class="legend-dot" style="background:{{ $c->color_hex }}"></span>{{ $c->label }}</span>@endforeach
        </div>
        <div class="small text-secondary mt-2">
          3D model: &ldquo;Teeth&rdquo; by <a href="https://sketchfab.com/dewa" target="_blank" rel="noopener">dewa</a>,
          licensed under <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>.
          The viewer includes FDI labels, a jaw-opening slider, and a gum window that reveals the selected tooth's root.
        </div>
      </div>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="card">
      <div class="card-header bg-white fw-bold" id="toothTitle">Tooth details</div>
      <div class="card-body">
        <div id="toothFindings" class="mb-3 text-secondary">Select a tooth.</div>
        @if ($canEdit)
          <form id="findingForm" class="d-none border-top pt-3">
            <input type="hidden" id="findingId">
            <div class="mb-2">
              <label class="form-label small">Condition / treatment</label>
              <select id="condSelect" class="form-select">
                @foreach ($conditions as $c)<option value="{{ $c->condition_code_id }}" data-applies="{{ $c->applies_to }}">{{ $c->label }} ({{ $c->category }})</option>@endforeach
              </select>
            </div>
            <div class="mb-2" id="surfaceWrap">
              <label class="form-label small">Surface</label>
              <select id="surfaceSelect" class="form-select">
                @foreach (['mesial','distal','occlusal','buccal','lingual'] as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach
              </select>
            </div>
            <div class="mb-2">
              <label class="form-label small">Notes</label>
              <textarea id="notesInput" class="form-control" rows="2" maxlength="500"></textarea>
            </div>
            <div class="d-flex gap-2">
              <button class="btn btn-primary btn-sm" id="saveFinding" type="submit">Add finding</button>
              <button type="button" class="btn btn-light btn-sm d-none" id="cancelEdit">Cancel edit</button>
            </div>
          </form>
        @else
          <div class="alert alert-secondary small mb-0"><i class="bi bi-eye me-1"></i>Read-only chart. Only the assigned dentist can record findings.</div>
        @endif
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="historyModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Change history</h5>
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
  findingsEndpoint: @json($findingsEndpoint),
  patientReadOnly: @json($patientReadOnly),
  selected: {{ $selected }},
  visitRecordId: @json($visitRecordId ? (int) $visitRecordId : null),
  initialFindings: @json($initialFindings),
  patientMeta: @json($patientMeta),
  hideHistory: @json($hideHistory)
};
</script>
<script defer src="{{ asset('js/odontogram.js') }}?v={{ filemtime(public_path('js/odontogram.js')) }}"></script>
@endpush

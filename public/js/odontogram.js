/* Digital odontogram (FDI).
   The 3D viewer is served from /odontogram-viewer/ inside an iframe.
   Findings come from /odontogram/{patient}/findings; this controller separates
   clinical Conditions and Treatments in the inspector, form, and overview,
   while bridging all findings to the 3D viewer. */
(() => {
  'use strict';

  const cfg = window.ODONTO || {};
  const $ = (id) => document.getElementById(id);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const catalog = Array.isArray(cfg.catalog) ? cfg.catalog : [];
  let patientId = null;
  let findings = [];
  let selected = null;
  let editing = null;
  let entryCategory = 'condition';
  let viewerReady = false;
  const visitRecordId = cfg.visitRecordId ? Number(cfg.visitRecordId) : null;

  const PERM_QUADS = { 1: 'Upper right', 2: 'Upper left', 3: 'Lower left', 4: 'Lower right' };
  const PERM_TYPES = ['', 'Central incisor', 'Lateral incisor', 'Canine', 'First premolar', 'Second premolar', 'First molar', 'Second molar', 'Third molar'];
  const PRIM_QUADS = { 5: 'Baby upper right', 6: 'Baby upper left', 7: 'Baby lower left', 8: 'Baby lower right' };
  const PRIM_TYPES = ['', 'Central incisor', 'Lateral incisor', 'Canine', 'First molar', 'Second molar'];

  function isPrimaryTooth(n) {
    return n >= 51 && n <= 85;
  }

  function toothLabel(n) {
    const q = Math.floor(n / 10);
    const t = n % 10;
    if (isPrimaryTooth(n)) {
      return (PRIM_QUADS[q] || 'Primary') + ' · ' + (PRIM_TYPES[t] || 'Tooth');
    }
    return (PERM_QUADS[q] || 'Permanent') + ' · ' + (PERM_TYPES[t] || 'Tooth');
  }

  function notifyChanged() {
    window.dispatchEvent(new CustomEvent('odonto:findings-changed', {
      detail: { patientId, findings },
    }));
  }

  const api = async (url, method = 'GET', body) => {
    const res = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: body ? JSON.stringify(body) : undefined,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || (data.errors && Object.values(data.errors)[0][0]) || 'Request failed');
    return data;
  };

  // ---------------------------------------------------------- 3D viewer bridge
  const viewerFrame = $('odontoFrame');

  function postViewer(message) {
    if (!viewerFrame || !viewerFrame.contentWindow) return;
    viewerFrame.contentWindow.postMessage(message, window.location.origin);
  }

  function syncViewerFindings() {
    postViewer({ type: 'odonto:findings', findings });
  }

  function selectInViewer() {
    if (selected && !isPrimaryTooth(selected)) {
      postViewer({ type: 'odonto:select', fdi: selected });
    } else {
      postViewer({ type: 'odonto:clear' });
    }
  }

  window.addEventListener('message', (e) => {
    if (!viewerFrame || e.source !== viewerFrame.contentWindow) return;
    if (e.origin !== window.location.origin) return;

    const data = e.data || {};
    if (data.type === 'odonto:ready') {
      viewerReady = true;
      syncViewerFindings();
      selectInViewer();
    } else if (data.type === 'odonto:selected') {
      const n = data.fdi ? Number(data.fdi) : null;
      if (n !== selected) select(n, { fromViewer: true });
    }
  });

  // ----------------------------------------------------------- form helpers
  function setEntryCategory(category, selectedConditionId = null) {
    entryCategory = category === 'treatment' ? 'treatment' : 'condition';

    document.querySelectorAll('.odo-mode-btn[data-entry-category]').forEach((btn) => {
      const active = btn.dataset.entryCategory === entryCategory;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    const labelEl = $('condLabel');
    if (labelEl) {
      labelEl.textContent = entryCategory === 'treatment' ? 'Treatment' : 'Condition';
    }

    const selectEl = $('condSelect');
    if (selectEl) {
      const items = catalog.filter((c) => c.category === entryCategory);
      selectEl.innerHTML = '';
      items.forEach((c) => {
        const opt = document.createElement('option');
        opt.value = String(c.id);
        opt.dataset.applies = c.applies_to;
        opt.dataset.color = c.color || '#64748b';
        opt.textContent = c.label;
        selectEl.appendChild(opt);
      });
      if (selectedConditionId) {
        selectEl.value = String(selectedConditionId);
      }
    }

    syncFormLabels();
    syncSurface();
    syncColorPreview();
  }

  function syncFormLabels() {
    const heading = $('findingFormHeading');
    const saveBtn = $('saveFinding');
    if (editing) {
      if (heading) heading.textContent = 'Editing ' + (editing.label || 'entry');
      if (saveBtn) saveBtn.textContent = 'Save changes';
    } else {
      if (heading) heading.textContent = selected ? 'Record on tooth ' + selected : 'Add entry';
      if (saveBtn) saveBtn.textContent = entryCategory === 'treatment' ? 'Add treatment' : 'Add condition';
    }
  }

  function syncColorPreview() {
    const preview = $('condColorPreview');
    const selectEl = $('condSelect');
    if (!preview || !selectEl) return;
    const opt = selectEl.selectedOptions[0];
    preview.style.background = (opt && opt.dataset.color) || '#cbd5e1';
  }

  function setSurface(surface) {
    const val = surface && surface !== 'whole' ? surface : 'mesial';
    const selectEl = $('surfaceSelect');
    if (selectEl) selectEl.value = val;
    document.querySelectorAll('.odo-surface-pill[data-surface]').forEach((pill) => {
      pill.classList.toggle('active', pill.dataset.surface === val);
    });
  }

  function syncSurface() {
    const selectEl = $('condSelect');
    const wrap = $('surfaceWrap');
    if (!selectEl || !wrap) return;
    const opt = selectEl.selectedOptions[0];
    wrap.classList.toggle('d-none', !opt || opt.dataset.applies === 'tooth');
  }

  function resetForm() {
    editing = null;
    if (!$('findingForm')) return;
    $('findingId').value = '';
    $('notesInput').value = '';
    $('cancelEdit').classList.add('d-none');
    setSurface('mesial');
    setEntryCategory(entryCategory);
    syncFormLabels();
  }

  // --------------------------------------------------------------- page state
  function draw() {
    renderPanel();
    renderOverview();
    updateSelectionUI();
    if (viewerReady) syncViewerFindings();
  }

  function select(n, options = {}) {
    selected = n || null;
    resetForm();
    draw();
    if (!options.fromViewer) selectInViewer();
  }

  function updateSelectionUI() {
    const jump = $('toothJump');
    if (jump) {
      const has = selected && jump.querySelector('option[value="' + selected + '"]');
      jump.value = has ? String(selected) : '';
    }
    const clearBtn = $('clearToothBtn');
    if (clearBtn) clearBtn.classList.toggle('d-none', !selected);

    const label = $('selectedToothLabel');
    if (label) {
      if (!selected) {
        label.textContent = '';
      } else {
        const list = findings.filter((f) => Number(f.tooth) === Number(selected));
        const cCount = list.filter((f) => f.category === 'condition').length;
        const tCount = list.filter((f) => f.category === 'treatment').length;
        const parts = [];
        if (cCount) parts.push(cCount + ' condition' + (cCount === 1 ? '' : 's'));
        if (tCount) parts.push(tCount + ' treatment' + (tCount === 1 ? '' : 's'));
        label.textContent = 'Tooth ' + selected + (parts.length ? ' · ' + parts.join(', ') : ' · Healthy');
      }
    }
  }

  function renderFindingCard(f) {
    const meta = [];
    if (f.surface && f.surface !== 'whole') meta.push('Surface: ' + esc(f.surface));
    if (f.by) meta.push(esc(f.by));

    return (
      '<div class="odo-finding-item">' +
        '<div class="d-flex justify-content-between align-items-start gap-2">' +
          '<div class="fw-semibold text-dark small">' +
            '<span class="legend-dot" style="background:' + esc(f.color || '#64748b') + '"></span>' +
            esc(f.label) +
          '</div>' +
          (cfg.canEdit
            ? '<span class="text-nowrap">' +
                '<button class="btn btn-link btn-sm p-0 me-2 text-decoration-none" type="button" data-edit="' + f.id + '">Edit</button>' +
                '<button class="btn btn-link btn-sm text-danger p-0 text-decoration-none" type="button" data-del="' + f.id + '">Remove</button>' +
              '</span>'
            : '') +
        '</div>' +
        (meta.length ? '<div class="small text-secondary mt-1">' + meta.join(' · ') + '</div>' : '') +
        (f.notes ? '<div class="small text-dark mt-1">' + esc(f.notes) + '</div>' : '') +
      '</div>'
    );
  }

  function renderPanel() {
    const emptyEl = $('toothEmptyState');
    const emptyTitle = $('toothEmptyTitle');
    const emptyHint = $('toothEmptyHint');
    const inspectorEl = $('toothInspector');
    const titleEl = $('toothTitle');
    const subtitleEl = $('toothSubtitle');
    const typeBadgeEl = $('toothTypeBadge');
    const formEl = $('findingForm');

    if (!patientId || !selected) {
      if (titleEl) titleEl.textContent = 'Tooth details';
      if (subtitleEl) subtitleEl.classList.add('d-none');
      if (typeBadgeEl) typeBadgeEl.classList.add('d-none');
      if (inspectorEl) inspectorEl.classList.add('d-none');
      if (emptyEl) emptyEl.classList.remove('d-none');
      if (formEl) formEl.classList.add('d-none');

      if (emptyTitle && emptyHint) {
        if (!patientId) {
          emptyTitle.textContent = 'Select a patient first';
          emptyHint.textContent = 'Choose a patient above to load their dental chart.';
        } else {
          emptyTitle.textContent = 'No tooth selected';
          emptyHint.textContent = 'Click a tooth in the 3D chart or use Jump to tooth to record conditions and treatments.';
        }
      }
      return;
    }

    if (emptyEl) emptyEl.classList.add('d-none');
    if (inspectorEl) inspectorEl.classList.remove('d-none');

    if (titleEl) titleEl.textContent = 'Tooth ' + selected;
    if (subtitleEl) {
      subtitleEl.textContent = toothLabel(selected);
      subtitleEl.classList.remove('d-none');
    }
    if (typeBadgeEl) {
      typeBadgeEl.textContent = isPrimaryTooth(selected) ? 'Primary' : 'Permanent';
      typeBadgeEl.classList.remove('d-none');
    }

    const list = findings.filter((f) => Number(f.tooth) === Number(selected));
    const conds = list.filter((f) => f.category === 'condition');
    const treats = list.filter((f) => f.category === 'treatment');

    const condCountEl = $('toothCondCount');
    const treatCountEl = $('toothTreatmentsCount');
    if (condCountEl) condCountEl.textContent = String(conds.length);
    if (treatCountEl) treatCountEl.textContent = String(treats.length);

    const condListEl = $('toothConditionsList');
    if (condListEl) {
      condListEl.innerHTML = conds.length
        ? conds.map(renderFindingCard).join('')
        : '<div class="small text-secondary py-1 px-1">No conditions recorded for this tooth.</div>';
    }

    const treatListEl = $('toothTreatmentsList');
    if (treatListEl) {
      treatListEl.innerHTML = treats.length
        ? treats.map(renderFindingCard).join('')
        : '<div class="small text-secondary py-1 px-1">No treatments recorded for this tooth.</div>';
    }

    if (formEl) {
      formEl.classList.remove('d-none');
      syncFormLabels();
      syncSurface();
      syncColorPreview();
    }
  }

  function renderSummaryChips(items, emptyText) {
    if (!items.length) {
      return '<span class="small text-secondary">' + esc(emptyText) + '</span>';
    }
    return items.map((f) => {
      const isSel = selected && Number(f.tooth) === Number(selected);
      const surf = f.surface && f.surface !== 'whole' ? ' (' + esc(f.surface) + ')' : '';
      return (
        '<button type="button" class="odo-summary-chip' + (isSel ? ' is-selected' : '') + '" data-jump-tooth="' + f.tooth + '">' +
          '<span class="legend-dot me-0" style="background:' + esc(f.color || '#64748b') + '"></span>' +
          '<strong>' + f.tooth + '</strong>' +
          '<span>' + esc(f.label) + surf + '</span>' +
        '</button>'
      );
    }).join('');
  }

  function renderOverview() {
    const badgesWrap = $('chartSummaryBadges');
    const overviewCard = $('chartOverviewCard');

    if (!patientId) {
      if (badgesWrap) badgesWrap.classList.add('d-none');
      if (overviewCard) overviewCard.classList.add('d-none');
      return;
    }

    const allConds = findings.filter((f) => f.category === 'condition');
    const allTreats = findings.filter((f) => f.category === 'treatment');

    if (badgesWrap) badgesWrap.classList.remove('d-none');
    const cc = $('chartCondCount');
    const tc = $('chartTreatCount');
    if (cc) cc.textContent = allConds.length + ' ' + (allConds.length === 1 ? 'Condition' : 'Conditions');
    if (tc) tc.textContent = allTreats.length + ' ' + (allTreats.length === 1 ? 'Treatment' : 'Treatments');

    if (overviewCard) {
      overviewCard.classList.remove('d-none');
      const occ = $('overviewCondCount');
      const otc = $('overviewTreatCount');
      if (occ) occ.textContent = String(allConds.length);
      if (otc) otc.textContent = String(allTreats.length);

      const cBox = $('chartConditionsSummary');
      const tBox = $('chartTreatmentsSummary');
      if (cBox) cBox.innerHTML = renderSummaryChips(allConds, 'No conditions recorded yet.');
      if (tBox) tBox.innerHTML = renderSummaryChips(allTreats, 'No treatments recorded yet.');
    }
  }

  async function loadPatient(id) {
    patientId = id || null;
    selected = null;
    findings = [];
    resetForm();
    if ($('historyBtn')) $('historyBtn').disabled = !patientId;
    if (!patientId) {
      $('patientInfo').textContent = 'Select a patient to load the chart.';
      draw();
      selectInViewer();
      return;
    }
    const d = await api(cfg.findingsUrl + '/' + patientId + '/findings');
    findings = d.findings;
    $('patientInfo').innerHTML =
      '<div class="d-flex flex-wrap align-items-center gap-2">' +
        '<strong class="text-dark fs-6">' + esc(d.patient.name) + '</strong>' +
        '<span class="rec-meta-chip">' + esc(d.patient.code) + '</span>' +
        '<span class="rec-meta-chip">Age ' + esc(d.patient.age) + '</span>' +
        (d.patient.sex ? '<span class="rec-meta-chip">' + esc(d.patient.sex) + '</span>' : '') +
      '</div>';
    draw();
    selectInViewer();
    notifyChanged();
  }

  // ------------------------------------------------------------------- events
  if ($('patientSelect')) {
    $('patientSelect').addEventListener('change', (e) => loadPatient(e.target.value).catch((err) => alert(err.message)));
  }
  if ($('toothJump')) {
    $('toothJump').addEventListener('change', (e) => {
      if (e.target.value) select(Number(e.target.value));
    });
  }
  if ($('clearToothBtn')) {
    $('clearToothBtn').addEventListener('click', () => select(null));
  }

  if ($('chartOverviewCard')) {
    $('chartOverviewCard').addEventListener('click', (e) => {
      const chip = e.target.closest('[data-jump-tooth]');
      if (!chip) return;
      const tooth = Number(chip.dataset.jumpTooth);
      if (tooth) select(tooth);
    });
  }

  $('toothFindings').addEventListener('click', async (e) => {
    const ed = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-del]');
    try {
      if (ed) {
        const f = findings.find((x) => x.id == ed.dataset.edit);
        if (!f) return;
        editing = f;
        setEntryCategory(f.category === 'treatment' ? 'treatment' : 'condition', f.condition_id);
        setSurface(f.surface);
        $('notesInput').value = f.notes || '';
        $('cancelEdit').classList.remove('d-none');
        syncFormLabels();
        syncSurface();
        syncColorPreview();
      } else if (del && confirm('Remove this entry? It stays in the history log.')) {
        await api(cfg.findingsUrl + '/findings/' + del.dataset.del, 'DELETE');
        findings = findings.filter((x) => x.id != del.dataset.del);
        if (editing && editing.id == del.dataset.del) resetForm();
        draw();
        notifyChanged();
      }
    } catch (err) {
      alert(err.message);
    }
  });

  if (cfg.canEdit) {
    document.querySelectorAll('.odo-mode-btn[data-entry-category]').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (editing) return; // keep current item's category while editing
        setEntryCategory(btn.dataset.entryCategory);
      });
    });

    if ($('surfacePills')) {
      $('surfacePills').addEventListener('click', (e) => {
        const pill = e.target.closest('.odo-surface-pill[data-surface]');
        if (pill) setSurface(pill.dataset.surface);
      });
    }

    $('condSelect').addEventListener('change', () => {
      syncSurface();
      syncColorPreview();
    });

    $('cancelEdit').addEventListener('click', () => {
      resetForm();
      renderPanel();
    });

    $('findingForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const opt = $('condSelect').selectedOptions[0];
      if (!opt) return;
      const applies = opt.dataset.applies;
      const body = {
        condition_code_id: $('condSelect').value,
        surface: applies === 'tooth' ? 'whole' : $('surfaceSelect').value,
        notes: $('notesInput').value,
      };
      if (visitRecordId) body.visit_record_id = visitRecordId;
      try {
        if (editing) {
          const f = await api(cfg.findingsUrl + '/findings/' + editing.id, 'PUT', body);
          findings = findings.map((x) => (x.id === f.id ? f : x));
        } else {
          const f = await api(cfg.findingsUrl + '/' + patientId + '/findings', 'POST', { ...body, tooth_number: selected });
          findings = findings.filter((x) => x.id !== f.id).concat(f);
        }
        resetForm();
        draw();
        notifyChanged();
      } catch (err) {
        alert(err.message);
      }
    });
  }

  if ($('historyBtn')) {
  $('historyBtn').addEventListener('click', async () => {
    const rows = await api(cfg.findingsUrl + '/' + patientId + '/history' + (selected ? '?tooth=' + selected : ''));
    const title = $('historyModalTitle');
    if (title) title.textContent = selected ? 'Change history — Tooth ' + selected : 'Change history';
    const label = (v) => v ? esc(v.condition) + (v.surface && v.surface !== 'whole' ? ' (' + esc(v.surface) + ')' : '') : '—';
    $('historyBody').innerHTML = rows.length
      ? '<div class="table-responsive"><table class="table table-sm rec-table"><thead><tr><th>When</th><th>Tooth</th><th>Action</th><th>Before</th><th>After</th><th>By</th></tr></thead><tbody>' +
        rows.map((h) => '<tr><td class="text-nowrap">' + esc(h.at) + '</td><td><strong>' + h.tooth + '</strong></td><td><span class="badge text-bg-secondary">' + esc(h.action) + '</span></td><td>' + label(h.old) + '</td><td>' + label(h.new) + '</td><td>' + esc(h.by) + '</td></tr>').join('') +
        '</tbody></table></div>'
      : '<p class="text-secondary mb-0">No history yet.</p>';
    bootstrap.Modal.getOrCreateInstance($('historyModal')).show();
  });
  }

  if (cfg.canEdit) {
    setEntryCategory('condition');
  }
  draw();
  if (cfg.selected) {
    if ($('patientSelect')) $('patientSelect').value = cfg.selected;
    loadPatient(cfg.selected).catch((err) => alert(err.message));
  }
})();

/* Digital odontogram (FDI).
   The 3D viewer is the new Dental Chart viewer served from
   /odontogram-viewer/ inside an iframe. Findings still come from
   /odontogram/{patient}/findings; the parent page bridges them to the
   viewer and mirrors the viewer's tooth selection in the side panel. */
(() => {
  'use strict';

  const cfg = window.ODONTO;
  const $ = (id) => document.getElementById(id);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const PRIMARY_LAYOUT = {
    upperP: [[55, 54, 53, 52, 51], [61, 62, 63, 64, 65]],
    lowerP: [[85, 84, 83, 82, 81], [71, 72, 73, 74, 75]],
  };

  let patientId = null, findings = [], selected = null, editing = null;
  let viewerReady = false;
  const visitRecordId = cfg.visitRecordId ? Number(cfg.visitRecordId) : null;

  function notifyChanged() {
    window.dispatchEvent(new CustomEvent('odonto:findings-changed', {
      detail: { patientId, findings },
    }));
  }

  const api = async (url, method = 'GET', body) => {
    const res = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: body ? JSON.stringify(body) : undefined });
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

  function isPrimaryTooth(n) {
    return n >= 51 && n <= 85;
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

  // ---------------------------------------------------------- primary 2D chart
  function primaryVisible() {
    const wrap = $('primaryWrap');
    return wrap && !wrap.classList.contains('d-none');
  }

  function drawPrimaryRow(el, halves) {
    if (!el) return;
    el.replaceChildren();
    halves.forEach((half, i) => {
      if (i) { const g = document.createElement('div'); g.className = 'tooth-gap'; el.appendChild(g); }
      half.forEach((n) => {
        const list = findings.filter((f) => f.tooth === n);
        const t = document.createElement('div');
        t.className = 'tooth' + (selected === n ? ' selected' : '') + (list.some((f) => f.code === 'MISSING' || f.code === 'EXTRACTED') ? ' missing' : '');
        const whole = list.find((f) => f.surface === 'whole');
        const main = whole || list[0];
        t.innerHTML = '<div>' + n + '</div><div class="crown"' + (main ? ' style="background:' + main.color + '"' : '') + '>' +
          (main ? '<span class="mark">' + esc(main.code.slice(0, 3)) + '</span>' : '') + '</div>' +
          (list.length > 1 ? '<div class="dots">' + list.slice(0, 3).map((f) => '<i style="background:' + f.color + '"></i>').join('') + '</div>' : '');
        t.title = list.map((f) => f.label + (f.surface !== 'whole' ? ' (' + f.surface + ')' : '')).join(', ') || 'No findings';
        t.addEventListener('click', () => select(n));
        el.appendChild(t);
      });
    });
  }

  function drawPrimaryRows() {
    if (!primaryVisible()) return;
    drawPrimaryRow($('rowUpperP'), PRIMARY_LAYOUT.upperP);
    drawPrimaryRow($('rowLowerP'), PRIMARY_LAYOUT.lowerP);
  }

  // --------------------------------------------------------------- page state
  function draw() {
    drawPrimaryRows();
    renderPanel();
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
    const label = $('selectedToothLabel');
    if (label) {
      if (!selected) {
        label.textContent = '';
      } else {
        const count = findings.filter((f) => f.tooth === selected).length;
        label.textContent = 'Selected: tooth ' + selected + (count ? ' · ' + count + ' finding' + (count === 1 ? '' : 's') : '');
      }
    }
  }

  function renderPanel() {
    const box = $('toothFindings');
    if (!patientId) { box.textContent = 'Select a patient first.'; return; }
    if (!selected) {
      box.textContent = 'Select a tooth.';
      $('toothTitle').textContent = 'Tooth details';
      if ($('findingForm')) $('findingForm').classList.add('d-none');
      return;
    }
    $('toothTitle').textContent = 'Tooth ' + selected;
    const list = findings.filter((f) => f.tooth === selected);
    box.innerHTML = list.length ? list.map((f) =>
      '<div class="border rounded-3 p-2 mb-2"><div class="d-flex justify-content-between"><strong><span class="legend-dot" style="background:' + f.color + '"></span>' + esc(f.label) + '</strong>' +
      (cfg.canEdit ? '<span><button class="btn btn-link btn-sm p-0 me-2" data-edit="' + f.id + '">Edit</button><button class="btn btn-link btn-sm text-danger p-0" data-del="' + f.id + '">Remove</button></span>' : '') + '</div>' +
      '<div class="small text-secondary">' + (f.surface !== 'whole' ? 'Surface: ' + esc(f.surface) + ' · ' : '') + esc(f.category) + (f.by ? ' · ' + esc(f.by) : '') + '</div>' +
      (f.notes ? '<div class="small mt-1">' + esc(f.notes) + '</div>' : '') + '</div>').join('') : '<span class="text-secondary">No findings recorded — tooth is considered healthy.</span>';
    if ($('findingForm')) { $('findingForm').classList.remove('d-none'); syncSurface(); }
  }

  function syncSurface() {
    const opt = $('condSelect').selectedOptions[0];
    $('surfaceWrap').classList.toggle('d-none', !opt || opt.dataset.applies === 'tooth');
  }

  function resetForm() {
    editing = null;
    if (!$('findingForm')) return;
    $('findingId').value = ''; $('notesInput').value = ''; $('saveFinding').textContent = 'Add finding'; $('cancelEdit').classList.add('d-none');
  }

  async function loadPatient(id) {
    patientId = id || null; selected = null; findings = []; resetForm();
    if ($('historyBtn')) $('historyBtn').disabled = !patientId;
    if (!patientId) {
      $('patientInfo').textContent = 'Select a patient to load the chart.';
      draw();
      selectInViewer();
      return;
    }
    const d = await api(cfg.findingsEndpoint || (cfg.findingsUrl + '/' + patientId + '/findings'));
    findings = d.findings;
    $('patientInfo').innerHTML = '<strong>' + esc(d.patient.name) + '</strong> · ' + esc(d.patient.code) + ' · Age ' + d.patient.age + (d.patient.sex ? ' · ' + esc(d.patient.sex) : '');
    if (d.patient.age < 13 && $('showPrimary')) $('showPrimary').checked = true;
    if ($('primaryWrap') && $('showPrimary')) {
      $('primaryWrap').classList.toggle('d-none', !$('showPrimary').checked);
    }
    draw();
    selectInViewer();
    notifyChanged();
  }

  // ------------------------------------------------------------------- events
  if ($('patientSelect')) {
    $('patientSelect').addEventListener('change', (e) => loadPatient(e.target.value).catch((err) => alert(err.message)));
  }
  if ($('showPrimary')) {
    $('showPrimary').addEventListener('change', (e) => {
      $('primaryWrap').classList.toggle('d-none', !e.target.checked);
      draw();
    });
  }
  if ($('toothJump')) {
    $('toothJump').addEventListener('change', (e) => {
      if (e.target.value) select(Number(e.target.value));
    });
  }

  $('toothFindings').addEventListener('click', async (e) => {
    const ed = e.target.closest('[data-edit]'), del = e.target.closest('[data-del]');
    try {
      if (ed) {
        const f = findings.find((x) => x.id == ed.dataset.edit); editing = f;
        $('condSelect').value = f.condition_id; $('surfaceSelect').value = f.surface === 'whole' ? 'mesial' : f.surface;
        $('notesInput').value = f.notes || ''; $('saveFinding').textContent = 'Save changes'; $('cancelEdit').classList.remove('d-none'); syncSurface();
      } else if (del && confirm('Remove this finding? It stays in the history log.')) {
        await api(cfg.findingsUrl + '/findings/' + del.dataset.del, 'DELETE');
        findings = findings.filter((x) => x.id != del.dataset.del); draw(); notifyChanged();
      }
    } catch (err) { alert(err.message); }
  });

  if (cfg.canEdit) {
    $('condSelect').addEventListener('change', syncSurface);
    $('cancelEdit').addEventListener('click', () => { resetForm(); renderPanel(); });
    $('findingForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const applies = $('condSelect').selectedOptions[0].dataset.applies;
      const body = { condition_code_id: $('condSelect').value, surface: applies === 'tooth' ? 'whole' : $('surfaceSelect').value, notes: $('notesInput').value };
      if (visitRecordId) body.visit_record_id = visitRecordId;
      try {
        if (editing) {
          const f = await api(cfg.findingsUrl + '/findings/' + editing.id, 'PUT', body);
          findings = findings.map((x) => (x.id === f.id ? f : x));
        } else {
          const f = await api(cfg.findingsUrl + '/' + patientId + '/findings', 'POST', { ...body, tooth_number: selected });
          findings = findings.filter((x) => x.id !== f.id).concat(f);
        }
        resetForm(); draw(); notifyChanged();
      } catch (err) { alert(err.message); }
    });
  }

  if ($('historyBtn')) $('historyBtn').addEventListener('click', async () => {
    const rows = await api(cfg.findingsUrl + '/' + patientId + '/history' + (selected ? '?tooth=' + selected : ''));
    const label = (v) => v ? esc(v.condition) + (v.surface && v.surface !== 'whole' ? ' (' + esc(v.surface) + ')' : '') : '—';
    $('historyBody').innerHTML = rows.length ? '<table class="table table-sm"><thead><tr><th>When</th><th>Tooth</th><th>Action</th><th>Before</th><th>After</th><th>By</th></tr></thead><tbody>' +
      rows.map((h) => '<tr><td class="text-nowrap">' + esc(h.at) + '</td><td>' + h.tooth + '</td><td><span class="badge text-bg-secondary">' + h.action + '</span></td><td>' + label(h.old) + '</td><td>' + label(h.new) + '</td><td>' + esc(h.by) + '</td></tr>').join('') + '</tbody></table>'
      : '<p class="text-secondary">No history yet.</p>';
    bootstrap.Modal.getOrCreateInstance($('historyModal')).show();
  });

  draw();
  if (cfg.selected) {
    if ($('patientSelect')) $('patientSelect').value = cfg.selected;
    if (Array.isArray(cfg.initialFindings) && cfg.patientMeta) {
      patientId = Number(cfg.selected);
      findings = cfg.initialFindings;
      const p = cfg.patientMeta;
      $('patientInfo').innerHTML = '<strong>' + esc(p.name) + '</strong> · ' + esc(p.code) + ' · Age ' + esc(p.age) + (p.sex ? ' · ' + esc(p.sex) : '');
      if (p.age < 13 && $('showPrimary')) $('showPrimary').checked = true;
      if ($('primaryWrap') && $('showPrimary')) $('primaryWrap').classList.toggle('d-none', !$('showPrimary').checked);
      if ($('historyBtn')) $('historyBtn').hidden = !!cfg.hideHistory;
      draw();
      selectInViewer();
      notifyChanged();
    } else {
      loadPatient(cfg.selected);
    }
  }
})();

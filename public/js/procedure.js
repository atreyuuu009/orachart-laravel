/* Procedure screen (Task 2).
   - Notes autosave (PATCH JSON) on blur and via Save draft.
   - Prescription rows are added/removed through JSON endpoints.
   - Finish calls the server, which runs BookingService::complete().
   The odontogram itself is handled by js/odontogram.js. */
(() => {
  'use strict';

  const cfg = window.PROCEDURE;
  if (!cfg) return;

  const $ = (id) => document.getElementById(id);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const noteFields = ['chief_complaint', 'diagnosis', 'clinical_notes', 'height_cm', 'weight_kg'];
  let savingNotes = false;
  let notesSaveQueued = false;

  async function request(url, method = 'GET', body) {
    const res = await fetch(url, {
      method,
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      const err = new Error(data.message || (data.errors && Object.values(data.errors)[0][0]) || 'Request failed');
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  function collectNotes() {
    const body = {};
    noteFields.forEach((field) => {
      const el = $(field);
      if (el) body[field] = el.value;
    });
    return body;
  }

  function setNotesStatus(text, tone = 'secondary') {
    const el = $('notesStatus');
    if (!el) return;
    el.className = 'small text-' + tone;
    el.textContent = text;
  }

  function setNoteButtonsDisabled(disabled) {
    ['saveNotesBtn', 'saveDraftFooter'].forEach((id) => {
      const btn = $(id);
      if (btn) btn.disabled = disabled;
    });
  }

  async function saveNotes() {
    if (cfg.readOnly) return;
    if (savingNotes) {
      notesSaveQueued = true;
      return;
    }

    savingNotes = true;
    setNoteButtonsDisabled(true);
    setNotesStatus('Saving draft…');

    try {
      const data = await request(cfg.notesUrl, 'PATCH', collectNotes());
      setNotesStatus('Draft saved ' + (data.saved_at ? 'at ' + data.saved_at : ''), 'success');
    } catch (err) {
      setNotesStatus(err.message, 'danger');
    } finally {
      savingNotes = false;
      setNoteButtonsDisabled(false);
      if (notesSaveQueued) {
        notesSaveQueued = false;
        saveNotes();
      }
    }
  }

  if (!cfg.readOnly) {
    noteFields.forEach((field) => {
      const el = $(field);
      if (el) el.addEventListener('blur', () => saveNotes());
    });

    ['saveNotesBtn', 'saveDraftFooter'].forEach((id) => {
      const btn = $(id);
      if (btn) btn.addEventListener('click', () => saveNotes());
    });
  }

  // ---------------------------------------------------------- prescriptions
  function emptyPrescriptionRow() {
    const tbody = $('prescriptionRows');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.dataset.empty = '1';
    const td = document.createElement('td');
    td.colSpan = cfg.readOnly ? 5 : 6;
    td.className = 'proc-empty';
    td.textContent = 'No prescriptions for this visit yet.';
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function appendPrescriptionRow(p) {
    const tbody = $('prescriptionRows');
    if (!tbody) return;

    const empty = tbody.querySelector('[data-empty]');
    if (empty) empty.remove();

    const tr = document.createElement('tr');
    tr.dataset.prescriptionId = p.id;

    [
      ['medication_name', true],
      ['dosage', false],
      ['frequency', false],
      ['duration', false],
      ['instructions', false],
    ].forEach(([key, strong]) => {
      const td = document.createElement('td');
      if (strong) td.className = 'fw-semibold';
      td.textContent = p[key] || '—';
      tr.appendChild(td);
    });

    if (!cfg.readOnly) {
      const td = document.createElement('td');
      td.className = 'text-end';
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-link text-danger p-0';
      btn.dataset.removePrescription = p.id;
      btn.textContent = 'Remove';
      td.appendChild(btn);
      tr.appendChild(td);
    }

    tbody.appendChild(tr);
  }

  const prescriptionForm = $('prescriptionForm');
  if (prescriptionForm && !cfg.readOnly) {
    prescriptionForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submit = prescriptionForm.querySelector('button[type="submit"]');
      const body = Object.fromEntries(new FormData(prescriptionForm).entries());
      if (!String(body.medication_name || '').trim()) return;

      submit.disabled = true;
      try {
        const data = await request(cfg.prescriptionsUrl, 'POST', body);
        appendPrescriptionRow(data.prescription);
        prescriptionForm.reset();
      } catch (err) {
        window.alert(err.message);
      } finally {
        submit.disabled = false;
      }
    });
  }

  const prescriptionRows = $('prescriptionRows');
  if (prescriptionRows && !cfg.readOnly) {
    prescriptionRows.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-remove-prescription]');
      if (!btn) return;
      if (!window.confirm('Remove this prescription?')) return;

      btn.disabled = true;
      try {
        await request(cfg.prescriptionsUrl + '/' + btn.dataset.removePrescription, 'DELETE');
        btn.closest('tr')?.remove();
        if (!prescriptionRows.querySelector('tr')) emptyPrescriptionRow();
      } catch (err) {
        window.alert(err.message);
        btn.disabled = false;
      }
    });
  }

  // ------------------------------------------------ findings added today
  function renderTodayFindings(findings) {
    const body = $('todayFindingsBody');
    if (!body) return;

    const rows = (findings || []).filter(
      (f) => Number(f.visit_record_id) === Number(cfg.visitRecordId)
    );

    const count = $('todayFindingsCount');
    if (count) count.textContent = String(rows.length);

    body.replaceChildren();
    if (!rows.length) {
      const empty = document.createElement('div');
      empty.className = 'text-secondary small';
      empty.textContent = 'No findings recorded for this visit yet.';
      body.appendChild(empty);
      return;
    }

    const list = document.createElement('ul');
    list.className = 'list-unstyled mb-0';

    rows.forEach((f) => {
      const li = document.createElement('li');
      li.className = 'd-flex flex-wrap align-items-center gap-2 border-bottom py-2';

      const dot = document.createElement('span');
      dot.className = 'legend-dot me-0';
      dot.style.background = f.color || '#999';
      li.appendChild(dot);

      const cat = document.createElement('span');
      const isTreatment = f.category === 'treatment';
      cat.className = 'apt-badge ' + (isTreatment ? 'odo-cat-badge-treatment' : 'odo-cat-badge-condition');
      cat.textContent = isTreatment ? 'Treatment' : 'Condition';
      li.appendChild(cat);

      const tooth = document.createElement('span');
      tooth.className = 'fw-semibold text-dark';
      tooth.textContent = 'Tooth ' + f.tooth;
      li.appendChild(tooth);

      const label = document.createElement('span');
      label.textContent = f.label || '—';
      li.appendChild(label);

      if (f.surface && f.surface !== 'whole') {
        const surface = document.createElement('span');
        surface.className = 'text-secondary small';
        surface.textContent = '(' + f.surface + ')';
        li.appendChild(surface);
      }

      if (f.notes) {
        const notes = document.createElement('span');
        notes.className = 'text-secondary small';
        notes.textContent = '— ' + f.notes;
        li.appendChild(notes);
      }

      list.appendChild(li);
    });

    body.appendChild(list);
  }

  window.addEventListener('odonto:findings-changed', (e) => {
    renderTodayFindings(e.detail?.findings || []);
  });

  // ------------------------------------------------------- lab / scan requests
  function emptyLabRow() {
    const tbody = $('labRequestRows');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.dataset.empty = '1';
    const td = document.createElement('td');
    td.colSpan = cfg.readOnly ? 3 : 4;
    td.className = 'proc-empty';
    td.textContent = 'No lab or scan requests for this visit yet.';
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function appendLabRow(lab) {
    const tbody = $('labRequestRows');
    if (!tbody) return;

    const empty = tbody.querySelector('[data-empty]');
    if (empty) empty.remove();

    const tr = document.createElement('tr');
    tr.dataset.labId = lab.id;

    const tdScan = document.createElement('td');
    tdScan.className = 'fw-semibold';
    tdScan.textContent = lab.scan_type || '—';
    tr.appendChild(tdScan);

    const tdReason = document.createElement('td');
    tdReason.textContent = lab.reason || '—';
    tr.appendChild(tdReason);

    const tdStatus = document.createElement('td');
    tdStatus.textContent = lab.status || 'Requested';
    tr.appendChild(tdStatus);

    if (!cfg.readOnly) {
      const tdAction = document.createElement('td');
      tdAction.className = 'text-end';
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-link text-danger p-0';
      btn.dataset.removeLab = lab.id;
      btn.textContent = 'Remove';
      tdAction.appendChild(btn);
      tr.appendChild(tdAction);
    }

    tbody.appendChild(tr);
  }

  const labRequestForm = $('labRequestForm');
  if (labRequestForm && !cfg.readOnly && cfg.labRequestsUrl) {
    labRequestForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submit = labRequestForm.querySelector('button[type="submit"]');
      const body = Object.fromEntries(new FormData(labRequestForm).entries());
      if (!String(body.scan_type || '').trim()) return;

      submit.disabled = true;
      try {
        const data = await request(cfg.labRequestsUrl, 'POST', body);
        appendLabRow(data.lab_request);
        labRequestForm.reset();
      } catch (err) {
        window.alert(err.message);
      } finally {
        submit.disabled = false;
      }
    });
  }

  const labRequestRows = $('labRequestRows');
  if (labRequestRows && !cfg.readOnly && cfg.labRequestsUrl) {
    labRequestRows.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-remove-lab]');
      if (!btn) return;
      if (!window.confirm('Remove this lab / scan request?')) return;

      btn.disabled = true;
      try {
        await request(cfg.labRequestsUrl + '/' + btn.dataset.removeLab, 'DELETE');
        btn.closest('tr')?.remove();
        if (!labRequestRows.querySelector('tr')) emptyLabRow();
      } catch (err) {
        window.alert(err.message);
        btn.disabled = false;
      }
    });
  }

  // ---------------------------------------------------------- finish
  async function finishProcedure(confirmIncomplete = false) {
    const body = { ...collectNotes(), confirm_incomplete: confirmIncomplete ? 1 : 0 };

    let data;
    try {
      data = await request(cfg.finishUrl, 'POST', body);
    } catch (err) {
      if (err.status === 422 && err.data?.requires_confirmation) {
        const missing = (err.data.missing || []).join(' and ') || 'Diagnosis and clinical notes';
        const message = err.data.message + '\n\n' + missing + ' is missing. Finish the procedure anyway?';
        if (window.confirm(message)) return finishProcedure(true);
        return;
      }
      throw err;
    }

    window.location.href = data.redirect;
  }

  const finishBtn = $('finishBtn');
  if (finishBtn && !cfg.readOnly) {
    finishBtn.addEventListener('click', async () => {
      finishBtn.disabled = true;
      const original = finishBtn.innerHTML;
      finishBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Finishing…';
      try {
        await finishProcedure(false);
      } catch (err) {
        window.alert(err.message);
      } finally {
        finishBtn.disabled = false;
        finishBtn.innerHTML = original;
      }
    });
  }
})();

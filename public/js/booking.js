/* Booking / reschedule: procedure picker, slot loading, temporary slot hold */
(() => {
  const cfg = window.BOOKING || {};
  const $ = (id) => document.getElementById(id);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const serviceId = $('serviceId'), dateInput = $('dateInput'), dentist = $('dentistSelect'),
        emergency = $('emergency'), grid = $('slotGrid'), msg = $('slotMsg'),
        timeInput = $('timeInput'), holdBox = $('holdBox'), form = $('bookingForm');
  let timer = null, loadToken = 0, heldSlotLabel = '', heldDentistName = '';

  const STATE_LABEL = { taken: 'Taken', notice: 'Too soon', full: 'Day full', emergency: 'Reserved' };

  function updateSummary() {
    const sumPat = $('summaryPatient');
    if (!sumPat) return;
    const sumPatSub = $('summaryPatientSub'), sumProc = $('summaryProc'), sumProcSub = $('summaryProcSub'),
          sumDent = $('summaryDentist'), sumWhen = $('summaryWhen'), sumEmerg = $('summaryEmergencyBadge');

    if (pmNew && pmNew.checked) {
      const fn = ($('first_name')?.value || '').trim();
      const ln = ($('last_name')?.value || '').trim();
      const phone = ($('contact_number')?.value || '').trim();
      sumPat.textContent = (fn || ln) ? `${fn} ${ln}`.trim() : 'New / walk-in patient';
      sumPatSub.textContent = phone ? `Walk-in · ${phone}` : 'Enter walk-in name and contact number';
    } else {
      const sel = $('patientSelect');
      const opt = sel && sel.selectedOptions ? sel.selectedOptions[0] : null;
      if (opt && opt.value) {
        sumPat.textContent = opt.dataset.name || opt.textContent;
        sumPatSub.textContent = [opt.dataset.code, opt.dataset.phone].filter(Boolean).join(' · ') || 'Registered patient';
      } else {
        sumPat.textContent = 'Not selected yet';
        sumPatSub.textContent = 'Choose a registered patient or enter walk-in details';
      }
    }

    const procTitleEl = $('procTitle'), metaEl = $('procMeta');
    if (serviceId.value && procTitleEl) {
      sumProc.textContent = procTitleEl.textContent;
      sumProcSub.textContent = metaEl ? metaEl.textContent : '';
    } else {
      sumProc.textContent = 'Not selected yet';
      sumProcSub.textContent = 'Duration and price appear after selection';
    }

    if (dentist) {
      const dOpt = dentist.selectedOptions ? dentist.selectedOptions[0] : null;
      sumDent.textContent = (dentist.value && dOpt) ? dOpt.textContent : (heldDentistName ? `${heldDentistName} (auto-assigned)` : 'No preference – assign available');
    }

    if (dateInput && dateInput.value && timeInput.value && heldSlotLabel) {
      sumWhen.textContent = `${dateInput.value} · ${heldSlotLabel}`;
    } else if (dateInput && dateInput.value) {
      sumWhen.textContent = `${dateInput.value} · Select a time slot`;
    } else {
      sumWhen.textContent = 'Pick a date and available slot';
    }

    if (sumEmerg && emergency) sumEmerg.classList.toggle('d-none', !emergency.checked);
  }

  function params() {
    const p = new URLSearchParams({ service_id: serviceId.value, date: dateInput.value, emergency: emergency.checked ? 1 : 0 });
    if (dentist.value) p.set('dentist_id', dentist.value);
    if (cfg.exclude) p.set('exclude', cfg.exclude);
    return p;
  }

  function clearSelection() {
    timeInput.value = ''; heldSlotLabel = ''; heldDentistName = '';
    holdBox.classList.add('d-none'); clearInterval(timer);
    grid.querySelectorAll('.slot.selected').forEach((b) => b.classList.remove('selected'));
    updateSummary();
  }

  async function loadSlots() {
    clearSelection(); grid.replaceChildren();
    if (!serviceId.value || !dateInput.value) { msg.textContent = 'Choose a procedure and a date to see available times.'; return; }
    const token = ++loadToken;
    msg.textContent = 'Loading available times…';
    try {
      const res = await fetch(cfg.slotsUrl + '?' + params(), { headers: { Accept: 'application/json' } });
      if (token !== loadToken) return;
      if (!res.ok) { msg.textContent = 'Could not load times. Please check the date and try again.'; return; }
      const data = await res.json();
      if (data.message) { msg.textContent = data.message; return; }
      const open = data.slots.filter((s) => s.state === 'open').length;
      msg.textContent = open ? 'Pick a time. It is held for you while you finish the form.' : 'No times are available on this date. Please try another day.';
      data.slots.forEach((s) => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'slot'; b.dataset.time = s.time; b.disabled = s.state !== 'open';
        b.innerHTML = s.label + (s.state !== 'open' ? '<small>' + (STATE_LABEL[s.state] || '') + '</small>' : '');
        if (s.state === 'open') b.addEventListener('click', () => hold(b, s));
        grid.appendChild(b);
      });
    } catch (e) { msg.textContent = 'Network error while loading times.'; }
  }

  async function hold(btn, slot) {
    clearSelection();
    const body = { service_id: serviceId.value, date: dateInput.value, time: slot.time, emergency: emergency.checked ? 1 : 0 };
    if (dentist.value) body.dentist_id = dentist.value;
    if (cfg.exclude) body.exclude = cfg.exclude;
    const res = await fetch(cfg.holdUrl, {
      method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) { alert(data.message || 'That time is no longer available.'); loadSlots(); return; }
    btn.classList.add('selected'); timeInput.value = slot.time;
    heldSlotLabel = slot.label; heldDentistName = data.dentist_name || '';
    updateSummary();
    let left = data.seconds;
    const render = () => {
      const m = Math.floor(left / 60), s = String(left % 60).padStart(2, '0');
      holdBox.innerHTML = '<strong>' + slot.label + '</strong> with <strong>' + data.dentist_name + '</strong> is held for you for ' + m + ':' + s;
    };
    holdBox.classList.remove('d-none'); render();
    timer = setInterval(() => {
      left--; if (left <= 0) { clearInterval(timer); alert('Your held time expired. Please pick a time again.'); loadSlots(); } else render();
    }, 1000);
  }

  [dateInput, dentist, emergency].forEach((el) => el && el.addEventListener('change', loadSlots));

  // emergency box
  const eBox = $('emergencyBox'), eCard = $('emergencyCard');
  const syncEmergency = () => {
    if (eBox) { eBox.classList.toggle('d-none', !emergency.checked); eBox.querySelector('textarea').required = emergency.checked; }
    if (eCard) eCard.classList.toggle('is-active', !!emergency.checked);
    updateSummary();
  };
  emergency && emergency.addEventListener('change', syncEmergency); syncEmergency();

  // procedure modal (booking page only)
  const procBtn = $('procBtn');
  if (procBtn) {
    const meta = $('procMeta'), procTitle = $('procTitle'), procAction = $('procActionLabel');
    const syncProcPicked = () => {
      document.querySelectorAll('.proc-option').forEach((o) => {
        const r = o.querySelector('input[name=proc_pick]');
        o.classList.toggle('is-picked', !!(r && r.checked));
      });
    };
    document.querySelectorAll('input[name=proc_pick]').forEach((r) => r.addEventListener('change', syncProcPicked));
    const apply = (radio) => {
      serviceId.value = radio.value;
      if (procTitle) procTitle.textContent = radio.dataset.name;
      else procBtn.textContent = radio.dataset.name;
      if (procAction) procAction.textContent = 'Change';
      procBtn.classList.add('is-selected');
      meta.textContent = 'About ' + radio.dataset.duration + ' · ' + radio.dataset.price;
      syncProcPicked();
      updateSummary();
      loadSlots();
    };
    $('procOk').addEventListener('click', () => { const r = document.querySelector('input[name=proc_pick]:checked'); if (r) apply(r); });
    $('procSearch').addEventListener('input', (e) => {
      const q = e.target.value.toLowerCase();
      document.querySelectorAll('.proc-option').forEach((o) => o.classList.toggle('d-none', !o.dataset.name.includes(q)));
      document.querySelectorAll('.proc-group').forEach((g) => g.classList.toggle('d-none', !g.querySelector('.proc-option:not(.d-none)')));
    });
    if (serviceId.value) { const r = document.querySelector('input[name=proc_pick][value="' + serviceId.value + '"]'); if (r) { r.checked = true; apply(r); } }
  }

  // staff: existing vs walk-in + quick search + preview + live summary
  const pmNew = $('pmNew'), patientSelect = $('patientSelect'), patientSearch = $('patientQuickSearch');
  const syncPatientPreview = () => {
    const preview = $('selectedPatientPreview');
    if (!preview || !patientSelect) return;
    const opt = patientSelect.selectedOptions ? patientSelect.selectedOptions[0] : null;
    if (opt && opt.value) {
      $('previewAvatar').textContent = opt.dataset.initials || 'PT';
      $('previewName').textContent = opt.dataset.name || opt.textContent;
      $('previewMeta').textContent = [opt.dataset.code, opt.dataset.phone].filter(Boolean).join(' · ');
      preview.classList.remove('d-none');
    } else {
      preview.classList.add('d-none');
    }
    updateSummary();
  };
  if (patientSelect) {
    patientSelect.addEventListener('change', syncPatientPreview);
    syncPatientPreview();
  }
  if (patientSearch && patientSelect) {
    const emptyMsg = $('patientSearchEmpty');
    patientSearch.addEventListener('input', () => {
      const q = patientSearch.value.trim().toLowerCase();
      let matches = 0;
      Array.from(patientSelect.options).forEach((opt, i) => {
        if (i === 0) return;
        const show = !q || opt.textContent.toLowerCase().includes(q);
        opt.hidden = !show;
        if (show) matches++;
      });
      if (emptyMsg) emptyMsg.classList.toggle('d-none', matches > 0 || !q);
    });
  }
  if (pmNew) {
    const pill = $('patientModePill');
    const sync = () => {
      const isNew = pmNew.checked;
      $('newBox').classList.toggle('d-none', !isNew);
      $('existingBox').classList.toggle('d-none', isNew);
      if (pill) pill.textContent = isNew ? 'Walk-in' : 'Registered';
      document.querySelectorAll('[data-pm-btn]').forEach((b) => {
        b.classList.toggle('active', b.dataset.pmBtn === (isNew ? 'new' : 'existing'));
      });
      updateSummary();
    };
    document.querySelectorAll('input[name=patient_mode]').forEach((r) => r.addEventListener('change', sync));
    ['first_name', 'last_name', 'contact_number'].forEach((id) => $(id)?.addEventListener('input', updateSummary));
    sync();
  }

  // patient: health-change box + urgent hint + notes counter
  const hc = $('hChanged'); if (hc) { const s = () => $('healthBox').classList.toggle('d-none', !hc.checked); hc.addEventListener('change', s); s(); }
  const notes = $('notes'), notesCount = $('notesCount');
  if (notes) {
    const syncNotes = () => {
      $('urgentHint').classList.toggle('d-none', !(/\b(swollen|swelling|bleeding)\b/i.test(notes.value) && !emergency.checked));
      if (notesCount) notesCount.textContent = `${notes.value.length} / 500`;
    };
    notes.addEventListener('input', syncNotes);
    syncNotes();
  }

  updateSummary();

  form.addEventListener('submit', (e) => {
    if (!serviceId.value) { e.preventDefault(); alert('Please select a procedure.'); }
    else if (!timeInput.value) { e.preventDefault(); alert('Please pick an available time.'); }
  });

  if (serviceId.value && dateInput.value) loadSlots();
})();

/* Booking / reschedule: procedure picker, slot loading, temporary slot hold */
(() => {
  const cfg = window.BOOKING || {};
  const $ = (id) => document.getElementById(id);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const pmNew = $('pmNew'), patientSelect = $('patientSelect'), patientSearch = $('patientQuickSearch');
  const serviceId = $('serviceId'), dateInput = $('dateInput'), dentist = $('dentistSelect'),
        emergency = $('emergency'), grid = $('slotGrid'), msg = $('slotMsg'),
        timeInput = $('timeInput'), holdBox = $('holdBox'), form = $('bookingForm');
  let timer = null, loadToken = 0, heldSlotLabel = '', heldDentistName = '';
  const durationRules = cfg.durationRules || {};

  const STATE_LABEL = { taken: 'Taken', notice: 'Too soon', full: 'Day full', emergency: 'Reserved' };

  const FACTOR_INPUTS = {
    tooth_group: 'toothGroup', condition: 'conditionSelect', teeth: 'teethCount',
    surfaces: 'surfacesCount', canals: 'canalsCount', units: 'unitsCount', fdi_tooth: 'fdiTooth',
  };

  function currentDurationRules() {
    return durationRules[String(serviceId.value)] || null;
  }

  function factorsPayload() {
    const out = {};
    Object.entries(FACTOR_INPUTS).forEach(([key, id]) => {
      const el = $(id);
      if (!el || el.disabled || el.value === '') return;
      out[key] = el.value;
    });
    return out;
  }

  function estimatedMinutes() {
    const rules = currentDurationRules();
    if (!rules) return null;
    let total = Number(rules.base || 0);
    const mods = rules.modifiers || {};
    const factors = factorsPayload();
    const group = factors.tooth_group;
    if (group && mods.tooth_group && mods.tooth_group[group]) total += Number(mods.tooth_group[group]);
    const condition = factors.condition;
    if (condition && mods.condition && mods.condition[condition]) total += Number(mods.condition[condition]);
    [['teeth', 'per_extra_teeth'], ['surfaces', 'per_extra_surfaces'], ['canals', 'per_extra_canals'], ['units', 'per_extra_units']].forEach(([key, modKey]) => {
      const per = Number(mods[modKey] || 0);
      if (per > 0) total += Math.max(0, Number(factors[key] || 1) - 1) * per;
    });
    total = Math.ceil(total / 5) * 5;
    return Math.max(Number(rules.base || 0), Math.min(total, Number(rules.cap || 180)));
  }

  function syncEstimate() {
    const el = $('durationEstimate');
    if (!el) return;
    const minutes = estimatedMinutes();
    el.textContent = minutes ? `Estimated time: ${minutes} min` : 'Estimated time: —';
  }

  function syncFactorFields() {
    const box = $('durationFactors');
    if (!box) return;
    const rules = currentDurationRules();
    box.classList.toggle('d-none', !rules);
    if (!rules) { syncEstimate(); return; }

    const allowed = new Set(rules.fields || []);
    box.querySelectorAll('[data-factor]').forEach((group) => {
      const key = group.dataset.factor;
      const show = allowed.has(key);
      group.classList.toggle('d-none', !show);
      group.querySelectorAll('input,select').forEach((input) => {
        input.disabled = !show;
        if (!show) input.value = input.tagName === 'SELECT' ? '' : (input.defaultValue || '');
      });
    });
    syncEstimate();
  }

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
    Object.entries(factorsPayload()).forEach(([key, value]) => p.set(key, value));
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
    const body = { service_id: serviceId.value, date: dateInput.value, time: slot.time, emergency: emergency.checked ? 1 : 0, ...factorsPayload() };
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

  // custom preferred-date calendar (disables dates with no open slots)
  const dateWrap = $('datePickerWrap'), dateTrigger = $('dateTrigger'), dateDisplay = $('dateDisplay'),
        calPopover = $('dateCalendarPopover'), calPrev = $('calPrevMonth'), calNext = $('calNextMonth'),
        calMonthLabel = $('calMonthLabel'), calGrid = $('calDaysGrid'), calStatus = $('calStatusText'),
        calClear = $('calClearBtn');
  if (dateWrap && dateTrigger && calPopover && calGrid && dateInput) {
    const todayIso = dateWrap.dataset.today || new Date().toISOString().slice(0, 10);
    const [todayY, todayM] = todayIso.split('-').map(Number);
    const initParts = /^\d{4}-\d{2}-\d{2}$/.test(dateInput.value) ? dateInput.value.split('-').map(Number) : [todayY, todayM];
    let viewY = initParts[0], viewM = initParts[1];
    let calOpen = false, calToken = 0;
    const monthCache = new Map();

    const pad2 = (n) => String(n).padStart(2, '0');
    const monthKey = (y, m) => `${y}-${pad2(m)}`;
    const formatDisplayDate = (iso) => {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
      const [y, m, d] = iso.split('-').map(Number);
      return new Date(y, m - 1, d).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    };
    const syncDateDisplay = () => {
      const formatted = formatDisplayDate(dateInput.value);
      dateDisplay.textContent = formatted || 'Select a date';
      dateDisplay.classList.toggle('is-placeholder', !formatted);
    };
    const setCalOpen = (open) => {
      calOpen = open;
      calPopover.classList.toggle('d-none', !open);
      dateTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) loadMonth(viewY, viewM);
    };
    const renderCalendar = (y, m, availableSet, loading = false) => {
      const monthStart = new Date(y, m - 1, 1);
      calMonthLabel.textContent = monthStart.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
      calPrev.disabled = (y < todayY) || (y === todayY && m <= todayM);

      const firstDow = monthStart.getDay();
      const daysInMonth = new Date(y, m, 0).getDate();
      const cells = [];

      for (let i = 0; i < firstDow; i++) {
        const blank = document.createElement('span');
        blank.className = 'booking-cal-day is-outside';
        blank.setAttribute('aria-hidden', 'true');
        cells.push(blank);
      }

      for (let day = 1; day <= daysInMonth; day++) {
        const iso = `${y}-${pad2(m)}-${pad2(day)}`;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = String(day);
        btn.className = 'booking-cal-day';
        if (iso === todayIso) btn.classList.add('is-today');
        if (iso === dateInput.value) btn.classList.add('is-selected');

        const isOpen = !loading && availableSet && availableSet.has(iso);
        if (isOpen) {
          btn.addEventListener('click', () => {
            dateInput.value = iso;
            syncDateDisplay();
            setCalOpen(false);
            dateInput.dispatchEvent(new Event('change'));
          });
        } else {
          btn.disabled = true;
          btn.setAttribute('aria-disabled', 'true');
          btn.classList.add('is-unavailable');
        }
        cells.push(btn);
      }

      calGrid.replaceChildren(...cells);
      if (calStatus) {
        if (loading) calStatus.textContent = 'Checking available dates…';
        else if (!availableSet || availableSet.size === 0) calStatus.textContent = 'No available dates this month.';
        else calStatus.textContent = 'Unavailable dates have no open times.';
      }
    };

    const loadMonth = async (y, m) => {
      const key = monthKey(y, m);
      if (monthCache.has(key)) {
        renderCalendar(y, m, monthCache.get(key), false);
        return;
      }
      renderCalendar(y, m, null, true);
      if (!cfg.availableDatesUrl) return;
      const token = ++calToken;
      const p = new URLSearchParams({ month: key, emergency: emergency && emergency.checked ? 1 : 0 });
      if (serviceId && serviceId.value) p.set('service_id', serviceId.value);
      if (dentist && dentist.value) p.set('dentist_id', dentist.value);
      if (cfg.exclude) p.set('exclude', cfg.exclude);
      Object.entries(factorsPayload()).forEach(([k, v]) => p.set(k, v));

      try {
        const res = await fetch(`${cfg.availableDatesUrl}?${p}`, { headers: { Accept: 'application/json' } });
        if (token !== calToken) return;
        if (!res.ok) {
          renderCalendar(y, m, new Set(), false);
          if (calStatus) calStatus.textContent = 'Could not load available dates.';
          return;
        }
        const data = await res.json();
        const set = new Set(Array.isArray(data.dates) ? data.dates : []);
        monthCache.set(key, set);
        renderCalendar(y, m, set, false);
      } catch (_) {
        if (token !== calToken) return;
        renderCalendar(y, m, new Set(), false);
        if (calStatus) calStatus.textContent = 'Network error loading dates.';
      }
    };

    const invalidateCalendar = () => {
      monthCache.clear();
      if (calOpen) loadMonth(viewY, viewM);
    };

    dateTrigger.addEventListener('click', () => setCalOpen(!calOpen));
    calPrev.addEventListener('click', () => {
      if (calPrev.disabled) return;
      viewM--;
      if (viewM < 1) { viewM = 12; viewY--; }
      loadMonth(viewY, viewM);
    });
    calNext.addEventListener('click', () => {
      viewM++;
      if (viewM > 12) { viewM = 1; viewY++; }
      loadMonth(viewY, viewM);
    });
    calClear && calClear.addEventListener('click', () => {
      dateInput.value = '';
      syncDateDisplay();
      setCalOpen(false);
      dateInput.dispatchEvent(new Event('change'));
    });
    document.addEventListener('click', (e) => {
      if (calOpen && !dateWrap.contains(e.target)) setCalOpen(false);
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && calOpen) { setCalOpen(false); dateTrigger.focus(); }
    });

    [dentist, emergency].forEach((el) => el && el.addEventListener('change', invalidateCalendar));
    window.addEventListener('booking:filters-changed', invalidateCalendar);
    syncDateDisplay();
  }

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
      meta.textContent = radio.dataset.duration + ' · ' + radio.dataset.price;
      syncProcPicked();
      syncFactorFields();
      updateSummary();
      window.dispatchEvent(new Event('booking:filters-changed'));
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

  // tooth factors: live estimate + reload slots when the length changes
  if ($('durationFactors')) {
    ['toothGroup', 'conditionSelect', 'teethCount', 'surfacesCount', 'canalsCount', 'unitsCount'].forEach((id) => {
      const el = $(id);
      if (!el) return;
      el.addEventListener('input', syncEstimate);
      el.addEventListener('change', () => { syncEstimate(); window.dispatchEvent(new Event('booking:filters-changed')); if (dateInput.value) loadSlots(); });
    });
  }

  // staff: existing vs walk-in + quick search + preview + live summary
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
  // staff: suggest tooth kind/condition from an existing odontogram finding
  const fdiInput = $('fdiTooth'), toothGroup = $('toothGroup'), conditionSelect = $('conditionSelect');
  let toothToken = 0;
  async function suggestTooth() {
    if (cfg.mode !== 'staff' || !fdiInput || !fdiInput.value || !patientSelect || !patientSelect.value || !cfg.toothSuggestionUrl) return;
    const token = ++toothToken;
    try {
      const url = `${cfg.toothSuggestionUrl}?patient_id=${encodeURIComponent(patientSelect.value)}&tooth=${encodeURIComponent(fdiInput.value)}`;
      const response = await fetch(url, { headers: { Accept: 'application/json' } });
      if (!response.ok || token !== toothToken) return;
      const data = await response.json();
      if (toothGroup && data.tooth_group && !toothGroup.disabled) toothGroup.value = data.tooth_group;
      if (conditionSelect && data.condition && !conditionSelect.disabled) conditionSelect.value = data.condition;
      const hint = $('toothSuggestionHint'), text = $('toothSuggestionText');
      if (hint && text) {
        const found = (data.codes || []).length > 0;
        hint.classList.toggle('d-none', !found);
        if (found) text.textContent = 'Suggested from this patient’s odontogram: ' + (data.codes || []).join(', ') + '. You can change it.';
      }
      syncEstimate();
      if (dateInput.value) loadSlots();
    } catch (_) { /* Suggestion only; never block booking. */ }
  }
  if (cfg.mode === 'staff' && fdiInput) {
    fdiInput.addEventListener('change', suggestTooth);
    fdiInput.addEventListener('blur', suggestTooth);
    if (patientSelect) patientSelect.addEventListener('change', () => { if (fdiInput.value) suggestTooth(); });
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

  syncFactorFields();
  updateSummary();

  form.addEventListener('submit', (e) => {
    if (!serviceId.value) { e.preventDefault(); alert('Please select a procedure.'); }
    else if (!dateInput.value) { e.preventDefault(); alert('Please pick a preferred date.'); $('dateTrigger')?.focus(); }
    else if (!timeInput.value) { e.preventDefault(); alert('Please pick an available time.'); }
  });

  if (serviceId.value && dateInput.value) loadSlots();
})();

(() => {
  const root = document.getElementById('calendar-app');
  if (!root) return;
  const modalEl = document.getElementById('calendar-reschedule-modal');
  // Resolved lazily so this script never crashes if it is parsed before Bootstrap.
  const modal = () => bootstrap.Modal.getOrCreateInstance(modalEl);
  const select = document.getElementById('calendar-slot-select');
  const dentistSelect = document.getElementById('calendar-dentist-select');
  const message = document.getElementById('calendar-slot-message');
  const error = document.getElementById('calendar-error');
  const notice = document.getElementById('calendar-notice');
  let source = null;
  let targetDate = null;
  let touchStart = null;

  const local = (date, time) => new Date(`${date}T${time}:00`);
  const humanDate = d => d.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
  const displayTime = t => { const [h,m] = t.split(':').map(Number); return new Date(2000,0,1,h,m).toLocaleTimeString([], {hour:'numeric',minute:'2-digit'}); };
  const requestSlots = async date => {
    const params = new URLSearchParams({ service_id: source.dataset.service, date, emergency: source.dataset.emergency, exclude: source.dataset.appointment });
    const response = await fetch(`${root.dataset.slotsUrl}?${params}`, {headers:{'Accept':'application/json'}});
    if (!response.ok) throw new Error('Could not check availability. Try again.');
    return response.json();
  };
  const requestDentistSlots = async (date, dentistId) => {
    const params=new URLSearchParams({service_id:source.dataset.service,date,dentist_id:dentistId,emergency:source.dataset.emergency,exclude:source.dataset.appointment});
    const response=await fetch(`${root.dataset.slotsUrl}?${params}`,{headers:{'Accept':'application/json'}});
    if(!response.ok)throw new Error('Could not check availability. Try again.');return response.json();
  };
  const refreshDropTargets = async date => {
    document.querySelectorAll('.calendar-slot').forEach(s=>{s.dataset.valid='0';s.classList.remove('drop-valid','drop-invalid');});
    if(!source)return;
    const current=source; const columns=[...document.querySelectorAll('.calendar-dentist-column')];
    await Promise.all(columns.map(async column=>{
      const params=new URLSearchParams({service_id:current.dataset.service,date,emergency:current.dataset.emergency,exclude:current.dataset.appointment,dentist_id:column.dataset.dentistColumn});
      try {const response=await fetch(`${root.dataset.slotsUrl}?${params}`,{headers:{'Accept':'application/json'}});if(!response.ok)return;const data=await response.json();const open=new Set((data.slots||[]).filter(s=>s.state==='open').map(s=>s.time));
        column.querySelectorAll('.calendar-slot').forEach(slot=>{if(slot.dataset.date!==date)return;const n=Number(slot.dataset.minute);const key=`${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`;slot.dataset.valid=open.has(key)?'1':'0';slot.classList.toggle('drop-valid',slot.dataset.valid==='1');slot.classList.toggle('drop-invalid',slot.dataset.valid!=='1');});
      } catch (_) { /* Saving always repeats the same server availability check. */ }
    }));
  };
  const checkSlot = async (appointment, slot) => {
    const minute=Number(slot.dataset.minute); const time=`${String(Math.floor(minute/60)).padStart(2,'0')}:${String(minute%60).padStart(2,'0')}`;
    const params=new URLSearchParams({service_id:appointment.dataset.service,date:slot.dataset.date,time,dentist_id:slot.dataset.dentist,emergency:appointment.dataset.emergency,exclude:appointment.dataset.appointment});
    const response=await fetch(`${root.dataset.slotsUrl}?${params}`,{headers:{'Accept':'application/json'}});
    if(!response.ok)return false; const data=await response.json(); return (data.slots||[]).some(s=>s.time===time&&s.state==='open'&&String(s.dentist_id)===String(slot.dataset.dentist));
  };
  const shadeDay = async () => {
    try {
      const response=await fetch(`${root.dataset.dayUrl}?date=${root.dataset.selected}`,{headers:{'Accept':'application/json'}}); if(!response.ok)return;
      const data=await response.json(); const first=Number(document.querySelector('.calendar-slot')?.dataset.minute ?? 480); const step=Number(document.querySelector('.calendar-slot:nth-child(2)')?.dataset.minute ?? (first+30))-first || 30;
      const paint=(column,start,end,label,kind)=>{if(!column)return;const a=typeof start==='number'?start:parseInt(String(start).slice(0,2))*60+parseInt(String(start).slice(3,5));const b=typeof end==='number'?end:parseInt(String(end).slice(0,2))*60+parseInt(String(end).slice(3,5));const band=document.createElement('div');band.className=`calendar-shade ${kind}`;band.style.top=`${Math.max(0,(a-first)/step*42)}px`;band.style.height=`${Math.max(8,(b-a)/step*42)}px`;band.textContent=label;column.querySelector('.calendar-slots')?.prepend(band);};
      data.time_offs?.forEach(o=>paint(document.querySelector(`[data-dentist-column="${o.dentist_id}"]`),o.start_at.slice(11,16),o.end_at.slice(11,16),'Time off','time-off'));
      data.emergency_windows?.forEach(w=>{document.querySelectorAll('.calendar-dentist-column').forEach(c=>{if(!w.dentist_id||String(w.dentist_id)===c.dataset.dentistColumn)paint(c,w.start_time,w.end_time,'Reserved emergency','emergency-window');});});
      document.querySelectorAll('.calendar-dentist-column').forEach(column=>{
        if(data.closed){const band=document.createElement('div');band.className='calendar-shade closed-hours';band.style.top='0';band.style.height=`${column.querySelectorAll('.calendar-slot').length*42}px`;band.textContent='Clinic closed';column.querySelector('.calendar-slots')?.prepend(band);return;}
        const windowRows=data.dentist_windows?.[column.dataset.dentistColumn]||data.windows||[];
        const windows=windowRows.map(w=>[parseInt(w.start.slice(0,2))*60+parseInt(w.start.slice(3,5)),parseInt(w.end.slice(0,2))*60+parseInt(w.end.slice(3,5))]).sort((a,b)=>a[0]-b[0]);
        const gridEnd=first+column.querySelectorAll('.calendar-slot').length*step;let cursor=first;
        windows.forEach(([open,close])=>{if(open>cursor)paint(column,cursor,open,'Closed','closed-hours');cursor=Math.max(cursor,close);});if(cursor<gridEnd)paint(column,cursor,gridEnd,'Closed','closed-hours');
      });
    } catch (_) { /* Availability is always rechecked by the booking endpoint before saving. */ }
  };
  shadeDay();
  const openCard = async (appointment, date, time = null, dentist = null) => {
    source = appointment; targetDate = date; error.textContent = ''; select.innerHTML = ''; dentistSelect.innerHTML = '';
    document.getElementById('calendar-reschedule-summary').textContent = `${source.dataset.patient} (${source.dataset.code}) · ${source.dataset.serviceName} · ${source.dataset.duration} minutes · Current: ${humanDate(local(source.dataset.date,source.dataset.time))} at ${displayTime(source.dataset.time)} with ${source.dataset.dentistName}${source.dataset.emergency === '1' ? ' · Emergency' : ''}${source.dataset.needsReschedule === '1' ? ' · Needs reschedule' : ''}${source.dataset.multi === '1' ? ' · Multi-visit' : ''}${source.dataset.visit ? ` · Visit ${source.dataset.visit}` : ''}${source.dataset.notes ? ` · Notes: ${source.dataset.notes}` : ''}`;
    message.classList.add('d-none'); message.textContent = 'No available slots on this date. Choose a different day.';
    try {
      const dentistIds=[...document.querySelectorAll('.calendar-dentist-column')].map(c=>c.dataset.dentistColumn);
      const results=await Promise.all(dentistIds.map(id=>requestDentistSlots(date,id)));
      const slots=results.flatMap(data=>data.slots||[]).filter(s=>s.state==='open');
      const dentists = new Map();
      slots.forEach(s => { if (s.dentist_id) dentists.set(String(s.dentist_id), s.dentist_name || `Dentist ${s.dentist_id}`); });
      slots.forEach(s => {
        const option = new Option(`${s.label} · ${dentists.get(String(s.dentist_id)) || ''}`, `${s.time}|${s.dentist_id}`);
        if (time && s.time === time && (!dentist || String(s.dentist_id) === String(dentist))) option.selected = true;
        select.add(option);
      });
      [...dentists].forEach(([id, name]) => dentistSelect.add(new Option(name, id)));
      if (!slots.length) message.classList.remove('d-none');
      select.disabled = !slots.length; dentistSelect.disabled = !slots.length;
      if (select.value) dentistSelect.value = select.value.split('|')[1];
      select.onchange = () => { const [, id] = select.value.split('|'); if (id) dentistSelect.value = id; };
      dentistSelect.onchange = () => {
        const chosen = select.value.split('|')[0]; const matching = slots.find(s => s.time === chosen && String(s.dentist_id) === dentistSelect.value);
        if (matching) select.value = `${matching.time}|${matching.dentist_id}`;
        else { const first = slots.find(s => String(s.dentist_id) === dentistSelect.value); if (first) select.value = `${first.time}|${first.dentist_id}`; }
      };
      updateQuestion();
    } catch (e) { error.textContent = e.message; }
    modal().show();
  };
  const updateQuestion = () => {
    if (!select.value) return;
    const [time] = select.value.split('|');
    const name = dentistSelect.selectedOptions[0]?.textContent || 'the selected dentist';
    document.getElementById('calendar-confirm-question').textContent = `Are you sure you want to reschedule to ${humanDate(local(targetDate,time))} at ${displayTime(time)} with ${name}?`;
  };
  select.addEventListener('change', updateQuestion); dentistSelect.addEventListener('change', updateQuestion);
  const start = ev => { const card = ev.target.closest('.calendar-appointment.is-draggable'); if (!card) return; source = card; };
  document.addEventListener('click', ev => { const button=ev.target.closest('[data-calendar-reschedule]'); if(!button)return; const card=button.closest('.calendar-appointment'); openCard(card,card.dataset.date,card.dataset.time,card.dataset.dentist); });
  document.addEventListener('dragstart', ev => { start(ev); if (!source) return; ev.dataTransfer.setData('text/plain', source.dataset.appointment); ev.dataTransfer.effectAllowed = 'move'; source.classList.add('is-moving'); refreshDropTargets(root.dataset.selected); });
  document.addEventListener('dragend', () => {source?.classList.remove('is-moving');document.querySelectorAll('.calendar-slot').forEach(s=>s.classList.remove('drop-valid','drop-invalid'));});
  document.querySelectorAll('.calendar-slots').forEach(slotsEl => {
    slotsEl.addEventListener('dragover', ev => { if (source) ev.preventDefault(); });
    slotsEl.addEventListener('drop', async ev => {
      if(!source)return; ev.preventDefault(); ev.stopPropagation();
      const rows=[...slotsEl.querySelectorAll('.calendar-slot')]; const rect=slotsEl.getBoundingClientRect(); const slot=rows[Math.floor((ev.clientY-rect.top)/42)];
      if(!slot)return;
      try {const valid=slot.dataset.valid==='1'||await checkSlot(source,slot);slot.dataset.valid=valid?'1':'0';slot.classList.toggle('drop-valid',valid);slot.classList.toggle('drop-invalid',!valid);if(valid){const n=Number(slot.dataset.minute);openCard(source,slot.dataset.date,`${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`,slot.dataset.dentist);}}
      catch(_){error.textContent='Could not verify that slot. Please try again.';}
    });
  });
  document.querySelectorAll('.calendar-date').forEach(date => {
    date.addEventListener('dragenter', async () => {
      if(!source)return; date.dataset.checkedAppointment=source.dataset.appointment; date.dataset.hasOpenSlot='0'; date.classList.remove('calendar-drop-target'); date.classList.add('calendar-drop-invalid');
      try {const data=await requestSlots(date.dataset.dropDate);const open=(data.slots||[]).some(s=>s.state==='open');if(date.dataset.checkedAppointment===source?.dataset.appointment){date.dataset.hasOpenSlot=open?'1':'0';date.classList.toggle('calendar-drop-target',open);date.classList.toggle('calendar-drop-invalid',!open);}} catch (_) {}
    });
    date.addEventListener('dragover', ev => { if (!source) return; ev.preventDefault(); });
    date.addEventListener('dragleave', () => {date.classList.remove('calendar-drop-target','calendar-drop-invalid');});
    date.addEventListener('drop', ev => {
      if (!source) return;
      ev.preventDefault(); ev.stopPropagation();
      date.classList.remove('calendar-drop-target','calendar-drop-invalid');
      // The confirmation card performs a fresh availability lookup; don't lose a quick drop while hover validation is still pending.
      openCard(source,date.dataset.dropDate);
    });
  });
  // Pointer dragging also works on touch screens. A long press avoids accidental moves while scrolling.
  document.addEventListener('pointerdown', ev => {
    const card = ev.target.closest('.calendar-appointment.is-draggable'); if (!card || ev.pointerType === 'mouse') return;
    touchStart = {card, x:ev.clientX, y:ev.clientY, timer:setTimeout(()=>{card.classList.add('touch-moving');source=card;refreshDropTargets(root.dataset.selected);},350)};
  });
  document.addEventListener('pointerup', async ev => {
    if (!touchStart) return; clearTimeout(touchStart.timer); const {card,x,y}=touchStart; touchStart=null; card.classList.remove('touch-moving');
    if (Math.hypot(ev.clientX-x,ev.clientY-y)<24) return;
    const over = document.elementFromPoint(ev.clientX,ev.clientY); const day=over?.closest('[data-drop-date]'); let slot=over?.closest('.calendar-slot');
    if(!slot){const slots=over?.closest('.calendar-slots');if(slots){const rows=[...slots.querySelectorAll('.calendar-slot')];const rect=slots.getBoundingClientRect();slot=rows[Math.floor((ev.clientY-rect.top)/42)];}}
    if(slot&&slot.dataset.valid!=='1'){source=card;await refreshDropTargets(slot.dataset.date);}
    if (slot?.dataset.valid==='1') { const n=Number(slot.dataset.minute); openCard(card,slot.dataset.date,`${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`,slot.dataset.dentist); }
    else if(day) openCard(card,day.dataset.dropDate);
  });
  document.addEventListener('pointercancel', () => { if(touchStart)clearTimeout(touchStart.timer); touchStart?.card.classList.remove('touch-moving'); touchStart=null; });
  document.getElementById('calendar-confirm').addEventListener('click', async () => {
    if (!source || !select.value) return;
    const [time] = select.value.split('|'); const body = new URLSearchParams({date:targetDate,time,dentist_id:dentistSelect.value,reason:document.getElementById('calendar-reason').value});
    const button = document.getElementById('calendar-confirm'); button.disabled=true; error.textContent='';
    try {
      const response = await fetch(`${root.dataset.rescheduleUrl}/${source.dataset.appointment}`, {method:'POST',headers:{'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded','X-CSRF-TOKEN':root.dataset.csrf},body});
      const data = await response.json(); if (!response.ok) throw new Error(data.message || 'Reschedule failed. The appointment has been left unchanged.');
      const patient=source.dataset.patient, service=source.dataset.serviceName, oldDate=source.dataset.date; source.remove(); modal().hide();
      if(data.manual_notice) {
        notice.className='alert alert-warning mb-0';
        notice.textContent=data.has_account
          ? 'Appointment rescheduled successfully. The patient has no e-mail address; please inform them manually.'
          : 'Appointment rescheduled successfully. The patient has no account or e-mail address; please inform them manually.';
      } else {
        notice.className='alert alert-success mb-0';
        notice.textContent='Appointment rescheduled successfully.';
      }
      const oldCell=document.querySelector(`[data-drop-date="${oldDate}"]`); if(oldCell){const badge=oldCell.querySelector('.badge');if(badge){const count=Math.max(0,(parseInt(badge.textContent)||1)-1);if(count)badge.textContent=`${count} appt`;else badge.parentElement.remove();}}
      const newCell=document.querySelector(`[data-drop-date="${targetDate}"]`); if(newCell&&targetDate!==oldDate){const badge=newCell.querySelector('.badge');if(badge)badge.textContent=`${(parseInt(badge.textContent)||0)+1} appt`;else newCell.insertAdjacentHTML('beforeend','<div><span class="badge text-bg-primary">1 appt</span></div>');}
      if (targetDate === root.dataset.selected) {
        const col=document.querySelector(`[data-dentist-column="${data.appointment.dentist_id}"] .calendar-slots`);
        if (col) {
          const n=local(data.appointment.date,data.appointment.time).getHours()*60+local(data.appointment.date,data.appointment.time).getMinutes();
          const interval=Number(document.querySelector('.calendar-slot:nth-child(2)')?.dataset.minute)-Number(document.querySelector('.calendar-slot')?.dataset.minute)||30;
          const keptDuration=Number(data.appointment.duration||source.dataset.duration);
          const block=document.createElement('article'); block.className=`calendar-appointment status-${data.appointment.status} is-draggable`; block.draggable=true; block.style.setProperty('--apt-top',Math.max(0,Math.floor((n-(Number(document.querySelector('.calendar-slot')?.dataset.minute)||480))/interval))); block.style.setProperty('--apt-height',Math.max(1,Math.ceil(keptDuration/interval)));
          Object.assign(block.dataset,{appointment:String(data.appointment.id),date:data.appointment.date,time:data.appointment.time,dentist:String(data.appointment.dentist_id),service:source.dataset.service,duration:String(keptDuration),patient,code:source.dataset.code,serviceName:service,dentistName:data.appointment.dentist,status:data.appointment.status,emergency:source.dataset.emergency,needsReschedule:'0',visit:source.dataset.visit,multi:source.dataset.multi,notes:source.dataset.notes});
          const title=document.createElement('strong'); title.textContent=`${displayTime(data.appointment.time)} · ${patient}`; const detail=document.createElement('span'); detail.textContent=`${service} · ${data.appointment.status}`; const actions=document.createElement('div'); actions.className='calendar-appointment-actions'; const reschedule=document.createElement('button'); reschedule.type='button'; reschedule.className='btn btn-sm btn-light'; reschedule.dataset.calendarReschedule=''; reschedule.textContent='Reschedule'; actions.append(reschedule); block.append(title,detail,actions); col.append(block);
        }
      }
    } catch(e) { error.textContent=e.message; }
    finally { button.disabled=false; }
  });
})();

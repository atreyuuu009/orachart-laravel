/* Shared UI helpers */
document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.getElementById('sidebarToggle');
  if (!toggle) return;

  const updateToggle = () => {
    const isCollapsed = document.documentElement.classList.contains('sidebar-collapsed');
    toggle.setAttribute('aria-expanded', String(!isCollapsed));
    toggle.setAttribute('aria-label', isCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
    toggle.title = isCollapsed ? 'Expand sidebar' : 'Collapse sidebar';
  };
  updateToggle();

  toggle.addEventListener('click', () => {
    document.documentElement.classList.toggle('sidebar-collapsed');
    localStorage.setItem('sidebar-collapsed', String(document.documentElement.classList.contains('sidebar-collapsed')));
    updateToggle();
  });
});

/* Sidebar accordion groups: one open at a time; opening navigates to first sub-item. */
document.addEventListener('DOMContentLoaded', () => {
  const setGroup = (btn, open) => {
    const group = btn.closest('.sidebar-group');
    const sub = group.querySelector('.sidebar-subnav');
    btn.setAttribute('aria-expanded', String(open));
    if (sub) sub.hidden = !open;
  };
  document.querySelectorAll('.sidebar-group-toggle').forEach(btn => {
    btn.addEventListener('click', () => {
      const isOpen = btn.getAttribute('aria-expanded') === 'true';
      document.querySelectorAll('.sidebar-group-toggle[aria-expanded="true"]').forEach(b => setGroup(b, false));
      if (!isOpen) {
        setGroup(btn, true);
        const first = btn.closest('.sidebar-group').querySelector('.sidebar-subnav a');
        if (first && !first.classList.contains('active')) window.location.href = first.href;
      }
    });
  });
});

// Reveal landing page content gently as it enters the viewport.
document.addEventListener('DOMContentLoaded', () => {
  if (!document.querySelector('.landing-nav')) return;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  if (!('IntersectionObserver' in window)) return;

  const targets = document.querySelectorAll(
    '.landing-hero .hero-copy, .landing-hero .hero-tooth-stage, #services .text-center, #services .service-card--glass, #why .why-panel, #dentists .dentist-panel'
  );
  if (!targets.length) return;

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      entry.target.classList.toggle('is-scroll-visible', entry.isIntersecting);
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

  targets.forEach(target => {
    target.classList.add('scroll-reveal');
    observer.observe(target);
  });
});

document.addEventListener('click', (e) => {
  // Service price modal (landing + patient home)
  const cat = e.target.closest('[data-service-cat]');
  if (cat) {
    const tpl = document.getElementById('svc-tpl-' + cat.dataset.serviceCat);
    const modalEl = document.getElementById('serviceModal');
    const modalBody = document.getElementById('serviceModalBody');
    if (!tpl || !modalEl || !modalBody) return;
    if (modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
    modalBody.replaceChildren(tpl.content.cloneNode(true));
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
    return;
  }
  // Cancel / reject modal
  const r = e.target.closest('[data-reason-action]');
  if (r) {
    document.getElementById('reasonForm').action = r.dataset.reasonAction;
    document.getElementById('reasonTitle').textContent = r.dataset.reasonTitle || 'Reason';
    const req = !!r.dataset.reasonRequired;
    document.getElementById('reasonText').required = req;
    document.getElementById('reasonText').value = '';
    document.getElementById('reasonHint').textContent = req ? '(required)' : '(optional)';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('reasonModal')).show();
    return;
  }
  // Follow-up modal
  const f = e.target.closest('[data-followup-action]');
  if (f) {
    document.getElementById('followForm').action = f.dataset.followupAction;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('followModal')).show();
    return;
  }
  // Adjust treatment duration modal
  const ad = e.target.closest('[data-adjust-action]');
  if (ad) {
    const form = document.getElementById('adjustDurationForm');
    if (!form) return;
    form.action = ad.dataset.adjustAction;
    const input = document.getElementById('adjustDurationInput');
    if (input) input.value = ad.dataset.currentDuration || '';
    const err = document.getElementById('adjustDurationError');
    if (err) err.textContent = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('adjustDurationModal')).show();
    return;
  }
  // Appointment details modal
  const det = e.target.closest('[data-apt-details], [data-apt-url]');
  if (det) {
    const body = document.getElementById('aptDetailsBody');
    const modalEl = document.getElementById('appointmentDetailsModal');
    if (!body || !modalEl) return;
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const tpl = det.dataset.aptDetails ? document.getElementById('apt-tpl-' + det.dataset.aptDetails) : null;
    if (tpl) {
      body.replaceChildren(tpl.content.cloneNode(true));
      modal.show();
    } else if (det.dataset.aptUrl) {
      body.innerHTML = '<div class="text-center text-secondary py-3"><span class="spinner-border spinner-border-sm" role="status"></span></div>';
      modal.show();
      fetch(det.dataset.aptUrl, { headers: { Accept: 'application/json' } })
        .then(res => res.ok ? res.json() : Promise.reject())
        .then(data => { body.innerHTML = data.html || '<div class="text-secondary">Appointment details are unavailable.</div>'; })
        .catch(() => { body.innerHTML = '<div class="text-danger">Unable to load appointment details.</div>'; });
    }
    return;
  }
  // Quick reschedule modal (staff)
  const qr = e.target.closest('.quick-reschedule-btn');
  if (qr) {
    const modalEl = document.getElementById('quickRescheduleModal');
    if (!modalEl) return;
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    document.getElementById('qrPatientName').textContent = qr.dataset.patient || 'Patient';
    document.getElementById('qrService').textContent = qr.dataset.service || 'Procedure';
    document.getElementById('qrDentist').textContent = qr.dataset.dentist || 'Dentist';
    document.getElementById('qrCustomLink').href = qr.dataset.customUrl || '#';
    document.getElementById('qrCancelForm').action = qr.dataset.cancelUrl || '#';

    const loading = document.getElementById('qrLoading');
    const list = document.getElementById('qrSlotsList');
    loading.classList.remove('d-none');
    list.replaceChildren();

    modal.show();

    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const rescheduleUrl = qr.dataset.rescheduleUrl;

    fetch(qr.dataset.slotsUrl, { headers: { Accept: 'application/json' } })
      .then(res => res.json())
      .then(data => {
        loading.classList.add('d-none');
        if (!data.slots || data.slots.length === 0) {
          list.innerHTML = '<div class="text-secondary small py-2">No upcoming slots found in the next 14 days. Please use the custom picker below.</div>';
          return;
        }

        data.slots.forEach(s => {
          const form = document.createElement('form');
          form.method = 'POST';
          form.action = rescheduleUrl;
          form.className = 'w-100';
          form.innerHTML = `
            <input type="hidden" name="_token" value="${csrf}">
            <input type="hidden" name="date" value="${s.date}">
            <input type="hidden" name="time" value="${s.time}">
            <input type="hidden" name="dentist_id" value="${s.dentist_id}">
            <button type="submit" class="btn btn-outline-primary text-start w-100 d-flex justify-content-between align-items-center p-2">
              <div>
                <strong>${s.date_label} at ${s.time_label}</strong>
                <div class="small text-secondary">${s.dentist_name}</div>
              </div>
              <span class="badge text-bg-primary">Book this slot</span>
            </button>
          `;
          list.appendChild(form);
        });
      })
      .catch(() => {
        loading.classList.add('d-none');
        list.innerHTML = '<div class="text-danger small py-2">Error loading suggested slots.</div>';
      });
  }
});

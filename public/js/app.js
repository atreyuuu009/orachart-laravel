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

// Reveal landing page content while scrolling down, and replay it after an
// upward scroll followed by another downward scroll.
document.addEventListener('DOMContentLoaded', () => {
  if (!document.querySelector('.landing-nav')) return;
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  if (reduceMotion.matches) return;
  if (!('IntersectionObserver' in window)) return;

  const targets = document.querySelectorAll(
    '.landing-hero .hero-copy, .landing-hero .hero-tooth-stage, #services .text-center, #services .service-card--glass, #why .why-panel, #dentists .dentist-panel'
  );
  if (!targets.length) return;

  const intersectingTargets = new Set();
  const revealedTargets = new WeakSet();
  const replayTargets = new Set();
  let previousScrollY = window.scrollY;
  let scrollDirection = 'down';
  let candidateDirection = scrollDirection;
  let candidateTravel = 0;

  const revealWithoutMotion = target => {
    target.classList.add('scroll-reveal-no-transition', 'is-scroll-visible');
    revealedTargets.add(target);
    requestAnimationFrame(() => requestAnimationFrame(() => target.classList.remove('scroll-reveal-no-transition')));
  };

  const replayReveal = target => {
    if (reduceMotion.matches || !target.animate) return;
    target.animate(
      [{ opacity: .55, transform: 'translateY(14px)' }, { opacity: 1, transform: 'translateY(0)' }],
      { duration: 620, easing: 'cubic-bezier(.2,.7,.2,1)' }
    );
    replayTargets.delete(target);
  };

  const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      const target = entry.target;
      if (!entry.isIntersecting) {
        intersectingTargets.delete(target);
        if (scrollDirection === 'up' && revealedTargets.has(target)) replayTargets.add(target);
        return;
      }

      intersectingTargets.add(target);
      if (scrollDirection === 'up') {
        if (!revealedTargets.has(target)) revealWithoutMotion(target);
        replayTargets.add(target);
      } else if (replayTargets.has(target)) {
        replayReveal(target);
      } else if (!revealedTargets.has(target)) {
        target.classList.add('is-scroll-visible');
        revealedTargets.add(target);
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

  targets.forEach(target => {
    target.classList.add('scroll-reveal');
    observer.observe(target);
  });

  window.addEventListener('scroll', () => {
    const currentScrollY = window.scrollY;
    const delta = currentScrollY - previousScrollY;
    previousScrollY = currentScrollY;
    if (delta === 0) return;

    const nextDirection = delta > 0 ? 'down' : 'up';
    if (nextDirection !== candidateDirection) {
      candidateDirection = nextDirection;
      candidateTravel = Math.abs(delta);
    } else {
      candidateTravel += Math.abs(delta);
    }
    if (candidateTravel < 20 || nextDirection === scrollDirection) return;

    scrollDirection = nextDirection;
    candidateTravel = 0;
    if (scrollDirection === 'up') {
      targets.forEach(target => {
        if (revealedTargets.has(target)) replayTargets.add(target);
      });
      return;
    }

    intersectingTargets.forEach(target => {
      if (replayTargets.has(target)) replayReveal(target);
    });
  }, { passive: true });
});

document.addEventListener('click', (e) => {
  // Service price modal (landing + patient home)
  const cat = e.target.closest('[data-service-cat]');
  if (cat) {
    const tpl = document.getElementById('svc-tpl-' + cat.dataset.serviceCat);
    const modalEl = document.getElementById('serviceModal');
    const modalBody = document.getElementById('serviceModalBody');
    if (!tpl || !modalEl || !modalBody) return;

    // Keep the fixed modal outside positioned/stacked sections (such as the
    // landing services container), otherwise its backdrop can cover the modal.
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

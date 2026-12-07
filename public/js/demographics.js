(() => {
  const root = document.querySelector('#demographics-dashboard');
  if (!root) return;

  const charts = {};
  const colors = { blue: '#243b8f', lightBlue: '#79bce8', paleBlue: '#dff1ff', amber: '#ef9b20', slate: '#93a4b8' };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  const percent = (value) => `${Number(value || 0).toLocaleString()}%`;

  function makeChart(id, type, data, options = {}) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(document.getElementById(id), { type, data, options: { responsive: true, maintainAspectRatio: false, ...options } });
  }

  function periodLabel(trend) {
    if (trend === null || trend === undefined) return 'No previous-period comparison';
    const arrow = trend >= 0 ? '▲' : '▼';
    const sign = trend > 0 ? '+' : '';
    return `${arrow} ${sign}${trend}% vs. previous period`;
  }

  function updateFilterSummary() {
    const range = document.querySelector('#range');
    const type = document.querySelector('#type');
    const period = range.value === 'custom'
      ? [document.querySelector('#custom-start').value, document.querySelector('#custom-end').value].filter(Boolean).join(' – ') || 'Custom period'
      : range.options[range.selectedIndex].text;
    const patientType = type.options[type.selectedIndex].text === 'All' ? 'All patient types' : type.options[type.selectedIndex].text;
    document.querySelector('#filter-summary').textContent = `${patientType} · ${period}`;
  }

  function render(d) {
    const k = d.kpis;
    document.querySelector('#kpis').innerHTML = [
      ['Total patients', k.total], ['New patients', k.new], ['Registered', k.registered], ['Walk-in', k.walkin], ['Active patients', k.active],
    ].map(([label, value]) => `<div class="col-6 col-lg"><div class="card analytics-kpi"><div class="card-body"><div class="small text-secondary">${label}</div><div class="h3 text-primary mb-0">${Number(value || 0).toLocaleString()}</div></div></div></div>`).join('');

    document.querySelector('#appointment-summary').textContent = `${d.appointments.total} appointments · ${percent(d.appointments.completion_rate)} completed`;
    document.querySelector('#appointment-trend').textContent = periodLabel(d.appointments.trend);
    const weekly = d.appointments.weekly;
    makeChart('appointments-chart', 'bar', {
      labels: weekly.map((row) => row.label),
      datasets: [
        { label: 'Not completed', data: weekly.map((row) => Math.max(0, row.total - row.completed)), backgroundColor: colors.paleBlue, borderRadius: 4 },
        { label: 'Completed', data: weekly.map((row) => row.completed), backgroundColor: colors.blue, borderRadius: 4 },
      ],
    }, { scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } } });

    const outcomes = d.outcomes;
    const rateChange = (value) => `${value > 0 ? '▲ +' : value < 0 ? '▼ ' : '• '}${value}% vs. previous period`;
    document.querySelector('#outcome-summary').innerHTML = `No-show <strong>${percent(outcomes.no_show_rate)}</strong> <span class="text-secondary">${escapeHtml(rateChange(outcomes.no_show_change))}</span> · Cancelled <strong>${percent(outcomes.cancelled_rate)}</strong> <span class="text-secondary">${escapeHtml(rateChange(outcomes.cancelled_change))}</span>`;
    const months = outcomes.monthly;
    makeChart('outcomes-chart', 'bar', {
      labels: months.map((row) => row.label),
      datasets: [
        { label: 'Completed', data: months.map((row) => { const total = row.completed + row.no_show + row.cancelled + row.upcoming; return total ? 100 * row.completed / total : 0; }), backgroundColor: colors.blue },
        { label: 'No-show', data: months.map((row) => { const total = row.completed + row.no_show + row.cancelled + row.upcoming; return total ? 100 * row.no_show / total : 0; }), backgroundColor: colors.amber },
        { label: 'Cancelled', data: months.map((row) => { const total = row.completed + row.no_show + row.cancelled + row.upcoming; return total ? 100 * row.cancelled / total : 0; }), backgroundColor: '#cf5964' },
        { label: 'Upcoming', data: months.map((row) => { const total = row.completed + row.no_show + row.cancelled + row.upcoming; return total ? 100 * row.upcoming / total : 0; }), backgroundColor: colors.lightBlue },
      ],
    }, { scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, max: 100, ticks: { callback: (value) => `${value}%` } } } });

    document.querySelector('#recall-summary').textContent = `${d.recall.count} patients overdue`;
    document.querySelector('#recall-priority').textContent = `${d.recall.brackets['12+ months'] || 0} over 12 months`;
    document.querySelector('#recall-patients-toggle .recall-dropdown-count').textContent = `(${d.recall.count})`;
    document.querySelector('#recall-count-6-9').textContent = d.recall.brackets['6–9 months'] || 0;
    document.querySelector('#recall-count-9-12').textContent = d.recall.brackets['9–12 months'] || 0;
    document.querySelector('#recall-count-12-plus').textContent = d.recall.brackets['12+ months'] || 0;
    const bracketLabels = ['6–9 months', '9–12 months', '12+ months'];
    makeChart('recall-chart', 'bar', {
      labels: bracketLabels,
      datasets: [{ label: 'Patients', data: bracketLabels.map((label) => d.recall.brackets[label] || 0), backgroundColor: [colors.lightBlue, colors.amber, '#cf5964'], borderRadius: 4 }],
    }, { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } });

    const patients = d.recall.patients || [];
    const tbody = document.querySelector('#recall-patients');
    tbody.innerHTML = patients.map((patient) => `<tr><td>${escapeHtml(patient.name)}</td><td>${patient.last_visit ? escapeHtml(patient.last_visit) : 'No visit recorded'}</td><td>${escapeHtml(patient.contact || '—')}</td><td class="text-end">${patient.can_email ? `<form method="post" action="${root.dataset.recallUrl}/${encodeURIComponent(patient.id)}"><input type="hidden" name="_token" value="${escapeHtml(document.querySelector('meta[name=csrf-token]')?.content || '')}"><button class="btn btn-sm btn-outline-primary" type="submit">Send recall e-mail</button></form>` : '<span class="small text-secondary">No e-mail</span>'}</td></tr>`).join('');
    document.querySelector('#recall-empty').classList.toggle('d-none', patients.length > 0);

    makeChart('new-chart', 'bar', {
      labels: d.new_months.map((row) => row.month),
      datasets: [
        { label: 'Online', data: d.new_months.map((row) => row.online), backgroundColor: colors.blue },
        { label: 'Walk-in', data: d.new_months.map((row) => row.walkin), backgroundColor: colors.lightBlue },
      ],
    }, { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } });
  }

  async function load() {
    const params = new URLSearchParams({ range: document.querySelector('#range').value, type: document.querySelector('#type').value });
    const error = document.querySelector('#error');
    if (params.get('range') === 'custom') {
      const start = document.querySelector('#custom-start').value;
      const end = document.querySelector('#custom-end').value;
      if (!start || !end) {
        error.textContent = 'Choose both dates for a custom period.';
        error.classList.remove('d-none');
        return;
      }
      params.set('start', start);
      params.set('end', end);
    }
    try {
      const response = await fetch(`${root.dataset.endpoint}?${params}`);
      if (!response.ok) throw new Error('Dashboard request failed (' + response.status + ')');
      render(await response.json());
      error.classList.add('d-none');
    } catch (exception) {
      error.textContent = exception.message;
      error.classList.remove('d-none');
    }
  }

  document.querySelector('#range').addEventListener('change', (event) => {
    const custom = event.target.value === 'custom';
    document.querySelector('#custom-start-wrap').classList.toggle('d-none', !custom);
    document.querySelector('#custom-end-wrap').classList.toggle('d-none', !custom);
    updateFilterSummary();
  });
  document.querySelector('#type').addEventListener('change', updateFilterSummary);
  document.querySelector('#custom-start').addEventListener('change', updateFilterSummary);
  document.querySelector('#custom-end').addEventListener('change', updateFilterSummary);
  document.querySelector('#apply').addEventListener('click', load);
  updateFilterSummary();
  load();
})();

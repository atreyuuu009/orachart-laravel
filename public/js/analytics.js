/* Patient Demographics — charts and page interactions. */
(function () {
  'use strict';

  var dataEl = document.getElementById('analytics-data');
  if (!dataEl) {
    return;
  }

  var charts;
  try {
    charts = JSON.parse(dataEl.textContent);
  } catch (err) {
    return;
  }

  // --------------------------------------------------------------- helpers
  function sum(values) {
    return (values || []).reduce(function (total, value) {
      return total + (Number(value) || 0);
    }, 0);
  }

  function percent(value, total) {
    return total > 0 ? (Number(value) || 0) / total * 100 : 0;
  }

  function formatPercent(value, total) {
    var p = percent(value, total);
    var rounded = Math.round(p * 10) / 10;
    return (Number.isInteger(rounded) ? rounded.toFixed(0) : rounded.toFixed(1)) + '%';
  }

  function countAxis(title) {
    return {
      beginAtZero: true,
      ticks: {
        precision: 0,
        stepSize: 1,
        color: '#555',
        font: { size: 12 }
      },
      grid: { color: '#eef0f4' },
      border: { display: false },
      title: {
        display: Boolean(title),
        text: title || '',
        color: '#555',
        font: { size: 12, weight: '600' }
      }
    };
  }

  function categoryAxis() {
    return {
      grid: { display: false },
      ticks: { color: '#555', font: { size: 12 } },
      border: { display: false }
    };
  }

  function groupedTooltip(context) {
    var value = context.parsed.y !== undefined ? context.parsed.y : context.parsed.x;
    var total = context.chart.data.datasets.reduce(function (acc, dataset) {
      return acc + (Number(dataset.data[context.dataIndex]) || 0);
    }, 0);

    return context.dataset.label + ': ' + value + ' (' + formatPercent(value, total) + ')';
  }

  function baseBarOptions(yTitle) {
    return {
      responsive: true,
      maintainAspectRatio: false,
      animation: { duration: 500 },
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#172033',
          padding: 10,
          callbacks: { label: groupedTooltip }
        }
      },
      scales: {
        x: categoryAxis(),
        y: countAxis(yTitle)
      }
    };
  }

  function barDataset(label, values, color, border) {
    return {
      label: label,
      data: values,
      backgroundColor: color,
      borderColor: border,
      borderWidth: 1,
      borderRadius: 4,
      maxBarThickness: 34
    };
  }

  // Draw the total in the middle of the doughnut.
  var centerTotal = {
    id: 'centerTotal',
    afterDraw: function (chart) {
      if (chart.config.type !== 'doughnut') {
        return;
      }

      var total = chart.options.plugins.centerTotal && chart.options.plugins.centerTotal.total;
      if (total === undefined || total === null) {
        return;
      }

      var meta = chart.getDatasetMeta(0);
      if (!meta || !meta.data.length) {
        return;
      }

      var x = meta.data[0].x;
      var y = meta.data[0].y;
      var ctx = chart.ctx;
      var family = getComputedStyle(document.body).fontFamily || 'sans-serif';

      ctx.save();
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';

      ctx.fillStyle = '#172033';
      ctx.font = '800 30px ' + family;
      ctx.fillText(String(total), x, y - 8);

      ctx.fillStyle = '#555';
      ctx.font = '600 13px ' + family;
      ctx.fillText(total === 1 ? 'patient' : 'patients', x, y + 18);
      ctx.restore();
    }
  };

  // --------------------------------------------------------------- charts
  var ChartLib = window.Chart;
  var canvasIds = ['ageChart', 'sexChart', 'monthChart', 'bloodChart'];

  if (!ChartLib) {
    canvasIds.forEach(function (id) {
      var canvas = document.getElementById(id);
      var wrap = canvas && canvas.parentNode;
      if (!wrap) {
        return;
      }
      var message = document.createElement('div');
      message.className = 'chart-empty';
      message.textContent = 'Chart library failed to load. Use “Show table” below for the data.';
      wrap.appendChild(message);
    });
    return;
  }

  ChartLib.defaults.color = '#555';
  ChartLib.defaults.font.size = 13;
  ChartLib.defaults.font.family = getComputedStyle(document.body).fontFamily || 'sans-serif';
  ChartLib.defaults.borderColor = '#e6e9ef';
  ChartLib.register(centerTotal);

  var chartInstances = {};

  var ageCanvas = document.getElementById('ageChart');
  if (ageCanvas) {
    chartInstances.age = new ChartLib(ageCanvas, {
      type: 'bar',
      data: {
        labels: charts.age.labels,
        datasets: [
          barDataset('Online', charts.age.online, '#243b8f', '#1b2f75'),
          barDataset('Walk-in', charts.age.walkin, '#5fa8d3', '#3d7fa6')
        ]
      },
      options: baseBarOptions('Patients')
    });
  }

  var sexCanvas = document.getElementById('sexChart');
  if (sexCanvas) {
    var sexTotal = charts.sex.total || 0;

    chartInstances.sex = new ChartLib(sexCanvas, {
      type: 'doughnut',
      data: {
        labels: charts.sex.labels,
        datasets: [{
          data: charts.sex.counts,
          backgroundColor: ['#243b8f', '#b5487a', '#7a86b8', '#adb5bd'],
          borderColor: '#fff',
          borderWidth: 2
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        animation: { duration: 500 },
        plugins: {
          legend: { display: false },
          centerTotal: { total: sexTotal },
          tooltip: {
            backgroundColor: '#172033',
            padding: 10,
            callbacks: {
              label: function (context) {
                var value = Number(context.parsed) || 0;
                return context.label + ': ' + value + ' (' + formatPercent(value, sexTotal) + ')';
              }
            }
          }
        }
      }
    });
  }

  var monthCanvas = document.getElementById('monthChart');
  if (monthCanvas) {
    chartInstances.months = new ChartLib(monthCanvas, {
      type: 'bar',
      data: {
        labels: charts.months.labels,
        datasets: [
          barDataset('Online', charts.months.online, '#243b8f', '#1b2f75'),
          barDataset('Walk-in', charts.months.walkin, '#5fa8d3', '#3d7fa6')
        ]
      },
      options: (function () {
        var options = baseBarOptions('New patients');
        var monthCount = charts.months.labels.length;
        options.scales.x.ticks.autoSkip = monthCount > 14;
        options.scales.x.ticks.maxRotation = monthCount > 14 ? 0 : 90;
        options.scales.x.ticks.minRotation = 0;
        return options;
      })()
    });
  }

  var bloodCanvas = document.getElementById('bloodChart');
  if (bloodCanvas) {
    var bloodTotal = charts.blood.total || 0;
    var bloodColors = charts.blood.labels.map(function (label) {
      return label === 'Unknown' ? '#adb5bd' : '#243b8f';
    });

    chartInstances.blood = new ChartLib(bloodCanvas, {
      type: 'bar',
      data: {
        labels: charts.blood.labels,
        datasets: [{
          label: 'Patients',
          data: charts.blood.counts,
          backgroundColor: bloodColors,
          borderColor: '#ffffff',
          borderWidth: 1,
          borderRadius: 4,
          maxBarThickness: 26
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 500 },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: '#172033',
            padding: 10,
            callbacks: {
              label: function (context) {
                var value = Number(context.parsed.x) || 0;
                return context.label + ': ' + value + ' (' + formatPercent(value, bloodTotal) + ')';
              }
            }
          }
        },
        scales: {
          x: countAxis('Patients'),
          y: categoryAxis()
        }
      }
    });
  }

  window.__analyticsCharts = chartInstances;

  // Animate the first draw only. After that, resizes and reflows are instant.
  window.setTimeout(function () {
    Object.keys(chartInstances).forEach(function (key) {
      chartInstances[key].options.animation = false;
    });
  }, 800);

  // ------------------------------------------------------- page behaviour
  var periodSelect = document.getElementById('period');
  var customDates = document.getElementById('customDates');
  if (periodSelect && customDates) {
    var syncCustomDates = function () {
      var isCustom = periodSelect.value === 'custom';
      customDates.hidden = !isCustom;
      Array.prototype.forEach.call(customDates.querySelectorAll('input'), function (input) {
        input.disabled = !isCustom;
      });
    };

    periodSelect.addEventListener('change', syncCustomDates);
    syncCustomDates();
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-table-toggle]'), function (button) {
    button.addEventListener('click', function () {
      var target = document.getElementById(button.getAttribute('data-table-toggle') + '-table');
      if (!target) {
        return;
      }

      var willShow = target.hidden;
      target.hidden = !willShow;
      button.textContent = willShow ? 'Hide table' : 'Show table';
      button.setAttribute('aria-expanded', willShow ? 'true' : 'false');
    });
  });

  var filterForm = document.getElementById('analyticsFilters');
  if (filterForm) {
    filterForm.addEventListener('submit', function () {
      Array.prototype.forEach.call(document.querySelectorAll('.chart-card'), function (card) {
        card.classList.add('is-loading');
      });

      var submit = filterForm.querySelector('button[type="submit"]');
      if (submit) {
        submit.disabled = true;
        submit.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Applying…';
      }
    });
  }

  if (window.bootstrap && window.bootstrap.Tooltip) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'), function (element) {
      new window.bootstrap.Tooltip(element);
    });
  }
})();

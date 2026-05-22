(function () {
  document.addEventListener('DOMContentLoaded', boot);

  var REGISTRY = new Map();
  var COLORS   = {};

  // Each entry maps a server payload key to its canvas id, the build function, and
  // the contextual reason shown in empty-state placeholders.
  var DEFS = {
    scans_daily:        { canvas: 'chart-scans-daily',        empty: 'Populates once scans happen.',                       build: buildScansDaily },
    users_daily:        { canvas: 'chart-users-daily',        empty: 'Populates once users sign up.',                      build: buildUsersDaily },
    health_status_mix:  { canvas: 'chart-health-status-mix',  empty: 'Populates once products are submitted.',             build: buildHealthMix },
    top_allergens:      { canvas: 'chart-top-allergens',      empty: 'Populates once products with allergen flags exist.', build: buildTopAllergens },
    score_distribution: { canvas: 'chart-score-distribution', empty: 'Populates once scans record a score.',               build: buildScoreDist },
    recyclable_mix:     { canvas: 'chart-recyclable-mix',     empty: 'Populates once sustainability scores exist.',        build: buildRecyclable },
  };

  function boot() {
    var node = document.getElementById('analytics-data');
    if (!node) { return; }

    var payload;
    try { payload = JSON.parse(node.textContent || '{}'); } catch (e) { return; }

    waitForChart(function () {
      refreshColors();
      Chart.defaults.color = COLORS.muted;
      Chart.defaults.borderColor = alpha(COLORS.border, 0.6);
      Chart.defaults.font.family = 'Instrument Sans, ui-sans-serif, system-ui, sans-serif';

      var charts = (payload && payload.charts) || {};
      Object.keys(DEFS).forEach(function (key) {
        var def  = DEFS[key];
        var data = charts[key];
        if (isEmpty(data)) {
          renderEmpty(def.canvas, def.empty);
          return;
        }
        var canvas = document.getElementById(def.canvas);
        if (!canvas) { return; }
        try {
          var cfg  = def.build(data);
          var inst = new Chart(canvas.getContext('2d'), cfg);
          REGISTRY.set(key, inst);
        } catch (err) {
          console.error('analytics: failed to build chart', key, err);
          renderEmpty(def.canvas, 'Could not render chart.');
        }
      });

      observeTheme();
    });
  }

  function waitForChart(cb) {
    if (typeof window.Chart !== 'undefined') { return cb(); }
    var tries = 0;
    var iv = setInterval(function () {
      if (typeof window.Chart !== 'undefined') {
        clearInterval(iv);
        cb();
      } else if (++tries > 100) {
        clearInterval(iv);
        console.warn('analytics: Chart.js failed to load within 5s');
      }
    }, 50);
  }

  function observeTheme() {
    var obs = new MutationObserver(function () {
      refreshColors();
      Chart.defaults.color = COLORS.muted;
      Chart.defaults.borderColor = alpha(COLORS.border, 0.6);
      REGISTRY.forEach(function (chart) {
        try { chart.update('none'); } catch (e) {}
      });
    });
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
  }

  function refreshColors() {
    var cs = getComputedStyle(document.documentElement);
    var v = function (name, fallback) {
      var x = (cs.getPropertyValue(name) || '').trim();
      return x || fallback;
    };
    COLORS.primary    = v('--primary',           '#b71747');
    COLORS.accent     = v('--accent',            '#fe8402');
    COLORS.secondary  = v('--secondary',         '#feea11');
    COLORS.rose       = v('--rose',              '#fe8299');
    COLORS.destructive= v('--destructive',       '#fe027b');
    COLORS.safe       = v('--traffic-safe',      COLORS.primary);
    COLORS.caution    = v('--traffic-caution',   COLORS.accent);
    COLORS.unsafe     = v('--traffic-unsafe',    COLORS.destructive);
    COLORS.muted      = v('--muted-foreground',  '#7c5b4f');
    COLORS.border     = v('--border',            '#f3dcc2');
    COLORS.foreground = v('--foreground',        '#2d262e');
    COLORS.card       = v('--card',              '#fff7f1');
  }

  function isEmpty(d) {
    if (!d || !Array.isArray(d.data)) { return true; }
    if (d.data.length === 0) { return true; }
    return d.data.every(function (x) { return x === null || x === undefined || x === 0 || x === '0'; });
  }

  function renderEmpty(canvasId, reason) {
    var el = document.getElementById(canvasId);
    if (!el) { return; }
    var wrap = el.closest('.chart-canvas') || el.parentElement;
    if (!wrap) { return; }
    var div = document.createElement('div');
    div.className = 'chart-empty';
    div.innerHTML =
      '<svg class="chart-empty-icon" width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">' +
        '<line x1="18" y1="20" x2="18" y2="10"/>' +
        '<line x1="12" y1="20" x2="12" y2="4"/>' +
        '<line x1="6" y1="20" x2="6" y2="14"/>' +
      '</svg>' +
      '<div class="chart-empty-title">No data yet</div>' +
      '<div class="chart-empty-reason"></div>';
    div.querySelector('.chart-empty-reason').textContent = reason;
    wrap.innerHTML = '';
    wrap.appendChild(div);
  }

  function alpha(color, a) {
    if (!color) { return 'rgba(0,0,0,' + a + ')'; }
    var s = String(color).trim();
    if (s.charAt(0) === '#') {
      var hex = s.slice(1);
      if (hex.length === 3) { hex = hex.split('').map(function (c) { return c + c; }).join(''); }
      var r = parseInt(hex.slice(0, 2), 16);
      var g = parseInt(hex.slice(2, 4), 16);
      var b = parseInt(hex.slice(4, 6), 16);
      return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + a + ')';
    }
    if (s.indexOf('rgb') === 0) {
      // Coerce rgb(...) → rgba(..., a) without parsing too strictly.
      return s.replace(/^rgba?\(([^)]+)\)$/, function (_, inner) {
        var parts = inner.split(',').slice(0, 3).map(function (p) { return p.trim(); });
        return 'rgba(' + parts.join(', ') + ', ' + a + ')';
      });
    }
    return s;
  }


  function lineConfig(labels, data, label, color) {
    return {
      type: 'line',
      data: {
        labels: labels,
        datasets: [{
          label: label,
          data: data,
          borderColor: color,
          backgroundColor: alpha(color, 0.15),
          fill: true,
          tension: 0.28,
          borderWidth: 2,
          pointRadius: data.length > 40 ? 0 : 2,
          pointHoverRadius: 5,
          spanGaps: true,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { backgroundColor: COLORS.foreground } },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 },
          },
          y: {
            beginAtZero: true,
            grid: { color: alpha(COLORS.border, 0.6) },
            ticks: { precision: 0 },
          },
        },
      },
    };
  }

  function barConfig(labels, data, label, color, opts) {
    opts = opts || {};
    var bgs = opts.colors || labels.map(function () { return alpha(color, 0.75); });
    var bds = opts.colors || labels.map(function () { return color; });
    return {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [{
          label: label,
          data: data,
          backgroundColor: bgs,
          borderColor: bds,
          borderWidth: 1,
          borderRadius: 4,
          maxBarThickness: 48,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: opts.horizontal ? 'y' : 'x',
        plugins: { legend: { display: false }, tooltip: { backgroundColor: COLORS.foreground } },
        scales: opts.horizontal ? {
          x: { beginAtZero: true, grid: { color: alpha(COLORS.border, 0.6) }, ticks: { precision: 0 } },
          y: { grid: { display: false } },
        } : {
          x: { grid: { display: false } },
          y: { beginAtZero: true, grid: { color: alpha(COLORS.border, 0.6) }, ticks: { precision: 0 } },
        },
      },
    };
  }

  function doughnutConfig(labels, data, palette) {
    return {
      type: 'doughnut',
      data: {
        labels: labels,
        datasets: [{
          data: data,
          backgroundColor: palette,
          borderColor: COLORS.card,
          borderWidth: 2,
          hoverOffset: 6,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '58%',
        plugins: {
          legend: { position: 'right', labels: { boxWidth: 12, padding: 12 } },
          tooltip: { backgroundColor: COLORS.foreground },
        },
      },
    };
  }

  function statusColor(label) {
    var k = String(label || '').toLowerCase();
    if (k.indexOf('safe')    !== -1) { return COLORS.safe; }
    if (k.indexOf('caution') !== -1) { return COLORS.caution; }
    if (k.indexOf('harm')    !== -1 || k.indexOf('unsafe') !== -1) { return COLORS.unsafe; }
    return alpha(COLORS.muted, 0.7);
  }

  function buildScansDaily(d)   { return lineConfig(d.labels, d.data, 'Scans',     COLORS.primary); }
  function buildUsersDaily(d)   { return lineConfig(d.labels, d.data, 'New users', COLORS.accent);  }
  function buildTopAllergens(d) { return barConfig(d.labels, d.data, 'Mentions', COLORS.rose, { horizontal: true }); }

  function buildHealthMix(d) {
    var palette = (d.labels || []).map(statusColor);
    return doughnutConfig(d.labels, d.data, palette);
  }
  function buildRecyclable(d) {
    return doughnutConfig(d.labels, d.data, [COLORS.primary, alpha(COLORS.muted, 0.5)]);
  }
  function buildScoreDist(d) {
    // Score buckets: traffic-light gradient from unsafe → safe.
    var palette = [COLORS.unsafe, alpha(COLORS.unsafe, 0.6), COLORS.caution, alpha(COLORS.safe, 0.6), COLORS.safe];
    return barConfig(d.labels, d.data, 'Scans', COLORS.primary, { colors: palette.slice(0, (d.labels || []).length) });
  }
})();

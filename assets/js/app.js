/* =============================================================
   ICT Services Monitor — Frontend Application
   ============================================================= */

'use strict';

// ── Constants ──────────────────────────────────────────────
const API = '/api/';
const REFRESH_INTERVAL = 30000; // 30 seconds

// ── Utilities ──────────────────────────────────────────────

function statusBadge(status) {
  const s = (status || 'unknown').toLowerCase();
  return `<span class="status-badge status-${s}">${s}</span>`;
}

function pulseDot(status) {
  const s = (status || 'unknown').toLowerCase();
  return `<span class="pulse-dot ${s}"></span>`;
}

function formatMs(ms) {
  if (ms === null || ms === undefined) return '—';
  return parseFloat(ms).toFixed(0) + ' ms';
}

function formatTime(ts) {
  if (!ts) return '—';
  return new Date(ts + 'Z').toLocaleString();
}

function typeIcon(type) {
  const icons = {
    network:   'diagram-3',
    server:    'server',
    database:  'database',
    antivirus: 'shield-exclamation',
    vpn:       'lock-fill',
    device:    'pc-display',
  };
  return `<i class="bi bi-${icons[type] || 'circle'} me-1"></i>`;
}

async function apiFetch(action, params = {}, opts = {}) {
  const qs  = new URLSearchParams({ action, ...params }).toString();
  const url = `${API}?${qs}`;
  const res = await fetch(url, opts);
  if (res.status === 401) {
    window.location.href = '/views/login.php';
    return null;
  }
  return res.json();
}

function showToast(message, type = 'success') {
  const toastEl = document.getElementById('app-toast');
  const msgEl   = document.getElementById('toast-message');
  if (!toastEl) return;
  toastEl.className = `toast align-items-center text-white border-0 bg-${type === 'error' ? 'danger' : type}`;
  msgEl.textContent = message;
  const toast = bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3000 });
  toast.show();
}

// ── Charts ─────────────────────────────────────────────────

let responseChart = null;
let donutChart    = null;

function initDonutChart() {
  const ctx = document.getElementById('donut-chart');
  if (!ctx) return;
  donutChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: ['Online', 'Offline', 'Warning', 'Unknown'],
      datasets: [{
        data: [0, 0, 0, 0],
        backgroundColor: ['#198754', '#dc3545', '#ffc107', '#6c757d'],
        borderWidth: 0,
      }],
    },
    options: {
      plugins: { legend: { labels: { color: '#adb5bd', font: { size: 12 } } } },
      cutout: '70%',
    },
  });
}

function updateDonutChart(summary) {
  if (!donutChart) return;
  donutChart.data.datasets[0].data = [
    summary.up || 0, summary.down || 0, summary.warning || 0, summary.unknown || 0,
  ];
  donutChart.update();
}

function initResponseChart() {
  const ctx = document.getElementById('response-chart');
  if (!ctx) return;
  responseChart = new Chart(ctx, {
    type: 'line',
    data: {
      labels: [],
      datasets: [{
        label: 'Response Time (ms)',
        data: [],
        borderColor: '#0d6efd',
        backgroundColor: 'rgba(13,110,253,.1)',
        tension: .3,
        fill: true,
        pointRadius: 3,
      }],
    },
    options: {
      scales: {
        x: { ticks: { color: '#adb5bd', maxTicksLimit: 8 }, grid: { color: '#2a2d3a' } },
        y: { ticks: { color: '#adb5bd' }, grid: { color: '#2a2d3a' }, min: 0 },
      },
      plugins: { legend: { labels: { color: '#adb5bd' } } },
    },
  });
}

async function loadChartHistory(monitorId) {
  if (!responseChart || !monitorId) return;
  const data = await apiFetch('history', { monitor_id: monitorId, limit: 20 });
  if (!data) return;
  const rows = [...data].reverse();
  responseChart.data.labels              = rows.map(r => formatTime(r.checked_at));
  responseChart.data.datasets[0].data   = rows.map(r => r.response_time ?? 0);
  responseChart.update();
}

// ── Dashboard ──────────────────────────────────────────────

async function loadDashboard() {
  const data = await apiFetch('status');
  if (!data) return;

  // Summary cards
  const s = data.summary || {};
  const total = (s.up || 0) + (s.down || 0) + (s.warning || 0) + (s.unknown || 0);
  setText('card-up',      s.up      ?? '—');
  setText('card-down',    s.down    ?? '—');
  setText('card-warning', s.warning ?? '—');
  setText('card-unknown', s.unknown ?? '—');
  setText('card-total',   total);
  setText('card-alerts',  data.alerts ?? 0);

  updateDonutChart(s);

  // Alert badge in sidebar
  const badge = document.getElementById('alert-badge');
  if (badge) {
    badge.textContent = data.alerts;
    badge.classList.toggle('d-none', !data.alerts);
  }

  // Monitors table
  const tbody = document.getElementById('monitors-tbody');
  if (tbody) {
    const filterType = window.FILTER_TYPE || null;
    const monitors   = data.monitors.filter(m => !filterType || m.type === filterType);
    tbody.innerHTML  = monitors.map(m => renderMonitorRow(m)).join('') || emptyRow(7);

    // Populate chart monitor select on dashboard
    const sel = document.getElementById('chart-monitor-select');
    if (sel && window.ACTIVE_PAGE === 'dashboard') {
      const existing = [...sel.options].map(o => o.value);
      data.monitors.forEach(m => {
        if (!existing.includes(String(m.id))) {
          const opt  = document.createElement('option');
          opt.value  = m.id;
          opt.text   = m.name;
          sel.appendChild(opt);
        }
      });
    }
  }

  // Alerts table (dashboard shows last 10)
  await loadAlerts(10);

  setText('last-refresh', 'Refreshed ' + new Date().toLocaleTimeString());
}

function renderMonitorRow(m) {
  const actions = `
    <div class="d-flex gap-1">
      <button class="btn btn-xs btn-outline-info" onclick="runCheck(${m.id})" title="Run Check">
        <i class="bi bi-play-fill"></i>
      </button>
      <button class="btn btn-xs btn-outline-secondary" onclick="showHistory(${m.id}, '${escHtml(m.name)}')" title="History">
        <i class="bi bi-graph-up"></i>
      </button>
      <button class="btn btn-xs btn-outline-danger" onclick="deleteMonitor(${m.id}, '${escHtml(m.name)}')" title="Delete">
        <i class="bi bi-trash"></i>
      </button>
    </div>`;

  return `<tr>
    <td>${pulseDot(m.status)} ${escHtml(m.name)}</td>
    ${window.ACTIVE_PAGE === 'dashboard' ? `<td>${typeIcon(m.type)}${escHtml(m.type)}</td>` : ''}
    <td class="text-muted small font-monospace">${escHtml(m.target)}</td>
    <td>${statusBadge(m.status)}</td>
    <td class="small">${formatMs(m.response_time)}</td>
    <td class="small text-muted">${formatTime(m.checked_at)}</td>
    ${window.ACTIVE_PAGE !== 'dashboard' ? `<td class="small">${(m.check_interval ?? 300)}s</td>` : ''}
    <td>${actions}</td>
  </tr>`;
}

function emptyRow(cols) {
  return `<tr><td colspan="${cols}" class="text-center text-muted py-4">No monitors found. Add one to get started.</td></tr>`;
}

// ── Alerts ─────────────────────────────────────────────────

async function loadAlerts(limit = 50) {
  const data = await apiFetch('alerts', { limit });
  if (!data) return;
  const tbody = document.getElementById('alerts-tbody');
  if (!tbody) return;

  if (!Array.isArray(data) || data.length === 0) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-3">No alerts.</td></tr>`;
    return;
  }

  tbody.innerHTML = data.slice(0, limit).map(a => `
    <tr>
      <td class="small text-muted">${formatTime(a.created_at)}</td>
      <td>${escHtml(a.monitor_name)}</td>
      <td>${typeIcon(a.monitor_type)}${escHtml(a.monitor_type)}</td>
      <td>${statusBadge(a.status)}</td>
      <td class="small">${escHtml(a.message)}</td>
      <td>
        ${!a.acknowledged
          ? `<button class="btn btn-xs btn-outline-success" onclick="acknowledge(${a.id}, this)">
               <i class="bi bi-check2"></i> Ack
             </button>`
          : '<span class="text-muted small">Acknowledged</span>'}
      </td>
    </tr>`).join('');
}

async function acknowledge(id, btn) {
  const res = await apiFetch('acknowledge', { id }, { method: 'POST' });
  if (res?.acknowledged) {
    btn.parentElement.innerHTML = '<span class="text-muted small">Acknowledged</span>';
    showToast('Alert acknowledged');
  }
}

// ── Actions ────────────────────────────────────────────────

async function runCheck(id) {
  showToast('Running check…', 'secondary');
  const res = await apiFetch('run_check', { id });
  if (res) {
    showToast(`Check complete: ${res.status.toUpperCase()} — ${res.message}`);
    loadDashboard();
  }
}

async function deleteMonitor(id, name) {
  if (!confirm(`Delete monitor "${name}"? This cannot be undone.`)) return;
  const res = await fetch(`${API}?action=delete_monitor`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ id }),
  });
  const data = await res.json();
  if (data.deleted) {
    showToast(`Monitor "${name}" deleted`);
    loadDashboard();
  }
}

async function showHistory(monitorId, name) {
  await loadChartHistory(monitorId);
  const sel = document.getElementById('chart-monitor-select');
  if (sel) sel.value = monitorId;
  showToast(`Loaded history for ${name}`);
}

// ── Add Monitor Form ───────────────────────────────────────

document.addEventListener('DOMContentLoaded', () => {
  // Show extra config when type is selected
  const typeSelect = document.getElementById('monitor-type-select');
  if (typeSelect) {
    typeSelect.addEventListener('change', () => {
      const section = document.getElementById('extra-config-section');
      if (section) section.style.display = typeSelect.value ? 'block' : 'none';
      prefillConfig(typeSelect.value);
    });
  }

  // Save monitor
  document.getElementById('save-monitor-btn')?.addEventListener('click', saveMonitor);

  // Run all
  document.getElementById('run-all-btn')?.addEventListener('click', async () => {
    showToast('Running all checks…', 'secondary');
    const res = await apiFetch('run_all');
    if (res) {
      showToast(`Ran ${res.ran} checks`);
      loadDashboard();
    }
  });

  // Chart select
  document.getElementById('chart-monitor-select')?.addEventListener('change', e => {
    loadChartHistory(e.target.value);
  });

  // Init charts
  initDonutChart();
  initResponseChart();

  // Load data
  loadDashboard();

  // Auto-refresh
  setInterval(loadDashboard, REFRESH_INTERVAL);
});

function prefillConfig(type) {
  const textarea = document.querySelector('[name="config_raw"]');
  if (!textarea) return;
  const defaults = {
    network:   '{"type":"ping"}',
    server:    '{"type":"ping"}',
    database:  '{"driver":"mysql","port":3306,"dbname":"","username":"","password":""}',
    antivirus: '{"type":"ping"}',
    vpn:       '{"type":"ping"}',
    device:    '{"type":"ping","location":""}',
  };
  textarea.value = defaults[type] || '{}';
}

async function saveMonitor() {
  const form    = document.getElementById('add-monitor-form');
  const name    = form.querySelector('[name="name"]').value.trim();
  const type    = form.querySelector('[name="type"]').value;
  const target  = form.querySelector('[name="target"]').value.trim();
  const interval = parseInt(form.querySelector('[name="check_interval"]').value) || 300;
  const enabled  = form.querySelector('[name="enabled"]').checked ? 1 : 0;
  const configRaw = form.querySelector('[name="config_raw"]')?.value || '{}';

  if (!name || !type || !target) {
    showToast('Name, type, and target are required', 'danger');
    return;
  }

  let config;
  try { config = JSON.parse(configRaw); } catch {
    showToast('Config JSON is invalid', 'danger');
    return;
  }

  const res = await fetch(`${API}?action=add_monitor`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ name, type, target, config, check_interval: interval, enabled }),
  });
  const data = await res.json();

  if (data.created) {
    bootstrap.Modal.getInstance(document.getElementById('addMonitorModal'))?.hide();
    form.reset();
    showToast(`Monitor "${name}" added`);
    loadDashboard();
  } else {
    showToast(data.error || 'Failed to add monitor', 'danger');
  }
}

// ── Helpers ────────────────────────────────────────────────

function setText(id, value) {
  const el = document.getElementById(id);
  if (el) el.textContent = value;
}

function escHtml(str) {
  return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

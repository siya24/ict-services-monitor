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

function getCsrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function apiFetch(action, params = {}, opts = {}) {
  const qs  = new URLSearchParams({ action, ...params }).toString();
  const url = `${API}?${qs}`;

  // Auto-inject CSRF token for all state-changing requests
  if ((opts.method || 'GET').toUpperCase() !== 'GET') {
    opts.headers = { 'X-CSRF-Token': getCsrfToken(), ...opts.headers };
  }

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
        backgroundColor: ['#198754', '#dc3545', '#e08c00', '#6c757d'],
        borderWidth: 2,
        borderColor: '#fff',
      }],
    },
    options: {
      plugins: { legend: { labels: { color: '#495057', font: { size: 12 } } } },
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
        borderColor: '#9d2722',
        backgroundColor: 'rgba(157,39,34,.08)',
        tension: .3,
        fill: true,
        pointRadius: 3,
      }],
    },
    options: {
      scales: {
        x: { ticks: { color: '#666', maxTicksLimit: 8 }, grid: { color: '#e5e7eb' } },
        y: { ticks: { color: '#666' }, grid: { color: '#e5e7eb' }, min: 0 },
      },
      plugins: { legend: { labels: { color: '#495057' } } },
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
    <div class="d-flex gap-1" onclick="event.stopPropagation()">
      <button class="btn btn-xs btn-outline-primary" onclick="showMonitorDetail(${m.id})" title="Details" aria-label="View details for ${escHtml(m.name)}">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
      </button>
      <button class="btn btn-xs btn-outline-info" onclick="runCheck(${m.id})" title="Run Check" aria-label="Run check for ${escHtml(m.name)}">
        <i class="bi bi-play-fill" aria-hidden="true"></i>
      </button>
      <button class="btn btn-xs btn-outline-danger" onclick="deleteMonitor(${m.id}, '${escHtml(m.name)}')" title="Delete" aria-label="Delete ${escHtml(m.name)}">
        <i class="bi bi-trash" aria-hidden="true"></i>
      </button>
    </div>`;

  return `<tr style="cursor:pointer" onclick="showMonitorDetail(${m.id})">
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

let pendingDeleteId   = null;
let pendingDeleteName = null;

function deleteMonitor(id, name) {
  pendingDeleteId   = id;
  pendingDeleteName = name;
  document.getElementById('delete-monitor-name').textContent = name;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteConfirmModal')).show();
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

  // Delete confirmation modal
  document.getElementById('confirm-delete-btn')?.addEventListener('click', async () => {
    if (!pendingDeleteId) return;
    const id   = pendingDeleteId;
    const name = pendingDeleteName;
    pendingDeleteId = pendingDeleteName = null;
    bootstrap.Modal.getInstance(document.getElementById('deleteConfirmModal'))?.hide();

    const res = await fetch(`${API}?action=delete_monitor`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
      body: JSON.stringify({ id }),
    });
    const data = await res.json();
    if (data.deleted) {
      showToast(`Monitor "${name}" deleted`);
      loadDashboard();
    } else {
      showToast(data.error || 'Delete failed', 'danger');
    }
  });

  // Logout button (POST with CSRF)
  document.getElementById('logout-btn')?.addEventListener('click', async () => {
    await fetch(`${API}?action=logout`, {
      method: 'POST',
      headers: { 'X-CSRF-Token': getCsrfToken() },
    });
    window.location.href = '/views/login.php';
  });

  // Sidebar refresh button
  document.getElementById('refresh-btn')?.addEventListener('click', () => loadDashboard());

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
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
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

// ── Monitor Detail Modal ────────────────────────────────────────────────────

async function showMonitorDetail(id) {
  // Reset modal
  document.getElementById('detail-name').textContent    = 'Loading…';
  document.getElementById('detail-badges').innerHTML    = '';
  document.getElementById('detail-type-icon').innerHTML = '';
  document.getElementById('detail-body').innerHTML =
    '<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="text-muted mt-2 small">Loading…</p></div>';

  const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('monitorDetailModal'));
  modal.show();

  const data = await apiFetch('monitor_detail', { id });
  if (!data || data.error) {
    document.getElementById('detail-body').innerHTML =
      `<div class="alert alert-danger m-3">${escHtml(data?.error ?? 'Failed to load details')}</div>`;
    return;
  }

  const m       = data.monitor;
  const latest  = data.latest;
  const history = data.history ?? [];
  const alerts  = data.alerts  ?? [];

  document.getElementById('detail-name').textContent    = m.name;
  document.getElementById('detail-type-icon').innerHTML = typeIcon(m.type);
  document.getElementById('detail-badges').innerHTML    =
    `${statusBadge(latest?.status ?? 'unknown')}
     <span class="badge bg-secondary">${escHtml(m.type)}</span>
     <span class="badge bg-light text-dark border">${escHtml(m.target)}</span>`;

  // Wire Run Check button in modal header
  const runBtn = document.getElementById('detail-run-btn');
  runBtn.onclick = async () => {
    runBtn.disabled = true;
    runBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Checking…';
    const res = await apiFetch('run_check', { id });
    runBtn.disabled = false;
    runBtn.innerHTML = '<i class="bi bi-play-fill me-1"></i>Run Check';
    if (res) {
      showToast(`${res.status?.toUpperCase()} — ${(res.message ?? '').substring(0, 80)}`);
      showMonitorDetail(id);
    }
  };

  // Parse message as JSON (WMI gives structured JSON, others give plain text)
  let metrics = null;
  try { metrics = JSON.parse(latest?.message ?? ''); } catch { /* plain string */ }
  const isWmi = metrics?.check_type === 'wmi';

  // ── Status banner ─────────────────────────────────────────────────────────
  let banner = '';
  const st = latest?.status ?? 'unknown';
  if (!latest) {
    banner = `<div class="alert alert-warning d-flex align-items-center gap-2 mb-3">
      <i class="bi bi-clock-history fs-4"></i>
      <div><strong>Not yet checked.</strong> This monitor was just added and has not run yet.
      Click <em>Run Check</em> above for an immediate result.</div></div>`;
  } else if (st === 'down') {
    const msg = isWmi ? (metrics.issues?.[0] ?? (metrics.reachable === false ? 'Host unreachable' : 'Down')) : latest.message;
    banner = `<div class="alert alert-danger d-flex align-items-center gap-2 mb-3">
      <i class="bi bi-exclamation-octagon-fill fs-4"></i>
      <div><strong>DOWN</strong> — ${escHtml(msg)}<br>
      <small class="text-muted">Last checked: ${formatTime(latest.checked_at)}</small></div></div>`;
  } else if (st === 'warning') {
    const issueList = (metrics?.issues ?? []).map(i => `<li>${escHtml(i)}</li>`).join('');
    banner = `<div class="alert alert-warning d-flex align-items-start gap-2 mb-3">
      <i class="bi bi-exclamation-triangle-fill fs-4 mt-1"></i>
      <div><strong>WARNING</strong>
      ${issueList ? `<ul class="mb-0 mt-1 small">${issueList}</ul>` : ' — ' + escHtml(latest.message)}
      <br><small class="text-muted">Last checked: ${formatTime(latest.checked_at)}</small></div></div>`;
  } else if (st === 'up') {
    banner = `<div class="alert alert-success d-flex align-items-center gap-2 mb-3">
      <i class="bi bi-check-circle-fill fs-4"></i>
      <div><strong>UP</strong> — ${isWmi ? `Metrics collected from ${escHtml(m.target)}` : escHtml(latest.message)}<br>
      <small class="text-muted">Response: ${formatMs(latest.response_time)} &nbsp;|&nbsp; ${formatTime(latest.checked_at)}</small></div></div>`;
  } else {
    banner = `<div class="alert alert-secondary d-flex align-items-center gap-2 mb-3">
      <i class="bi bi-question-circle-fill fs-4"></i>
      <div><strong>UNKNOWN</strong> — No check result recorded yet.
      <br><small class="text-muted">Target: ${escHtml(m.target)}</small></div></div>`;
  }

  // ── WMI metric cards ───────────────────────────────────────────────────────
  const metricsHtml = (isWmi && metrics.reachable !== false) ? buildWmiMetrics(metrics) : '';

  // ── Optimization suggestions ───────────────────────────────────────────────
  let suggestHtml = '';
  if ((metrics?.suggestions ?? []).length > 0) {
    const items = metrics.suggestions.map(s =>
      `<li class="list-group-item list-group-item-warning py-1 small"><i class="bi bi-lightbulb me-2"></i>${escHtml(s)}</li>`
    ).join('');
    suggestHtml = `<div class="mb-3">
      <h6 class="fw-semibold text-warning"><i class="bi bi-lightbulb-fill me-2"></i>Optimization Suggestions</h6>
      <ul class="list-group list-group-flush">${items}</ul></div>`;
  }

  // ── History table ──────────────────────────────────────────────────────────
  const hRows = history.map(h => {
    let msg = h.message ?? '—';
    try {
      const p = JSON.parse(h.message ?? '');
      if (p.check_type === 'wmi') {
        const issues = p.issues ?? [];
        msg = issues.length ? issues.join('; ') : (p.reachable ? 'WMI OK' : 'Unreachable');
      }
    } catch { /* plain text */ }
    return `<tr>
      <td class="small text-muted text-nowrap">${formatTime(h.checked_at)}</td>
      <td>${statusBadge(h.status)}</td>
      <td class="small">${formatMs(h.response_time)}</td>
      <td class="small text-muted text-truncate" style="max-width:280px">${escHtml(msg)}</td>
    </tr>`;
  }).join('') || '<tr><td colspan="4" class="text-center text-muted py-2">No history yet.</td></tr>';

  // ── Alerts list ────────────────────────────────────────────────────────────
  const aItems = alerts.map(a =>
    `<li class="list-group-item py-1 small d-flex justify-content-between align-items-start">
       <div>${statusBadge(a.status)} <span class="ms-1">${escHtml(a.message)}</span></div>
       <span class="text-muted text-nowrap ms-2">${formatTime(a.created_at)}</span>
     </li>`
  ).join('');

  document.getElementById('detail-body').innerHTML = `
    ${banner}
    ${metricsHtml}
    ${suggestHtml}
    <div class="row g-3">
      <div class="col-lg-7">
        <h6 class="fw-semibold"><i class="bi bi-clock-history me-2"></i>Recent Checks</h6>
        <div class="table-responsive">
          <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
              <tr><th>Time</th><th>Status</th><th>Response</th><th>Message</th></tr>
            </thead>
            <tbody>${hRows}</tbody>
          </table>
        </div>
      </div>
      <div class="col-lg-5">
        <h6 class="fw-semibold"><i class="bi bi-bell me-2"></i>Recent Alerts</h6>
        ${aItems ? `<ul class="list-group list-group-flush">${aItems}</ul>` : '<p class="text-muted small">No recent alerts.</p>'}
        <hr>
        <h6 class="fw-semibold"><i class="bi bi-gear me-2"></i>Config</h6>
        <table class="table table-sm table-borderless mb-0 small">
          <tr><th class="text-muted fw-normal" style="width:100px">Target</th><td class="font-monospace">${escHtml(m.target)}</td></tr>
          <tr><th class="text-muted fw-normal">Interval</th><td>${m.check_interval ?? 300}s</td></tr>
          <tr><th class="text-muted fw-normal">Enabled</th><td>${m.enabled ? '<span class="text-success">Yes</span>' : '<span class="text-muted">No</span>'}</td></tr>
        </table>
      </div>
    </div>`;
}

// Render WMI metric cards
function buildWmiMetrics(m) {
  const cards = [];

  if (m.os_name || m.uptime_days !== undefined) {
    cards.push(`<div class="col-sm-6 col-xl-3">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">
        <div class="text-muted small mb-1"><i class="bi bi-windows me-1"></i>System</div>
        <div class="fw-semibold small text-truncate" title="${escHtml(m.os_name ?? '')}">${escHtml(m.os_name ?? '—')}</div>
        <div class="text-muted small">Up ${m.uptime_days ?? '?'} day(s)</div>
        <div class="text-muted small">Boot: ${escHtml(m.last_boot ?? '—')}</div>
      </div></div></div>`);
  }

  if (m.cpu_pct !== undefined) {
    const c = m.cpu_pct >= 90 ? 'danger' : m.cpu_pct >= 70 ? 'warning' : 'success';
    cards.push(`<div class="col-sm-6 col-xl-3">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">
        <div class="text-muted small mb-1"><i class="bi bi-cpu me-1"></i>CPU</div>
        <div class="fw-bold fs-5 text-${c}">${m.cpu_pct}%</div>
        <div class="progress mt-1" style="height:4px"><div class="progress-bar bg-${c}" style="width:${m.cpu_pct}%"></div></div>
      </div></div></div>`);
  }

  if (m.memory_used_pct !== undefined) {
    const c = m.memory_used_pct >= 90 ? 'danger' : m.memory_used_pct >= 75 ? 'warning' : 'success';
    cards.push(`<div class="col-sm-6 col-xl-3">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">
        <div class="text-muted small mb-1"><i class="bi bi-memory me-1"></i>Memory</div>
        <div class="fw-bold fs-5 text-${c}">${m.memory_used_pct}%</div>
        <div class="progress mt-1" style="height:4px"><div class="progress-bar bg-${c}" style="width:${m.memory_used_pct}%"></div></div>
        <div class="text-muted small mt-1">${m.memory_free_gb ?? '?'} GB free / ${m.memory_total_gb ?? '?'} GB</div>
      </div></div></div>`);
  }

  const avEnabled = m.av_enabled;
  if (avEnabled !== undefined || m.av_product || m.av_info) {
    const avOk   = avEnabled !== false;
    const rtOk   = m.av_realtime !== false;
    const sigAge = m.av_signature_age ?? -1;
    const sigOk  = sigAge < 0 || sigAge <= 7;
    const c      = (!avOk || !rtOk || !sigOk) ? 'danger' : 'success';
    const icon   = avOk ? 'shield-check' : 'shield-exclamation';
    cards.push(`<div class="col-sm-6 col-xl-3">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">
        <div class="text-muted small mb-1"><i class="bi bi-shield me-1"></i>Antivirus</div>
        <div class="fw-semibold text-${c}"><i class="bi bi-${icon} me-1"></i>${escHtml(m.av_product ?? 'AV')}</div>
        <div class="text-muted small">Real-time: ${rtOk ? '<span class="text-success">On</span>' : '<span class="text-danger">Off</span>'}</div>
        ${sigAge >= 0 ? `<div class="text-muted small">Defs: ${sigAge === 0 ? 'Today' : sigAge + 'd old'}${!sigOk ? ' <span class="text-danger">⚠</span>' : ''}</div>` : ''}
        ${m.av_info ? `<div class="text-muted small">${escHtml(m.av_info)}</div>` : ''}
      </div></div></div>`);
  }

  (m.disks ?? []).forEach(d => {
    const c = d.used_pct >= 90 ? 'danger' : d.used_pct >= 80 ? 'warning' : 'success';
    cards.push(`<div class="col-sm-6 col-xl-3">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">
        <div class="text-muted small mb-1"><i class="bi bi-hdd me-1"></i>Disk ${escHtml(d.drive)}</div>
        <div class="fw-bold fs-5 text-${c}">${d.used_pct}%</div>
        <div class="progress mt-1" style="height:4px"><div class="progress-bar bg-${c}" style="width:${d.used_pct}%"></div></div>
        <div class="text-muted small mt-1">${d.free_gb} GB free / ${d.total_gb} GB</div>
      </div></div></div>`);
  });

  const pending = m.pending_updates ?? -1;
  if (pending >= 0) {
    const c = pending > 20 ? 'danger' : pending > 5 ? 'warning' : 'success';
    cards.push(`<div class="col-sm-6 col-xl-3">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">
        <div class="text-muted small mb-1"><i class="bi bi-arrow-repeat me-1"></i>Updates</div>
        <div class="fw-bold fs-5 text-${c}">${pending}</div>
        <div class="text-muted small">pending update${pending !== 1 ? 's' : ''}</div>
      </div></div></div>`);
  }

  if (!cards.length) {
    return m.wmi_error
      ? `<div class="alert alert-info small mb-3"><i class="bi bi-info-circle me-1"></i>Host reachable but WMI unavailable: ${escHtml(m.wmi_error)}</div>`
      : '';
  }
  return `<div class="row g-2 mb-3">${cards.join('')}</div>`;
}

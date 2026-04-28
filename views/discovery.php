<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

$pageTitle  = 'AD Discovery';
$activePage = 'discovery';
?>
<?php include __DIR__ . '/layout/header.php'; ?>

<!-- ── Stats row (populated by JS) ──────────────────────────────────── -->
<div class="row g-3 mb-4" id="discovery-stats" style="display:none!important">
  <div class="col-6 col-md-2">
    <div class="card text-center border-0 shadow-sm">
      <div class="card-body py-3">
        <div class="fs-4 fw-bold text-primary" id="stat-total">—</div>
        <div class="small text-muted">Total Found</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card text-center border-0 shadow-sm">
      <div class="card-body py-3">
        <div class="fs-4 fw-bold text-dark" id="stat-servers">—</div>
        <div class="small text-muted">Servers</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card text-center border-0 shadow-sm">
      <div class="card-body py-3">
        <div class="fs-4 fw-bold text-secondary" id="stat-devices">—</div>
        <div class="small text-muted">Workstations</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card text-center border-0 shadow-sm">
      <div class="card-body py-3">
        <div class="fs-4 fw-bold text-success" id="stat-monitored">—</div>
        <div class="small text-muted">Monitored</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card text-center border-0 shadow-sm">
      <div class="card-body py-3">
        <div class="fs-4 fw-bold text-warning" id="stat-new">—</div>
        <div class="small text-muted">New</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card text-center border-0 shadow-sm">
      <div class="card-body py-3">
        <div class="fs-4 fw-bold text-danger" id="stat-disabled">—</div>
        <div class="small text-muted">AD Disabled</div>
      </div>
    </div>
  </div>
</div>

<!-- ── Main card ─────────────────────────────────────────────────────── -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><i class="bi bi-search me-2"></i>Domain Computers</span>
    <div class="d-flex gap-2 flex-wrap">

      <!-- Base DN override -->
      <input type="text" id="base-dn-input" class="form-control form-control-sm"
             style="width:280px" placeholder="Search Base DN (leave blank for default)">

      <!-- Type filter -->
      <select id="type-filter" class="form-select form-select-sm" style="width:140px">
        <option value="">All Types</option>
        <option value="server">Servers</option>
        <option value="device">Workstations</option>
        <option value="network">Network</option>
      </select>

      <!-- Status filter -->
      <select id="status-filter" class="form-select form-select-sm" style="width:150px">
        <option value="">All Statuses</option>
        <option value="new">New Only</option>
        <option value="monitored">Already Monitored</option>
      </select>

      <button class="btn btn-sm btn-outline-primary" id="discover-btn">
        <i class="bi bi-search me-1"></i>Run Discovery
      </button>
      <button class="btn btn-sm btn-success d-none" id="import-new-btn">
        <i class="bi bi-cloud-download me-1"></i>Import All New
      </button>
      <button class="btn btn-sm btn-outline-success d-none" id="import-selected-btn">
        <i class="bi bi-check2-square me-1"></i>Import Selected (<span id="selected-count">0</span>)
      </button>
    </div>
  </div>

  <!-- Alert area -->
  <div id="alert-area" class="px-3 pt-3"></div>

  <div class="card-body p-0">
    <!-- Spinner -->
    <div id="discovery-spinner" class="text-center py-5 d-none">
      <div class="spinner-border text-primary" role="status"></div>
      <p class="mt-2 text-muted small">Querying Active Directory…</p>
    </div>

    <!-- Empty state (shown before first run) -->
    <div id="empty-state" class="text-center py-5 text-muted">
      <i class="bi bi-search display-6 mb-3 d-block"></i>
      <p>Click <strong>Run Discovery</strong> to query Active Directory for domain computers.</p>
      <?php if (empty($config['ldap_host'])): ?>
        <div class="alert alert-warning d-inline-block mt-2 text-start" style="max-width:480px">
          <i class="bi bi-exclamation-triangle me-1"></i>
          LDAP is not configured. Set <code>LDAP_HOST</code>, <code>LDAP_BASE_DN</code>,
          <code>LDAP_SERVICE_USER</code> and <code>LDAP_SERVICE_PASSWORD</code> in your
          <code>.env</code> file, then reload this page.
        </div>
      <?php endif; ?>
    </div>

    <!-- Results table -->
    <div id="results-wrapper" class="d-none">
      <table class="table table-hover mb-0" id="discovery-table">
        <thead>
          <tr>
            <th style="width:38px">
              <input type="checkbox" id="select-all" class="form-check-input" title="Select all visible">
            </th>
            <th>Name</th>
            <th>Type</th>
            <th>Target (FQDN)</th>
            <th>Operating System</th>
            <th>Organisational Unit</th>
            <th>Last Logon</th>
            <th>Status</th>
            <th style="width:100px">Action</th>
          </tr>
        </thead>
        <tbody id="discovery-tbody"></tbody>
      </table>
    </div>
  </div>
</div>

<script>
'use strict';

// ── State ──────────────────────────────────────────────────────────────────
let allComputers    = [];    // full result set from last discovery
let filteredComputers = [];  // after filter dropdowns applied
let selectedNames   = new Set();
let discoveryTable  = null;

// ── Cached elements ────────────────────────────────────────────────────────
const discoverBtn       = document.getElementById('discover-btn');
const importNewBtn      = document.getElementById('import-new-btn');
const importSelectedBtn = document.getElementById('import-selected-btn');
const spinner           = document.getElementById('discovery-spinner');
const emptyState        = document.getElementById('empty-state');
const resultsWrapper    = document.getElementById('results-wrapper');
const tbody             = document.getElementById('discovery-tbody');
const statsRow          = document.getElementById('discovery-stats');
const alertArea         = document.getElementById('alert-area');
const typeFilter        = document.getElementById('type-filter');
const statusFilter      = document.getElementById('status-filter');
const baseDnInput       = document.getElementById('base-dn-input');
const selectAll         = document.getElementById('select-all');
const selectedCount     = document.getElementById('selected-count');

// ── Helpers ────────────────────────────────────────────────────────────────
function getCsrf() {
  return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function setAlert(msg, type = 'danger') {
  alertArea.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show mb-0 mx-0 rounded-0">
    ${msg}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>`;
}
function clearAlert() { alertArea.innerHTML = ''; }

function discoveryTypeBadge(type) {
  const map = { server: 'dark', device: 'secondary', network: 'info' };
  const icons = { server: 'server', device: 'pc-display', network: 'diagram-3' };
  const colour = map[type] || 'light';
  const icon   = icons[type] || 'circle';
  return `<span class="badge bg-${colour}"><i class="bi bi-${icon} me-1"></i>${type}</span>`;
}

function discoveryStatusBadge(already, disabled) {
  if (disabled)  return '<span class="badge bg-danger">AD Disabled</span>';
  if (already)   return '<span class="badge bg-success">Monitored</span>';
  return '<span class="badge bg-warning text-dark">New</span>';
}

function updateSelectedCount() {
  const n = selectedNames.size;
  selectedCount.textContent = n;
  importSelectedBtn.classList.toggle('d-none', n === 0);
}

// ── Render table ───────────────────────────────────────────────────────────
function applyFilters() {
  const typeVal   = typeFilter.value;
  const statusVal = statusFilter.value;
  filteredComputers = allComputers.filter(c => {
    if (typeVal && c.type !== typeVal) return false;
    if (statusVal === 'new'       && c.already_monitored) return false;
    if (statusVal === 'monitored' && !c.already_monitored) return false;
    return true;
  });
  renderTable(filteredComputers);
}

function renderTable(computers) {
  if (discoveryTable) {
    discoveryTable.destroy();
    discoveryTable = null;
  }

  const rows = computers.map(c => {
    const checked = selectedNames.has(c.name) ? 'checked' : '';
    const rowCls  = c.disabled ? 'table-secondary' : '';
    return `<tr class="${rowCls}" data-name="${escHtml(c.name)}" data-type="${escHtml(c.type)}"
               data-fqdn="${escHtml(c.fqdn)}" data-os="${escHtml(c.os)}"
               data-ou="${escHtml(c.ou)}" data-last-logon="${escHtml(c.last_logon ?? '')}"
               data-disabled="${c.disabled ? '1' : '0'}">
      <td><input type="checkbox" class="form-check-input row-cb" ${checked} ${c.already_monitored || c.disabled ? 'disabled' : ''}></td>
      <td class="fw-semibold">${escHtml(c.name)}</td>
      <td>${discoveryTypeBadge(c.type)}</td>
      <td><code class="small">${escHtml(c.fqdn || c.name)}</code></td>
      <td class="small text-muted">${escHtml(c.os || '—')}</td>
      <td class="small text-muted">${escHtml(c.ou || '—')}</td>
      <td class="small text-muted">${escHtml(c.last_logon || '—')}</td>
      <td>${discoveryStatusBadge(c.already_monitored, c.disabled)}</td>
      <td>
        ${c.already_monitored
          ? `<a href="/views/${c.type === 'server' ? 'servers' : c.type === 'device' ? 'devices' : 'network'}.php"
               class="btn btn-xs btn-outline-secondary btn-sm py-0 px-2 small">View</a>`
          : c.disabled
            ? '<span class="text-muted small">Disabled</span>'
            : `<button class="btn btn-xs btn-outline-success btn-sm py-0 px-2 small import-one-btn">Import</button>`
        }
      </td>
    </tr>`;
  }).join('');

  tbody.innerHTML = rows || '<tr><td colspan="9" class="text-center text-muted py-4">No computers match the current filter.</td></tr>';

  // Init DataTable
  discoveryTable = new DataTable('#discovery-table', {
    pageLength: 25,
    order: [[7, 'asc'], [1, 'asc']],
    columnDefs: [
      { orderable: false, targets: [0, 8] },
    ],
    language: { search: 'Search:', emptyTable: 'No computers match the filter.' },
  });

  // Row checkbox handler
  tbody.querySelectorAll('.row-cb').forEach(cb => {
    cb.addEventListener('change', function() {
      const name = this.closest('tr').dataset.name;
      if (this.checked) { selectedNames.add(name); }
      else              { selectedNames.delete(name); }
      updateSelectedCount();
    });
  });

  // Single-row import
  tbody.querySelectorAll('.import-one-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const tr = this.closest('tr');
      importComputers([buildComputerFromRow(tr)]);
    });
  });
}

function buildComputerFromRow(tr) {
  return {
    name:        tr.dataset.name,
    type:        tr.dataset.type,
    target:      tr.dataset.fqdn || tr.dataset.name,
    fqdn:        tr.dataset.fqdn,
    os:          tr.dataset.os,
    ou:          tr.dataset.ou,
    last_logon:  tr.dataset.lastLogon || null,
    disabled:    tr.dataset.disabled === '1',
    already_monitored: false,
  };
}

function escHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

// ── Discovery ──────────────────────────────────────────────────────────────
discoverBtn.addEventListener('click', async () => {
  clearAlert();
  discoverBtn.disabled = true;
  spinner.classList.remove('d-none');
  emptyState.classList.add('d-none');
  resultsWrapper.classList.add('d-none');
  statsRow.style.setProperty('display', 'none', 'important');

  const baseDn = baseDnInput.value.trim();
  const params = baseDn ? new URLSearchParams({ action: 'ad_discover', base_dn: baseDn })
                        : new URLSearchParams({ action: 'ad_discover' });

  try {
    const res = await fetch(`/api/?${params}`);
    const data = await res.json();

    if (data.error) {
      setAlert(`<i class="bi bi-exclamation-triangle me-1"></i>${escHtml(data.error)}`);
      emptyState.classList.remove('d-none');
      return;
    }

    allComputers    = data.computers ?? [];
    filteredComputers = allComputers;
    const s = data.stats ?? {};

    document.getElementById('stat-total').textContent     = s.total     ?? 0;
    document.getElementById('stat-servers').textContent   = s.servers   ?? 0;
    document.getElementById('stat-devices').textContent   = s.devices   ?? 0;
    document.getElementById('stat-monitored').textContent = s.monitored ?? 0;
    document.getElementById('stat-new').textContent       = s.new       ?? 0;
    document.getElementById('stat-disabled').textContent  = s.disabled  ?? 0;
    statsRow.style.removeProperty('display');

    importNewBtn.classList.toggle('d-none', (s.new ?? 0) === 0);
    resultsWrapper.classList.remove('d-none');
    applyFilters();

  } catch (err) {
    setAlert(`<i class="bi bi-wifi-off me-1"></i>Discovery failed: ${escHtml(err.message)}`);
    emptyState.classList.remove('d-none');
  } finally {
    spinner.classList.add('d-none');
    discoverBtn.disabled = false;
  }
});

// ── Filters ────────────────────────────────────────────────────────────────
typeFilter.addEventListener('change', applyFilters);
statusFilter.addEventListener('change', applyFilters);

// ── Select All ────────────────────────────────────────────────────────────
selectAll.addEventListener('change', function() {
  tbody.querySelectorAll('.row-cb:not(:disabled)').forEach(cb => {
    cb.checked = this.checked;
    const name = cb.closest('tr').dataset.name;
    if (this.checked) { selectedNames.add(name); }
    else              { selectedNames.delete(name); }
  });
  updateSelectedCount();
});

// ── Import helpers ─────────────────────────────────────────────────────────
async function importComputers(computers) {
  clearAlert();
  const btn = computers.length > 1 ? importNewBtn : null;
  if (btn) btn.disabled = true;

  try {
    const res = await fetch('/api/?action=ad_import', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': getCsrf(),
      },
      body: JSON.stringify({ computers }),
    });
    const data = await res.json();

    if (data.error) {
      setAlert(`<i class="bi bi-exclamation-triangle me-1"></i>${escHtml(data.error)}`);
      return;
    }

    setAlert(
      `<i class="bi bi-check-circle me-1"></i>
       Imported <strong>${data.imported}</strong> monitor(s).
       ${data.skipped ? `<span class="text-muted">${data.skipped} skipped (already exist or AD disabled).</span>` : ''}`,
      'success'
    );

    // Refresh discovery results to update "already monitored" flags
    setTimeout(() => discoverBtn.click(), 800);

  } catch (err) {
    setAlert(`Import failed: ${escHtml(err.message)}`);
  } finally {
    if (btn) btn.disabled = false;
  }
}

// Import all new
importNewBtn.addEventListener('click', () => {
  const newOnes = allComputers.filter(c => !c.already_monitored && !c.disabled);
  if (!newOnes.length) return;
  if (!confirm(`Import all ${newOnes.length} new computer(s) as monitors?`)) return;
  importComputers(newOnes);
});

// Import selected
importSelectedBtn.addEventListener('click', () => {
  const names    = [...selectedNames];
  const selected = allComputers.filter(c => names.includes(c.name));
  if (!selected.length) return;
  importComputers(selected);
});
</script>

<?php include __DIR__ . '/layout/footer.php'; ?>

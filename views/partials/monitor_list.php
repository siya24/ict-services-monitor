<!-- Reusable monitor list partial — included by category pages -->
<div class="card bg-dark border-secondary mb-4">
  <div class="card-header border-secondary d-flex justify-content-between align-items-center">
    <span><i class="bi bi-list-check me-2 text-primary"></i><?= htmlspecialchars($pageTitle) ?></span>
    <div class="d-flex gap-2">
      <button class="btn btn-sm btn-outline-success" id="run-all-btn">
        <i class="bi bi-play-fill me-1"></i>Run All Checks
      </button>
      <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addMonitorModal">
        <i class="bi bi-plus me-1"></i>Add Monitor
      </button>
    </div>
  </div>
  <div class="card-body p-0">
    <table class="table table-dark table-hover mb-0" id="monitors-table">
      <thead class="table-secondary">
        <tr>
          <th>Name</th>
          <th>Target</th>
          <th>Status</th>
          <th>Response</th>
          <th>Last Check</th>
          <th>Interval</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="monitors-tbody"></tbody>
    </table>
  </div>
</div>

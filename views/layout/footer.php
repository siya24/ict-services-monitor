    </main><!-- /main -->
  </div><!-- /flex-grow-1 -->
</div><!-- /d-flex -->

<!-- Add Monitor Modal -->
<div class="modal fade" id="addMonitorModal" tabindex="-1" aria-labelledby="addMonitorModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content bg-dark">
      <div class="modal-header border-secondary">
        <h5 class="modal-title" id="addMonitorModalLabel">
          <i class="bi bi-plus-circle me-2 text-primary"></i>Add Monitor
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="add-monitor-form">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="name" required placeholder="e.g. Main Router">
            </div>
            <div class="col-md-6">
              <label class="form-label">Type <span class="text-danger">*</span></label>
              <select class="form-select" name="type" id="monitor-type-select" required>
                <option value="">— select —</option>
                <option value="network">Network (Ping/HTTP/TCP)</option>
                <option value="server">Server</option>
                <option value="database">Database</option>
                <option value="antivirus">Antivirus</option>
                <option value="vpn">VPN</option>
                <option value="device">Device / Computer</option>
              </select>
            </div>
            <div class="col-md-8">
              <label class="form-label">Target <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="target" required
                placeholder="IP address, hostname, or URL">
            </div>
            <div class="col-md-4">
              <label class="form-label">Check Interval (s)</label>
              <input type="number" class="form-control" name="check_interval" value="300" min="30">
            </div>
            <div class="col-12" id="extra-config-section" style="display:none">
              <label class="form-label">Configuration (JSON)</label>
              <textarea class="form-control font-monospace" name="config_raw" rows="4"
                placeholder='{"type":"ping"}'></textarea>
              <div class="form-text text-muted">
                See README for config options per monitor type.
              </div>
            </div>
            <div class="col-12">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="enabled" id="enabled-switch" checked>
                <label class="form-check-label" for="enabled-switch">Enabled</label>
              </div>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer border-secondary">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="save-monitor-btn">
          <i class="bi bi-save me-1"></i>Save Monitor
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Toast notification -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index:9999">
  <div id="app-toast" class="toast align-items-center text-white border-0" role="alert">
    <div class="d-flex">
      <div class="toast-body" id="toast-message">—</div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="/assets/js/app.js"></script>
</body>
</html>

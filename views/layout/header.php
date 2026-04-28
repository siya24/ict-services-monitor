<?php
// Send hardened HTTP security headers before any output
if (class_exists(\ICTMonitor\Core\Security::class)) {
    \ICTMonitor\Core\Security::sendHeaders();
    // Ensure CSRF token is always set for authenticated views
    \ICTMonitor\Core\Security::csrfToken();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle ?? 'ICT Services Monitor') ?> — ICT Monitor</title>

  <!-- Bootstrap 5.3 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <!-- DataTables -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">

  <link rel="stylesheet" href="/assets/css/app.css">
  <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
</head>
<body class="bg-light">

<!-- Sidebar -->
<div class="d-flex min-vh-100">
  <nav class="sidebar d-flex flex-column p-3" style="width:240px;min-width:240px">
    <a href="/" class="d-flex align-items-center mb-4 text-decoration-none">
      <i class="bi bi-shield-check fs-4 me-2" style="color:rgba(255,255,255,.9)"></i>
      <span class="fs-6 brand-text">ICT Monitor</span>
    </a>

    <ul class="nav nav-pills flex-column gap-1 flex-grow-1">
      <li class="nav-item">
        <a href="/" class="nav-link <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>">
          <i class="bi bi-speedometer2 me-2"></i> Dashboard
        </a>
      </li>
      <li><hr class="my-1"></li>
      <li class="nav-item">
        <a href="/views/network.php" class="nav-link <?= ($activePage ?? '') === 'network' ? 'active' : '' ?>">
          <i class="bi bi-diagram-3 me-2"></i> Network
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/servers.php" class="nav-link <?= ($activePage ?? '') === 'servers' ? 'active' : '' ?>">
          <i class="bi bi-server me-2"></i> Servers
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/databases.php" class="nav-link <?= ($activePage ?? '') === 'databases' ? 'active' : '' ?>">
          <i class="bi bi-database me-2"></i> Databases
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/antivirus.php" class="nav-link <?= ($activePage ?? '') === 'antivirus' ? 'active' : '' ?>">
          <i class="bi bi-shield-exclamation me-2"></i> Antivirus
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/devices.php" class="nav-link <?= ($activePage ?? '') === 'devices' ? 'active' : '' ?>">
          <i class="bi bi-pc-display me-2"></i> Devices
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/vpn.php" class="nav-link <?= ($activePage ?? '') === 'vpn' ? 'active' : '' ?>">
          <i class="bi bi-lock-fill me-2"></i> VPN
        </a>
      </li>
      <li><hr class="my-1"></li>
      <li class="nav-item">
        <a href="/views/alerts.php" class="nav-link <?= ($activePage ?? '') === 'alerts' ? 'active' : '' ?>">
          <i class="bi bi-bell me-2"></i> Alerts
          <span id="alert-badge" class="badge bg-danger ms-1 d-none">0</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/discovery.php" class="nav-link <?= ($activePage ?? '') === 'discovery' ? 'active' : '' ?>">
          <i class="bi bi-search me-2"></i> AD Discovery
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/settings.php" class="nav-link <?= ($activePage ?? '') === 'settings' ? 'active' : '' ?>">
          <i class="bi bi-gear me-2"></i> Settings
        </a>
      </li>
    </ul>

    <div class="mt-auto pt-3 border-top border-secondary">
      <div class="d-flex align-items-center justify-content-between">
        <small style="color:rgba(255,255,255,.6);font-size:.75rem" id="last-refresh">—</small>
        <button class="btn btn-sm btn-outline-secondary" id="refresh-btn" title="Refresh Now">
          <i class="bi bi-arrow-clockwise"></i>
        </button>
      </div>
      <div class="mt-2 pt-2" style="border-top:1px solid rgba(255,255,255,.15)">
        <small style="color:rgba(255,255,255,.5);font-size:.7rem">
          Signed in as <strong style="color:rgba(255,255,255,.8)"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin') ?></strong>
        </small>
      </div>
    </div>
  </nav>

  <!-- Main content -->
  <div class="flex-grow-1 d-flex flex-column">
    <!-- Top bar -->
    <header class="topbar px-4 py-2 d-flex align-items-center justify-content-between">
      <h6 class="mb-0 page-title"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h6>
      <div class="d-flex align-items-center gap-3">
        <span class="badge" style="background:var(--la-blue)" id="status-indicator">
          <i class="bi bi-circle-fill text-white me-1" style="font-size:.55rem"></i> Live
        </span>
        <a href="/api/?action=logout" class="btn btn-sm btn-outline-secondary d-none" id="logout-link">
          <i class="bi bi-box-arrow-right me-1"></i>Logout
        </a>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="logout-btn" aria-label="Logout">
          <i class="bi bi-box-arrow-right me-1"></i>Logout
        </button>
      </div>
    </header>

    <main class="flex-grow-1 p-4 overflow-auto" style="background:var(--la-light)">

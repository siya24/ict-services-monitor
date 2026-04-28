<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle ?? 'ICT Services Monitor') ?></title>

  <!-- Bootstrap 5.3 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <!-- DataTables -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">

  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>

<!-- Sidebar -->
<div class="d-flex min-vh-100">
  <nav class="sidebar bg-dark border-end border-secondary d-flex flex-column p-3" style="width:240px;min-width:240px">
    <a href="/" class="d-flex align-items-center mb-4 text-white text-decoration-none">
      <i class="bi bi-shield-check fs-4 text-primary me-2"></i>
      <span class="fs-6 fw-semibold">ICT Monitor</span>
    </a>

    <ul class="nav nav-pills flex-column gap-1 flex-grow-1">
      <li class="nav-item">
        <a href="/" class="nav-link text-white <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>">
          <i class="bi bi-speedometer2 me-2"></i> Dashboard
        </a>
      </li>
      <li><hr class="border-secondary my-1"></li>
      <li class="nav-item">
        <a href="/views/network.php" class="nav-link text-white <?= ($activePage ?? '') === 'network' ? 'active' : '' ?>">
          <i class="bi bi-diagram-3 me-2"></i> Network
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/servers.php" class="nav-link text-white <?= ($activePage ?? '') === 'servers' ? 'active' : '' ?>">
          <i class="bi bi-server me-2"></i> Servers
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/databases.php" class="nav-link text-white <?= ($activePage ?? '') === 'databases' ? 'active' : '' ?>">
          <i class="bi bi-database me-2"></i> Databases
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/antivirus.php" class="nav-link text-white <?= ($activePage ?? '') === 'antivirus' ? 'active' : '' ?>">
          <i class="bi bi-shield-exclamation me-2"></i> Antivirus
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/devices.php" class="nav-link text-white <?= ($activePage ?? '') === 'devices' ? 'active' : '' ?>">
          <i class="bi bi-pc-display me-2"></i> Devices
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/vpn.php" class="nav-link text-white <?= ($activePage ?? '') === 'vpn' ? 'active' : '' ?>">
          <i class="bi bi-lock-fill me-2"></i> VPN
        </a>
      </li>
      <li><hr class="border-secondary my-1"></li>
      <li class="nav-item">
        <a href="/views/alerts.php" class="nav-link text-white <?= ($activePage ?? '') === 'alerts' ? 'active' : '' ?>">
          <i class="bi bi-bell me-2"></i> Alerts
          <span id="alert-badge" class="badge bg-danger ms-1 d-none">0</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="/views/settings.php" class="nav-link text-white <?= ($activePage ?? '') === 'settings' ? 'active' : '' ?>">
          <i class="bi bi-gear me-2"></i> Settings
        </a>
      </li>
    </ul>

    <div class="mt-auto pt-3 border-top border-secondary">
      <div class="d-flex align-items-center justify-content-between">
        <small class="text-muted" id="last-refresh">—</small>
        <button class="btn btn-sm btn-outline-secondary" id="refresh-btn" title="Refresh Now">
          <i class="bi bi-arrow-clockwise"></i>
        </button>
      </div>
    </div>
  </nav>

  <!-- Main content -->
  <div class="flex-grow-1 d-flex flex-column">
    <!-- Top bar -->
    <header class="bg-dark border-bottom border-secondary px-4 py-2 d-flex align-items-center justify-content-between">
      <h6 class="mb-0 text-white"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h6>
      <div class="d-flex align-items-center gap-3">
        <span class="badge bg-secondary" id="status-indicator">
          <i class="bi bi-circle-fill text-success me-1" style="font-size:.6rem"></i> Live
        </span>
        <a href="/api/?action=logout" class="btn btn-sm btn-outline-danger">
          <i class="bi bi-box-arrow-right me-1"></i>Logout
        </a>
      </div>
    </header>

    <main class="flex-grow-1 p-4 overflow-auto">

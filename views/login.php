<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
  require_once BASE_PATH . '/vendor/autoload.php';
}

if (!class_exists(\ICTMonitor\Core\Security::class, false)) {
  spl_autoload_register(function (string $class): void {
    $prefix = 'ICTMonitor\\';
    $base   = BASE_PATH . '/src/';
    if (!str_starts_with($class, $prefix)) {
      return;
    }

    $relative = substr($class, strlen($prefix));
    $file     = $base . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    if (file_exists($file)) {
      require_once $file;
    }
  });
}

\ICTMonitor\Core\Security::configureSession();
session_start();
\ICTMonitor\Core\Security::csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In - ICT Services Monitor</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="login-wrap d-flex align-items-center justify-content-center min-vh-100">

<div class="login-card card w-100 mx-3">
  <div class="login-logo text-center py-4 px-4">
    <i class="bi bi-shield-check" style="font-size:2.8rem;color:#9d2722"></i>
    <h4 class="mt-2 mb-0" style="color:#9d2722;font-weight:700">ICT Services Monitor</h4>
    <p class="text-muted small mt-1 mb-0">Organizational ICT Infrastructure Dashboard</p>
  </div>

  <div class="card-body p-4">
    <div id="login-error" class="alert alert-danger d-none" role="alert">
      <i class="bi bi-exclamation-triangle-fill me-2"></i>
      <span id="login-error-msg">Invalid credentials. Please try again.</span>
    </div>

    <form id="login-form" autocomplete="on">
      <div class="mb-3">
        <label class="form-label fw-semibold" for="username">
          <i class="bi bi-person me-1" style="color:#9d2722"></i>Username
        </label>
        <input type="text" class="form-control" id="username" name="username"
          autofocus autocomplete="username" required
          placeholder="domain\username  or  username@domain">
      </div>
      <div class="mb-4">
        <label class="form-label fw-semibold" for="password">
          <i class="bi bi-lock me-1" style="color:#9d2722"></i>Password
        </label>
        <div class="input-group">
          <input type="password" class="form-control" id="password" name="password"
            autocomplete="current-password" required>
          <button type="button" class="btn btn-outline-secondary" id="toggle-pass" tabindex="-1">
            <i class="bi bi-eye" id="eye-icon"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100" id="login-btn">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </button>
    </form>
  </div>

  <div class="card-footer text-center py-3 border-0 bg-transparent">
    <small class="text-muted">
      <i class="bi bi-lock-fill me-1"></i>Secured with LDAP / Active Directory
    </small>
  </div>
</div>

<script>
const form     = document.getElementById('login-form');
const errEl    = document.getElementById('login-error');
const errMsg   = document.getElementById('login-error-msg');
const loginBtn = document.getElementById('login-btn');

document.getElementById('toggle-pass')?.addEventListener('click', () => {
  const inp = document.getElementById('password');
  const ico = document.getElementById('eye-icon');
  if (inp.type === 'password') {
    inp.type = 'text';
    ico.className = 'bi bi-eye-slash';
  } else {
    inp.type = 'password';
    ico.className = 'bi bi-eye';
  }
});

form.addEventListener('submit', async function(e) {
  e.preventDefault();

  loginBtn.disabled = true;
  loginBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Signing in...';
  errEl.classList.add('d-none');

  try {
    const res = await fetch('/api/?action=login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        username: document.getElementById('username').value.trim(),
        password: document.getElementById('password').value,
      }),
    });
    const data = await res.json();

    if (data.success) {
    window.location.href = '/';
      return;
    }

    errMsg.textContent = data.error || 'Authentication failed. Please try again.';
    errEl.classList.remove('d-none');
  } catch {
    errMsg.textContent = 'Network error - please try again.';
    errEl.classList.remove('d-none');
  } finally {
    loginBtn.disabled = false;
    loginBtn.innerHTML = '<i class="bi bi-box-arrow-in-right me-2"></i>Sign In';
  }
});
</script>
</body>
</html>

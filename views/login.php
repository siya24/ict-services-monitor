<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — ICT Services Monitor</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #0d1117; }
    .login-card { max-width: 380px; }
  </style>
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100">

<div class="login-card w-100 px-3">
  <div class="text-center mb-4">
    <i class="bi bi-shield-check display-4 text-primary"></i>
    <h4 class="mt-2 text-white">ICT Services Monitor</h4>
    <p class="text-muted small">Sign in to continue</p>
  </div>

  <div class="card bg-dark border-secondary shadow">
    <div class="card-body p-4">
      <div id="login-error" class="alert alert-danger d-none" role="alert">
        Invalid password. Please try again.
      </div>
      <form id="login-form">
        <div class="mb-3">
          <label class="form-label text-white">Password</label>
          <input type="password" class="form-control" id="password" name="password"
            autofocus autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
        </button>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('login-form').addEventListener('submit', async function(e) {
  e.preventDefault();
  const pass = document.getElementById('password').value;
  const res  = await fetch('/api/?action=login', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ password: pass })
  });
  const data = await res.json();
  if (data.success) {
    window.location.href = '/';
  } else {
    document.getElementById('login-error').classList.remove('d-none');
  }
});
</script>
</body>
</html>

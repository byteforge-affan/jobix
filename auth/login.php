<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/login_throttle.php';

if (isLoggedIn()) {
    redirect('/' . $_SESSION['user_role'] . '/dashboard.php');
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rawEmail = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $email    = is_string($rawEmail) ? trim($rawEmail) : '';

    if (!is_string($rawEmail) || !is_string($password)) {
        $error = 'Please enter a valid email and password.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please fill in all fields.';
    } elseif (!preg_match('/\A[\x21-\x7E]{1,150}\z/', $email) || str_contains($password, "\0")) {
        // Printable ASCII only: the database treats accented variants as the same address,
        // which would give each variant its own rate limit
        $error = 'Invalid email or password.';
    } else {
        $email = strtolower($email);
        try {
            $ticket = loginThrottleReserve($email);
            $user   = $ticket === null ? null
                : Database::fetch("SELECT * FROM users WHERE email = ? AND is_active = 1", [$email]);
        } catch (Throwable $e) {
            throttleLog('check', $e);
            $ticket = $user = false;
        }

        if ($ticket === false) {
            http_response_code(503);
            $error = 'Sign-in is temporarily unavailable. Please try again later.';
        } elseif ($ticket === null) {
            http_response_code(429);
            $error = 'Too many attempts. Try again in a few minutes.';
        } else {
            $hash = $user['password'] ?? '';
            $valid = false;
            if (password_get_info($hash)['algoName'] !== 'unknown') {
                $valid = password_verify($password, $hash);
            } else {
                // Unknown, deactivated or disabled account: do comparable hashing work
                password_hash($password, PASSWORD_DEFAULT);
            }

            if ($valid) {
                loginThrottleSucceeded($ticket);
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['auth_marker'] = sessionMarker($user['password']);
                setFlash('success', 'Welcome back, ' . $user['name'] . '!');
                redirect('/' . $user['role'] . '/dashboard.php');
            }
            $error = 'Invalid email or password.';
        }
    }
}

$pageTitle = 'Sign In';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In – HireHub</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/public/css/app.css">
</head>
<body>
<div class="auth-page">
  <div class="auth-card">
    <a href="<?= BASE_URL ?>/" class="auth-logo">
      <div class="auth-logo-icon"><i class="bi bi-briefcase-fill"></i></div>
      <span class="auth-logo-text">Hire<span>Hub</span></span>
    </a>

    <h2 class="auth-title">Welcome back</h2>
    <p class="auth-subtitle">Sign in to your account to continue</p>

    <?php echo renderFlash(); ?>
    <?php if ($error): ?>
      <div class="alert alert-danger d-flex align-items-center gap-2 py-2">
        <i class="bi bi-exclamation-circle"></i> <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label">Email Address</label>
        <div class="position-relative">
          <i class="bi bi-envelope position-absolute top-50 translate-middle-y ms-3 text-muted"></i>
          <input type="email" name="email" class="form-control ps-5"
                 placeholder="you@example.com"
                 value="<?= e($email) ?>" required autocomplete="email">
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label d-flex justify-content-between">
          Password
        </label>
        <div class="position-relative">
          <i class="bi bi-lock position-absolute top-50 translate-middle-y ms-3 text-muted"></i>
          <input type="password" name="password" id="passwordInput" class="form-control ps-5"
                 placeholder="••••••••" required autocomplete="current-password">
          <button type="button" onclick="togglePass()" class="btn border-0 position-absolute top-50 translate-middle-y end-0 me-1 p-1 text-muted">
            <i class="bi bi-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100 py-2 fw-600">
        <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
      </button>
    </form>

    <hr class="my-3">
    <p class="text-center text-muted small mb-0">
      Don't have an account? <a href="<?= BASE_URL ?>/auth/register.php" class="fw-600">Create one</a>
    </p>

    <?php if (defined('SHOW_DEMO_LOGINS') && SHOW_DEMO_LOGINS === true): ?>
    <!-- Demo credentials -->
    <div class="mt-4 p-3 rounded-3" style="background:var(--gray-50);border:1px solid var(--gray-200)">
      <p class="text-muted small fw-600 mb-2"><i class="bi bi-info-circle me-1"></i> Demo Credentials</p>
      <div class="row g-1" style="font-size:12px">
        <div class="col-12 col-sm-4">
          <div class="p-2 bg-white rounded border" onclick="fillLogin('admin@hirehub.com')" style="cursor:pointer">
            <div class="fw-700">Admin</div>
            <div class="text-muted">admin@hirehub.com</div>
          </div>
        </div>
        <div class="col-12 col-sm-4">
          <div class="p-2 bg-white rounded border" onclick="fillLogin('hr@technova.com')" style="cursor:pointer">
            <div class="fw-700">Company</div>
            <div class="text-muted">hr@technova.com</div>
          </div>
        </div>
        <div class="col-12 col-sm-4">
          <div class="p-2 bg-white rounded border" onclick="fillLogin('ahmed@email.com')" style="cursor:pointer">
            <div class="fw-700">Candidate</div>
            <div class="text-muted">ahmed@email.com</div>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePass() {
  const inp = document.getElementById('passwordInput');
  const icon = document.getElementById('eyeIcon');
  if (inp.type === 'password') { inp.type = 'text'; icon.className = 'bi bi-eye-slash'; }
  else { inp.type = 'password'; icon.className = 'bi bi-eye'; }
}
function fillLogin(email) {
  document.querySelector('[name=email]').value = email;
  document.querySelector('[name=password]').focus();
}
</script>
</body>
</html>

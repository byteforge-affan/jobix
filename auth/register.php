<?php
require_once __DIR__ . '/../core/functions.php';

if (isLoggedIn()) redirect('/' . $_SESSION['user_role'] . '/dashboard.php');

$errors = [];
$name = $email = '';
$role = 'candidate';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // Non-string input (e.g. email[]) is treated as empty and reported below
    $input = fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    $name     = trim($input('name'));
    $email    = trim($input('email'));
    $password = $input('password');          // passwords are never trimmed
    $confirm  = $input('confirm_password');
    $role     = $input('role');

    // Lengths match users.name (100) and users.email (150)
    if ($name === '' || !preg_match('//u', $name)) {
        $errors[] = 'Name is required.';
        $name = '';
    } elseif (!preg_match('/\A.{1,100}\z/us', $name)) {   // 100 characters, not bytes
        $errors[] = 'Name must be 100 characters or fewer.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Valid email is required.';
    } elseif (strlen($email) > 150) {
        $errors[] = 'Email must be 150 characters or fewer.';
    }
    if (str_contains($password, "\0")) {
        $errors[] = 'Password contains invalid characters.';
    } elseif (strlen($password) < 6 || trim($password) === '') {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';
    if (!in_array($role, ['company','candidate'], true)) $role = 'candidate';

    if (empty($errors)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        // Create the user and profile together, or neither
        $pdo = Database::getInstance();
        try {
            $pdo->beginTransaction();
            $userId = Database::insert(
                "INSERT INTO users (name, email, password, role) VALUES (?,?,?,?)",
                [$name, $email, $hashed, $role]
            );
            if ($role === 'company') {
                Database::query("INSERT INTO companies (user_id, company_name) VALUES (?,?)", [$userId, $name]);
            } else {
                Database::query("INSERT INTO candidates (user_id) VALUES (?)", [$userId]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // Duplicate key: handle generically to avoid email enumeration
            if ($e instanceof PDOException && ($e->errorInfo[1] ?? null) === 1062) {
                $errors[] = 'Unable to complete registration. Please check your details and try again.';
            } else {
                error_log('Registration failed: ' . get_class($e) . ' code=' . $e->getCode() . ' in ' . $e->getFile() . ':' . $e->getLine());
                $errors[] = 'We could not create your account. Please try again.';
            }
        }

        if (empty($errors)) {
            session_regenerate_id(true);
            $_SESSION['user_id']   = $userId;
            $_SESSION['user_role'] = $role;
            $_SESSION['user_name'] = $name;
            $_SESSION['auth_marker'] = sessionMarker($hashed);
            setFlash('success', 'Account created! Complete your profile to get started.');
            redirect('/' . $role . '/dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Account – HireHub</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/public/css/app.css">
</head>
<body>
<div class="auth-page">
  <div class="auth-card" style="max-width:480px">
    <a href="<?= BASE_URL ?>/" class="auth-logo">
      <div class="auth-logo-icon"><i class="bi bi-briefcase-fill"></i></div>
      <span class="auth-logo-text">Hire<span>Hub</span></span>
    </a>

    <h2 class="auth-title">Create your account</h2>
    <p class="auth-subtitle">Join thousands of companies and candidates on HireHub</p>

    <?php foreach ($errors as $err): ?>
      <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="POST">
      <?= csrf_field() ?>

      <!-- Role selection -->
      <div class="mb-4">
        <label class="form-label">I am a…</label>
        <div class="row g-2">
          <div class="col-6">
            <input type="radio" class="btn-check" name="role" id="roleCandidate" value="candidate"
              <?= ($role === 'candidate') ? 'checked' : '' ?>>
            <label class="btn btn-outline-primary w-100 py-3 d-flex flex-column align-items-center gap-1" for="roleCandidate">
              <i class="bi bi-person-circle fs-4"></i>
              <span class="fw-600">Job Seeker</span>
              <small class="text-muted fw-normal">Find & apply for jobs</small>
            </label>
          </div>
          <div class="col-6">
            <input type="radio" class="btn-check" name="role" id="roleCompany" value="company"
              <?= ($role === 'company') ? 'checked' : '' ?>>
            <label class="btn btn-outline-primary w-100 py-3 d-flex flex-column align-items-center gap-1" for="roleCompany">
              <i class="bi bi-building fs-4"></i>
              <span class="fw-600">Employer</span>
              <small class="text-muted fw-normal">Post jobs & hire talent</small>
            </label>
          </div>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Full Name</label>
        <input type="text" name="name" class="form-control" placeholder="Ahmed Khan"
               value="<?= e($name) ?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" placeholder="you@example.com"
               value="<?= e($email) ?>" required>
      </div>
      <div class="row g-3 mb-4">
        <div class="col">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control" placeholder="Min. 6 characters" required>
        </div>
        <div class="col">
          <label class="form-label">Confirm Password</label>
          <input type="password" name="confirm_password" class="form-control" placeholder="••••••••" required>
        </div>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-600">
        <i class="bi bi-person-plus me-1"></i> Create Account
      </button>
    </form>

    <p class="text-center text-muted small mt-3 mb-0">
      Already have an account? <a href="<?= BASE_URL ?>/auth/login.php" class="fw-600">Sign in</a>
    </p>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

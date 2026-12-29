<?php
require_once __DIR__ . '/../core/functions.php';
requireAuth('admin');

$user   = currentUser();
$errors = [];
$name   = $user['name'];
$email  = $user['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Accept strings only (rejects name[] and similar)
    $input = [];
    foreach (['name', 'email', 'password', 'current_password'] as $key) {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) {
            $errors['input'] = 'Invalid input. Please try again.';
            $value = '';
        }
        $input[$key] = $value;
    }
    $name     = trim($input['name']);
    $email    = trim($input['email']);
    $password = $input['password'];          // passwords are never trimmed

    // Lengths match users.name (100) and users.email (150)
    if ($name === '' || !preg_match('//u', $name)) {
        $errors[] = 'Name is required.';
        $name = '';
    } elseif (!preg_match('/\A.{1,100}\z/us', $name)) {
        $errors[] = 'Name must be 100 characters or fewer.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Valid email is required.';
    } elseif (strlen($email) > 150) {
        $errors[] = 'Email must be 150 characters or fewer.';
    } elseif (Database::count("SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?", [$email, $user['id']])) {
        $errors[] = 'This email is already in use.';
    }
    if ($password !== '') {
        if (str_contains($password, "\0")) {
            $errors[] = 'Password contains invalid characters.';
        } elseif (strlen($password) < 6 || trim($password) === '') {
            $errors[] = 'Password must be at least 6 characters.';
        }
        if ($input['current_password'] === '') {
            $errors[] = 'Enter your current password to set a new one.';
        } elseif (!password_verify($input['current_password'], $user['password'])) {
            $errors[] = 'Current password is incorrect.';
        }
    }

    if (empty($errors)) {
        $updates = ['name = ?', 'email = ?'];
        $params  = [$name, $email];
        $newHash = null;
        if ($password !== '') {
            $newHash   = password_hash($password, PASSWORD_DEFAULT);
            $updates[] = 'password = ?';
            $params[]  = $newHash;
        }
        $params[] = $user['id'];
        try {
            Database::query("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        } catch (PDOException $e) {
            // 1062 = duplicate key: the email was taken after the check above
            if (($e->errorInfo[1] ?? null) !== 1062) throw $e;
            $errors[] = 'This email is already in use.';
        }
        if (empty($errors)) {
            if ($newHash !== null) {
                // Keep this session signed in; others still hold the old marker
                session_regenerate_id(true);
                $_SESSION['auth_marker'] = sessionMarker($newHash);
            }
            $_SESSION['user_name'] = $name;
            setFlash('success', 'Profile updated successfully.');
            redirect('/admin/profile.php');
        }
    }
}

$pageTitle  = 'My Profile';
$activePage = 'profile';
include __DIR__ . '/../views/partials/head.php';
?>
<div class="app-shell">
<?php include __DIR__ . '/../views/partials/sidebar.php'; ?>
<div class="main-content">
<?php include __DIR__ . '/../views/partials/navbar.php'; ?>
<div class="page-content">
<?= renderFlash() ?>
<?php foreach ($errors as $error): ?>
  <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
<?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><h5 class="card-title">Admin Profile</h5></div>
      <div class="card-body">
        <form method="POST">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" name="name" class="form-control" value="<?= e($name) ?>" maxlength="100" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" value="<?= e($email) ?>" maxlength="150" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Current Password <small class="text-muted fw-normal">(only needed to change password)</small></label>
            <input type="password" name="current_password" class="form-control" autocomplete="current-password">
          </div>
          <div class="mb-4">
            <label class="form-label">New Password <small class="text-muted fw-normal">(leave blank to keep current)</small></label>
            <input type="password" name="password" class="form-control" placeholder="••••••••" autocomplete="new-password">
          </div>
          <button type="submit" class="btn btn-primary">Save Changes</button>
        </form>
      </div>
    </div>
  </div>
</div>
</div></div></div>
<?php include __DIR__ . '/../views/partials/footer.php'; ?>

<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/csrf.php';

if (!empty($_SESSION['admin_id'])) {
    redirect('index.php');
}

$error = '';
const ADMIN_MAX_ATTEMPTS = 5;
const ADMIN_LOCK_MINUTES  = 10;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && is_locked($admin['locked_until'])) {
            $error = 'This admin account is temporarily locked. Try again later.';
        } elseif ($admin && password_verify($password, $admin['password_hash'])) {
            $reset = $pdo->prepare('UPDATE admins SET failed_attempts = 0, locked_until = NULL WHERE id = ?');
            $reset->execute([$admin['id']]);

            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            redirect('index.php');
        } else {
            $error = 'Invalid username or password.';
            if ($admin) {
                $attempts = (int) $admin['failed_attempts'] + 1;
                $lockUntil = null;
                if ($attempts >= ADMIN_MAX_ATTEMPTS) {
                    $lockUntil = date('Y-m-d H:i:s', strtotime('+' . ADMIN_LOCK_MINUTES . ' minutes'));
                }
                $upd = $pdo->prepare('UPDATE admins SET failed_attempts = ?, locked_until = ? WHERE id = ?');
                $upd->execute([$attempts, $lockUntil, $admin['id']]);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login — IT Club Election 2026</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="login-shell">
  <div class="login-card">
    <div class="ballot-mark">A</div>
    <h1>Admin Login</h1>
    <div class="sub">IT Club Election 2026 — election administration</div>

    <?php if ($error): ?>
      <div class="error-box"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
      <?= csrf_field() ?>
      <label for="username">Username</label>
      <input type="text" id="username" name="username" autocomplete="username" required autofocus>

      <label for="password">Password</label>
      <input type="password" id="password" name="password" autocomplete="current-password" required>

      <button type="submit" class="btn-primary btn-block">Log In</button>
    </form>
    <p class="small" style="margin-top:16px;"><a href="../login.php">Voter login →</a></p>
  </div>
</div>
</body>
</html>

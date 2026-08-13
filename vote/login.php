<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

// Already logged in? send straight to the right place.
if (!empty($_SESSION['voter_id'])) {
    redirect('vote.php');
}

$error = '';
const MAX_ATTEMPTS = 5;
const LOCK_MINUTES  = 10;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } else {
            $pdo = get_db();
            $stmt = $pdo->prepare('SELECT * FROM voters WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $voter = $stmt->fetch();

            if ($voter && is_locked($voter['locked_until'])) {
                $error = 'This account is temporarily locked due to repeated failed attempts. Try again later.';
            } elseif ($voter && (int) $voter['is_active'] === 1 && password_verify($password, $voter['password_hash'])) {
                // Success: reset attempts, regenerate session id, log in.
                $reset = $pdo->prepare('UPDATE voters SET failed_attempts = 0, locked_until = NULL WHERE id = ?');
                $reset->execute([$voter['id']]);

                session_regenerate_id(true);
                $_SESSION['voter_id'] = $voter['id'];

                redirect('vote.php');
            } else {
                // Generic message either way — never reveal whether the
                // username exists.
                $error = 'Invalid username or password.';

                if ($voter) {
                    $attempts = (int) $voter['failed_attempts'] + 1;
                    $lockUntil = null;
                    if ($attempts >= MAX_ATTEMPTS) {
                        $lockUntil = date('Y-m-d H:i:s', strtotime('+' . LOCK_MINUTES . ' minutes'));
                    }
                    $upd = $pdo->prepare('UPDATE voters SET failed_attempts = ?, locked_until = ? WHERE id = ?');
                    $upd->execute([$attempts, $lockUntil, $voter['id']]);
                }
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
<title>IT Club Election 2026 — Login</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="login-shell">
  <div class="login-card">
    <div class="ballot-mark">✓</div>
    <h1>IT Club Election 2026</h1>
    <div class="sub">Sign in with the credentials you were given</div>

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
  </div>
</div>
</body>
</html>

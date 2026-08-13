<?php
/**
 * Admin session bootstrap + guards. Kept fully separate from
 * includes/auth.php (different session cookie name) so a voter
 * session can never be mistaken for an admin session.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function start_admin_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            // 'secure' => true, // enable once served over HTTPS
        ]);
        session_name('itclub_admin_sess');
        session_start();
    }
}

start_admin_session();

/** Require a logged-in admin, else bounce to admin/login.php. */
function require_admin_login(): array
{
    if (empty($_SESSION['admin_id'])) {
        redirect('login.php');
    }

    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT id, username FROM admins WHERE id = ?');
    $stmt->execute([$_SESSION['admin_id']]);
    $admin = $stmt->fetch();

    if (!$admin) {
        session_unset();
        session_destroy();
        redirect('login.php');
    }

    return $admin;
}

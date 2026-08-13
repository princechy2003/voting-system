<?php
/**
 * Voter session bootstrap + guards.
 * Include this at the very top of any voter-facing page
 * (after config/database.php and includes/functions.php).
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function start_voter_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            // 'secure' => true, // enable once served over HTTPS
        ]);
        session_name('itclub_voter_sess');
        session_start();
    }
}

start_voter_session();

/** Require a logged-in voter, else bounce to login.php. */
function require_voter_login(): array
{
    if (empty($_SESSION['voter_id'])) {
        redirect('login.php');
    }

    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT id, member_id, name, username, has_voted, is_active FROM voters WHERE id = ?');
    $stmt->execute([$_SESSION['voter_id']]);
    $voter = $stmt->fetch();

    if (!$voter || (int) $voter['is_active'] === 0) {
        session_unset();
        session_destroy();
        redirect('login.php');
    }

    return $voter;
}

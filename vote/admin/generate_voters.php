<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/csrf.php';
$admin = require_admin_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect('voters.php');
}

$prefix = strtoupper(trim($_POST['prefix'] ?? 'KITC'));
$prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'KITC';
$count  = (int) ($_POST['count'] ?? 0);
$count  = max(1, min(500, $count));

$pdo = get_db();

// Find the highest existing numeric suffix for this prefix so new
// batches don't collide with a previous batch.
$stmt = $pdo->prepare("SELECT member_id FROM voters WHERE member_id LIKE CONCAT(?, '%')");
$stmt->execute([$prefix]);
$existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

$maxNum = 0;
foreach ($existing as $mid) {
    $suffix = substr($mid, strlen($prefix));
    if (ctype_digit($suffix)) {
        $maxNum = max($maxNum, (int) $suffix);
    }
}

$rows = []; // Member ID, Name, Username, Temporary Password (plaintext, ephemeral)

$insert = $pdo->prepare('INSERT INTO voters (member_id, name, username, password_hash) VALUES (?, ?, ?, ?)');

$pdo->beginTransaction();
try {
    for ($i = 1; $i <= $count; $i++) {
        $num = $maxNum + $i;
        $memberId = build_username($prefix, $num);
        $username = $memberId;
        $name = 'Member ' . $num;
        $plainPassword = generate_temp_password();

        $insert->execute([$memberId, $name, $username, password_hash($plainPassword, PASSWORD_DEFAULT)]);

        $rows[] = [$memberId, $name, $username, $plainPassword];
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('Bulk voter generation failed: ' . $e->getMessage());
    redirect('voters.php');
}

// Stream the CSV immediately. This is the ONLY place plaintext
// temporary passwords ever exist — they are never written to the
// database or logged anywhere.
send_csv_download(
    'voter_credentials_' . date('Ymd_His') . '.csv',
    ['Member ID', 'Name', 'Username', 'Temporary Password'],
    $rows
);

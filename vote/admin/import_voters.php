<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/spreadsheet_reader.php';
$admin = require_admin_login();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('voters.php');
}
if (!csrf_verify()) {
    $_SESSION['import_error'] = 'Your session expired. Please try again.';
    redirect('voters.php');
}

$file = $_FILES['import_file'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['import_error'] = 'No file was uploaded, or the upload failed.';
    redirect('voters.php');
}

// -- Recognize headers loosely (case-insensitive, punctuation-insensitive) --
function normalize_header(string $h): string
{
    $h = strtolower(trim($h));
    $h = preg_replace('/[^a-z0-9]+/', ' ', $h);
    return trim($h);
}

const HEADER_MAP = [
    'member id'              => 'member_id',
    'memberid'                => 'member_id',
    'name'                    => 'name',
    'full name'               => 'name',
    'fullname'                => 'name',
    'username'                => 'username',
    'temporary password'      => 'password',
    'password'                => 'password',
    'active email address'    => 'email',
    'email'                   => 'email',
    'active phone number'     => 'phone',
    'phone'                   => 'phone',
    'contact no'               => 'phone',
    'contact number'          => 'phone',
    'academic level'          => 'academic_level',
    'section'                 => 'section',
    'primary interest'        => 'primary_interest',
    'assigned track'          => 'assigned_track',
    'track'                   => 'assigned_track',
];

try {
    $rows = read_spreadsheet($file['tmp_name'], $file['name']);
} catch (RuntimeException $e) {
    $_SESSION['import_error'] = $e->getMessage();
    redirect('voters.php');
}

if (count($rows) < 2) {
    $_SESSION['import_error'] = 'The file has no data rows to import.';
    redirect('voters.php');
}

$headerRow = array_shift($rows);
$colIndex = []; // field key => column index
foreach ($headerRow as $i => $h) {
    $norm = normalize_header((string) $h);
    if (isset(HEADER_MAP[$norm])) {
        $colIndex[HEADER_MAP[$norm]] = $i;
    }
}

if (!isset($colIndex['member_id'], $colIndex['name'], $colIndex['username'])) {
    $_SESSION['import_error'] = 'The file must have at least "Member ID", "Name", and "Username" columns.';
    redirect('voters.php');
}

$cell = function (array $row, string $field) use ($colIndex): ?string {
    if (!isset($colIndex[$field])) return null;
    $v = $row[$colIndex[$field]] ?? null;
    $v = is_string($v) ? trim($v) : $v;
    return ($v === '' || $v === null) ? null : (string) $v;
};

// Pull existing usernames/member_ids for collision checks.
$existingUsernames = $pdo->query('SELECT id, member_id, username FROM voters')->fetchAll();
$usernameToId = [];
$memberIdToId = [];
foreach ($existingUsernames as $row) {
    $usernameToId[$row['username']] = (int) $row['id'];
    $memberIdToId[$row['member_id']] = (int) $row['id'];
}

$created = 0;
$updated = 0;
$skipped = [];
$renamed = [];

$insertStmt = $pdo->prepare(
    'INSERT INTO voters (member_id, name, username, password_hash, email, phone, academic_level, section, primary_interest, assigned_track)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$updateStmt = $pdo->prepare(
    'UPDATE voters SET name = ?, username = ?, email = ?, phone = ?, academic_level = ?, section = ?, primary_interest = ?, assigned_track = ? WHERE id = ?'
);
$updatePasswordStmt = $pdo->prepare('UPDATE voters SET password_hash = ? WHERE id = ?');

$pdo->beginTransaction();
try {
    foreach ($rows as $rowNum => $row) {
        if (!array_filter($row, fn($v) => trim((string) $v) !== '')) {
            continue; // fully blank row
        }

        $memberId = $cell($row, 'member_id');
        $name     = $cell($row, 'name');
        $username = $cell($row, 'username');
        $password = $cell($row, 'password');
        $email    = $cell($row, 'email');
        $phone    = $cell($row, 'phone');
        $level    = $cell($row, 'academic_level');
        $section  = $cell($row, 'section');
        $interest = $cell($row, 'primary_interest');
        $track    = $cell($row, 'assigned_track');

        if (!$memberId || !$name || !$username) {
            $skipped[] = 'Row ' . ($rowNum + 2) . ': missing Member ID, Name, or Username.';
            continue;
        }

        // Resolve username collisions (same file, or already in DB
        // under a *different* member_id) by appending -2, -3, etc.
        $existingIdForMember = $memberIdToId[$memberId] ?? null;
        $baseUsername = $username;
        $suffix = 1;
        while (
            isset($usernameToId[$username]) &&
            $usernameToId[$username] !== $existingIdForMember
        ) {
            $suffix++;
            $username = $baseUsername . '-' . $suffix;
        }
        if ($username !== $baseUsername) {
            $renamed[] = "$baseUsername → $username (member $memberId)";
        }

        if ($existingIdForMember) {
            $updateStmt->execute([$name, $username, $email, $phone, $level, $section, $interest, $track, $existingIdForMember]);
            if ($password !== null && $password !== '') {
                $updatePasswordStmt->execute([password_hash($password, PASSWORD_DEFAULT), $existingIdForMember]);
            }
            $usernameToId[$username] = $existingIdForMember;
            $updated++;
        } else {
            $plainPassword = $password ?: generate_temp_password();
            $insertStmt->execute([
                $memberId, $name, $username, password_hash($plainPassword, PASSWORD_DEFAULT),
                $email, $phone, $level, $section, $interest, $track,
            ]);
            $newId = (int) $pdo->lastInsertId();
            $memberIdToId[$memberId] = $newId;
            $usernameToId[$username] = $newId;
            $created++;
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('Voter import failed: ' . $e->getMessage());
    $_SESSION['import_error'] = 'Import failed partway through — no changes were saved. Please check the file and try again.';
    redirect('voters.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Import Results — IT Club Election 2026</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php $activeNav = 'voters'; require __DIR__ . '/../includes/admin_header.php'; ?>

  <h2>Import Results</h2>
  <div class="card">
    <p><strong><?= $created ?></strong> voter account(s) created, <strong><?= $updated ?></strong> updated.</p>

    <?php if ($renamed): ?>
      <h3>Usernames auto-adjusted to stay unique</h3>
      <p class="small">These rows shared a username with another row or an existing account, so a number was appended.</p>
      <ul class="small">
        <?php foreach ($renamed as $r): ?><li><?= e($r) ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($skipped): ?>
      <h3>Rows skipped</h3>
      <ul class="small">
        <?php foreach ($skipped as $s): ?><li><?= e($s) ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if (!$renamed && !$skipped): ?>
      <p class="small">No issues to report.</p>
    <?php endif; ?>

    <a class="btn btn-primary" href="voters.php" style="margin-top:16px;">Back to Manage Voters</a>
  </div>
</div>
</body>
</html>

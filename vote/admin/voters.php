<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/csrf.php';
$admin = require_admin_login();
$pdo = get_db();

$notice = '';
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $memberId = trim($_POST['member_id'] ?? '');
            $name     = trim($_POST['name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = (string) ($_POST['password'] ?? '');
            $profile  = [];
            foreach (VOTER_PROFILE_FIELDS as $key => $label) {
                $profile[$key] = trim($_POST[$key] ?? '') ?: null;
            }

            if ($memberId === '' || $name === '' || $username === '' || strlen($password) < 6) {
                $error = 'Please fill in Member ID, Name, Username, and a password of at least 6 characters.';
            } else {
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO voters (member_id, name, username, password_hash, email, phone, academic_level, section, primary_interest, assigned_track)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $memberId, $name, $username, password_hash($password, PASSWORD_DEFAULT),
                        $profile['email'], $profile['phone'], $profile['academic_level'],
                        $profile['section'], $profile['primary_interest'], $profile['assigned_track'],
                    ]);
                    $notice = 'Voter added.';
                } catch (PDOException $e) {
                    $error = 'That Member ID or Username is already in use.';
                }
            }
        } elseif ($action === 'edit') {
            $id   = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $profile = [];
            foreach (VOTER_PROFILE_FIELDS as $key => $label) {
                $profile[$key] = trim($_POST[$key] ?? '') ?: null;
            }
            if ($id > 0 && $name !== '') {
                $stmt = $pdo->prepare(
                    'UPDATE voters SET name = ?, email = ?, phone = ?, academic_level = ?, section = ?, primary_interest = ?, assigned_track = ? WHERE id = ?'
                );
                $stmt->execute([
                    $name, $profile['email'], $profile['phone'], $profile['academic_level'],
                    $profile['section'], $profile['primary_interest'], $profile['assigned_track'], $id,
                ]);
                $notice = 'Voter updated.';
            }
        } elseif ($action === 'toggle_active') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE voters SET is_active = 1 - is_active WHERE id = ?');
            $stmt->execute([$id]);
            $notice = 'Voter status changed.';
        } elseif ($action === 'reset_password') {
            $id = (int) ($_POST['id'] ?? 0);
            $newPassword = generate_temp_password();
            $stmt = $pdo->prepare('UPDATE voters SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $id]);
            $notice = 'Password reset. New temporary password (shown once): ' . $newPassword;
        } elseif ($action === 'bulk_delete') {
            $ids = array_filter(array_map('intval', $_POST['ids'] ?? []));
            if (!$ids) {
                $error = 'No voters were selected.';
            } else {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                // Vote content has no voter_id (see schema notes), so
                // deleting voter accounts never touches recorded ballots
                // or vote counts — it only removes login access.
                $stmt = $pdo->prepare("DELETE FROM voters WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $notice = count($ids) . ' voter account(s) deleted.';
            }
        }
    }
}

$voters = $pdo->query('SELECT * FROM voters ORDER BY member_id')->fetchAll();
$total = count($voters);
$voted = count(array_filter($voters, fn($v) => (int) $v['has_voted'] === 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Manage Voters — IT Club Election 2026</title>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
  .table-scroll { overflow-x: auto; }
  .table-scroll table { min-width: 1000px; }
  .profile-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
  @media (max-width: 560px) { .profile-grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<?php $activeNav = 'voters'; require __DIR__ . '/../includes/admin_header.php'; ?>

  <h2>Manage Voters</h2>
  <?php if ($notice): ?><div class="success-box"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="error-box"><?= e($error) ?></div><?php endif; ?>
  <?php if (!empty($_SESSION['import_error'])): ?>
    <div class="error-box"><?= e($_SESSION['import_error']) ?></div>
    <?php unset($_SESSION['import_error']); ?>
  <?php endif; ?>

  <div class="card">
    <h3 class="mt-0">Import Voters (CSV / Excel)</h3>
    <p class="small">Upload a .csv or .xlsx file. Expected columns (any order, header names are matched loosely): <strong>Member ID, Name, Username</strong> (required), plus optional Temporary Password, Email, Phone, Academic Level, Section, Primary Interest, Assigned Track. Existing Member IDs are updated; new ones are created. Duplicate usernames in the file are automatically made unique.</p>
    <form method="post" action="import_voters.php" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <label for="import_file">Spreadsheet file</label>
      <input type="file" id="import_file" name="import_file" accept=".csv,.xlsx" required>
      <button type="submit" class="btn-primary" style="margin-top:16px;">Upload &amp; Import</button>
    </form>
  </div>

  <div class="card">
    <h3 class="mt-0">Generate Voter Accounts (bulk)</h3>
    <p class="small">Creates a batch of new voter accounts with random temporary passwords, then immediately downloads a CSV of the credentials. Passwords are stored only as hashes — the plaintext only ever appears in this one download.</p>
    <form method="post" action="generate_voters.php">
      <?= csrf_field() ?>
      <label for="prefix">Member ID Prefix</label>
      <input type="text" id="prefix" name="prefix" value="KITC" maxlength="10" required>

      <label for="count">Number of accounts</label>
      <input type="number" id="count" name="count" value="100" min="1" max="500" required>

      <button type="submit" class="btn-primary" style="margin-top:16px;">Generate &amp; Download CSV</button>
    </form>
  </div>

  <div class="card">
    <h3 class="mt-0">Add a Single Voter</h3>
    <form method="post" action="voters.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="profile-grid">
        <div>
          <label for="member_id">Member ID</label>
          <input type="text" id="member_id" name="member_id" required>
          <label for="name">Name</label>
          <input type="text" id="name" name="name" required>
          <label for="username">Username</label>
          <input type="text" id="username" name="username" required>
          <label for="password">Temporary Password</label>
          <input type="text" id="password" name="password" required>
        </div>
        <div>
          <?php foreach (VOTER_PROFILE_FIELDS as $key => $label): ?>
            <label for="add_<?= e($key) ?>"><?= e($label) ?> (optional)</label>
            <input type="text" id="add_<?= e($key) ?>" name="<?= e($key) ?>">
          <?php endforeach; ?>
        </div>
      </div>
      <button type="submit" class="btn-primary" style="margin-top:16px;">Add Voter</button>
    </form>
  </div>

  <div class="card">
    <div class="toolbar">
      <h3 class="mt-0">All Voters (<?= $voted ?>/<?= $total ?> voted)</h3>
      <a class="btn btn-secondary" href="export.php?type=voters">Export Voter List (CSV)</a>
    </div>

    <?php foreach ($voters as $v): ?>
      <form id="v-edit-<?= (int) $v['id'] ?>" method="post" action="voters.php">
        <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
      </form>
      <form id="v-toggle-<?= (int) $v['id'] ?>" method="post" action="voters.php">
        <?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
      </form>
      <form id="v-reset-<?= (int) $v['id'] ?>" method="post" action="voters.php" onsubmit="return confirm('Reset password for this voter?');">
        <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
      </form>
    <?php endforeach; ?>

    <!-- Bulk-delete form: row checkboxes are associated to this form via form="bulk-delete-form" -->
    <form id="bulk-delete-form" method="post" action="voters.php" onsubmit="return confirm('Delete all selected voter accounts? This cannot be undone. Recorded votes are anonymous and will not be affected.');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="bulk_delete">
    </form>

    <div class="toolbar" style="margin-bottom:8px;">
      <label style="display:flex; align-items:center; gap:8px; margin:0; font-weight:600;">
        <input type="checkbox" id="select-all-voters" style="width:auto;"> Select all
      </label>
      <button type="submit" form="bulk-delete-form" class="btn-danger" style="padding:8px 14px;">Delete Selected</button>
    </div>

    <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th></th>
          <th>Member ID</th><th>Name</th><th>Username</th>
          <th>Email</th><th>Phone</th><th>Level / Section</th><th>Interest / Track</th>
          <th>Voting Status</th><th>Account</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($voters as $v): ?>
        <tr>
          <td><input type="checkbox" name="ids[]" value="<?= (int) $v['id'] ?>" form="bulk-delete-form" class="voter-row-check"></td>
          <td><?= e($v['member_id']) ?></td>
          <td><input type="text" name="name" value="<?= e($v['name']) ?>" form="v-edit-<?= (int) $v['id'] ?>" style="min-width:140px;"></td>
          <td><?= e($v['username']) ?></td>
          <td><input type="text" name="email" value="<?= e($v['email'] ?? '') ?>" form="v-edit-<?= (int) $v['id'] ?>" style="min-width:150px;"></td>
          <td><input type="text" name="phone" value="<?= e($v['phone'] ?? '') ?>" form="v-edit-<?= (int) $v['id'] ?>" style="min-width:110px;"></td>
          <td style="white-space:nowrap;">
            <input type="text" name="academic_level" value="<?= e($v['academic_level'] ?? '') ?>" form="v-edit-<?= (int) $v['id'] ?>" placeholder="Level" style="width:80px; display:inline-block;">
            <input type="text" name="section" value="<?= e($v['section'] ?? '') ?>" form="v-edit-<?= (int) $v['id'] ?>" placeholder="Section" style="width:70px; display:inline-block;">
          </td>
          <td style="white-space:nowrap;">
            <input type="text" name="primary_interest" value="<?= e($v['primary_interest'] ?? '') ?>" form="v-edit-<?= (int) $v['id'] ?>" placeholder="Interest" style="width:90px; display:inline-block;">
            <input type="text" name="assigned_track" value="<?= e($v['assigned_track'] ?? '') ?>" form="v-edit-<?= (int) $v['id'] ?>" placeholder="Track" style="width:90px; display:inline-block;">
          </td>
          <td><?= (int) $v['has_voted'] === 1 ? '<span class="badge badge-voted">Voted</span>' : '<span class="badge badge-not-voted">Not Voted</span>' ?></td>
          <td><?= (int) $v['is_active'] === 1 ? '<span class="badge badge-voted">Active</span>' : '<span class="badge badge-inactive">Disabled</span>' ?></td>
          <td style="white-space:nowrap;">
            <button type="submit" form="v-edit-<?= (int) $v['id'] ?>" class="btn-secondary" style="padding:8px 10px;">Save</button>
            <button type="submit" form="v-toggle-<?= (int) $v['id'] ?>" class="btn-secondary" style="padding:8px 10px;"><?= (int) $v['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
            <button type="submit" form="v-reset-<?= (int) $v['id'] ?>" class="btn-secondary" style="padding:8px 10px;">Reset PW</button>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$voters): ?><tr><td colspan="11" class="small">No voters yet — generate or import some accounts above.</td></tr><?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>
</div>

<script>
  document.getElementById('select-all-voters').addEventListener('change', function () {
    document.querySelectorAll('.voter-row-check').forEach(function (cb) { cb.checked = this.checked; }, this);
  });
</script>
</body>
</html>

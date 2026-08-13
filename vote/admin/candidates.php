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
            $name = trim($_POST['candidate_name'] ?? '');
            $position = $_POST['position'] ?? '';
            if ($name === '' || !array_key_exists($position, POSITIONS)) {
                $error = 'Please provide a candidate name and a valid position.';
            } else {
                try {
                    $photoFilename = save_candidate_photo($_FILES['photo'] ?? []);
                    $stmt = $pdo->prepare('INSERT INTO candidates (candidate_name, position, photo_path) VALUES (?, ?, ?)');
                    $stmt->execute([$name, $position, $photoFilename]);
                    $notice = 'Candidate added.';
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        } elseif ($action === 'edit') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['candidate_name'] ?? '');
            $position = $_POST['position'] ?? '';
            if ($id > 0 && $name !== '' && array_key_exists($position, POSITIONS)) {
                try {
                    $newPhoto = save_candidate_photo($_FILES['photo'] ?? []);

                    if ($newPhoto !== null) {
                        $old = $pdo->prepare('SELECT photo_path FROM candidates WHERE id = ?');
                        $old->execute([$id]);
                        $oldPhoto = $old->fetchColumn();

                        $stmt = $pdo->prepare('UPDATE candidates SET candidate_name = ?, position = ?, photo_path = ? WHERE id = ?');
                        $stmt->execute([$name, $position, $newPhoto, $id]);
                        delete_candidate_photo($oldPhoto ?: null);
                    } else {
                        $stmt = $pdo->prepare('UPDATE candidates SET candidate_name = ?, position = ? WHERE id = ?');
                        $stmt->execute([$name, $position, $id]);
                    }
                    $notice = 'Candidate updated.';
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            } else {
                $error = 'Invalid candidate update.';
            }
        } elseif ($action === 'remove') {
            $id = (int) ($_POST['id'] ?? 0);
            // Candidates that already received votes cannot be safely
            // deleted (foreign key + would corrupt historical results),
            // so we deactivate instead — they simply stop appearing on
            // the ballot.
            $stmt = $pdo->prepare('UPDATE candidates SET is_active = 0 WHERE id = ?');
            $stmt->execute([$id]);
            $notice = 'Candidate removed from the ballot.';
        }
    }
}

$candidates = $pdo->query('SELECT * FROM candidates ORDER BY is_active DESC, position, candidate_name')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Manage Candidates — IT Club Election 2026</title>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
  .thumb { width:44px; height:44px; border-radius:50%; object-fit:cover; border:1px solid var(--line); background:#eee; display:block; }
  .thumb-placeholder { width:44px; height:44px; border-radius:50%; background:var(--line); display:flex; align-items:center; justify-content:center; color:var(--ink-soft); font-size:.7rem; font-weight:700; }
</style>
</head>
<body>
<?php $activeNav = 'candidates'; require __DIR__ . '/../includes/admin_header.php'; ?>

  <h2>Manage Candidates</h2>
  <?php if ($notice): ?><div class="success-box"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="error-box"><?= e($error) ?></div><?php endif; ?>

  <div class="card">
    <h3 class="mt-0">Add Candidate</h3>
    <form method="post" action="candidates.php" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <label for="candidate_name">Candidate Name</label>
      <input type="text" id="candidate_name" name="candidate_name" required>

      <label for="position">Position</label>
      <select id="position" name="position" required>
        <?php foreach (POSITIONS as $key => $label): ?>
          <option value="<?= e($key) ?>"><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <label for="photo">Candidate Photo (optional — JPG/PNG/WEBP, max 3 MB)</label>
      <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">

      <button type="submit" class="btn-primary" style="margin-top:16px;">Add Candidate</button>
    </form>
  </div>

  <div class="card">
    <h3 class="mt-0">All Candidates</h3>
    <?php foreach ($candidates as $c): ?>
      <form id="edit-form-<?= (int) $c['id'] ?>" method="post" action="candidates.php" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      </form>
      <?php if ((int) $c['is_active'] === 1): ?>
        <form id="remove-form-<?= (int) $c['id'] ?>" method="post" action="candidates.php" onsubmit="return confirm('Remove this candidate from the ballot?');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="remove">
          <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        </form>
      <?php endif; ?>
    <?php endforeach; ?>

    <table>
      <thead><tr><th>Photo</th><th>Name</th><th>Position</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($candidates as $c): ?>
        <?php $photoUrl = candidate_photo_url($c['photo_path'], '../'); ?>
        <tr>
          <td>
            <?php if ($photoUrl): ?>
              <img class="thumb" src="<?= e($photoUrl) ?>" alt="<?= e($c['candidate_name']) ?>">
            <?php else: ?>
              <div class="thumb-placeholder">N/A</div>
            <?php endif; ?>
            <input type="file" name="photo" form="edit-form-<?= (int) $c['id'] ?>" accept="image/jpeg,image/png,image/webp" style="font-size:.7rem; margin-top:4px; width:120px;">
          </td>
          <td><input type="text" name="candidate_name" value="<?= e($c['candidate_name']) ?>" form="edit-form-<?= (int) $c['id'] ?>" style="min-width:160px;"></td>
          <td>
            <select name="position" form="edit-form-<?= (int) $c['id'] ?>">
              <?php foreach (POSITIONS as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $c['position'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
          <td><?= (int) $c['is_active'] === 1 ? '<span class="badge badge-voted">Active</span>' : '<span class="badge badge-inactive">Removed</span>' ?></td>
          <td style="white-space:nowrap;">
            <button type="submit" form="edit-form-<?= (int) $c['id'] ?>" class="btn-secondary" style="padding:8px 12px;">Save</button>
            <?php if ((int) $c['is_active'] === 1): ?>
              <button type="submit" form="remove-form-<?= (int) $c['id'] ?>" class="btn-danger" style="padding:8px 12px;">Remove</button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$candidates): ?><tr><td colspan="5" class="small">No candidates yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>

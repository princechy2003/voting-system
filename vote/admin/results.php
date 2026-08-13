<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$admin = require_admin_login();
$pdo = get_db();

$candidates = $pdo->query('SELECT id, candidate_name, position, photo_path FROM candidates WHERE is_active = 1 ORDER BY position, candidate_name')->fetchAll();

$counts = [];
foreach (array_keys(POSITIONS) as $key) {
    $col = $key . '_candidate_id';
    $rows = $pdo->query("SELECT $col AS candidate_id, COUNT(*) AS votes FROM votes GROUP BY $col")->fetchAll();
    $counts[$key] = [];
    foreach ($rows as $r) {
        $counts[$key][(int) $r['candidate_id']] = (int) $r['votes'];
    }
}

$totalVotesCast = (int) $pdo->query('SELECT COUNT(*) c FROM votes')->fetch()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Results — IT Club Election 2026</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php $activeNav = 'results'; require __DIR__ . '/../includes/admin_header.php'; ?>

  <div class="toolbar">
    <h2 class="mt-0">Election Results</h2>
    <a class="btn btn-secondary" href="export.php?type=results">Export Results (CSV)</a>
  </div>
  <p class="small">Total ballots cast: <strong><?= $totalVotesCast ?></strong></p>

  <?php foreach (POSITIONS as $key => $label): ?>
    <?php
      $posCandidates = array_values(array_filter($candidates, fn($c) => $c['position'] === $key));
      $posTotal = 0;
      foreach ($posCandidates as $c) { $posTotal += $counts[$key][$c['id']] ?? 0; }
    ?>
    <div class="card result-block">
      <h3 class="mt-0"><?= e(strtoupper($label)) ?></h3>
      <table>
        <thead><tr><th>Candidate</th><th style="text-align:right;">Votes</th><th style="text-align:right;">Percentage</th></tr></thead>
        <tbody>
        <?php foreach ($posCandidates as $c): ?>
          <?php
            $v = $counts[$key][$c['id']] ?? 0;
            $pct = $posTotal > 0 ? round(($v / $posTotal) * 100, 2) : 0;
          ?>
          <?php $photoUrl = candidate_photo_url($c['photo_path'], '../'); ?>
          <tr>
            <td style="display:flex; align-items:center; gap:10px; border-bottom:none;">
              <?php if ($photoUrl): ?>
                <img src="<?= e($photoUrl) ?>" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--line);">
              <?php endif; ?>
              <?= e($c['candidate_name']) ?>
            </td>
            <td style="text-align:right;"><?= $v ?></td>
            <td style="text-align:right;"><?= $pct ?>%</td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$posCandidates): ?><tr><td colspan="3" class="small">No candidates for this position.</td></tr><?php endif; ?>
        </tbody>
      </table>

      <?php foreach ($posCandidates as $c): ?>
        <?php
          $v = $counts[$key][$c['id']] ?? 0;
          $pct = $posTotal > 0 ? round(($v / $posTotal) * 100, 2) : 0;
        ?>
        <div class="bar-row">
          <div class="bar-label"><span><?= e($c['candidate_name']) ?></span><span><?= $pct ?>%</span></div>
          <div class="bar-track"><div class="bar-fill" style="width: <?= $pct ?>%;"></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</div>
</body>
</html>

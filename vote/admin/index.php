<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$admin = require_admin_login();

$pdo = get_db();

$totalMembers = (int) $pdo->query('SELECT COUNT(*) c FROM voters WHERE is_active = 1')->fetch()['c'];
$votesCast    = (int) $pdo->query('SELECT COUNT(*) c FROM voters WHERE is_active = 1 AND has_voted = 1')->fetch()['c'];
$remaining    = $totalMembers - $votesCast;
$turnout      = $totalMembers > 0 ? round(($votesCast / $totalMembers) * 100, 1) : 0;

// Results per position, for the mini charts.
$candStmt = $pdo->query('SELECT id, candidate_name, position FROM candidates WHERE is_active = 1 ORDER BY position, candidate_name');
$candidates = $candStmt->fetchAll();

$counts = [];
foreach (array_keys(POSITIONS) as $key) {
    $col = $key . '_candidate_id';
    $rows = $pdo->query("SELECT $col AS candidate_id, COUNT(*) AS votes FROM votes GROUP BY $col")->fetchAll();
    $counts[$key] = [];
    foreach ($rows as $r) {
        $counts[$key][(int) $r['candidate_id']] = (int) $r['votes'];
    }
}

$chartData = [];
foreach (POSITIONS as $key => $label) {
    $labels = [];
    $values = [];
    foreach ($candidates as $c) {
        if ($c['position'] !== $key) continue;
        $labels[] = $c['candidate_name'];
        $values[] = $counts[$key][$c['id']] ?? 0;
    }
    $chartData[$key] = ['labels' => $labels, 'values' => $values, 'title' => $label];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard — IT Club Election 2026</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php $activeNav = 'dashboard'; require __DIR__ . '/../includes/admin_header.php'; ?>

  <div class="stat-grid">
    <div class="stat-card"><div class="num"><?= $totalMembers ?></div><div class="lbl">Total Members</div></div>
    <div class="stat-card"><div class="num"><?= $votesCast ?></div><div class="lbl">Votes Cast</div></div>
    <div class="stat-card"><div class="num"><?= $remaining ?></div><div class="lbl">Not Voted</div></div>
    <div class="stat-card"><div class="num"><?= $turnout ?>%</div><div class="lbl">Turnout</div></div>
  </div>

  <div class="quick-actions">
    <a class="btn btn-secondary" href="voters.php">Manage Voters</a>
    <a class="btn btn-secondary" href="candidates.php">Manage Candidates</a>
    <a class="btn btn-secondary" href="results.php">View Results</a>
    <a class="btn btn-secondary" href="export.php">Export Results</a>
  </div>

  <h2 style="margin-top:32px;">Election Results</h2>
  <?php foreach ($chartData as $key => $d): ?>
    <div class="card">
      <h3><?= e($d['title']) ?></h3>
      <canvas id="chart-<?= e($key) ?>" height="120"></canvas>
    </div>
  <?php endforeach; ?>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js"></script>
  <script>
    var chartData = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE) ?>;
    var palette = ['#1F6F63', '#B98B2A', '#16233D', '#B3452D', '#4B5768', '#7FA99B'];
    Object.keys(chartData).forEach(function (key) {
      var d = chartData[key];
      var ctx = document.getElementById('chart-' + key);
      if (!ctx) return;
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: d.labels,
          datasets: [{
            label: 'Votes',
            data: d.values,
            backgroundColor: d.labels.map(function (_, i) { return palette[i % palette.length]; }),
            borderRadius: 6
          }]
        },
        options: {
          plugins: { legend: { display: false } },
          scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
      });
    });
  </script>
</div>
</body>
</html>

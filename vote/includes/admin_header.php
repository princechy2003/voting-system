<?php
/**
 * Shared admin nav bar. Include after require_admin_login().
 * Expects $admin (array) and $activeNav (string) to be set.
 */
$activeNav = $activeNav ?? '';
?>
<div class="masthead">
  <div class="eyebrow">IT Club Election — Admin</div>
  <h1>2026 General Election
    <span class="who">Signed in as <?= e($admin['username']) ?><a href="logout.php">Log out</a></span>
  </h1>
</div>
<div class="wrap wide">
  <div class="quick-actions" style="margin-bottom:24px;">
    <a class="btn <?= $activeNav === 'dashboard' ? 'btn-primary' : 'btn-secondary' ?>" href="index.php">Dashboard</a>
    <a class="btn <?= $activeNav === 'voters' ? 'btn-primary' : 'btn-secondary' ?>" href="voters.php">Manage Voters</a>
    <a class="btn <?= $activeNav === 'candidates' ? 'btn-primary' : 'btn-secondary' ?>" href="candidates.php">Manage Candidates</a>
    <a class="btn <?= $activeNav === 'results' ? 'btn-primary' : 'btn-secondary' ?>" href="results.php">Results</a>
  </div>

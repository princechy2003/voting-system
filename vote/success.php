<?php
require_once __DIR__ . '/includes/auth.php';
$voter = require_voter_login();

if ((int) $voter['has_voted'] !== 1) {
    // Nothing to celebrate yet — send them to the ballot.
    redirect('vote.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Vote Submitted — IT Club Election 2026</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="wrap narrow">
  <div class="card success-shell" style="margin-top:60px;">
    <div class="check">✓</div>
    <h1>Vote Submitted Successfully</h1>
    <p>Thank you for participating in the IT Club Election 2026, <?= e($voter['name']) ?>.</p>
    <p class="small">Your vote has been recorded. You cannot vote again using this account.</p>
    <a class="btn btn-primary btn-block" href="logout.php">Log Out</a>
  </div>
</div>
</body>
</html>

<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$voter = require_voter_login();

if ((int) $voter['has_voted'] === 1) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>Already Voted — IT Club Election 2026</title>
      <link rel="stylesheet" href="assets/css/style.css">
    </head>
    <body>
      <div class="wrap narrow">
        <div class="card" style="text-align:center; margin-top:60px;">
          <h1>You have already submitted your vote.</h1>
          <p class="small">Each account may vote only once. If you believe this is a mistake, contact the election administrator.</p>
          <a class="btn btn-secondary" href="logout.php">Log Out</a>
        </div>
      </div>
    </body>
    </html>
    <?php
    exit;
}

$pdo = get_db();
$stmt = $pdo->query('SELECT id, candidate_name, position, photo_path FROM candidates WHERE is_active = 1 ORDER BY position, candidate_name');
$all = $stmt->fetchAll();

$byPosition = [];
foreach (POSITIONS as $key => $label) {
    $byPosition[$key] = [];
}
foreach ($all as $c) {
    $byPosition[$c['position']][] = $c;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Vote — IT Club Election 2026</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="masthead">
  <div class="eyebrow">IT Club Election</div>
  <h1>2026 General Election
    <span class="who">Hi, <?= e($voter['name']) ?><a href="logout.php">Log out</a></span>
  </h1>
</div>

<div class="wrap">
  <div class="steps" aria-hidden="true">
    <?php foreach (POSITIONS as $k => $l): ?><div class="dot filled"></div><?php endforeach; ?>
  </div>
  <?php if (!empty($_SESSION['vote_error'])): ?>
    <div class="error-box"><?= e($_SESSION['vote_error']) ?></div>
    <?php unset($_SESSION['vote_error']); ?>
  <?php endif; ?>

  <p class="small mt-0">Select one candidate for each of the five positions below, then review and confirm your ballot. <strong>Your vote cannot be changed once submitted.</strong></p>

  <form id="vote-form" method="post" action="submit-vote.php">
    <?= csrf_field() ?>

    <?php foreach (POSITIONS as $key => $label): ?>
      <div class="position-block" data-position data-position-label="<?= e($label) ?>">
        <div class="pos-eyebrow">Position</div>
        <h2><?= e($label) ?></h2>

        <?php if (empty($byPosition[$key])): ?>
          <p class="small">No candidates have been added for this position yet.</p>
        <?php endif; ?>

        <?php foreach ($byPosition[$key] as $c): ?>
          <?php $photoUrl = candidate_photo_url($c['photo_path'] ?? null); ?>
          <label class="candidate-option">
            <input type="radio"
                   name="candidate_<?= e($key) ?>"
                   value="<?= (int) $c['id'] ?>"
                   data-label="<?= e($c['candidate_name']) ?>"
                   required>
            <span class="tile">
              <?php if ($photoUrl): ?>
                <img class="candidate-photo" src="<?= e($photoUrl) ?>" alt="">
              <?php endif; ?>
              <span class="ring"></span><?= e($c['candidate_name']) ?>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <button type="button" id="submit-vote-btn" class="btn-primary btn-block" disabled>Submit Vote</button>
  </form>
</div>

<!-- Confirmation modal -->
<div class="modal-backdrop" id="confirm-backdrop">
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <h2 id="confirm-title">Confirm Your Vote</h2>
    <div id="review-body"></div>
    <p class="warn">Please check your selections carefully. Your vote cannot be changed after submission.</p>
    <div class="modal-actions">
      <button type="button" id="go-back-btn" class="btn-secondary">Go Back</button>
      <button type="button" id="confirm-vote-btn" class="btn-primary">Confirm Vote</button>
    </div>
  </div>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>

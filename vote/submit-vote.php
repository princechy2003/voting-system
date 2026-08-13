<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$voter = require_voter_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('vote.php');
}

if (!csrf_verify()) {
    // Expired / forged token — send back to the ballot rather than
    // silently failing.
    $_SESSION['vote_error'] = 'Your session expired. Please review your selections and submit again.';
    redirect('vote.php');
}

// Collect one submitted candidate id per position (as strings first).
$submitted = [];
foreach (array_keys(POSITIONS) as $key) {
    $val = $_POST['candidate_' . $key] ?? null;
    if ($val === null || $val === '' || !ctype_digit((string) $val)) {
        $_SESSION['vote_error'] = 'Please make a selection for every position before submitting.';
        redirect('vote.php');
    }
    $submitted[$key] = (int) $val;
}

$pdo = get_db();

try {
    $pdo->beginTransaction();

    // 1 & 3. Lock the voter row and re-check has_voted inside the
    // transaction. This is what actually stops double-clicks, page
    // refreshes, back-button resubmits, and simultaneous tabs: two
    // concurrent requests for the same voter will serialize on this
    // row lock, and the loser will see has_voted = 1 and abort.
    $lockStmt = $pdo->prepare('SELECT id, has_voted, is_active FROM voters WHERE id = ? FOR UPDATE');
    $lockStmt->execute([$voter['id']]);
    $lockedVoter = $lockStmt->fetch();

    if (!$lockedVoter || (int) $lockedVoter['is_active'] === 0) {
        throw new RuntimeException('Voter account is not valid.');
    }
    if ((int) $lockedVoter['has_voted'] === 1) {
        $pdo->rollBack();
        redirect('vote.php'); // vote.php will show the "already voted" screen
    }

    // 5 & 6. Verify each submitted candidate exists, is active, and
    // actually belongs to the position it was submitted for.
    $checkStmt = $pdo->prepare('SELECT id FROM candidates WHERE id = ? AND position = ? AND is_active = 1');
    $verifiedIds = [];
    foreach ($submitted as $positionKey => $candidateId) {
        $checkStmt->execute([$candidateId, $positionKey]);
        $row = $checkStmt->fetch();
        if (!$row) {
            throw new RuntimeException('One or more selections are invalid.');
        }
        $verifiedIds[$positionKey] = $candidateId;
    }

    // 7. Record the vote. Deliberately no voter_id / username here —
    // this row is intentionally disconnected from voter identity.
    $insert = $pdo->prepare(
        'INSERT INTO votes (president_candidate_id, vice_president_candidate_id, secretary_candidate_id, treasurer_candidate_id, pr_candidate_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $insert->execute([
        $verifiedIds['president'],
        $verifiedIds['vice_president'],
        $verifiedIds['secretary'],
        $verifiedIds['treasurer'],
        $verifiedIds['pr'],
    ]);

    // 8. Mark the voter's authorization as used.
    $markVoted = $pdo->prepare('UPDATE voters SET has_voted = 1 WHERE id = ?');
    $markVoted->execute([$voter['id']]);

    // 9. Commit.
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Vote submission failed: ' . $e->getMessage());
    $_SESSION['vote_error'] = 'Something went wrong recording your vote. Please try again.';
    redirect('vote.php');
}

// Prevent the browser back button from re-posting the form.
session_regenerate_id(true);
redirect('success.php');

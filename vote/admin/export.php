<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$admin = require_admin_login();
$pdo = get_db();

$type = $_GET['type'] ?? '';

if ($type === 'voters') {
    // Voter list export: identity + status only — never paired with
    // vote selections (see includes/admin_auth.php / schema notes).
    $voters = $pdo->query(
        'SELECT member_id, name, username, email, phone, academic_level, section, primary_interest, assigned_track, has_voted, is_active
         FROM voters ORDER BY member_id'
    )->fetchAll();
    $rows = array_map(function ($v) {
        $status = (int) $v['is_active'] === 0
            ? 'Disabled'
            : ((int) $v['has_voted'] === 1 ? 'Voted' : 'Not Voted');
        return [
            $v['member_id'], $v['name'], $v['username'], $v['email'], $v['phone'],
            $v['academic_level'], $v['section'], $v['primary_interest'], $v['assigned_track'], $status,
        ];
    }, $voters);

    send_csv_download(
        'voter_list_' . date('Ymd_His') . '.csv',
        ['Member ID', 'Name', 'Username', 'Email', 'Phone', 'Academic Level', 'Section', 'Primary Interest', 'Assigned Track', 'Voting Status'],
        $rows
    );
}

if ($type === 'results') {
    $candidates = $pdo->query('SELECT id, candidate_name, position FROM candidates WHERE is_active = 1 ORDER BY position, candidate_name')->fetchAll();

    $counts = [];
    foreach (array_keys(POSITIONS) as $key) {
        $col = $key . '_candidate_id';
        $rowsRaw = $pdo->query("SELECT $col AS candidate_id, COUNT(*) AS votes FROM votes GROUP BY $col")->fetchAll();
        $counts[$key] = [];
        foreach ($rowsRaw as $r) {
            $counts[$key][(int) $r['candidate_id']] = (int) $r['votes'];
        }
    }

    $rows = [];
    foreach (POSITIONS as $key => $label) {
        $posCandidates = array_values(array_filter($candidates, fn($c) => $c['position'] === $key));
        $posTotal = 0;
        foreach ($posCandidates as $c) { $posTotal += $counts[$key][$c['id']] ?? 0; }
        foreach ($posCandidates as $c) {
            $v = $counts[$key][$c['id']] ?? 0;
            $pct = $posTotal > 0 ? round(($v / $posTotal) * 100, 2) : 0;
            $rows[] = [$label, $c['candidate_name'], $v, $pct . '%'];
        }
    }

    send_csv_download('election_results_' . date('Ymd_His') . '.csv', ['Position', 'Candidate', 'Votes', 'Percentage'], $rows);
}

redirect('index.php');

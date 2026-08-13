<?php
/**
 * Small shared helpers used across the app.
 */

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Generate a readable random temporary password, e.g. "X7kP92mQ4a". */
function generate_temp_password(int $length = 10): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $out = '';
    $max = strlen($chars) - 1;
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

/** Uppercase member-ID style username, e.g. KITC007. */
function build_username(string $prefix, int $number, int $pad = 3): string
{
    return strtoupper($prefix) . str_pad((string) $number, $pad, '0', STR_PAD_LEFT);
}

const POSITIONS = [
    'president'      => 'President',
    'vice_president' => 'Vice-President',
    'secretary'      => 'Secretary',
    'treasurer'      => 'Treasurer',
    'pr'             => 'Public Relations (PR)',
];

function position_label(string $key): string
{
    return POSITIONS[$key] ?? $key;
}

/** Basic login-attempt lockout check. Returns true if currently locked. */
function is_locked(?string $lockedUntil): bool
{
    if (!$lockedUntil) {
        return false;
    }
    return strtotime($lockedUntil) > time();
}

/** Optional voter profile fields beyond the core login fields. */
const VOTER_PROFILE_FIELDS = [
    'email'            => 'Email',
    'phone'            => 'Phone / Contact No.',
    'academic_level'   => 'Academic Level',
    'section'          => 'Section',
    'primary_interest' => 'Primary Interest',
    'assigned_track'   => 'Assigned Track',
];

const CANDIDATE_PHOTO_DIR = __DIR__ . '/../assets/uploads/candidates';
const CANDIDATE_PHOTO_URL_BASE = 'assets/uploads/candidates/'; // relative to site root

/**
 * Save an uploaded candidate photo ($_FILES['photo']) and return the
 * stored filename, or null if no file was uploaded. Throws on an
 * invalid file so the caller can show a friendly error.
 */
function save_candidate_photo(array $file): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // nothing uploaded — not an error
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed. Please try again.');
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $maxBytes = 3 * 1024 * 1024; // 3 MB
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('Photo is too large (max 3 MB).');
    }

    $mime = mime_content_type($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Photo must be a JPG, PNG, or WEBP image.');
    }

    if (!is_dir(CANDIDATE_PHOTO_DIR)) {
        mkdir(CANDIDATE_PHOTO_DIR, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dest = CANDIDATE_PHOTO_DIR . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Could not save the uploaded photo.');
    }

    return $filename;
}

function delete_candidate_photo(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $path = CANDIDATE_PHOTO_DIR . '/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

/** $prefix: '' when called from a root page, '../' when called from admin/*.php */
function candidate_photo_url(?string $filename, string $prefix = ''): ?string
{
    return $filename ? $prefix . CANDIDATE_PHOTO_URL_BASE . rawurlencode($filename) : null;
}

function send_csv_download(string $filename, array $headerRow, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headerRow);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

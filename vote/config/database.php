<?php
/**
 * Database connection (PDO).
 * Edit the four constants below for your environment.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'it_club_voting');
define('DB_USER', 'root');
define('DB_PASS', '');       // set a real password in production
define('DB_CHARSET', 'utf8mb4');

function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Never leak connection details to the browser.
        error_log('DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        die('A server error occurred. Please try again later.');
    }

    return $pdo;
}

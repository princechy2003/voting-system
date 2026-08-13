<?php
/**
 * Minimal CSRF token helper. Call csrf_token() to print a token
 * into a form, csrf_verify() on the receiving POST handler.
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $sent = $_POST['csrf_token'] ?? '';
    $real = $_SESSION['csrf_token'] ?? '';
    if ($sent === '' || $real === '') {
        return false;
    }
    return hash_equals($real, $sent);
}

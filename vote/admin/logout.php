<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$_SESSION = [];
session_unset();
session_destroy();
redirect('login.php');

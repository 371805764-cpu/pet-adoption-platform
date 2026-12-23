<?php
require_once __DIR__ . '/includes/db.php';
if (is_logged_in()) {
    audit('logout', 'users', (int)$_SESSION['user_id'], 'User logged out');
}
session_destroy();
header('Location: ' . app_url('index.php'));
exit;

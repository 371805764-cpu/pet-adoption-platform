<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/pet-filters.php';
$filters = pet_filters($_GET);

$petId = max(0, (int)($_GET['pet'] ?? 0));
$petQuery = $petId ? '?' . http_build_query(['pet'=>$petId] + $filters) : '';
if (is_logged_in()) {
    redirect('index.php');
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    $stmt = get_pdo()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        if ($user['status'] === 'frozen') {
            $error = 'This account has been frozen. Please contact the administrator.';
        } else {
            $_SESSION['user_id'] = (int)$user['user_id'];
            get_pdo()->prepare('UPDATE users SET last_login_at = NOW() WHERE user_id = ?')
                     ->execute([$user['user_id']]);
            audit('login', 'users', (int)$user['user_id'], 'User logged in');
            redirect($petId > 0 ? 'pet_detail.php?' . http_build_query(['id'=>$petId] + $filters) : 'index.php');
        }
    } else {
        $error = 'Invalid username or password.';
    }
}

$pageTitle = 'Login';
$registering = false;
$errors = $error ? [$error] : [];
$old = ['username' => $username];
require __DIR__ . '/includes/account-form.php';

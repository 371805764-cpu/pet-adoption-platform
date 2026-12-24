<?php
require_once __DIR__ . '/includes/db.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
            $petId = (int)($_GET['pet'] ?? 0);
            redirect($petId > 0 ? 'pet_detail.php?id=' . $petId : 'index.php');
        }
    } else {
        $error = 'Invalid username or password.';
    }
}

$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<div class="login-card">
    <h3 class="mb-3 text-center">Welcome back</h3>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <div class="mb-3">
            <label class="form-label">Username</label>
            <input class="form-control" name="username" value="<?= e($username) ?>" required autofocus>
        </div>
        <div class="mb-3">
            <label class="form-label">Password</label>
            <input class="form-control" type="password" name="password" required>
        </div>
        <button class="btn btn-brand w-100">Login</button>
    </form>
    <p class="text-center mt-3 mb-0">New here? <a href="<?= e(app_url('register.php')) ?>">Create an account</a></p>
    <hr>
    <p class="small text-muted mb-0">
        Demo accounts &mdash; admin: <code>admin / admin123</code> &nbsp;|&nbsp; user: <code>linda_chen / 123456</code>
    </p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

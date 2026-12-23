<?php
require_once __DIR__ . '/includes/db.php';

if (is_logged_in()) {
    redirect('index.php');
}

$errors = [];
$old = ['username' => '', 'email' => '', 'full_name' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username  = trim($_POST['username'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $fullName  = trim($_POST['full_name'] ?? '');
    $password  = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password_confirm'] ?? '');
    $old = ['username' => $username, 'email' => $email, 'full_name' => $fullName];

    if ($username === '' || strlen($username) < 3) {
        $errors[] = 'Username must be at least 3 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $password2) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            $stmt = get_pdo()->prepare(
                'INSERT INTO users (username, password_hash, email, full_name, role, status)
                 VALUES (?, ?, ?, ?, "user", "active")'
            );
            $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $email, $fullName]);
            $newId = (int)get_pdo()->lastInsertId();
            // Create an empty profile row so the 1:1 relationship holds.
            get_pdo()->prepare('INSERT INTO user_profiles (user_id) VALUES (?)')->execute([$newId]);
            flash('Account created. You can now log in.');
            redirect('login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors[] = 'That username or email is already registered.';
            } else {
                $errors[] = 'Registration failed: ' . $ex->getMessage();
            }
        }
    }
}

$pageTitle = 'Register';
require __DIR__ . '/includes/header.php';
?>
<div class="login-card">
    <h3 class="mb-3 text-center">Create your account</h3>
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
    <form method="post" novalidate>
        <div class="mb-3">
            <label class="form-label">Username</label>
            <input class="form-control" name="username" value="<?= e($old['username']) ?>" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Full name</label>
            <input class="form-control" name="full_name" value="<?= e($old['full_name']) ?>" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Email</label>
            <input class="form-control" type="email" name="email" value="<?= e($old['email']) ?>" required>
        </div>
        <div class="row">
            <div class="col mb-3">
                <label class="form-label">Password</label>
                <input class="form-control" type="password" name="password" required>
            </div>
            <div class="col mb-3">
                <label class="form-label">Confirm password</label>
                <input class="form-control" type="password" name="password_confirm" required>
            </div>
        </div>
        <button class="btn btn-brand w-100">Register</button>
    </form>
    <p class="text-center mt-3 mb-0">Already have an account? <a href="<?= e(app_url('login.php')) ?>">Login</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

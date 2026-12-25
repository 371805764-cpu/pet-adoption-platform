<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/pet-filters.php';
$filters = pet_filters($_GET);

$petId = max(0, (int)($_GET['pet'] ?? 0));
$petQuery = $petId ? '?' . http_build_query(['pet'=>$petId] + $filters) : '';
if (is_logged_in()) {
    redirect('index.php');
}

$errors = [];
$old = ['username' => '', 'email' => '', 'full_name' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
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
            audit('register', 'users', $newId, 'Registered a new account');
            flash('Account created. You can now log in.');
            redirect('login.php' . $petQuery);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors[] = 'That username or email is already registered.';
            } else {
                $errors[] = 'Could not create your account. Please try again.';
            }
        }
    }
}

$pageTitle = 'Register';
$registering = true;
require __DIR__ . '/includes/account-form.php';

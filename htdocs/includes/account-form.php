<?php
// Shared layout for login and registration. The calling page handles the POST.
require __DIR__ . '/header.php';
$fields = [
    'username' => ['Username', 'text', 'username', 'Your username', 50],
    'full_name' => ['Full name', 'text', 'name', 'Your full name', 100],
    'email' => ['Email address', 'email', 'email', 'you@example.com', 120],
    'password' => ['Password', 'password', $registering ? 'new-password' : 'current-password',
        $registering ? 'At least 6 characters' : 'Enter your password', null],
    'password_confirm' => ['Confirm password', 'password', 'new-password', 'Repeat your password', null],
];
if (!$registering) unset($fields['full_name'], $fields['email'], $fields['password_confirm']);
?>
<section class="account-card" aria-labelledby="account-title">
    <div class="account-art <?= $registering ? 'join' : 'welcome-back' ?>" aria-hidden="true"></div>
    <div class="account-body">
        <img class="account-paw" src="<?= e(app_url('assets/art/paw.svg')) ?>" alt="">
        <h1 id="account-title"><?= $registering ? 'Join PawHome' : 'Welcome back' ?></h1>
        <p><?= $registering ? 'Create an account to apply for adoption.' : 'Log in to apply for a pet or check your applications.' ?></p>
        <?php if ($errors): ?>
            <ul class="alert alert-danger ps-4" role="alert">
                <?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <?php foreach ($fields as $key => [$label, $type, $auto, $hint, $max]): ?>
                <div class="account-field field-<?= $key ?>">
                    <label for="<?= $key ?>"><?= $label ?></label>
                    <div class="position-relative">
                        <input class="form-control" type="<?= $type ?>" id="<?= $key ?>" name="<?= $key ?>"
                               autocomplete="<?= $auto ?>" placeholder="<?= e($hint) ?>" required
                               <?php if ($max): ?>maxlength="<?= $max ?>" value="<?= e($old[$key] ?? '') ?>"<?php endif; ?>
                               <?php if ($registering && $type === 'password'): ?>minlength="6"<?php endif; ?>
                               <?php if ($registering && $key === 'username'): ?>minlength="3"<?php endif; ?>>
                        <?php if ($type === 'password'): ?>
                            <button type="button" class="reveal" aria-controls="<?= $key ?>" aria-pressed="false"
                                    aria-label="Show <?= strtolower($label) ?>" hidden>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                                    <path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/>
                                    <path class="slash" d="M3 3L21 21"/>
                                </svg>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-brand"><?= $registering ? 'Create account' : 'Log in' ?> <span aria-hidden="true">→</span></button>
        </form>
        <p class="account-switch">
            <?= $registering ? 'Already have an account?' : 'New to PawHome?' ?>
            <a href="<?= e(app_url(($registering ? 'login.php' : 'register.php') . $petQuery)) ?>"><?= $registering ? 'Log in' : 'Create an account' ?></a>
        </p>
        <?php if (!$registering): ?>
            <details class="demo-accounts">
                <summary>Demo accounts</summary>
                <div>Admin <code>admin / admin123</code></div>
                <div>Applicant <code>linda_chen / 123456</code></div>
            </details>
        <?php endif; ?>
    </div>
</section>
<script>
document.querySelectorAll('.reveal').forEach(button => {
    button.hidden = false;
    button.addEventListener('click', () => {
        const field = document.getElementById(button.getAttribute('aria-controls'));
        const visible = field.type === 'password';
        field.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(visible));
    });
});
</script>
<?php require __DIR__ . '/footer.php'; ?>

<?php
require_once __DIR__ . '/includes/db.php';
require_login();

$u = current_user();
$_SESSION['withdraw_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw'])) {
    $id = filter_input(INPUT_POST, 'withdraw', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $token = $_POST['withdraw_token'] ?? '';
    if (!$id || !is_string($token) || !hash_equals($_SESSION['withdraw_token'], $token)) {
        flash('Please refresh the page and try again.', 'danger');
        redirect('my_applications.php');
    }
    try {
        $stmt = get_pdo()->prepare('CALL sp_withdraw_application(?, ?)');
        $stmt->execute([$id, $u['user_id']]);
        $stmt->closeCursor();
        audit('withdraw_application', 'adoption_applications', $id, 'Withdrawn by applicant');
        flash("Application #$id withdrawn. You can apply again if the pet is available.");
    } catch (PDOException $ex) {
        flash($ex->getCode() === '45000' ? $ex->errorInfo[2]
            : 'Could not withdraw this application. Please try again.', 'danger');
    }
    redirect('my_applications.php');
}

$today = get_pdo()->query('SELECT CURDATE()')->fetchColumn();
$profileErrors = [];
$profile = get_pdo()->prepare('SELECT * FROM user_profiles WHERE user_id = ?');
$profile->execute([$u['user_id']]);
$profile = $profile->fetch() ?: [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    verify_csrf();
    $limits = ['phone'=>30, 'province'=>80, 'city'=>80, 'district'=>80, 'occupation'=>80];
    foreach ($limits as $field=>$limit) {
        $profile[$field] = trim($_POST[$field] ?? '');
        if (preg_match_all('/./us', $profile[$field]) > $limit) {
            $profileErrors[$field] = ucfirst($field) . " must be $limit characters or fewer.";
        }
    }
    $profile['gender'] = ($_POST['gender'] ?? '') ?: null;
    $profile['housing_type'] = ($_POST['housing_type'] ?? '') ?: null;
    $profile['has_other_pets'] = isset($_POST['has_other_pets']) ? 1 : 0;
    $birth = trim($_POST['birth_date'] ?? '');
    $profile['birth_date'] = $birth === '' ? null : $birth;
    if ($birth !== '') {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
        if (!$parsed || $parsed->format('Y-m-d') !== $birth || $birth < '1000-01-01' || $birth > $today) {
            $profileErrors['birth_date'] = 'Enter a valid birth date no later than today.';
        }
    }

    if (!$profileErrors) {
        try {
            $stmt = get_pdo()->prepare(
                'UPDATE user_profiles SET gender=?, birth_date=?, province=?, city=?, district=?,
                 phone=?, occupation=?, housing_type=?, has_other_pets=? WHERE user_id=?'
            );
            $stmt->execute([$profile['gender'], $profile['birth_date'], $profile['province'],
                $profile['city'], $profile['district'], $profile['phone'], $profile['occupation'],
                $profile['housing_type'], $profile['has_other_pets'], $u['user_id']]);
            audit('update_profile', 'user_profiles', $u['user_id'], 'Updated personal profile');
            flash('Profile updated.');
            redirect('my_applications.php');
        } catch (PDOException $ex) {
            $profileErrors['form'] = 'Could not save your profile. Check your details and try again.';
        }
    }
}

$stmt = get_pdo()->prepare(
    'SELECT a.application_id, a.status, a.motivation, a.submitted_at, a.reviewed_at, a.review_comment,
            a.living_area, p.pet_id, p.nickname, p.status AS pet_status, p.photo_url, c.category_name,
            (SELECT MAX(h.changed_at) FROM application_status_history h
             WHERE h.application_id=a.application_id AND h.new_status=\'withdrawn\') AS withdrawn_at
     FROM adoption_applications a
     JOIN pets p ON p.pet_id = a.pet_id
     LEFT JOIN breeds b ON b.breed_id=p.breed_id
     LEFT JOIN pet_categories c ON c.category_id=b.category_id
     WHERE a.user_id = ?
     ORDER BY a.submitted_at DESC, a.application_id DESC'
);
$stmt->execute([$u['user_id']]);
$apps = $stmt->fetchAll();

$filters = ['all','pending','approved','rejected','withdrawn'];
$selected = in_array($_GET['status'] ?? '', $filters, true) ? $_GET['status'] : 'all';
$counts = array_count_values(array_column($apps, 'status'));
$visible = array_filter($apps, fn($a) => $selected === 'all' || $a['status'] === $selected);
$adoptionPage = true;
require __DIR__ . '/includes/portrait.php';
$pageTitle = 'My Applications';
require __DIR__ . '/includes/header.php';
?>
<div class="adoption">
    <header class="requests-head">
        <div>
            <h1>My applications</h1>
            <p>Review your adoption requests and keep your profile up to date.</p>
        </div>
        <a class="btn btn-brand" href="#profile">Edit profile</a>
    </header>
    <nav class="request-tabs" aria-label="Application status">
        <?php foreach ($filters as $filter): ?>
            <a href="?status=<?= $filter ?>" <?= $filter === $selected ? 'aria-current="page"' : '' ?>>
                <?= ucfirst($filter) ?> <span><?= $filter === 'all' ? count($apps) : ($counts[$filter] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$visible): ?>
        <div class="adoption-empty">
            <img src="<?= e(app_url('assets/art/peek-6.svg')) ?>" width="120" alt="">
            <h2><?= !$apps ? 'No applications yet' : 'No ' . $selected . ' applications' ?></h2>
            <a href="<?= e(app_url('index.php#pets')) ?>">Browse pets →</a>
        </div>
    <?php endif; ?>
    <?php foreach ($visible as $a):
        $petUrl = e(app_url('pet_detail.php?id=' . $a['pet_id']));
        $closed = $a['status'] === 'withdrawn' ? $a['withdrawn_at'] : $a['reviewed_at'];
    ?>
        <article class="request">
            <a class="request-art" href="<?= $petUrl ?>"><?php portrait($a); ?></a>
            <div class="request-main">
                <div class="adoption-title">
                    <h2><a href="<?= $petUrl ?>"><?= e($a['nickname']) ?></a></h2>
                    <span class="badge-soft bg-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                </div>
                <div class="request-track">
                    <span>Submitted <?= date('M j, Y', strtotime($a['submitted_at'])) ?></span>
                    <span><?= $a['status'] === 'pending' ? 'Awaiting review' : e(ucfirst($a['status'])) ?>
                        <?= $closed ? date('M j, Y', strtotime($closed)) : '' ?></span>
                </div>
                <?php if ($a['review_comment']): ?>
                    <p class="review-note"><?= e($a['review_comment']) ?></p>
                <?php endif; ?>
                <div class="request-actions">
                    <details>
                        <summary>Application #<?= (int)$a['application_id'] ?></summary>
                        <p><?= nl2br(e($a['motivation'])) ?></p>
                        <?php if ($a['living_area']): ?><p>Living area · <?= e($a['living_area']) ?></p><?php endif; ?>
                    </details>

                    <?php if ($a['status'] === 'pending'): ?>
                        <form method="post" data-pet="<?= e($a['nickname']) ?>"
                              onsubmit="return confirm('Withdraw your application for ' + this.dataset.pet + '? This will end the review.');">
                            <input type="hidden" name="withdraw_token" value="<?= e($_SESSION['withdraw_token']) ?>">
                            <button class="btn btn-sm btn-outline-danger rounded-pill px-3"
                                    name="withdraw" value="<?= (int)$a['application_id'] ?>"
                                    aria-label="Withdraw application for <?= e($a['nickname']) ?>">Withdraw</button>
                        </form>
                    <?php elseif ($a['status'] === 'withdrawn' && $a['pet_status'] === 'available'): ?>
                        <a class="text-nowrap" href="<?= e(app_url('pet_detail.php?id=' . $a['pet_id'])) ?>">View pet</a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
    <details id="profile" class="profile-box" <?= (!$apps || $profileErrors) ? 'open' : '' ?>>
        <summary>My personal profile</summary>
<form method="post" class="profile-form" action="#profile">
    <?= csrf_field() ?>
    <?php if ($profileErrors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach ($profileErrors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <input type="hidden" name="save_profile" value="1">
    <fieldset>
        <legend><img src="<?= e(app_url('assets/art/peek-1.svg')) ?>" alt="">About you</legend>
        <div class="row g-3">
            <div class="col-6 col-md-4">
                <label class="form-label" for="gender">Gender</label>
                <select class="form-select" name="gender" id="gender">
                    <option value="">Prefer not to say</option>
                    <option value="male"   <?= ($profile['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                    <option value="female" <?= ($profile['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                    <option value="other"  <?= ($profile['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="birth_date">Date of birth</label>
                <input type="date" class="form-control" name="birth_date" id="birth_date" min="1000-01-01" max="<?= e($today) ?>" value="<?= e($profile['birth_date'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="phone">Phone <small>Up to 30 characters</small></label>
                <input class="form-control" name="phone" id="phone" type="tel" autocomplete="tel" maxlength="30" value="<?= e($profile['phone'] ?? '') ?>">
            </div>
        </div>
    </fieldset>
    <fieldset>
        <legend><img src="<?= e(app_url('assets/art/peek-5.svg')) ?>" alt="">Where you live</legend>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="province">Province</label>
                <input class="form-control" name="province" id="province" maxlength="80" value="<?= e($profile['province'] ?? '') ?>">
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="city">City</label>
                <input class="form-control" name="city" id="city" maxlength="80" value="<?= e($profile['city'] ?? '') ?>">
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="district">District</label>
                <input class="form-control" name="district" id="district" maxlength="80" value="<?= e($profile['district'] ?? '') ?>">
            </div>
        </div>
    </fieldset>
    <fieldset>
        <legend><img src="<?= e(app_url('assets/art/peek-6.svg')) ?>" alt="">Life at home</legend>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="occupation">Occupation</label>
                <input class="form-control" name="occupation" id="occupation" maxlength="80" value="<?= e($profile['occupation'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="housing_type">Housing type</label>
                <select class="form-select" name="housing_type" id="housing_type">
                    <option value="">Not specified</option>
                    <option value="apartment" <?= ($profile['housing_type'] ?? '') === 'apartment' ? 'selected' : '' ?>>Apartment</option>
                    <option value="house"     <?= ($profile['housing_type'] ?? '') === 'house' ? 'selected' : '' ?>>House</option>
                    <option value="dormitory" <?= ($profile['housing_type'] ?? '') === 'dormitory' ? 'selected' : '' ?>>Dormitory</option>
                    <option value="other"     <?= ($profile['housing_type'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="has_other_pets" id="hasOther" <?= !empty($profile['has_other_pets']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="hasOther">I already have other pets</label>
                </div>
            </div>
        </div>
    </fieldset>
    <div class="mt-3">
        <button class="btn btn-brand">Save profile</button>
    </div>
</form>
    </details>
</div>
<script>
document.querySelector('a[href="#profile"]').addEventListener('click', () => {
    document.getElementById('profile').open = true;
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>

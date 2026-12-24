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

// Allow the applicant to maintain their personal profile (1:1 user_profiles).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    $gender   = $_POST['gender'] ?? null;
    $birth    = $_POST['birth_date'] ?: null;
    $province = trim($_POST['province'] ?? '');
    $city     = trim($_POST['city'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $occup    = trim($_POST['occupation'] ?? '');
    $housing  = $_POST['housing_type'] ?? null;
    $other    = isset($_POST['has_other_pets']) ? 1 : 0;

    $stmt = get_pdo()->prepare(
        'UPDATE user_profiles
            SET gender=?, birth_date=?, province=?, city=?, district=?, phone=?,
                occupation=?, housing_type=?, has_other_pets=?
          WHERE user_id=?'
    );
    $stmt->execute([$gender, $birth, $province, $city, $district, $phone, $occup, $housing, $other, $u['user_id']]);
    flash('Profile updated.');
    redirect('my_applications.php');
}

$profile = get_pdo()->prepare('SELECT * FROM user_profiles WHERE user_id = ?');
$profile->execute([$u['user_id']]);
$profile = $profile->fetch() ?: [];

$stmt = get_pdo()->prepare(
    'SELECT a.application_id, a.status, a.motivation, a.submitted_at, a.reviewed_at, a.review_comment,
            p.pet_id, p.nickname, p.status AS pet_status
     FROM adoption_applications a
     JOIN pets p ON p.pet_id = a.pet_id
     WHERE a.user_id = ?
     ORDER BY a.submitted_at DESC, a.application_id DESC'
);
$stmt->execute([$u['user_id']]);
$apps = $stmt->fetchAll();

$pageTitle = 'My Applications';
require __DIR__ . '/includes/header.php';
?>
<h2 class="mb-4">My Adoption Applications</h2>

<?php if (!$apps): ?>
    <div class="alert alert-info">You have not submitted any adoption applications yet. <a href="<?= e(app_url('index.php')) ?>">Browse pets</a> to find a companion!</div>
<?php else: ?>
<div class="table-responsive">
    <table class="table bg-white align-middle">
        <thead>
            <tr>
                <th>#</th><th>Pet</th><th>Motivation</th><th>Submitted</th><th>Status</th><th>Review comment</th><th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($apps as $a): ?>
            <tr>
                <td><?= (int)$a['application_id'] ?></td>
                <td><a href="<?= e(app_url('pet_detail.php?id=' . $a['pet_id'])) ?>"><?= e($a['nickname']) ?></a></td>
                <td class="small"><?= e(mb_strimwidth($a['motivation'], 0, 60, '…')) ?></td>
                <td class="small"><?= e($a['submitted_at']) ?></td>
                <td><span class="badge-soft bg-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span></td>
                <td class="small"><?= e($a['review_comment'] ?? '—') ?></td>
                <td>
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
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<hr class="my-5">
<h4 class="mb-3">My Personal Profile</h4>
<form method="post" class="card p-3 border-0 shadow-sm">
    <input type="hidden" name="save_profile" value="1">
    <div class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Gender</label>
            <select class="form-select" name="gender">
                <option value="">Prefer not to say</option>
                <option value="male"   <?= ($profile['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                <option value="female" <?= ($profile['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                <option value="other"  <?= ($profile['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Date of birth</label>
            <input type="date" class="form-control" name="birth_date" value="<?= e($profile['birth_date'] ?? '') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Phone</label>
            <input class="form-control" name="phone" value="<?= e($profile['phone'] ?? '') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Province</label>
            <input class="form-control" name="province" value="<?= e($profile['province'] ?? '') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">City</label>
            <input class="form-control" name="city" value="<?= e($profile['city'] ?? '') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">District</label>
            <input class="form-control" name="district" value="<?= e($profile['district'] ?? '') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Occupation</label>
            <input class="form-control" name="occupation" value="<?= e($profile['occupation'] ?? '') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Housing type</label>
            <select class="form-select" name="housing_type">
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
    <div class="mt-3">
        <button class="btn btn-brand">Save profile</button>
    </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>

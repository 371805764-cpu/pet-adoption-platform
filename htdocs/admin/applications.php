<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

// ---------- Review actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review'])) {
    $appId   = (int)$_POST['application_id'];
    $action  = $_POST['decision'];          // approve | reject
    $comment = trim($_POST['comment'] ?? '');

    try {
        $stmt = get_pdo()->prepare('CALL sp_review_application(?, ?, ?, ?)');
        $stmt->execute([$appId, $_SESSION['user_id'], $action, $comment]);
        $stmt->closeCursor();
        if ($action === 'approve') {
            audit('approve_application', 'adoption_applications', $appId, 'Approved application #' . $appId);
            flash("Application #$appId approved. The pet is adopted and any other pending applications have been closed.");
        } else {
            audit('reject_application', 'adoption_applications', $appId, 'Rejected application #' . $appId);
            flash("Application #$appId rejected.");
        }
    } catch (PDOException $ex) {
        flash($ex->getCode() === '45000' ? $ex->errorInfo[2]
            : 'Review could not be saved. Refresh the list and try again.', 'danger');
    }
    redirect('admin/applications.php');
}

$filter = $_GET['status'] ?? 'pending';
$sql = 'SELECT a.application_id, a.status, a.motivation, a.submitted_at, a.review_comment,
               a.living_area,
               u.username, u.full_name, u.status AS user_status,
               p.pet_id, p.nickname, p.status AS pet_status,
               (SELECT COUNT(*) FROM adoption_applications other_app
                WHERE other_app.pet_id=a.pet_id AND other_app.status=\'pending\'
                  AND other_app.application_id<>a.application_id) AS other_pending,
               pr.gender, pr.birth_date, pr.province, pr.city, pr.district, pr.phone,
               pr.occupation, pr.housing_type, pr.has_other_pets
        FROM adoption_applications a
        JOIN users u ON u.user_id = a.user_id
        JOIN pets p  ON p.pet_id = a.pet_id
        LEFT JOIN user_profiles pr ON pr.user_id = a.user_id';
$params = [];
if ($filter !== 'all') {
    $sql .= ' WHERE a.status = ?';
    $params[] = $filter;
}
$sql .= ' ORDER BY a.submitted_at DESC';
$stmt = get_pdo()->prepare($sql);
$stmt->execute($params);
$apps = $stmt->fetchAll();

$pageTitle = 'Review Applications';
require __DIR__ . '/../includes/header.php';
?>
<h2 class="mb-3">Review Adoption Applications</h2>

<ul class="nav nav-pills mb-3">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'all' => 'All'] as $k => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $filter === $k ? 'active' : '' ?>"
               style="<?= $filter === $k ? 'background:#e07a5f;' : '' ?>"
               href="<?= e(app_url('admin/applications.php?status=' . $k)) ?>"><?= $label ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if (!$apps): ?>
    <div class="alert alert-info">No applications in this category.</div>
<?php endif; ?>

<?php foreach ($apps as $a): ?>
    <div id="application-<?= (int)$a['application_id'] ?>" class="card mb-3 border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between">
                <h5 class="card-title mb-1">
                    Application #<?= (int)$a['application_id'] ?> — <?= e($a['nickname']) ?>
                    <span class="badge-soft bg-<?= e($a['status']) ?> ms-2"><?= e(ucfirst($a['status'])) ?></span>
                </h5>
                <span class="small text-muted">Submitted <?= e($a['submitted_at']) ?></span>
            </div>
            <div class="row small mb-2">
                <div class="col-md-6">
                    <strong>Applicant:</strong> <?= e($a['full_name']) ?> (<?= e($a['username']) ?>)
                    <span class="badge-soft bg-<?= e($a['user_status']) ?>"><?= e(ucfirst($a['user_status'])) ?></span>
                </div>
                <div class="col-md-6">
                    <strong>Living area:</strong> <?= e($a['living_area'] ?: '—') ?>
                </div>
                <div class="col-md-12 mt-1">
                    <strong>Profile:</strong>
                    gender <?= e($a['gender'] ?? '—') ?>,
                    born <?= e($a['birth_date'] ?? '—') ?>,
                    <?= e(trim(($a['province'] ?? '') . ' ' . ($a['city'] ?? '') . ' ' . ($a['district'] ?? '')) ?: '—') ?>,
                    phone <?= e($a['phone'] ?? '—') ?>,
                    <?= e($a['occupation'] ?? '—') ?>,
                    housing <?= e($a['housing_type'] ?? '—') ?>,
                    other pets: <?= !empty($a['has_other_pets']) ? 'yes' : 'no' ?>
                </div>
            </div>
            <p class="mb-2"><strong>Motivation:</strong> <?= e($a['motivation']) ?></p>

            <?php if ($a['status'] === 'pending'):
                $canApprove = $a['user_status'] === 'active' && in_array($a['pet_status'], ['available','pending'], true);
            ?>
                <?php if (!$canApprove): ?>
                    <p class="text-danger">Approval unavailable. Check the applicant and pet status (<?= e($a['pet_status']) ?>).</p>
                <?php elseif ($a['other_pending']): ?>
                    <p class="alert alert-warning">Approving this request will close <?= (int)$a['other_pending'] ?> other pending <?= (int)$a['other_pending'] === 1 ? 'application' : 'applications' ?> for this pet.</p>
                <?php endif; ?>
                <form method="post" class="row g-2 align-items-end">
                    <input type="hidden" name="review" value="1">
                    <input type="hidden" name="application_id" value="<?= (int)$a['application_id'] ?>">
                    <div class="col-md-7">
                        <label class="form-label small mb-1">Review comment</label>
                        <input class="form-control" name="comment" maxlength="500" placeholder="Optional note to the applicant">
                    </div>
                    <div class="col-md-5">
                        <button class="btn btn-brand" name="decision" value="approve" <?= $canApprove ? '' : 'disabled' ?>
                                onclick="return confirm('Approve this adoption and close all other pending applications for this pet?');">Approve</button>
                        <button class="btn btn-outline-danger" name="decision" value="reject" onclick="return confirm('Reject this application?');">Reject</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="small text-muted mb-0"><strong>Review comment:</strong> <?= e($a['review_comment'] ?? '—') ?></p>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

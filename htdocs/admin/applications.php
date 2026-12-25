<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_once __DIR__ . '/../includes/portrait.php';

// ---------- Review actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review'])) {
    verify_csrf();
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

$tabs = ['pending'=>'Pending', 'approved'=>'Approved', 'rejected'=>'Rejected', 'withdrawn'=>'Withdrawn', 'all'=>'All'];
$filter = in_array($_GET['status'] ?? null, array_keys($tabs), true) ? $_GET['status'] : 'pending';
$counts = get_pdo()->query('SELECT status, COUNT(*) FROM adoption_applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$counts['all'] = array_sum($counts);
$sql = 'SELECT a.application_id, a.status, a.motivation, a.submitted_at, a.review_comment,
               a.living_area,
               u.username, u.full_name, u.status AS user_status,
               p.pet_id, p.nickname, p.photo_url, c.category_name, b.breed_name, p.status AS pet_status,
               (SELECT COUNT(*) FROM adoption_applications other_app
                WHERE other_app.pet_id=a.pet_id AND other_app.status=\'pending\'
                  AND other_app.application_id<>a.application_id) AS other_pending,
               pr.gender, pr.birth_date, pr.province, pr.city, pr.district, pr.phone,
               pr.occupation, pr.housing_type, pr.has_other_pets
        FROM adoption_applications a
        JOIN users u ON u.user_id = a.user_id
        JOIN pets p  ON p.pet_id = a.pet_id
        LEFT JOIN breeds b ON b.breed_id = p.breed_id
        LEFT JOIN pet_categories c ON c.category_id = b.category_id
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

$reviewPage = true;
$pageTitle = 'Review Applications';
require __DIR__ . '/../includes/header.php';
?>
<section class="reviews">
    <header class="review-banner">
        <h1>Adoption reviews</h1>
        <p>Get to know each applicant and find a home for every pet.</p>
    </header>
    <nav class="review-tabs" aria-label="Application status">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= e(app_url('admin/applications.php?status=' . $key)) ?>" <?= $filter === $key ? 'aria-current="page"' : '' ?>>
                <?= $label ?> <small><?= (int)($counts[$key] ?? 0) ?></small>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$apps): ?>
        <div class="review-empty">
            <img src="<?= e(app_url('assets/art/peek-6.svg')) ?>" alt="" width="96">
            <h2><?= $filter === 'pending' ? 'All caught up!' : 'No applications here yet' ?></h2>
            <a href="?status=all">View all applications</a>
        </div>
    <?php endif; ?>
    <?php foreach ($apps as $a):
        $id = (int)$a['application_id'];
        $address = implode(', ', array_filter([$a['district'], $a['city'], $a['province']]));
        $facts = [
            'Living area' => $a['living_area'],
            'Housing' => ucfirst(str_replace('_', ' ', $a['housing_type'] ?? '')),
            'Other pets' => $a['has_other_pets'] === null ? null : ($a['has_other_pets'] ? 'Yes' : 'No'),
            'Occupation' => $a['occupation'],
            'Phone' => $a['phone'],
            'Date of birth' => $a['birth_date'],
            'Gender' => ucfirst($a['gender'] ?? ''),
            'Address' => $address,
        ];
    ?>
    <article class="review-card" id="application-<?= $id ?>">
        <header class="review-meta">
            <strong>Application #<?= $id ?></strong>
            <span class="badge-soft bg-<?= e($a['status']) ?>"><?= e($tabs[$a['status']]) ?></span>
            <span class="review-time">Submitted <?= e(date('M j, Y · H:i', strtotime($a['submitted_at']))) ?></span>
        </header>
        <div class="review-body">
            <div class="review-pet">
                <?php portrait($a); ?>
                <div>
                    <h2><?= e($a['nickname']) ?></h2>
                    <?= e($a['breed_name'] ?: ($a['category_name'] ?: '')) ?>
                    <?php if ($a['pet_status'] !== 'removed'): ?>
                        <a href="<?= e(app_url('pet_detail.php?id=' . (int)$a['pet_id'])) ?>">View pet profile →</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="review-info">
                <div class="review-person">
                    <h2><?= e($a['full_name'] ?: $a['username']) ?></h2>
                    <span>@<?= e($a['username']) ?></span>
                    <span class="badge-soft bg-<?= e($a['user_status']) ?>">Account: <?= e(ucfirst($a['user_status'])) ?></span>
                </div>
                <dl>
                    <?php foreach ($facts as $label => $value): ?>
                        <div><dt><?= $label ?></dt><dd><?= e($value ?: '—') ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <div class="review-message">
                    <strong>Why I want to adopt <?= e($a['nickname']) ?></strong>
                    <p><?= e($a['motivation'] ?: '—') ?></p>
                </div>
            </div>
        </div>
        <footer class="review-actions">
            <?php if ($a['status'] === 'pending'):
                $canApprove = $a['user_status'] === 'active' && in_array($a['pet_status'], ['available','pending'], true);
            ?>
                <?php if (!$canApprove): ?>
                    <p class="text-danger">Approval unavailable. <?= $a['user_status'] !== 'active' ? 'The applicant’s account is frozen.' : 'Pet status: ' . e($a['pet_status']) . '.' ?></p>
                <?php elseif ($a['other_pending']): ?>
                    <p class="alert alert-warning">Approving this request will close <?= (int)$a['other_pending'] ?> other pending <?= (int)$a['other_pending'] === 1 ? 'application' : 'applications' ?> for this pet.</p>
                <?php endif; ?>
                <form method="post" class="review-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="review" value="1">
                    <input type="hidden" name="application_id" value="<?= (int)$a['application_id'] ?>">
                    <div class="review-note">
                        <label for="comment-<?= $id ?>">Review comment</label>
                        <input id="comment-<?= $id ?>" class="form-control" name="comment" maxlength="500" placeholder="Optional note to the applicant">
                    </div>
                    <div class="review-buttons">
                        <button class="btn btn-brand" name="decision" value="approve" <?= $canApprove ? '' : 'disabled' ?>
                                onclick="return confirm('Approve this adoption and close all other pending applications for this pet?');">Approve</button>
                        <button class="btn btn-outline-danger" name="decision" value="reject" onclick="return confirm('Reject this application?');">Reject</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="small text-muted mb-0"><strong>Review comment:</strong> <?= e($a['review_comment'] ?? '—') ?></p>
            <?php endif; ?>
        </footer>
    </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>

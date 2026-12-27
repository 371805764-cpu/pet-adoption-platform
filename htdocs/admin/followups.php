<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

$today = get_pdo()->query('SELECT CURDATE()')->fetchColumn();
$recordId = (int)($_POST['record_id'] ?? $_GET['record'] ?? 0);
$adoption = get_pdo()->prepare('SELECT adoption_date FROM adoption_records WHERE record_id=?');
$adoption->execute([$recordId]);
$adoptedOn = $adoption->fetchColumn();
if ($recordId && !$adoptedOn) {
    flash('Adoption record not found.', 'warning');
    redirect('admin/followups.php');
}

// Add a new follow-up visit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_visit'])) {
    verify_csrf();
    $visitDate = $_POST['visit_date'] ?? '';
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $visitDate);
    if (!$adoptedOn || !$parsed || $parsed->format('Y-m-d') !== $visitDate || $visitDate < $adoptedOn || $visitDate > $today) {
        flash('Visit date must be between the adoption date and today.', 'danger');
        redirect('admin/followups.php?record=' . $recordId);
    }
    $method    = $_POST['visit_method'] ?? 'phone';
    $condition = $_POST['pet_condition'] ?? 'good';
    $remark    = trim($_POST['remark'] ?? '');
    try {
        $stmt = get_pdo()->prepare('CALL sp_add_follow_up(?, ?, ?, ?, ?, ?)');
        $stmt->execute([$recordId, $visitDate, $method, $condition, $remark, $_SESSION['user_id']]);
        audit('add_follow_up', 'follow_up_visits', null, 'Added follow-up for record #' . $recordId);
        flash('Follow-up visit recorded.');
    } catch (PDOException $ex) {
        flash('Could not record the visit. Check the adoption record and visit date.', 'danger');
    }
    redirect('admin/followups.php?record=' . $recordId);
}


require_once __DIR__ . '/../includes/adoption-directory.php';
$records = adoption_directory();
$selected = array_column($records, null, 'record_id')[$recordId] ?? null;
$carePage = true;
$visits = [];
if ($recordId > 0) {
    $stmt = get_pdo()->prepare(
        'SELECT f.visit_id, f.visit_date, f.visit_method, f.pet_condition, f.remark,
                u.full_name AS recorded_by_name
         FROM follow_up_visits f
         LEFT JOIN users u ON u.user_id = f.recorded_by
         WHERE f.record_id = ?
         ORDER BY f.visit_date DESC, f.visit_id DESC'
    );
    $stmt->execute([$recordId]);
    $visits = $stmt->fetchAll();
}

$pageTitle = 'Follow-up Visits';
require __DIR__ . '/../includes/header.php';
?>
<section class="care">
    <?php if (!$selected): ?>
        <?php care_banner(true); ?>
        <?php care_directory($records, true); ?>
    <?php else: ?>
        <a class="care-back" href="<?= e(app_url('admin/followups.php')) ?>">← All follow-up visits</a>
        <header class="care-profile">
            <?php portrait($selected); ?>
            <div>
                <small>Record #<?= $recordId ?></small>
                <h1>Follow-ups for <?= e($selected['nickname']) ?></h1>
                <p>Adopted by <strong><?= e($selected['adopter_name']) ?></strong> on <?= care_date($adoptedOn) ?></p>
            </div>
            <form method="get">
                <label for="record">Adoption record</label>
                <select id="record" class="form-select" name="record" onchange="this.form.submit()">
                    <?php foreach ($records as $r): ?>
                        <option value="<?= (int)$r['record_id'] ?>" <?= $recordId === (int)$r['record_id'] ? 'selected' : '' ?>>
                            #<?= (int)$r['record_id'] ?> · <?= e($r['nickname']) ?> — <?= e($r['adopter_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button>Switch record</button></noscript>
            </form>
        </header>
        <div class="care-work">
            <div class="care-panel">
                <h2>Log a visit</h2>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="add_visit" value="1">
                    <input type="hidden" name="record_id" value="<?= $recordId ?>">
                    <div class="mb-2">
                        <label class="form-label" for="visit_date">Visit date</label>
                        <input type="date" class="form-control" id="visit_date" name="visit_date" min="<?= e($adoptedOn) ?>" max="<?= e($today) ?>" required value="<?= e($today) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="visit_method">Method</label>
                        <select class="form-select" id="visit_method" name="visit_method">
                            <option value="phone">Phone</option>
                            <option value="home">Home visit</option>
                            <option value="video">Video</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="pet_condition">Pet condition</label>
                        <select class="form-select" id="pet_condition" name="pet_condition">
                            <option value="excellent">Excellent</option>
                            <option value="good" selected>Good</option>
                            <option value="fair">Fair</option>
                            <option value="poor">Poor</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="remark">Remark</label>
                        <textarea class="form-control" id="remark" name="remark" rows="3"></textarea>
                    </div>
                    <button class="btn btn-brand w-100">Save visit</button>
                </form>
            </div>
            <div class="care-panel care-history">
                <h2>Visit history <span><?= count($visits) ?></span></h2>
                <?php if (!$visits): ?>
                    <div class="care-empty">
                        <img src="<?= e(app_url('assets/art/peek-6.svg')) ?>" width="112" alt="">
                        <h3>No visits yet</h3>
                        <p>Save the first visit to start <?= e($selected['nickname']) ?>’s history.</p>
                    </div>
                <?php else: ?>
                    <ol>
                    <?php foreach ($visits as $vt):
                        $color = ['excellent'=>'bg-approved','good'=>'bg-approved','fair'=>'bg-pending','poor'=>'bg-rejected'][$vt['pet_condition']];
                    ?>
                        <li>
                            <div>
                                <strong><?= care_date($vt['visit_date']) ?></strong>
                                <span><?= $vt['visit_method'] === 'home' ? 'Home visit' : e(ucfirst($vt['visit_method'])) ?></span>
                                <span class="badge-soft <?= $color ?>"><?= e(ucfirst($vt['pet_condition'])) ?></span>
                            </div>
                            <p><?= e($vt['remark'] ?: 'No notes recorded.') ?></p>
                            <small>Recorded by <?= e($vt['recorded_by_name'] ?? '—') ?></small>
                        </li>
                    <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>

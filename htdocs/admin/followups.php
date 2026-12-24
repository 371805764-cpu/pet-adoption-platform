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


// Records list for selection
$records = get_pdo()->query(
    'SELECT r.record_id, r.adoption_date, p.nickname AS pet_name, u.full_name AS adopter_name
     FROM adoption_records r
     JOIN pets p  ON p.pet_id = r.pet_id
     JOIN users u ON u.user_id = r.adopter_id
     ORDER BY r.adoption_date DESC'
)->fetchAll();

$visits = [];
if ($recordId > 0) {
    $stmt = get_pdo()->prepare(
        'SELECT f.visit_id, f.visit_date, f.visit_method, f.pet_condition, f.remark,
                u.full_name AS recorded_by_name
         FROM follow_up_visits f
         LEFT JOIN users u ON u.user_id = f.recorded_by
         WHERE f.record_id = ?
         ORDER BY f.visit_date DESC'
    );
    $stmt->execute([$recordId]);
    $visits = $stmt->fetchAll();
}

$pageTitle = 'Follow-up Visits';
require __DIR__ . '/../includes/header.php';
?>
<h2 class="mb-3">Follow-up Visits</h2>

<form method="get" class="row g-2 mb-4">
    <div class="col-md-6">
        <select class="form-select" name="record" onchange="this.form.submit()">
            <option value="0">— Select an adoption record —</option>
            <?php foreach ($records as $r): ?>
                <option value="<?= (int)$r['record_id'] ?>" <?= $recordId === (int)$r['record_id'] ? 'selected' : '' ?>>
                    #<?= (int)$r['record_id'] ?> — <?= e($r['pet_name']) ?> adopted by <?= e($r['adopter_name']) ?> on <?= e($r['adoption_date']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<?php if ($recordId > 0): ?>
    <div class="row g-4">
        <div class="col-md-5">
            <div class="card border-0 shadow-sm p-3">
                <h5>Add follow-up visit</h5>
                <form method="post">
                    <input type="hidden" name="add_visit" value="1">
                    <input type="hidden" name="record_id" value="<?= $recordId ?>">
                    <div class="mb-2">
                        <label class="form-label">Visit date</label>
                        <input type="date" class="form-control" name="visit_date" min="<?= e($adoptedOn) ?>" max="<?= e($today) ?>" required value="<?= e($today) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Method</label>
                        <select class="form-select" name="visit_method">
                            <option value="phone">Phone</option>
                            <option value="home">Home visit</option>
                            <option value="video">Video</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Pet condition</label>
                        <select class="form-select" name="pet_condition">
                            <option value="excellent">Excellent</option>
                            <option value="good" selected>Good</option>
                            <option value="fair">Fair</option>
                            <option value="poor">Poor</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remark</label>
                        <textarea class="form-control" name="remark" rows="3"></textarea>
                    </div>
                    <button class="btn btn-brand w-100">Save visit</button>
                </form>
            </div>
        </div>
        <div class="col-md-7">
            <h5>Visit history for record #<?= $recordId ?></h5>
            <?php if (!$visits): ?>
                <div class="alert alert-info">No visits recorded yet.</div>
            <?php else: ?>
                <table class="table bg-white align-middle">
                    <thead><tr><th>Date</th><th>Method</th><th>Condition</th><th>Remark</th><th>By</th></tr></thead>
                    <tbody>
                    <?php foreach ($visits as $vt): ?>
                        <tr>
                            <td><?= e($vt['visit_date']) ?></td>
                            <td><?= e(ucfirst($vt['visit_method'])) ?></td>
                            <td><span class="badge-soft <?= $vt['pet_condition'] === 'poor' ? 'bg-rejected' : ($vt['pet_condition'] === 'fair' ? 'bg-pending' : 'bg-approved') ?>"><?= e(ucfirst($vt['pet_condition'])) ?></span></td>
                            <td class="small"><?= e($vt['remark'] ?? '—') ?></td>
                            <td class="small"><?= e($vt['recorded_by_name'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
<?php elseif (!$records): ?>
    <div class="alert alert-info">No adoption records yet — approve an application first.</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

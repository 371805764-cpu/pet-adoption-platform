<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

$stmt = get_pdo()->query(
    'SELECT r.record_id, r.adoption_date, r.notes,
            p.nickname AS pet_name, p.pet_id,
            u.full_name AS adopter_name,
            (SELECT COUNT(*) FROM follow_up_visits f WHERE f.record_id = r.record_id) AS visit_count,
            (SELECT MAX(f.visit_date) FROM follow_up_visits f WHERE f.record_id = r.record_id) AS last_visit
     FROM adoption_records r
     JOIN pets p  ON p.pet_id = r.pet_id
     JOIN users u ON u.user_id = r.adopter_id
     ORDER BY r.adoption_date DESC'
);
$records = $stmt->fetchAll();

$pageTitle = 'Adoption Records';
require __DIR__ . '/../includes/header.php';
?>
<h2 class="mb-3">Adoption Records</h2>
<p class="text-muted">Every approved application becomes an adoption record. Use the follow-up page to log visits.</p>

<div class="table-responsive">
    <table class="table bg-white align-middle">
        <thead>
            <tr><th>#</th><th>Pet</th><th>Adopter</th><th>Adoption date</th><th>Notes</th><th>Visits</th><th>Last visit</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($records as $r): ?>
            <tr>
                <td><?= (int)$r['record_id'] ?></td>
                <td><a href="<?= e(app_url('pet_detail.php?id=' . $r['pet_id'])) ?>"><?= e($r['pet_name']) ?></a></td>
                <td><?= e($r['adopter_name']) ?></td>
                <td><?= e($r['adoption_date']) ?></td>
                <td class="small"><?= e($r['notes'] ?? '—') ?></td>
                <td><?= (int)$r['visit_count'] ?></td>
                <td><?= e($r['last_visit'] ?? '—') ?></td>
                <td><a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('admin/followups.php?record=' . $r['record_id'])) ?>">Follow-ups</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

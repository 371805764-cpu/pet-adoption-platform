<?php
require_once __DIR__ . '/includes/db.php';

/**
 * The 9 required SQL query categories.
 * Each entry: title, description, sql, type (single|join|agg|date|sub|corr|set|multi|div)
 */
$queries = [
    [
        'type'  => 'Single-table query',
        'title' => '1. Single-table query',
        'desc'  => 'List all female pets that are currently available for adoption.',
        'sql'   => "SELECT pet_id, nickname, gender, color, status
FROM pets
WHERE status = 'available' AND gender = 'female'
ORDER BY nickname",
    ],
    [
        'type'  => 'Join query (INNER)',
        'title' => '2a. Join query — INNER JOIN',
        'desc'  => 'Available pets with their breed, category and shelter.',
        'sql'   => "SELECT p.pet_id, p.nickname, b.breed_name, c.category_name, s.name AS shelter
FROM pets p
INNER JOIN breeds b         ON b.breed_id = p.breed_id
INNER JOIN pet_categories c ON c.category_id = b.category_id
INNER JOIN shelters s       ON s.shelter_id = p.shelter_id
WHERE p.status = 'available'
ORDER BY p.pet_id",
    ],
    [
        'type'  => 'Join query (OUTER)',
        'title' => '2b. Join query — LEFT OUTER JOIN',
        'desc'  => 'Every pet, with its adoption record if it has one (NULL if none).',
        'sql'   => "SELECT p.pet_id, p.nickname, r.record_id, r.adoption_date
FROM pets p
LEFT JOIN adoption_records r ON r.pet_id = p.pet_id
ORDER BY p.pet_id",
    ],
    [
        'type'  => 'Join query (SELF)',
        'title' => '2c. Join query — SELF JOIN',
        'desc'  => 'Pairs of available pets that share the same breed.',
        'sql'   => "SELECT a.nickname AS pet_a, b.nickname AS pet_b, br.breed_name
FROM pets a
JOIN pets b   ON a.breed_id = b.breed_id AND a.pet_id < b.pet_id
JOIN breeds br ON br.breed_id = a.breed_id
WHERE a.status = 'available' AND b.status = 'available'
ORDER BY br.breed_name, a.nickname",
    ],
    [
        'type'  => 'Aggregate with GROUP BY / ORDER BY',
        'title' => '3. Aggregate functions with GROUP BY and ORDER BY',
        'desc'  => 'Pet counts and weight statistics per shelter.',
        'sql'   => "SELECT s.name AS shelter,
       COUNT(p.pet_id) AS total_pets,
       SUM(CASE WHEN p.status = 'available' THEN 1 ELSE 0 END) AS available,
       SUM(CASE WHEN p.status = 'adopted'   THEN 1 ELSE 0 END) AS adopted,
       MIN(p.weight_kg) AS min_weight,
       MAX(p.weight_kg) AS max_weight,
       ROUND(AVG(p.weight_kg), 2) AS avg_weight
FROM shelters s
LEFT JOIN pets p ON p.shelter_id = s.shelter_id
GROUP BY s.shelter_id, s.name
ORDER BY total_pets DESC, shelter",
    ],
    [
        'type'  => 'Date and time functions',
        'title' => '4. Date and time functions',
        'desc'  => 'Age in months and days spent in the shelter for each available pet.',
        'sql'   => "SELECT nickname, birth_date,
       TIMESTAMPDIFF(MONTH, birth_date, CURDATE()) AS age_months,
       intake_date,
       DATEDIFF(CURDATE(), intake_date) AS days_in_shelter,
       DATE_FORMAT(intake_date, '%Y-%m') AS intake_month,
       YEAR(birth_date) AS birth_year
FROM pets
WHERE status = 'available'
ORDER BY age_months DESC",
    ],
    [
        'type'  => 'Subquery',
        'title' => '5. Subquery (non-correlated)',
        'desc'  => 'Pets that have never received an adoption application.',
        'sql'   => "SELECT pet_id, nickname, status
FROM pets
WHERE pet_id NOT IN (SELECT DISTINCT pet_id FROM adoption_applications)
ORDER BY pet_id",
    ],
    [
        'type'  => 'Correlated subquery',
        'title' => '6. Correlated subquery',
        'desc'  => 'The longest-waiting pet in each shelter.',
        'sql'   => "SELECT p.nickname, p.intake_date, s.name AS shelter
FROM pets p
JOIN shelters s ON s.shelter_id = p.shelter_id
WHERE p.intake_date = (
    SELECT MIN(p2.intake_date) FROM pets p2 WHERE p2.shelter_id = p.shelter_id
)
ORDER BY s.name",
    ],
    [
        'type'  => 'Set operations (UNION)',
        'title' => '7a. Set operation — UNION',
        'desc'  => 'Adopted pets and frozen users, combined into one result set.',
        'sql'   => "SELECT 'adopted pet' AS kind, p.nickname AS name, NULL AS extra
FROM pets p WHERE p.status = 'adopted'
UNION
SELECT 'frozen user' AS kind, u.username AS name, u.frozen_reason AS extra
FROM users u WHERE u.status = 'frozen'",
    ],
    [
        'type'  => 'Set operations (INTERSECT)',
        'title' => '7b. Set operation — INTERSECT',
        'desc'  => 'Breeds that have BOTH an available pet and an adopted pet.',
        'sql'   => "SELECT b.breed_name FROM breeds b
JOIN pets p1 ON p1.breed_id = b.breed_id AND p1.status = 'available'
INTERSECT
SELECT b.breed_name FROM breeds b
JOIN pets p2 ON p2.breed_id = b.breed_id AND p2.status = 'adopted'",
    ],
    [
        'type'  => 'Set operations (EXCEPT)',
        'title' => '7c. Set operation — EXCEPT',
        'desc'  => 'Breeds that have an available pet but never an adopted pet.',
        'sql'   => "SELECT b.breed_name FROM breeds b
JOIN pets p1 ON p1.breed_id = b.breed_id AND p1.status = 'available'
EXCEPT
SELECT b.breed_name FROM breeds b
JOIN pets p2 ON p2.breed_id = b.breed_id AND p2.status = 'adopted'",
    ],
    [
        'type'  => 'Multi-table join',
        'title' => '8. Multi-table join query (5 tables)',
        'desc'  => 'Complete application trace: applicant, pet, shelter, reviewer.',
        'sql'   => "SELECT a.application_id, u.username AS applicant, p.nickname AS pet,
       s.name AS shelter, a.status, a.submitted_at, r.username AS reviewed_by
FROM adoption_applications a
JOIN users u    ON u.user_id = a.user_id
JOIN pets p     ON p.pet_id = a.pet_id
JOIN shelters s ON s.shelter_id = p.shelter_id
LEFT JOIN users r ON r.user_id = a.reviewed_by
ORDER BY a.application_id",
    ],
    [
        'type'  => 'Division query',
        'title' => '9. Division query',
        'desc'  => 'Volunteers who have cared for EVERY pet in shelter 1 (relational division via double NOT EXISTS).',
        'sql'   => "SELECT v.full_name AS volunteer
FROM volunteers v
WHERE NOT EXISTS (
    SELECT p.pet_id FROM pets p
    WHERE p.shelter_id = 1
      AND NOT EXISTS (
          SELECT 1 FROM pet_volunteer_assignments a
          WHERE a.pet_id = p.pet_id AND a.volunteer_id = v.volunteer_id
      )
)
ORDER BY v.full_name",
    ],
];

function run_query(string $sql): array
{
    $stmt = get_pdo()->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = 'SQL Query Types';
require __DIR__ . '/includes/header.php';
?>
<h2 class="mb-2">The 9 Required SQL Query Types</h2>
<p class="text-muted mb-4">Each category required by the grading rubric is demonstrated below with live results queried from the database.</p>

<?php foreach ($queries as $q):
    try {
        $rows = run_query($q['sql']);
    } catch (Throwable $ex) {
        $rows = [];
        echo '<div class="alert alert-danger">Query failed: ' . e($ex->getMessage()) . '</div>';
    }
?>
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong><?= e($q['title']) ?></strong>
            <span class="badge-soft bg-pending"><?= e($q['type']) ?></span>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-2"><?= e($q['desc']) ?></p>
            <pre class="bg-light p-3 rounded small mb-3" style="white-space:pre-wrap;"><?= e($q['sql']) ?></pre>
            <?php if (!$rows): ?>
                <div class="text-muted small">(no rows returned)</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light"><tr>
                            <?php foreach (array_keys($rows[0]) as $col): ?><th><?= e($col) ?></th><?php endforeach; ?>
                        </tr></thead>
                        <tbody>
                        <?php foreach (array_slice($rows, 0, 30) as $r): ?>
                            <tr><?php foreach ($r as $val): ?><td class="small"><?= e((string)($val ?? 'NULL')) ?></td><?php endforeach; ?></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="small text-muted mt-1"><?= count($rows) ?> row(s)<?= count($rows) > 30 ? ' (showing first 30)' : '' ?></div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

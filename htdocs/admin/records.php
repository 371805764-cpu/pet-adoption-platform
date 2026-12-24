<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

require_once __DIR__ . '/../includes/adoption-directory.php';
$records = adoption_directory();
$carePage = true;
$pageTitle = 'Adoption Records';
require __DIR__ . '/../includes/header.php';
?>
<section class="care">
    <?php care_banner(false); ?>
    <?php care_directory($records, false); ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>

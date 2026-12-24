<?php
require_once __DIR__ . '/pet-photos.php';
function portrait(array $pet): void
{
    $samples = ['Lucky','Mochi','Coco','Max','Snowball','Peanut','Bella','Buddy',
                'Mia','Kiwi','Sky','Daisy','Oreo','Sunny','Shelly','Shadow'];
    $id = (int)$pet['pet_id'];
    if (($samples[$id-1] ?? null) !== $pet['nickname']) {
        $id = ['Dog'=>1,'Cat'=>5,'Rabbit'=>6,'Bird'=>10,'Turtle'=>15][$pet['category_name']] ?? 'paw';
    }
    $art = app_url("assets/art/$id.svg");
    $photo = $pet['photo_url'] ?? '';
    $local = is_pet_upload($photo);
    $valid = filter_var($photo, FILTER_VALIDATE_URL) && parse_url($photo, PHP_URL_SCHEME) === 'https';
    ?>
    <img class="portrait" alt="<?= e($pet['nickname']) ?>" referrerpolicy="no-referrer"
         src="<?= e($local ? app_url($photo) : ($valid ? $photo : $art)) ?>" data-art="<?= e($art) ?>"
         onerror="this.onerror=null;this.src=this.dataset.art">
    <?php
}

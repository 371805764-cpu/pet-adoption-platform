<?php
// Only application-generated paths may be resolved relative to the web root.
function is_pet_upload(?string $path): bool
{
    return preg_match('~\Auploads/pets/[a-f0-9]{32}\.(jpg|png|webp)\z~', $path ?? '') === 1;
}

function save_pet_upload(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Upload failed. Choose a smaller image and try again.');
    }
    $tmp = $file['tmp_name'];
    $info = @getimagesize($tmp);
    $formats = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!$info || !isset($formats[$mime]) || $info['mime'] !== $mime) {
        throw new DomainException('Choose a valid JPG, PNG or WebP image.');
    }
    if (filesize($tmp) > 10 * 1024 * 1024 || $info[0] * $info[1] > 40000000) {
        throw new DomainException('Choose an image up to 10 MB and 40 megapixels.');
    }
    $path = 'uploads/pets/' . bin2hex(random_bytes(16)) . '.' . $formats[$mime];
    $dest = dirname(__DIR__) . '/' . $path;
    $dir = dirname($dest);
    if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
        || !@move_uploaded_file($tmp, $dest)) {
        throw new DomainException('The photo could not be saved. Check the upload directory permissions.');
    }
    return $path;
}

// Run after the change commits. A failed cleanup must not undo a saved pet.
function discard_pet_upload(PDO $db, ?string $path): void
{
    if (!is_pet_upload($path)) return;
    try {
        $used = $db->prepare('SELECT 1 FROM pets WHERE photo_url=? LIMIT 1');
        $used->execute([$path]);
        $file = dirname(__DIR__) . '/' . $path;
        if (!$used->fetchColumn() && is_file($file) && !@unlink($file)) {
            error_log('Could not remove unused PawHome photo: ' . $path);
        }
    } catch (PDOException $e) {
        error_log('Could not check unused PawHome photo: ' . $path);
    }
}

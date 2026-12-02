<?php
/** Pure upload-policy checks; do not replace staff session/CSRF checks. */
function sp_image_upload_validate_metadata(array $file): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return 'Image upload failed.';
    if (!isset($file['size']) || !is_int($file['size']) || $file['size'] < 1 || $file['size'] > 5242880) return 'Image must be 5 MB or smaller.';
    if (!isset($file['tmp_name']) || !is_string($file['tmp_name']) || $file['tmp_name'] === '') return 'Invalid upload.';
    return null;
}
function sp_image_upload_validate_dimensions($dimensions, string $mime): bool {
    if (!is_array($dimensions) || ($dimensions['mime'] ?? null) !== $mime) return false;
    $width = $dimensions[0] ?? null; $height = $dimensions[1] ?? null;
    return is_int($width) && is_int($height) && $width > 0 && $height > 0 && $width <= 10000 && $height <= 10000 && $width * $height <= 40000000;
}
function sp_image_upload_staff_directory(string $email): ?string {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
    // Avoid collisions from different addresses sharing a local-part.
    return '_' . substr(hash('sha256', strtolower($email)), 0, 32);
}

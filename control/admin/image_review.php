<?php
/** Build 51: feature-flagged, administrator-only, read-only report viewer. */
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
if (getenv('SP_IMAGE_REVIEW_ADMIN_PILOT') !== '1') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/staff_only.php';
if (empty($_SESSION['admin']) || (int) $_SESSION['admin'] !== 1) { http_response_code(403); exit('Forbidden'); }
require_once dirname(__DIR__, 2) . '/lib/SubjectsPlus/Control/ImageReviewPolicy.php';
// (escaping uses sp_h() from security.php)
$directory = getenv('SP_IMAGE_REVIEW_PRIVATE_DIR');
$rows = []; $complete = false; $error = null;
try {
    if (!is_string($directory) || $directory === '' || !str_starts_with($directory, '/') || realpath($directory) === false) throw new RuntimeException('Private report directory not configured');
    $webroot = realpath(dirname(__DIR__, 2));
    $real = realpath($directory);
    if ($webroot !== false && ($real === $webroot || str_starts_with($real, $webroot . DIRECTORY_SEPARATOR))) throw new RuntimeException('Reports must be stored outside the application webroot');
    $inventory = sp_review_load($directory, 'image-db-inventory.json');
    $candidates = sp_review_load($directory, 'image-candidates.json');
    $rows = sp_review_rows($inventory, $candidates);
    $complete = ($inventory['complete'] ?? false) === true && empty($inventory['failed_columns']);
} catch (Throwable $e) {
    $error = 'Review reports are unavailable or invalid. See server logs.';
    error_log('SubjectsPlus image review failed: ' . get_class($e));
}
error_log('SubjectsPlus image review access: admin staff_id=' . (int) ($_SESSION['staff_id'] ?? 0) . ' result=' . ($error === null ? 'ok' : 'error'));
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SubjectsPlus image review</title><style' . ( function_exists( 'sp_csp_style_nonce' ) ? sp_csp_style_nonce() : '' ) . '>body{font:16px system-ui,sans-serif;max-width:1100px;margin:2rem auto;padding:0 1rem;color:#17243a}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:.6rem;border-bottom:1px solid #ddd;overflow-wrap:anywhere}th{background:#eef2f7}.warning{border-left:4px solid #a65a00;padding:1rem;background:#fff3d6}</style></head><body><main><h1>Image lifecycle review</h1><p>Administrator-only, read-only report. No files can be deleted, quarantined or restored here.</p>';
if ($error !== null) echo '<p role="alert">'.sp_h($error).'</p>';
else {
    echo '<p class="warning" role="status">'.($complete ? 'Database inventory reports complete, but external and archived references remain unverified.' : 'Incomplete database inventory: do not use these results for cleanup.').'</p>';
    echo '<p>Candidate images: '.count($rows).'</p><table><caption>Image candidates for manual investigation</caption><thead><tr><th scope="col">Path</th><th scope="col">Database reference</th></tr></thead><tbody>';
    foreach ($rows as $path => $found) echo '<tr><td>'.sp_h($path).'</td><td>'.($found ? 'Found' : 'Not found').'</td></tr>';
    echo '</tbody></table>';
}
echo '</main></body></html>';

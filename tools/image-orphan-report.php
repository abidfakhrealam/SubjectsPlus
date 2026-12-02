<?php
/** CLI-only, non-destructive candidate report. Requires a complete, independently verified export. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/SubjectsPlus/Control/ImageLifecycle.php';
if ($argc !== 3 || !is_file($argv[1]) || !is_readable($argv[1]) || !is_dir($argv[2])) {
    fwrite(STDERR, "Usage: php tools/image-orphan-report.php complete-reference-export.txt assets/users\n"); exit(2);
}
$references = file($argv[1], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if ($references === false || count($references) === 0) { fwrite(STDERR, "Empty or unreadable export; refusing report.\n"); exit(2); }
try {
    $candidates = sp_image_lifecycle_report($argv[2], $references, time(), 90);
    echo json_encode(['mode'=>'dry_run_only', 'warning'=>'Candidates are NOT proven orphans. Verify complete database references, backups and all content sources before any manual action.', 'candidates'=>$candidates], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
} catch (Throwable $e) { fwrite(STDERR, "Unable to inspect upload storage.\n"); exit(2); }

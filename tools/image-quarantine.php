<?php
/** CLI only. Explicit manifest; dry-run by default; no automatic candidate selection. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once dirname(__DIR__) . '/lib/SubjectsPlus/Control/ImageQuarantine.php';
function usage(): never { fwrite(STDERR, "Usage: php tools/image-quarantine.php dry-run|quarantine|restore REQUEST.json APP_ROOT PRIVATE_ROOT [--confirm=QUARANTINE|--confirm=RESTORE]\n"); exit(2); }
if ($argc < 5 || $argc > 6) usage();
[$script, $action, $manifest, $appArg, $privateArg] = array_slice($argv, 0, 5);
if (!in_array($action, ['dry-run','quarantine','restore'], true)) usage();
$confirmation = $argv[5] ?? '';
if ($action === 'quarantine' && $confirmation !== '--confirm=QUARANTINE') usage();
if ($action === 'restore' && $confirmation !== '--confirm=RESTORE') usage();
try {
    $app = sp_q_safe_root($appArg); $private = sp_q_safe_root($privateArg);
    if ($private === $app || str_starts_with($private, $app . '/') || str_starts_with($app, $private . '/')) throw new RuntimeException('Storage roots overlap');
    if (is_link($manifest) || !is_file($manifest) || filesize($manifest) > 100000) throw new RuntimeException('Invalid manifest');
    $request = json_decode((string)file_get_contents($manifest), true, 16, JSON_THROW_ON_ERROR);
    $paths = sp_q_manifest($request);
    $vault = $private . '/quarantine';
    if (is_link($vault)) throw new RuntimeException('Unsafe vault');
    if ($action !== 'dry-run' && !is_dir($vault) && !mkdir($vault, 0700)) throw new RuntimeException('Cannot create vault');
    if ($action !== 'dry-run' && !is_dir($vault)) throw new RuntimeException('Vault unavailable');
    $lockPath = $private . '/sp-quarantine.lock';
    if (is_link($lockPath)) throw new RuntimeException('Unsafe lock');
    $lock = $action === 'dry-run' ? null : fopen($lockPath, 'c');
    if ($action !== 'dry-run' && (!$lock || !flock($lock, LOCK_EX))) throw new RuntimeException('Lock failed');
    $auditPath = $private . '/sp-quarantine-audit.jsonl';
    if (is_link($auditPath)) throw new RuntimeException('Unsafe audit');
    $audit = $action === 'dry-run' ? null : fopen($auditPath, 'a');
    if ($action !== 'dry-run' && !$audit) throw new RuntimeException('Audit unavailable');
    foreach ($paths as $relative) {
        $source = sp_q_safe_file($app, $relative, $action !== 'restore');
        $target = $vault . '/' . $relative;
        $from = $action === 'restore' ? $target : $source;
        $to = $action === 'restore' ? $source : $target;
        if ($action === 'restore') {
            $from = sp_q_safe_file($vault, $relative, true);
            sp_q_safe_file($app, $relative, false);
        }
        if (file_exists($to) || is_link($to)) throw new RuntimeException('Destination already exists: ' . $relative);
        if ($action !== 'dry-run') {
            $parent = dirname($to);
            $root = $action === 'restore' ? $app : $vault;
            $tail = substr($parent, strlen($root) + 1);
            $cursor = $root;
            foreach (explode('/', $tail) as $part) {
                $cursor .= '/' . $part;
                if (is_link($cursor)) throw new RuntimeException('Symlink parent');
                if (!is_dir($cursor) && !mkdir($cursor, 0700)) throw new RuntimeException('Cannot create destination');
            }
            $hash = hash_file('sha256', $from);
            if ($hash === false || !rename($from, $to)) throw new RuntimeException('Move failed');
            $entry = ['time'=>gmdate('c'),'action'=>$action,'path'=>$relative,'sha256'=>$hash,'operator'=>get_current_user()];
            fwrite($audit, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"); fflush($audit);
        }
        echo json_encode(['action'=>$action,'path'=>$relative,'status'=>$action === 'dry-run' ? 'would_quarantine' : 'moved'], JSON_UNESCAPED_SLASHES) . "\n";
    }
    if ($audit) fclose($audit);
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
} catch (Throwable $e) { fwrite(STDERR, 'Stopped: ' . $e->getMessage() . "\n"); exit(1); }

<?php
/** Build 50: offline, read-only image-reference review dashboard. CLI ONLY. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if ($argc !== 4 || $argv[1] !== '--render') {
    fwrite(STDERR, "Usage: php tools/image-review-dashboard.php --render inventory.json candidates.json > private-review.html\n"); exit(2);
}
function loadReport(string $path): array {
    if (!is_file($path) || !is_readable($path) || filesize($path) > 20000000) throw new RuntimeException('Missing or oversized report');
    $value = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($value)) throw new RuntimeException('Invalid report');
    return $value;
}
function esc(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
try {
    $inventory = loadReport($argv[2]); $candidates = loadReport($argv[3]);
    if (($inventory['mode'] ?? null) !== 'read_only_inventory' || !isset($inventory['references']) || !is_array($inventory['references'])) throw new RuntimeException('Wrong inventory format');
    if (($candidates['mode'] ?? null) !== 'dry_run_only' || !isset($candidates['candidates']) || !is_array($candidates['candidates'])) throw new RuntimeException('Wrong candidate format');
    if (count($inventory['references']) > 200000 || count($candidates['candidates']) > 200000) throw new RuntimeException('Report exceeds row limit');
    $references = [];
    foreach ($inventory['references'] as $ref) {
        if (!is_string($ref) || !preg_match('~\Aassets/users/_[a-f0-9]{32}/[a-f0-9]{40}\.(?:jpg|png|gif|webp)\z~iD', $ref)) throw new RuntimeException('Unexpected reference path');
        $references[strtolower($ref)] = true;
    }
    $rows = [];
    foreach ($candidates['candidates'] as $candidate) {
        if (!is_array($candidate)) throw new RuntimeException('Invalid candidate entry');
        // Do not assume the lifecycle report schema is a filename string.
        $path = $candidate['path'] ?? $candidate['relative_path'] ?? $candidate['file'] ?? null;
        if (!is_string($path) || strlen($path) > 512) throw new RuntimeException('Candidate path missing');
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $position = strpos($normalized, 'assets/users/');
        if ($position !== false) $normalized = substr($normalized, $position);
        if (!preg_match('~\Aassets/users/_[a-f0-9]{32}/[a-f0-9]{40}\.(?:jpg|png|gif|webp)\z~iD', $normalized)) throw new RuntimeException('Unexpected candidate path');
        $rows[$normalized] = isset($references[strtolower($normalized)]) ? 'Database reference found' : 'No database reference found';
    }
    ksort($rows);
    $complete = ($inventory['complete'] ?? false) === true && empty($inventory['failed_columns']);
    $notice = $complete ? 'Database scan reported complete; external and archived references are NOT covered.' : 'INCOMPLETE DATABASE SCAN: results must not be used for cleanup.';
    $date = gmdate('Y-m-d H:i:s') . ' UTC';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; style-src &#39;unsafe-inline&#39;; base-uri &#39;none&#39;; form-action &#39;none&#39;">';
    echo '<title>Image lifecycle review (read-only)</title><style>body{font:16px system-ui,sans-serif;max-width:1100px;margin:2rem auto;padding:0 1rem;color:#17243a}h1{font-size:1.7rem}.warning{background:#fff3d6;padding:1rem;border-left:4px solid #a65a00}table{width:100%;border-collapse:collapse;margin-top:1rem}th,td{text-align:left;padding:.65rem;border-bottom:1px solid #ddd;overflow-wrap:anywhere}th{background:#eef2f7}caption{text-align:left;font-weight:bold}small{color:#555}</style></head><body>';
    echo '<h1>Image lifecycle review</h1><p><strong>Offline, read-only report.</strong> Generated '.esc($date).'.</p>';
    echo '<p class="warning">'.esc($notice).' No file is approved for deletion or quarantine. No controls in this report can modify files or database records.</p>';
    echo '<p>Database references: '.count($references).' · Candidate rows: '.count($rows).' · Database columns scanned: '.(int)($inventory['columns_scanned'] ?? 0).'</p>';
    echo '<table><caption>Image candidates (manual investigation required)</caption><thead><tr><th scope="col">Path</th><th scope="col">Database match</th></tr></thead><tbody>';
    foreach ($rows as $path=>$status) echo '<tr><td>'.esc($path).'</td><td>'.esc($status).'</td></tr>';
    echo '</tbody></table><p><small>Keep this report private: filenames and database inventory details may be sensitive. No network requests or JavaScript are used.</small></p></body></html>';
} catch (Throwable $e) {
    fwrite(STDERR, 'Dashboard generation refused: '. $e->getMessage() . "\n"); exit(3);
}

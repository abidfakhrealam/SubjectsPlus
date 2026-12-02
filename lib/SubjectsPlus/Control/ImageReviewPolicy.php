<?php
/** Build 51: strict, side-effect-free report input policy. */
function sp_review_load(string $directory, string $name): array {
    if (!in_array($name, ['image-db-inventory.json', 'image-candidates.json'], true)) {
        throw new RuntimeException('Unrecognized report');
    }
    if (!is_dir($directory) || is_link($directory)) throw new RuntimeException('Report storage unavailable');
    $root = realpath($directory);
    $path = $directory . DIRECTORY_SEPARATOR . $name;
    if (is_link($path) || !is_file($path) || !is_readable($path)) throw new RuntimeException('Report unavailable');
    $resolved = realpath($path);
    if ($resolved === false || dirname($resolved) !== $root) throw new RuntimeException('Unsafe report location');
    $size = filesize($path);
    if ($size === false || $size > 20000000) throw new RuntimeException('Report too large');
    $data = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Invalid report');
    return $data;
}
function sp_review_rows(array $inventory, array $candidates): array {
    if (($inventory['mode'] ?? null) !== 'read_only_inventory' || !is_array($inventory['references'] ?? null)) throw new RuntimeException('Invalid inventory');
    if (($candidates['mode'] ?? null) !== 'dry_run_only' || !is_array($candidates['candidates'] ?? null)) throw new RuntimeException('Invalid candidate report');
    if (count($inventory['references']) > 200000 || count($candidates['candidates']) > 200000) throw new RuntimeException('Report row limit exceeded');
    $pattern = '~\Aassets/users/_[a-f0-9]{32}/[a-f0-9]{40}\.(?:jpg|png|gif|webp)\z~iD';
    $refs = [];
    foreach ($inventory['references'] as $ref) {
        if (!is_string($ref) || !preg_match($pattern, $ref)) throw new RuntimeException('Invalid reference path');
        $refs[strtolower($ref)] = true;
    }
    $rows = [];
    foreach ($candidates['candidates'] as $candidate) {
        if (!is_array($candidate)) throw new RuntimeException('Invalid candidate');
        $path = $candidate['path'] ?? $candidate['relative_path'] ?? $candidate['file'] ?? null;
        if (!is_string($path) || strlen($path) > 512) throw new RuntimeException('Invalid candidate path');
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $offset = strpos($normalized, 'assets/users/');
        if ($offset !== false) $normalized = substr($normalized, $offset);
        if (!preg_match($pattern, $normalized)) throw new RuntimeException('Invalid candidate path');
        $rows[$normalized] = isset($refs[strtolower($normalized)]);
    }
    ksort($rows);
    return $rows;
}

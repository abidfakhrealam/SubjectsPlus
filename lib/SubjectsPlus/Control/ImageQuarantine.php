<?php
/** manual, conservative image quarantine. No database mutations. */
function sp_q_path(string $relative): bool {
    return (bool) preg_match('~\Aassets/users/_[a-f0-9]{32}/[a-f0-9]{40}\.(?:jpg|png|gif|webp)\z~D', $relative);
}
function sp_q_safe_root(string $root): string {
    if ($root === '' || $root[0] !== '/' || is_link($root)) throw new RuntimeException('Unsafe root');
    $real = realpath($root);
    if (!$real || !is_dir($real)) throw new RuntimeException('Root missing');
    return $real;
}
function sp_q_safe_file(string $root, string $relative, bool $mustExist): string {
    if (!sp_q_path($relative)) throw new RuntimeException('Invalid image path');
    $parts = explode('/', $relative);
    $cursor = $root;
    foreach (array_slice($parts, 0, -1) as $part) {
        $cursor .= '/' . $part;
        if (is_link($cursor)) throw new RuntimeException('Symlink directory');
        if ($mustExist && !is_dir($cursor)) throw new RuntimeException('Missing directory');
    }
    $file = $root . '/' . $relative;
    if (is_link($file) || ($mustExist && (!is_file($file) || !is_readable($file)))) throw new RuntimeException('Unsafe image');
    if ($mustExist && realpath($file) !== $file) throw new RuntimeException('Unresolved image');
    return $file;
}
function sp_q_manifest(array $input): array {
    if (($input['mode'] ?? null) !== 'manual_quarantine_request' || !is_array($input['paths'] ?? null) || count($input['paths']) > 100) throw new RuntimeException('Invalid request');
    $paths = $input['paths'];
    if (count($paths) === 0) throw new RuntimeException('No paths');
    foreach ($paths as $path) if (!is_string($path) || !sp_q_path($path)) throw new RuntimeException('Invalid path');
    if (count(array_unique($paths)) !== count($paths)) throw new RuntimeException('Duplicate path');
    return $paths;
}

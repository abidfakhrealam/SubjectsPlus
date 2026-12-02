<?php
/** Read-only lifecycle helpers. A missing reference in an export is NOT proof of orphanhood. */
function sp_image_lifecycle_candidate(string $name, int $mtime, int $now, int $minAgeDays = 90): bool {
    if (!preg_match('/\A[a-f0-9]{40}\.(?:jpg|png|gif|webp)\z/D', $name)) return false;
    if ($minAgeDays < 30 || $minAgeDays > 3650 || $mtime <= 0 || $now < $mtime) return false;
    return ($now - $mtime) >= $minAgeDays * 86400;
}
function sp_image_lifecycle_report(string $root, array $referencedUrls, int $now, int $minAgeDays = 90): array {
    if (!is_dir($root) || is_link($root)) throw new InvalidArgumentException('Invalid storage root');
    $references = implode("\n", $referencedUrls);
    $report = [];
    foreach (new DirectoryIterator($root) as $folder) {
        if ($folder->isDot() || $folder->isLink() || !$folder->isDir() || !preg_match('/\A__[a-f0-9]{32}\z/D', $folder->getFilename())) continue;
        foreach (new DirectoryIterator($folder->getPathname()) as $entry) {
            if ($entry->isDot() || $entry->isLink() || !$entry->isFile()) continue;
            $name = $entry->getFilename();
            if (!sp_image_lifecycle_candidate($name, $entry->getMTime(), $now, $minAgeDays)) continue;
            $relative = 'assets/users/' . $folder->getFilename() . '/' . $name;
            // Fail safe on uncertainty: matching a URL in exported content suppresses candidate.
            if (strpos($references, $relative) !== false) continue;
            $report[] = ['relative_path' => $relative, 'size' => $entry->getSize(), 'modified_utc' => gmdate('c', $entry->getMTime()), 'status' => 'review_only'];
        }
    }
    usort($report, static fn($a, $b) => strcmp($a['relative_path'], $b['relative_path']));
    return $report;
}

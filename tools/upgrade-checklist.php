<?php
/** Read-only deployment preflight for SubjectsPlus. CLI only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root = dirname(__DIR__);
$checks = [];
$add = static function(string $name, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['check' => $name, 'status' => $ok ? 'PASS' : 'FAIL', 'detail' => $detail];
};
$add('PHP >= 8.2', PHP_VERSION_ID >= 80200, PHP_VERSION);
foreach (['mbstring','openssl','pdo_mysql'] as $ext) {
    $add('PHP extension '.$ext, extension_loaded($ext));
}
$add('Configuration present', is_file($root.'/control/includes/config.php'), 'Required on existing installations; absent in release archives');
$add('Installer lock', is_file($root.'/control/includes/.installed'), 'Check actual server before deploying');
$add('Migration framework', is_file($root.'/tools/migrations.php'));
$add('Vendor autoloader', is_file($root.'/lib/vendor/autoload.php'));
$add('Web root .htaccess', is_file($root.'/.htaccess'), 'For Apache; Nginx requires equivalent rules');
$add('Security helpers', is_file($root.'/control/includes/security.php'));
$add('Config folder writable', is_writable($root.'/control/includes'), 'Only needed for selected administrative workflows');
foreach ($checks as $c) { echo $c['status'].'  '.$c['check'].($c['detail'] !== '' ? ' — '.$c['detail'] : '').PHP_EOL; }
echo 'READ-ONLY: no database connection, migration, or filesystem changes performed.'.PHP_EOL;
exit(count(array_filter($checks, static fn($c) => $c['status'] === 'FAIL')) > 0 ? 2 : 0);

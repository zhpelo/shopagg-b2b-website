<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$sourceRoot = dirname(__DIR__, 2);
$siteRoot = sys_get_temp_dir() . '/shopagg-core-test-' . bin2hex(random_bytes(8));
mkdir($siteRoot, 0700, true);
$siteRoot = (string)realpath($siteRoot);
symlink($sourceRoot . '/app', $siteRoot . '/app');
define('APP_ROOT', $siteRoot);
define('APP_ENTRY_POINT', true);
define('APP_BASE_PATH', '');
define('APP_VERSION', '1.3.6');
date_default_timezone_set('UTC');
spl_autoload_register(static function (string $class) use ($sourceRoot): void {
    if (!str_starts_with($class, 'App\\')) return;
    $file = $sourceRoot . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
require $sourceRoot . '/app/Helpers/Helpers.php';

$checks = 0;
function check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function expectFailure(callable $operation, string $message): void {
    try { $operation(); } catch (Throwable $e) { check(true, $message); return; }
    throw new RuntimeException($message);
}
function removeTestDirectory(string $directory): void {
    if (is_link($directory) || is_file($directory)) { unlink($directory); return; }
    if (!is_dir($directory)) return;
    foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
        removeTestDirectory($file->getPathname());
    }
    rmdir($directory);
}
register_shutdown_function(static function () use ($siteRoot): void { removeTestDirectory($siteRoot); });

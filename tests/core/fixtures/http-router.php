<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server' || !getenv('SHOPAGG_TEST_ROOT')) { http_response_code(404); exit; }
define('APP_ROOT', getenv('SHOPAGG_TEST_ROOT'));
define('APP_BASE_PATH', '/subdir');
define('APP_ENTRY_POINT', true);
define('APP_VERSION', '1.3.6');
date_default_timezone_set('UTC');
ini_set('display_errors', '0');
$sourceRoot = dirname(__DIR__, 3);
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
// Serve only local assets for optional browser regression tests.
foreach (['/subdir/assets/' => $sourceRoot . '/assets/', '/subdir/uploads/' => APP_ROOT . '/uploads/'] as $prefix => $directory) {
    if (!str_starts_with($path, $prefix)) continue;
    $file = realpath($directory . substr($path, strlen($prefix)));
    if ($file === false || !str_starts_with($file, $directory) || !is_file($file)) { http_response_code(404); return; }
    header('Content-Type: ' . match (pathinfo($file, PATHINFO_EXTENSION)) {
        'js' => 'text/javascript', 'css' => 'text/css', 'woff2' => 'font/woff2', 'woff' => 'font/woff',
        'png' => 'image/png', 'svg' => 'image/svg+xml', default => 'application/octet-stream',
    });
    readfile($file);
    return;
}
spl_autoload_register(static function (string $class) use ($sourceRoot): void {
    if (!str_starts_with($class, 'App\\')) return;
    $file = $sourceRoot . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
require $sourceRoot . '/app/Helpers/Helpers.php';
set_exception_handler(static function (Throwable $e): void {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => $e->getMessage()]);
});
$_SESSION = ['admin_user' => 'fixture', 'admin_user_id' => 1, 'admin_role' => 'admin', 'csrf' => 'fixture-token'];
if (($_SERVER['HTTP_X_TEST_AUTH'] ?? '') === 'anonymous') $_SESSION = ['csrf' => 'fixture-token'];
if (($_SERVER['HTTP_X_TEST_AUTH'] ?? '') === 'staff') {
    $_SESSION['admin_role'] = 'staff';
    $_SESSION['admin_permissions'] = $_SERVER['HTTP_X_TEST_PERMISSIONS'] ?? '';
}
App\Plugins\PluginOperationLock::beginRequest();
App\Core\Database::getInstance();
App\Plugins\PluginRuntime::boot();
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/ready') { echo 'ready'; return; }
if ($path === '/subdir/test/legacy-upload') {
    csrf_check();
    header('Content-Type: application/json');
    echo json_encode(save_uploaded_image($_FILES['image'] ?? []));
    return;
}
if ($path === '/subdir/admin/app-store/plugins/install') require __DIR__ . '/market-client.php';
$router = new App\Core\Router();
require $sourceRoot . '/app/routes.php';
register_routes($router);
$router->run();

<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Plugins\PluginCache;
use App\Plugins\PluginFiles;
use App\Plugins\PluginRegistry;
use App\Plugins\PluginRuntime;

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $checks++;
};

Database::getInstance();
$registry = new PluginRegistry();

// Seed two enabled plugins: one healthy with lazy vendor, one with broken vendor
$healthyDir = PluginFiles::code('lazy-ok');
$brokenDir = PluginFiles::code('lazy-broken');
$fatalDir = PluginFiles::code('fatal-once');
foreach ([$healthyDir . '/vendor', $brokenDir . '/vendor', $fatalDir] as $dir) {
    mkdir($dir, 0755, true);
}

file_put_contents($healthyDir . '/vendor/autoload.php', "<?php\n\$GLOBALS['test_lazy_ok_loaded'] = true;\n");
file_put_contents($brokenDir . '/vendor/autoload.php', "<?php\nthrow new \\RuntimeException('Broken vendor autoload');\n");

$registry->save([
    'id' => 'lazy-ok',
    'name' => 'Lazy OK',
    'vendor' => 'Test',
    'description' => 'Healthy plugin',
    'version' => '1.0.0',
    'events' => [
        'test.lazy' => ['handler' => 'ShopaggTestLazyHandler@handle'],
    ],
], 'private', 'installed');
$registry->setStatus('lazy-ok', 'enabled', '1.0.0');

$registry->save([
    'id' => 'lazy-broken',
    'name' => 'Lazy Broken',
    'vendor' => 'Test',
    'description' => 'Broken vendor plugin',
    'version' => '1.0.0',
    'events' => [
        'test.broken' => ['handler' => 'NonExistent\\Handler@run'],
    ],
], 'private', 'installed');
$registry->setStatus('lazy-broken', 'enabled', '1.0.0');

$registry->save([
    'id' => 'fatal-once',
    'name' => 'Fatal Once',
    'vendor' => 'Test',
    'description' => 'Fatal crash plugin',
    'version' => '1.0.0',
], 'private', 'installed');
$registry->setStatus('fatal-once', 'enabled', '1.0.0');

final class ShopaggTestLazyHandler {
    public static int $calls = 0;
    public function handle(): void {
        self::$calls++;
    }
}

(new PluginCache())->rebuild($registry->enabled());

// 1. Boot must NOT eagerly load plugin vendor/autoload.php
$GLOBALS['test_lazy_ok_loaded'] = false;
PluginRuntime::reset();
$runtime = PluginRuntime::boot();
$check($runtime->isSafeMode() === false, 'Normal boot is not in safe mode');
$check($GLOBALS['test_lazy_ok_loaded'] === false, 'Healthy plugin vendor is NOT loaded eagerly during boot');

// 2. Invocation stack preserves outer plugin across nested calls
PluginRuntime::beginInvocation('plugin-outer');
$check(PluginRuntime::currentPlugin() === 'plugin-outer', 'Outer plugin is active');
PluginRuntime::beginInvocation('plugin-inner');
$check(PluginRuntime::currentPlugin() === 'plugin-inner', 'Inner plugin becomes top of stack');
PluginRuntime::endInvocation();
$check(PluginRuntime::currentPlugin() === 'plugin-outer', 'Popping inner restores outer plugin');
PluginRuntime::endInvocation();
$check(PluginRuntime::currentPlugin() === null, 'Popping outer clears stack');

// 3. Lazy vendor loading works on demand and broken vendor is isolated by EventDispatcher
$runtime->events()->dispatch('test.lazy');
$check($GLOBALS['test_lazy_ok_loaded'] === true && ShopaggTestLazyHandler::$calls === 1, 'Healthy plugin vendor loads lazily on first invocation');

$runtime->events()->dispatch('test.broken');
$brokenRow = $registry->find('lazy-broken');
$check((int)($brokenRow['failure_count'] ?? 0) === 1, 'Broken vendor exception is isolated and recorded as failure');
$check(($brokenRow['status'] ?? '') === 'enabled', 'Normal Throwable does not trip 3-strike breaker on first error');

// 4. Fatal marker trips circuit breaker immediately on the 1st crash
$failDir = APP_ROOT . '/storage/plugin-failures';
mkdir($failDir, 0755, true);
file_put_contents($failDir . '/fatal-once.json', json_encode(['type' => E_ERROR, 'message' => 'Allowed memory size exhausted']));
PluginRuntime::reset();
$runtime = PluginRuntime::boot();
$fatalRow = $registry->find('fatal-once');
$check(($fatalRow['status'] ?? '') === 'error', 'Fatal error disables offending plugin immediately on 1st strike');
$check(!isset($runtime->cache()['plugins']['fatal-once']), 'Disabled fatal plugin is purged from runtime cache');

// 5. Safe Mode via storage/PLUGINS_SAFE_MODE file
file_put_contents(APP_ROOT . '/storage/PLUGINS_SAFE_MODE', '');
PluginRuntime::reset();
$safeFileRuntime = PluginRuntime::boot();
$check($safeFileRuntime->isSafeMode() === true && $safeFileRuntime->safeModeReason() === 'file', 'Safe mode activates via storage/PLUGINS_SAFE_MODE');
$check($safeFileRuntime->cache()['plugins'] === [], 'Safe mode loads zero plugins');
@unlink(APP_ROOT . '/storage/PLUGINS_SAFE_MODE');

// 6. Safe Mode via admin ?safe_mode=1 (blocked for guests, allowed for admin on plugins page)
$_GET['safe_mode'] = '1';
$_SERVER['REQUEST_URI'] = '/admin/app-store/plugins?safe_mode=1';
$_SESSION = [];
PluginRuntime::reset();
$guestRuntime = PluginRuntime::boot();
$check($guestRuntime->isSafeMode() === false, 'Unauthenticated guest cannot activate URL safe mode');

$_SESSION = ['admin_role' => 'admin'];
PluginRuntime::reset();
$adminSafeRuntime = PluginRuntime::boot();
$check($adminSafeRuntime->isSafeMode() === true && $adminSafeRuntime->safeModeReason() === 'admin_query', 'Authenticated admin activates URL safe mode on plugins page');
$check($adminSafeRuntime->cache()['plugins'] === [], 'Admin safe mode isolates all plugins');

unset($_GET['safe_mode']);
$_SESSION = [];
PluginRuntime::reset();

echo "PASS plugin-isolation: {$checks} checks; stack attribution, lazy vendor, 1-strike fatal breaker, safe mode\n";

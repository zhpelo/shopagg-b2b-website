<?php

/**
 * SHOPAGG CMS - Entry Point
 *
 * SHOPAGG（思普艾格）开源的 B2B 外贸官网系统，面向中国工厂与外贸公司。
 *
 * @author    SHOPAGG
 * @link      https://www.shopagg.org/
 * @package   SHOPAGG CMS
 * @copyright Copyright (c) 2024–2026 SHOPAGG. All rights reserved.
 * @license   MIT License
 */

declare(strict_types=1);

// 标记入口点，防止直接访问 app 目录文件
define('APP_ENTRY_POINT', true);
define('APP_VERSION', '1.3.9');
// 应用安全响应头
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// 运行环境
session_start();
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

// 根目录与二级目录（子目录部署）
define('APP_ROOT', rtrim(str_replace('\\', '/', realpath(__DIR__)), '/'));

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$basePath = rtrim(dirname($scriptName), '/');
define('APP_BASE_PATH', ($basePath === '' || $basePath === '/') ? '' : '/' . ltrim($basePath, '/'));

// Debug 模式：支持环境变量 APP_DEBUG 或根目录 .env 文件（APP_DEBUG=true）
$envDebug = getenv('APP_DEBUG');
$debugMode = is_string($envDebug) && in_array(strtolower(trim($envDebug)), ['true', '1', 'on', 'yes'], true);
$envFile = APP_ROOT . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) continue;
        if (stripos($trimmed, 'APP_DEBUG') === 0 && str_contains($trimmed, '=')) {
            $val = strtolower(trim(trim(explode('=', $trimmed, 2)[1] ?? ''), "\"'"));
            $debugMode = in_array($val, ['true', '1', 'on', 'yes'], true);
        }
    }
}
define('APP_DEBUG', $debugMode);

$logDir = APP_ROOT . '/uploads/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/error.log');

if (APP_DEBUG) {
    ini_set('display_errors', '0'); // 统一由 ErrorRenderer 输出格式化调试页，避免破坏响应头
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

require_once APP_ROOT . '/app/Core/ErrorRenderer.php';

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    if (!(error_reporting() & $errno)) return false;
    $label = match ($errno) {
        E_WARNING, E_USER_WARNING => 'Warning',
        E_NOTICE, E_USER_NOTICE   => 'Notice',
        default                    => 'Error',
    };
    error_log("[{$label}] {$errstr} in {$errfile}:{$errline}");
    if ($errno === E_USER_ERROR || $errno === E_RECOVERABLE_ERROR) {
        throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
    }
    return true;
});

set_exception_handler(function (\Throwable $e): void {
    $errorId = \App\Core\ErrorRenderer::generateErrorId();
    error_log("[Exception][{$errorId}] " . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    \App\Core\ErrorRenderer::renderThrowable($e, APP_DEBUG, $errorId);
    exit(1);
});

register_shutdown_function(function (): void {
    $error = error_get_last();
    if ($error === null) {
        return;
    }
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array((int)$error['type'], $fatalTypes, true)) {
        return;
    }
    $errorId = \App\Core\ErrorRenderer::generateErrorId();
    error_log("[Fatal][{$errorId}] " . ($error['message'] ?? 'Fatal error') . ' in ' . ($error['file'] ?? '') . ':' . ($error['line'] ?? 0));
    \App\Core\ErrorRenderer::renderFatal($error, APP_DEBUG, $errorId);
});

// PSR-4 自动加载
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $baseDir = APP_ROOT . '/app/';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) return;
    $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (file_exists($file)) require $file;
});

require APP_ROOT . '/app/Helpers/Helpers.php';

use App\Core\Router;
use App\Core\Database;
use App\Plugins\PluginRuntime;

// 数据库（首次访问时初始化 schema）
\App\Plugins\PluginOperationLock::beginRequest();
Database::getInstance();

// 插件运行时仅加载已编译的 PHP 注册表，不扫描插件目录或解析 Manifest。
$pluginRuntime = PluginRuntime::boot();

// 路由
$router = new Router();
require APP_ROOT . '/app/routes.php';
register_routes($router);
$pluginRuntime->registerRoutes($router);
$pluginRuntime->events()->dispatch('system.booted', ['version' => APP_VERSION]);
$pluginRuntime->events()->dispatch('system.request.started', ['method' => $_SERVER['REQUEST_METHOD'] ?? 'GET', 'uri' => $_SERVER['REQUEST_URI'] ?? '/']);
$router->run();
if (!\App\Plugins\PluginOperationLock::changed()) {
    $pluginRuntime->events()->dispatch('system.response.generated', ['status' => http_response_code()]);
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 统一异常与致命错误渲染器：
 * - APP_DEBUG=true  显示详细错误信息、源码上下文与调用栈；
 * - APP_DEBUG=false 显示友好错误页「程序遇到错误，请联系管理员处理」（HTTP 500，不再跳转 404）。
 */
final class ErrorRenderer
{
    public const PRODUCTION_MESSAGE = '程序遇到错误，请联系管理员处理';

    public static function generateErrorId(): string
    {
        try {
            return 'ERR-' . gmdate('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } catch (\Throwable) {
            return 'ERR-' . gmdate('YmdHis');
        }
    }

    public static function wantsJson(): bool
    {
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        return str_contains($accept, 'application/json')
            || $xhr === 'xmlhttprequest'
            || str_starts_with($uri, '/api/');
    }

    public static function renderThrowable(\Throwable $e, bool $debug, ?string $errorId = null): void
    {
        $errorId = $errorId ?: self::generateErrorId();
        $rawCode = (int)$e->getCode();
        $status = ($rawCode >= 400 && $rawCode < 600) ? $rawCode : 500;

        self::renderPayload([
            'status' => $status,
            'error_id' => $errorId,
            'type' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ], $debug);
    }

    public static function renderFatal(array $error, bool $debug, ?string $errorId = null): void
    {
        $errorId = $errorId ?: self::generateErrorId();
        self::renderPayload([
            'status' => 500,
            'error_id' => $errorId,
            'type' => 'FatalError',
            'message' => (string)($error['message'] ?? 'Fatal error'),
            'file' => (string)($error['file'] ?? ''),
            'line' => (int)($error['line'] ?? 0),
            'trace' => '',
        ], $debug);
    }

    public static function buildHtml(array $payload, bool $debug): string
    {
        $errorId = htmlspecialchars((string)($payload['error_id'] ?? ''), ENT_QUOTES, 'UTF-8');
        $basePath = defined('APP_BASE_PATH') ? (string)APP_BASE_PATH : '';
        $homeUrl = htmlspecialchars(($basePath !== '' ? $basePath : '') . '/', ENT_QUOTES, 'UTF-8');

        if (!$debug) {
            $msg = htmlspecialchars(self::PRODUCTION_MESSAGE, ENT_QUOTES, 'UTF-8');
            return <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>程序遇到错误</title>
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#f8fafc;color:#0f172a;font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
  .card{width:100%;max-width:460px;background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:36px 32px;text-align:center;box-shadow:0 12px 32px rgba(15,23,42,.06)}
  .icon{width:56px;height:56px;margin:0 auto 18px;border-radius:16px;background:#fef2f2;color:#dc2626;display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700}
  h1{margin:0 0 10px;font-size:20px;font-weight:700;color:#0f172a}
  p{margin:0 0 18px;font-size:14px;line-height:1.65;color:#475569}
  .ref{display:inline-block;margin-bottom:24px;padding:5px 12px;border-radius:999px;background:#f1f5f9;color:#64748b;font-size:12px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace}
  .actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
  .btn{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 18px;border-radius:10px;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer;border:1px solid transparent}
  .btn-primary{background:#4f46e5;color:#fff}
  .btn-primary:hover{background:#4338ca}
  .btn-secondary{background:#fff;color:#334155;border-color:#cbd5e1}
  .btn-secondary:hover{background:#f8fafc}
</style>
</head>
<body>
  <div class="card" role="alert">
    <div class="icon" aria-hidden="true">!</div>
    <h1>服务暂时异常</h1>
    <p>{$msg}</p>
    <div class="ref">参考编号：{$errorId}</div>
    <div class="actions">
      <a href="{$homeUrl}" class="btn btn-primary">返回首页</a>
      <button type="button" class="btn btn-secondary" onclick="location.reload()">刷新重试</button>
    </div>
  </div>
</body>
</html>
HTML;
        }

        $type = htmlspecialchars((string)($payload['type'] ?? 'Error'), ENT_QUOTES, 'UTF-8');
        $message = htmlspecialchars((string)($payload['message'] ?? ''), ENT_QUOTES, 'UTF-8');
        $file = htmlspecialchars((string)($payload['file'] ?? ''), ENT_QUOTES, 'UTF-8');
        $line = (int)($payload['line'] ?? 0);
        $trace = htmlspecialchars((string)($payload['trace'] ?? ''), ENT_QUOTES, 'UTF-8');
        $method = htmlspecialchars((string)($_SERVER['REQUEST_METHOD'] ?? 'CLI'), ENT_QUOTES, 'UTF-8');
        $uri = htmlspecialchars((string)($_SERVER['REQUEST_URI'] ?? ''), ENT_QUOTES, 'UTF-8');
        $snippetHtml = self::renderCodeSnippet((string)($payload['file'] ?? ''), $line);
        $traceSection = $trace !== ''
            ? '<div class="section"><div class="section-title">Stack Trace</div><pre class="trace">' . $trace . '</pre></div>'
            : '';

        return <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Debug Error — {$type}</title>
<style>
  *{box-sizing:border-box}
  body{margin:0;padding:28px 16px;background:#0f172a;color:#e2e8f0;font-family:system-ui,-apple-system,sans-serif}
  .wrap{max-width:1000px;margin:0 auto}
  .banner{background:#1e293b;border:1px solid #334155;border-left:4px solid #ef4444;border-radius:14px;padding:24px;margin-bottom:20px}
  .badge{display:inline-block;padding:3px 10px;border-radius:999px;background:rgba(239,68,68,.18);color:#fca5a5;font-size:12px;font-weight:700;margin-bottom:10px}
  h1{margin:0 0 10px;font-size:20px;line-height:1.4;color:#fff;word-break:break-word}
  .meta{font-size:13px;color:#94a3b8;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;word-break:break-all}
  .section{background:#1e293b;border:1px solid #334155;border-radius:14px;overflow:hidden;margin-bottom:20px}
  .section-title{padding:12px 18px;background:#0f172a;border-bottom:1px solid #334155;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#94a3b8}
  .code{margin:0;padding:12px 0;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px;line-height:1.6;overflow-x:auto}
  .code-line{display:flex;padding:0 16px}
  .code-line.is-error{background:rgba(239,68,68,.22);color:#fff}
  .ln{width:48px;flex:0 0 auto;color:#64748b;user-select:none}
  .trace{margin:0;padding:18px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12.5px;line-height:1.65;color:#cbd5e1;overflow-x:auto;white-space:pre-wrap;word-break:break-word}
</style>
</head>
<body>
  <div class="wrap">
    <div class="banner">
      <div class="badge">APP_DEBUG = true · {$type} · {$errorId}</div>
      <h1>{$message}</h1>
      <div class="meta">File: {$file}:{$line}</div>
      <div class="meta" style="margin-top:4px">Request: {$method} {$uri}</div>
    </div>
    {$snippetHtml}
    {$traceSection}
  </div>
</body>
</html>
HTML;
    }

    private static function renderPayload(array $payload, bool $debug): void
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $status = (int)($payload['status'] ?? 500);
        if (!headers_sent()) {
            http_response_code($status);
            if (self::wantsJson()) {
                header('Content-Type: application/json; charset=utf-8');
            } else {
                header('Content-Type: text/html; charset=utf-8');
            }
        }

        if (self::wantsJson()) {
            $body = $debug
                ? [
                    'ok' => false,
                    'error' => (string)$payload['message'],
                    'type' => (string)$payload['type'],
                    'file' => (string)$payload['file'],
                    'line' => (int)$payload['line'],
                    'error_id' => (string)$payload['error_id'],
                ]
                : [
                    'ok' => false,
                    'error' => self::PRODUCTION_MESSAGE,
                    'error_id' => (string)$payload['error_id'],
                ];
            echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        echo self::buildHtml($payload, $debug);
    }

    private static function renderCodeSnippet(string $file, int $errorLine): string
    {
        if ($file === '' || $errorLine <= 0 || !is_file($file) || !is_readable($file)) {
            return '';
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return '';
        }
        $start = max(1, $errorLine - 5);
        $end = min(count($lines), $errorLine + 5);
        $rows = '';
        for ($i = $start; $i <= $end; $i++) {
            $cls = $i === $errorLine ? 'code-line is-error' : 'code-line';
            $code = htmlspecialchars((string)($lines[$i - 1] ?? ''), ENT_QUOTES, 'UTF-8');
            $rows .= '<div class="' . $cls . '"><span class="ln">' . $i . '</span><span>' . ($code !== '' ? $code : ' ') . '</span></div>';
        }
        return '<div class="section"><div class="section-title">Source Context</div><div class="code">' . $rows . '</div></div>';
    }
}

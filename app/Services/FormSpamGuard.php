<?php
declare(strict_types=1);

namespace App\Services;

/**
 * 零依赖前台表单防垃圾保护（蜜罐 + IP 滑动窗口限频）与 CSV 导出安全辅助
 */
final class FormSpamGuard {
    public const HONEYPOT_FIELD = '_hp_website';
    public const DEFAULT_MAX_ATTEMPTS = 5;
    public const DEFAULT_WINDOW_SECONDS = 600;

    /**
     * 自动向所有指向 /inquiry 或 /contact 的 POST 表单注入隐藏蜜罐字段，
     * 无需逐个修改任何主题模板即可为全站主题启用防机器人保护。
     */
    public static function injectHoneypotIntoHtml(string $html): string {
        if ($html === '' || stripos($html, '<form') === false) {
            return $html;
        }

        $honeypotHtml = '<input type="text" name="' . self::HONEYPOT_FIELD . '" value="" tabindex="-1" autocomplete="new-password" aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;">';

        $result = preg_replace_callback(
            '/<form\b[^>]*>[\s\S]*?<\/form>/i',
            static function (array $matches) use ($honeypotHtml): string {
                $formHtml = $matches[0];
                if (stripos($formHtml, self::HONEYPOT_FIELD) !== false) {
                    return $formHtml;
                }
                if (!preg_match('/<form\b([^>]*)>/i', $formHtml, $openMatch)) {
                    return $formHtml;
                }
                $attrs = $openMatch[1];
                if (!preg_match('/\bmethod\s*=\s*["\']?post["\']?/i', $attrs)) {
                    return $formHtml;
                }
                if (!preg_match('/\baction\s*=\s*["\']([^"\']*)["\']/i', $attrs, $actionMatch)) {
                    return $formHtml;
                }
                $actionPath = (string)(parse_url($actionMatch[1], PHP_URL_PATH) ?? '');
                if (!preg_match('#/(inquiry|contact)/?$#i', $actionPath)) {
                    return $formHtml;
                }

                return preg_replace('/<form\b[^>]*>/i', '$0' . $honeypotHtml, $formHtml, 1) ?? $formHtml;
            },
            $html
        );

        return is_string($result) ? $result : $html;
    }

    /**
     * 检查蜜罐字段是否被机器人填写。
     */
    public static function isHoneypotTriggered(array $post): bool {
        return trim((string)($post[self::HONEYPOT_FIELD] ?? '')) !== '';
    }

    /**
     * 安全提取客户端 IP（优先可信的 Cloudflare 头，回退 REMOTE_ADDR）。
     */
    public static function resolveClientIp(array $server): string {
        $candidates = [
            trim((string)($server['HTTP_CF_CONNECTING_IP'] ?? '')),
            trim((string)($server['REMOTE_ADDR'] ?? '')),
        ];
        foreach ($candidates as $ip) {
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }
        return 'unknown';
    }

    /**
     * 基于文件锁的 IP 滑动窗口限频检查并记录本次提交。
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public static function checkAndRecordRateLimit(
        string $scope,
        string $ip,
        int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS,
        int $windowSeconds = self::DEFAULT_WINDOW_SECONDS,
        ?int $now = null,
        ?string $storageDir = null
    ): array {
        $now = $now ?? time();
        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);
        $dir = $storageDir ?? (APP_ROOT . '/storage/cache/rate_limits');

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }

        $safeScope = preg_replace('/[^a-z0-9_-]/i', '_', strtolower($scope)) ?: 'form';
        $file = rtrim($dir, '/') . '/' . $safeScope . '_' . hash('sha256', $ip) . '.json';
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
            }

            rewind($fp);
            $raw = stream_get_contents($fp);
            $timestamps = [];
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $cutoff = $now - $windowSeconds;
                    foreach ($decoded as $ts) {
                        if (is_int($ts) && $ts > $cutoff && $ts <= $now + 60) {
                            $timestamps[] = $ts;
                        }
                    }
                }
            }

            sort($timestamps);

            if (count($timestamps) >= $maxAttempts) {
                $oldest = $timestamps[0];
                $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'retry_after' => $retryAfter,
                ];
            }

            $timestamps[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($timestamps));
            fflush($fp);

            return [
                'allowed' => true,
                'remaining' => max(0, $maxAttempts - count($timestamps)),
                'retry_after' => 0,
            ];
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    /**
     * 防止导出的 CSV 在 Excel 中触发公式注入（= + - @ \t \r）。
     */
    public static function escapeCsvCell(mixed $value): string {
        $text = (string)($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $text;
        }
        return $text;
    }
}

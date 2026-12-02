<?php
declare(strict_types=1);

namespace App\Core;

final class AdminForm {
    public static function returnPath(string $fallback, array $input): string {
        $target = trim((string)($input['return_to'] ?? '')) ?: $fallback;
        $path = AuthManager::normalizePath((string)(parse_url($target, PHP_URL_PATH) ?: ''));
        if ($path !== (parse_url($fallback, PHP_URL_PATH) ?: '') || preg_match('/[\r\n]/', $target)) return $fallback;
        $query = (string)(parse_url($target, PHP_URL_QUERY) ?? '');
        return $path . ($query !== '' ? '?' . $query : '');
    }

    public static function savedPath(string $listPath, string $editPath, int $id, array $input, string $defaultAction = 'return'): string {
        $returnPath = self::returnPath($listPath, $input);
        if (($input['save_action'] ?? $defaultAction) !== 'continue') return $returnPath;
        return $editPath . '?' . http_build_query(['id' => $id, 'return_to' => $returnPath, 'saved' => 1], '', '&', PHP_QUERY_RFC3986);
    }
}

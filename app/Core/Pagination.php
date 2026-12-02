<?php
declare(strict_types=1);

namespace App\Core;

final class Pagination {
    /** Shared page bounds and response shape; empty results still have page 1. */
    public static function metadata(int $total, int $page = 1, int $perPage = 20, int $maxPerPage = 100): array {
        $total = max(0, $total);
        $perPage = max(1, min(max(1, $maxPerPage), $perPage));
        $totalPages = max(1, (int)ceil($total / $perPage));
        return [
            'total' => $total,
            'page' => max(1, min($totalPages, $page)),
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /** The request path already contains the deployment base path. */
    public static function pageUrl(int $page, ?string $requestUri = null): string {
        $parts = parse_url($requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/')) ?: [];
        parse_str($parts['query'] ?? '', $query);
        unset($query['success'], $query['error']);
        $query['page'] = max(1, $page);
        $path = '/' . ltrim($parts['path'] ?? '/', '/');
        return $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}

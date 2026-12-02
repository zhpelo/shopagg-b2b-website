<?php
declare(strict_types=1);

namespace App\Core;

/** Request-local data only; no serialized cache or cross-request invalidation required. */
final class RequestCache {
    private static array $values = [];
    private static ?\WeakMap $databases = null;

    public static function remember(string $group, string $key, callable $load): mixed {
        if (!array_key_exists($key, self::$values[$group] ?? [])) {
            self::$values[$group][$key] = $load();
        }
        return self::$values[$group][$key];
    }

    public static function database(\SQLite3 $db, string $key, callable $load): mixed {
        self::$databases ??= new \WeakMap();
        $values = self::$databases[$db] ?? [];
        if (!array_key_exists($key, $values)) {
            $value = $load();
            $values = self::$databases[$db] ?? [];
            $values[$key] = $value;
            self::$databases[$db] = $values;
        }
        return $values[$key];
    }

    public static function forget(string $group): void {
        unset(self::$values[$group]);
    }

    public static function forgetDatabase(\SQLite3 $db): void {
        if (self::$databases !== null) unset(self::$databases[$db]);
    }

    public static function clear(): void {
        self::$values = [];
        self::$databases = null;
    }
}

<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ThemeMetadata;

final class HomeDataProvider {
    public static function load(string $theme): array {
        $directory = APP_ROOT . '/themes/' . $theme;
        if (!is_file($directory . '/home.php')) $directory = APP_ROOT . '/themes/default';
        $metadata = ThemeMetadata::read($directory . '/style.css');
        // Opt-in themes query visible blocks themselves through the cached helpers.
        if (($metadata['home_data'] ?? '') === 'template') return ['products' => [], 'cases' => []];
        return ['products' => get_products(['limit' => 6]), 'cases' => get_cases(['limit' => 6])];
    }
}

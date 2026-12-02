<?php
declare(strict_types=1);

namespace App\Core;

final class AdminPageRenderer {
    public static function view(string $view, array $data = []): string {
        $viewFile = APP_ROOT . '/app/views/' . $view . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $viewFile;
            return ob_get_contents() ?: '';
        } finally {
            ob_end_clean();
        }
    }

    public static function render(string $title, string $content, bool $showNav = true, ?array $assets = null): void {
        // Legacy plugin callers retain their globals; core pages declare their needs.
        $assets ??= ['editor', 'sortable'];
        require APP_ROOT . '/app/views/admin/layout.php';
    }

    public static function assetsForContent(string $content): array {
        $assets = [];
        if (str_contains($content, 'js-rich-editor')) $assets[] = 'editor';
        if (str_contains($content, 'media-container') || str_contains($content, 'Sortable')) $assets[] = 'sortable';
        return $assets;
    }
}

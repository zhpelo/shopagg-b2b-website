<?php
declare(strict_types=1);
namespace App\Services;

if (PHP_SAPI !== 'cli-server' || !getenv('SHOPAGG_TEST_ROOT')) { http_response_code(404); exit; }

/** Replaces only remote transport; the real controller and installer run unchanged. */
final class AppStoreClient {
    public function __construct(string $base, string $token) {}

    public function downloadResource(int $id, string $domain): array {
        if (($_POST['fixture_mode'] ?? '') === 'denied') return ['ok' => false, 'message' => 'fixture denied'];
        return ['ok' => true, 'data' => [
            'download_url' => 'fixture://package',
            'sha256' => ($_POST['fixture_mode'] ?? '') === 'hash' ? str_repeat('0', 64) : '',
        ]];
    }

    public function downloadFile(string $url, string $target): void {
        $mode = $_POST['fixture_mode'] ?? '';
        if ($mode === 'partial') {
            file_put_contents($target, 'partial download');
            throw new \RuntimeException('fixture interrupted download');
        }
        if ($mode === 'invalid') { file_put_contents($target, 'not a zip'); return; }
        copy(APP_ROOT . '/package.zip', $target);
    }
}

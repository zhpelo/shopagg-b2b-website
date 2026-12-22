<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthManager;
use App\Core\Controller;
use App\Core\ThemeMetadata;
use App\Models\Setting;
use App\Services\AppStoreCatalog;
use App\Services\AppStoreClient;
use App\Services\AppStoreOAuthService;
use App\Services\AppStorePurchaseService;

final class AppStoreController extends Controller {
    private const PAGE_SIZE = 12;

    public function __construct() {
        if (!AuthManager::isAuthenticated()) $this->redirect('/admin/login');
        if (AuthManager::getUserRole() !== 'admin') $this->redirect('/admin');
    }

    public function index(): void {
        $query = trim((string)($_GET['q'] ?? ''));
        $type = in_array($_GET['type'] ?? 'all', ['all', 'plugin', 'theme'], true) ? (string)($_GET['type'] ?? 'all') : 'all';
        $status = in_array($_GET['status'] ?? 'all', ['all', 'available', 'installed', 'update'], true) ? (string)($_GET['status'] ?? 'all') : 'all';
        $price = in_array($_GET['price'] ?? 'all', ['all', 'free', 'paid'], true) ? (string)($_GET['price'] ?? 'all') : 'all';

        $settings = new Setting();
        $client = new AppStoreClient('https://www.shopagg.com/api/shopagg-app-store', $settings->get('app_store_api_token', ''));
        $catalog = (new AppStoreCatalog($client, $settings))->load(($_GET['refresh'] ?? '') === '1');
        $themeResponse = $catalog['themes'];
        $pluginResponse = $catalog['plugins'];
        $items = array_merge(
            $this->normalizeThemes($themeResponse['themes'] ?? []),
            $this->normalizePlugins($pluginResponse['plugins'] ?? [])
        );

        $counts = ['all' => count($items), 'plugin' => 0, 'theme' => 0, 'installed' => 0, 'update' => 0];
        foreach ($items as $item) {
            $counts[$item['type']]++;
            if ($item['installed']) $counts['installed']++;
            if ($item['needs_update']) $counts['update']++;
        }

        $items = array_values(array_filter($items, static function (array $item) use ($query, $type, $status, $price): bool {
            if ($type !== 'all' && $item['type'] !== $type) return false;
            if ($status === 'installed' && !$item['installed']) return false;
            if ($status === 'available' && $item['installed']) return false;
            if ($status === 'update' && !$item['needs_update']) return false;
            if ($price === 'free' && !$item['is_free']) return false;
            if ($price === 'paid' && $item['is_free']) return false;
            if ($query === '') return true;
            $haystack = mb_strtolower(implode(' ', [$item['name'], $item['slug'], $item['vendor'], $item['description'], implode(' ', $item['tags'])]));
            return str_contains($haystack, mb_strtolower($query));
        }));
        usort($items, static fn(array $a, array $b): int =>
            [$a['type'], mb_strtolower($a['name']), $a['id']] <=> [$b['type'], mb_strtolower($b['name']), $b['id']]
        );

        $total = count($items);
        $totalPages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min($requestedPage ?: 1, $totalPages);

        $this->renderAdmin('应用商店', 'admin/app-store/index', [
            'items' => array_slice($items, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            'pagination' => compact('page', 'totalPages', 'total'),
            'counts' => $counts,
            'filters' => compact('query', 'type', 'status', 'price'),
            'hasToken' => $client->hasToken(),
            'catalogStatus' => [
                'source' => $catalog['source'],
                'fetched_at' => $catalog['fetched_at'],
                'notice' => $catalog['notice'],
            ],
            'errors' => array_values(array_filter([
                trim((string)($_GET['error'] ?? '')),
                ($themeResponse['ok'] ?? false) ? '' : '主题：' . ($themeResponse['message'] ?? '暂时无法连接应用商店'),
                ($pluginResponse['ok'] ?? false) ? '' : '插件：' . ($pluginResponse['message'] ?? '暂时无法连接应用商店'),
            ])),
        ]);
    }

    public function oauthStart(): void {
        $settings = new Setting();
        $mode = (string)($_GET['mode'] ?? 'redirect');
        $returnTo = (string)($_GET['return_to'] ?? '/admin/app-store/settings');
        $siteUrl = base_url();
        $siteName = trim((string)$settings->get('site_name', ''));
        if ($siteName === '') {
            $siteName = (string)(parse_url($siteUrl, PHP_URL_HOST) ?: 'SHOPAGG CMS');
        }
        $callbackUrl = rtrim($siteUrl, '/') . '/admin/app-store/oauth/callback';

        $authorizeUrl = AppStoreOAuthService::startAuthorization(
            $mode,
            $returnTo,
            $siteName,
            $siteUrl,
            $callbackUrl
        );

        header('Location: ' . $authorizeUrl);
        exit;
    }

    public function oauthCallback(): void {
        $returnedState = trim((string)($_GET['state'] ?? ''));
        $peek = AppStoreOAuthService::peekModeAndReturnTo($returnedState);
        $mode = $peek['mode'];
        $returnTo = $peek['return_to'];

        $error = trim((string)($_GET['error'] ?? ''));
        if ($error !== '') {
            if ($returnedState !== '' && isset($_SESSION['app_store_oauth'][$returnedState])) {
                unset($_SESSION['app_store_oauth'][$returnedState]);
            }
            $message = $error === 'access_denied' ? '您已取消 SHOPAGG 账户授权。' : ('授权失败：' . $error);
            $this->finishOAuthResponse($mode, false, $message, $returnTo);
            return;
        }

        try {
            $pending = AppStoreOAuthService::consumePendingState(trim((string)($_GET['state'] ?? '')));
            $mode = $pending['mode'];
            $returnTo = $pending['return_to'];

            $code = trim((string)($_GET['code'] ?? ''));
            if ($code === '') {
                throw new \RuntimeException('未收到授权码，请重新发起授权。');
            }

            $client = new AppStoreClient('https://www.shopagg.com/api/shopagg-app-store');
            $exchange = $client->exchangeOAuthCode($code, $pending['code_verifier'], $pending['callback_url']);
            if (empty($exchange['ok'])) {
                throw new \RuntimeException(AppStorePurchaseService::responseMessage($exchange));
            }

            $payload = is_array($exchange['data'] ?? null) ? $exchange['data'] : [];
            $token = trim((string)($payload['token'] ?? ''));
            if ($token === '') {
                throw new \RuntimeException('SHOPAGG 未返回有效的 API Token。');
            }

            $settings = new Setting();
            $settings->set('app_store_api_token', $token);
            AppStorePurchaseService::clearWechatPayState();

            $account = is_array($payload['account'] ?? null) ? $payload['account'] : [];
            $label = trim((string)($account['email'] ?? $account['name'] ?? 'SHOPAGG 账户'));
            $this->finishOAuthResponse($mode, true, '授权成功，当前站点已自动绑定 SHOPAGG 账户：' . $label, $returnTo);
        } catch (\Throwable $e) {
            $this->finishOAuthResponse($mode, false, $e->getMessage(), $returnTo);
        }
    }

    private function finishOAuthResponse(string $mode, bool $ok, string $message, string $returnTo): void {
        $targetPath = AppStorePurchaseService::pathWithMessage($returnTo, $ok ? 'success' : 'error', $message);
        if ($mode !== 'popup') {
            $this->redirect($targetPath);
        }

        $targetUrl = url($targetPath);
        $payloadJson = json_encode([
            'type' => 'shopagg_oauth_result',
            'ok' => $ok,
            'message' => $message,
            'redirect_url' => $targetUrl,
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">';
        echo '<title>' . ($ok ? '授权成功' : '授权未完成') . '</title>';
        echo '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#f8fafc;color:#0f172a;margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px}.box{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;max-width:420px;width:100%;text-align:center;box-shadow:0 16px 40px rgba(15,23,42,.08)}.btn{display:inline-block;margin-top:16px;padding:10px 18px;border-radius:10px;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600;font-size:14px}</style>';
        echo '</head><body><div class="box"><h2>' . ($ok ? '授权成功' : '授权未完成') . '</h2><p>' . h($message) . '</p>';
        echo '<a class="btn" href="' . h($targetUrl) . '">返回网站后台</a></div>';
        echo '<script>(function(){var p=' . $payloadJson . ';try{if(window.opener&&!window.opener.closed){window.opener.postMessage(p,window.location.origin);window.close();return;}}catch(e){}window.location.href=p.redirect_url;})();</script>';
        echo '</body></html>';
        exit;
    }

    public function checkLicense(): void {
        header('Content-Type: application/json; charset=utf-8');
        $resourceId = (int)($_GET['resource_id'] ?? 0);
        if ($resourceId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'status' => 'invalid_resource', 'message' => '无效的资源 ID'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $settings = new Setting();
        $client = new AppStoreClient('https://www.shopagg.com/api/shopagg-app-store', $settings->get('app_store_api_token', ''));
        $access = AppStorePurchaseService::resolveAccess($client, $resourceId, ['license_required' => true], base_url());
        echo json_encode([
            'ok' => true,
            'status' => $access['status'],
            'bound_domain' => $access['bound_domain'] ?? '',
        ], JSON_UNESCAPED_UNICODE);
    }

    public function dismissWechatPay(): void {
        csrf_check();
        $resourceId = (int)($_POST['resource_id'] ?? 0);
        AppStorePurchaseService::clearWechatPayState($resourceId > 0 ? $resourceId : null);
        $returnTo = AppStorePurchaseService::safeReturnPath((string)($_POST['return_to'] ?? ''), '/admin/app-store');
        $this->redirect($returnTo);
    }

    public function legacyPlugins(): void { $this->redirectWithQuery('/admin/app-store/plugins'); }
    public function legacyPluginMarket(): void { $this->redirectWithQuery('/admin/app-store?type=plugin'); }
    public function legacyPluginSettings(): void { $this->redirectWithQuery('/admin/app-store/plugins/settings'); }
    public function legacyThemes(): void { $this->redirectWithQuery('/admin/app-store/themes'); }
    public function legacyThemeUpload(): void { $this->redirectWithQuery('/admin/app-store/themes/upload'); }
    public function legacyThemeDetail(string $id): void { $this->redirectWithQuery('/admin/app-store/themes/' . rawurlencode($id)); }

    private function normalizePlugins(array $resources): array {
        $items = [];
        foreach ($resources as $resource) {
            if (!is_array($resource)) continue;
            $slug = AppStoreCatalog::resourceSlug($resource, 'b2b_plugin');
            $localVersion = AppStoreCatalog::installedPluginVersion($slug);
            $items[] = $this->normalizeResource($resource, 'plugin', [
                'slug' => $slug,
                'installed' => $localVersion !== null,
                'installed_version' => $localVersion ?? '',
                'needs_update' => AppStoreCatalog::updateVersion((string)($resource['version'] ?? ''), $localVersion ?? '') !== null,
                'manage_url' => '/admin/app-store/plugins',
                'detail_url' => '/admin/app-store/plugins/' . (int)($resource['id'] ?? 0),
            ]);
        }
        return $items;
    }

    private function normalizeThemes(array $resources): array {
        $directories = glob(APP_ROOT . '/themes/*', GLOB_ONLYDIR) ?: [];
        $installed = array_fill_keys(array_map('basename', $directories), true);
        $items = [];
        foreach ($resources as $resource) {
            if (!is_array($resource)) continue;
            $id = (int)($resource['id'] ?? 0);
            $slug = AppStoreCatalog::resourceSlug($resource, 'b2b_theme');
            $isInstalled = isset($installed[$slug]);
            $localVersion = $isInstalled ? ThemeMetadata::read(APP_ROOT . '/themes/' . $slug . '/style.css')['version'] : '';
            $items[] = $this->normalizeResource($resource, 'theme', [
                'slug' => $slug,
                'installed' => $isInstalled,
                'installed_version' => $localVersion,
                'needs_update' => AppStoreCatalog::updateVersion((string)($resource['version'] ?? ''), $localVersion) !== null,
                'manage_url' => '/admin/app-store/themes',
                'detail_url' => $id > 0 ? '/admin/app-store/themes/' . $id : '',
            ]);
        }
        return $items;
    }

    private function normalizeResource(array $resource, string $type, array $state): array {
        $isFree = !empty($resource['is_free']) || (float)($resource['price'] ?? 0) <= 0;
        $tags = $resource['tags'] ?? $resource['categories'] ?? [];
        if (is_string($tags)) $tags = preg_split('/\s*,\s*/', $tags) ?: [];
        if (!is_array($tags)) $tags = [];
        return array_merge([
            'id' => (int)($resource['id'] ?? 0),
            'type' => $type,
            'name' => (string)($resource['name'] ?? ($type === 'theme' ? '未命名主题' : '未命名插件')),
            'slug' => (string)($state['slug'] ?? ''),
            'vendor' => (string)($resource['vendor'] ?? $resource['author'] ?? $resource['developer'] ?? 'SHOPAGG'),
            'version' => (string)($resource['version'] ?? ''),
            'description' => trim((string)($resource['description'] ?? $resource['short_description'] ?? '')),
            'image' => (string)($resource['cover_image'] ?? ''),
            'icon' => (string)($resource['icon_image'] ?? $resource['icon_url'] ?? ''),
            'installs_count' => max(0, (int)($resource['installs_count'] ?? 0)),
            'is_free' => $isFree,
            'price_text' => $isFree ? '免费' : (string)($resource['price_formatted'] ?? ('¥' . number_format((float)($resource['price'] ?? 0), 2))),
            'tags' => array_values(array_map(static fn($tag): string => (string)$tag, array_filter($tags, static fn($tag): bool => is_scalar($tag) && (string)$tag !== ''))),
            'installed' => false,
            'installed_version' => '',
            'needs_update' => false,
            'manage_url' => '',
            'detail_url' => '',
        ], $state);
    }

    private function renderAdmin(string $title, string $view, array $data): void {
        $content = \App\Core\AdminPageRenderer::view($view, $data);
        \App\Core\AdminPageRenderer::render($title, $content);
    }

    private function redirectWithQuery(string $path): void {
        $query = $_GET;
        $target = $path . ($query !== [] ? (str_contains($path, '?') ? '&' : '?') . http_build_query($query) : '');
        $this->redirect($target);
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthManager;
use App\Core\Controller;
use App\Core\Database;
use App\Plugins\Jobs\JobRunner;
use App\Plugins\PluginManager;
use App\Plugins\PluginRegistry;
use App\Plugins\PluginRuntime;
use App\Models\Setting;
use App\Services\AppStoreCatalog;
use App\Services\AppStoreClient;
use App\Services\AppStorePurchaseService;
use SQLite3;

final class PluginAdminController extends Controller {
    private PluginManager $manager;
    private PluginRegistry $registry;
    private SQLite3 $db;

    public function __construct() {
        if (!AuthManager::isAuthenticated()) $this->redirect('/admin/login');
        if (AuthManager::getUserRole() !== 'admin') $this->redirect('/admin');
        $this->manager = new PluginManager();
        $this->registry = new PluginRegistry();
        $this->db = Database::getInstance();
        $settings = new Setting();
        if ($settings->get('plugin_cron_token', '') === '') $settings->set('plugin_cron_token', bin2hex(random_bytes(24)));
    }

    public function index(): void {
        $settings = new Setting();
        $directory = null;
        $hasPlugins = (bool)$this->db->querySingle("SELECT EXISTS(SELECT 1 FROM plugins WHERE status <> 'removed')")
            || !empty(glob(APP_ROOT . '/storage/plugins/*/plugin.json'));
        if ($hasPlugins) {
            // 先读取商店目录，避免本地扫描持有插件写锁时等待网络。
            $catalog = new AppStoreCatalog($this->makeAppStoreClient($settings), $settings);
            $directory = $catalog->load(($_GET['refresh'] ?? '') === '1');
        }

        $discovery = $this->manager->discoverLocal();
        $plugins = $this->manager->all();
        $pluginUpdates = [];
        $updateNotice = '';
        if ($plugins !== [] && $directory !== null) {
            $pluginResponse = $directory['plugins'];
            $pluginUpdates = $this->getAppStorePluginUpdates($plugins, $pluginResponse['plugins'] ?? []);
            $updateNotice = ($pluginResponse['ok'] ?? false)
                ? $directory['notice']
                : '暂时无法检查插件更新，请稍后重试。';
        }
        $jobs = [];
        $result = $this->db->query('SELECT * FROM plugin_jobs ORDER BY id DESC LIMIT 50');
        while ($result && ($row = $result->fetchArray(SQLITE3_ASSOC))) $jobs[] = $row;
        $cronToken = $settings->get('plugin_cron_token', '');
        $this->renderAdmin('插件中心', 'admin/plugins/index', [
            'plugins' => $plugins,
            'pluginUpdates' => $pluginUpdates,
            'updateNotice' => $updateNotice,
            'discovery' => $discovery,
            'diagnostics' => $this->manager->diagnostics(),
            'logs' => $this->registry->logs('', 50),
            'jobs' => $jobs,
            'runtimeCache' => PluginRuntime::instance()->cache(),
            'cronUrl' => base_url() . '/plugin-cron?token=' . rawurlencode($cronToken),
        ]);
    }

    public function uploadForm(): void {
        $this->renderAdmin('上传插件', 'admin/plugins/upload', [
            'requiredFiles' => ['plugin.json', 'README.md'],
        ]);
    }

    public function upload(): void {
        csrf_check();
        try {
            $file = $_FILES['plugin_zip'] ?? null;
            if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
                throw new \RuntimeException('请选择有效的插件 ZIP');
            }
            if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'zip') throw new \RuntimeException('仅支持 ZIP 插件包');
            $result = $this->manager->installZip((string)$file['tmp_name']);
            if (!$result['valid']) throw new \RuntimeException(implode('；', array_column($result['errors'], 'message')));
            $this->redirect('/admin/app-store/plugins?success=' . urlencode(($result['updated'] ? '插件已更新：' : '插件已安装：') . $result['manifest']['name']));
        } catch (\Throwable $e) {
            $this->redirect('/admin/app-store/plugins/upload?error=' . urlencode($e->getMessage()));
        }
    }

    public function market(): void {
        $this->redirect('/admin/app-store?type=plugin');
    }

    public function detail(string $id): void {
        $resourceId = (int)$id;
        if ($resourceId <= 0) {
            $this->redirect('/admin/app-store?type=plugin&error=' . urlencode('插件 ID 无效'));
        }

        $client = $this->makeAppStoreClient(new Setting());
        $response = $client->getB2BPlugin($resourceId);
        if (!($response['ok'] ?? false) || !is_array($response['resource'] ?? null)) {
            $this->redirect('/admin/app-store?type=plugin&error=' . urlencode((string)($response['message'] ?? '无法获取插件详情')));
        }

        $plugin = $response['resource'];
        $slug = AppStoreCatalog::resourceSlug($plugin, 'b2b_plugin');
        $localVersion = AppStoreCatalog::installedPluginVersion($slug);
        $siteDomain = base_url();
        $pluginAccess = AppStorePurchaseService::resolveAccess($client, $resourceId, $plugin, $siteDomain);

        $this->renderAdmin('插件详情 - ' . (string)($plugin['name'] ?? 'App Store 插件'), 'admin/plugins/detail', [
            'plugin' => $plugin,
            'installedPlugin' => $localVersion === null ? null : ['installed_version' => $localVersion],
            'needsUpdate' => AppStoreCatalog::updateVersion((string)($plugin['version'] ?? ''), $localVersion ?? '') !== null,
            'hasToken' => $client->hasToken(),
            'pluginAccess' => $pluginAccess,
            'siteDomain' => $siteDomain,
            'maskedToken' => $client->maskedToken(),
            'wechatPay' => AppStorePurchaseService::wechatPayState($resourceId, 'plugin'),
        ]);
    }

    public function purchaseMarket(): void {
        csrf_check();
        $resourceId = (int)($_POST['resource_id'] ?? 0);
        $fallbackReturn = $resourceId > 0 ? '/admin/app-store/plugins/' . $resourceId : '/admin/app-store?type=plugin';
        $returnTo = AppStorePurchaseService::safeReturnPath((string)($_POST['return_to'] ?? ''), $fallbackReturn);
        $paymentMethod = (string)($_POST['payment_method'] ?? 'alipay');

        if ($resourceId <= 0) {
            $this->redirect(AppStorePurchaseService::pathWithMessage($returnTo, 'error', '请选择要购买的 App Store 插件'));
        }

        $client = $this->makeAppStoreClient(new Setting());
        try {
            $result = AppStorePurchaseService::initiatePurchase($client, $resourceId, $paymentMethod, 'plugin', 'B2B 网站插件');
            if ($result['mode'] === 'alipay') {
                AppStorePurchaseService::renderAlipayForm((string)$result['form_html'], $returnTo, '插件');
            }
            $this->redirect(AppStorePurchaseService::pathWithMessage($returnTo, 'success', $result['message']));
        } catch (\RuntimeException $e) {
            $this->redirect(AppStorePurchaseService::pathWithMessage($returnTo, 'error', $e->getMessage()));
        }
    }

    public function installMarket(): void {
        csrf_check();
        $resourceId = (int)($_POST['resource_id'] ?? 0);
        $errorReturn = !empty($_POST['from_detail']) && $resourceId > 0
            ? '/admin/app-store/plugins/' . $resourceId
            : '/admin/app-store?type=plugin';
        $client = $this->makeAppStoreClient(new Setting());
        $directory = APP_ROOT . '/storage/tmp/plugins';
        if (!is_dir($directory)) mkdir($directory, 0755, true);
        $zip = $directory . '/market-' . bin2hex(random_bytes(8)) . '.zip';
        try {
            if ($resourceId <= 0) throw new \RuntimeException('资源 ID 无效');
            $download = $client->downloadResource($resourceId, base_url());
            if (!($download['ok'] ?? false)) throw new \RuntimeException((string)($download['message'] ?? '无法下载插件'));
            $payload = is_array($download['data'] ?? null) ? $download['data'] : [];
            $url = (string)($payload['download_url'] ?? '');
            if ($url === '') throw new \RuntimeException('插件市场未返回下载地址');
            $client->downloadFile($url, $zip);
            $expectedHash = strtolower((string)($payload['sha256'] ?? $payload['resource']['sha256'] ?? ''));
            if ($expectedHash !== '' && (preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1 || !hash_equals($expectedHash, strtolower((string)hash_file('sha256', $zip))))) {
                throw new \RuntimeException('插件包 SHA-256 校验失败');
            }
            $result = $this->manager->installZip($zip, 'app-store');
            if (!$result['valid']) throw new \RuntimeException(implode('；', array_column($result['errors'], 'message')));
            $redirectUrl = '/admin/app-store/plugins?success=' . urlencode(($result['updated'] ? '市场插件已更新：' : '市场插件已安装：') . $result['manifest']['name']);
        } catch (\Throwable $e) {
            $redirectUrl = $errorReturn . (str_contains($errorReturn, '?') ? '&' : '?') . 'error=' . urlencode($e->getMessage());
        } finally {
            if (is_file($zip)) @unlink($zip);
        }
        // redirect() exits PHP; cleanup must finish before sending the response.
        $this->redirect($redirectUrl);
    }

    public function action(): void {
        csrf_check();
        $id = trim((string)($_POST['plugin_id'] ?? ''));
        $action = (string)($_POST['action'] ?? '');
        try {
            match ($action) {
                'enable' => $this->manager->enable($id),
                'disable' => $this->manager->disable($id),
                'remove' => $this->manager->remove($id, false),
                'purge' => $this->manager->remove($id, true),
                'rebuild' => $this->manager->rebuildCache(),
                default => throw new \RuntimeException('未知插件操作'),
            };
            $this->redirect('/admin/app-store/plugins?success=' . urlencode('操作完成'));
        } catch (\Throwable $e) {
            $this->redirect('/admin/app-store/plugins?error=' . urlencode($e->getMessage()));
        }
    }

    public function settings(): void {
        $id = trim((string)($_GET['id'] ?? ''));
        $plugin = $this->registry->find($id);
        if (!$plugin) $this->redirect('/admin/app-store/plugins?error=' . urlencode('插件不存在'));
        $values = [];
        foreach (($plugin['manifest']['settings'] ?? []) as $key => $field) $values[$key] = $this->registry->option($id, (string)$key, $field['default'] ?? null);
        $customSettings = PluginRuntime::instance()->slots()->render('admin.plugin.settings', ['plugin_id' => $id]);
        $this->renderAdmin('插件设置 - ' . $plugin['name'], 'admin/plugins/settings', ['plugin' => $plugin, 'values' => $values, 'customSettings' => $customSettings]);
    }

    public function saveSettings(): void {
        csrf_check();
        $id = trim((string)($_POST['plugin_id'] ?? ''));
        try {
            $this->manager->saveSettings($id, $_POST);
            $this->redirect('/admin/app-store/plugins/settings?id=' . rawurlencode($id) . '&success=' . urlencode('设置已保存'));
        } catch (\Throwable $e) {
            $this->redirect('/admin/app-store/plugins/settings?id=' . rawurlencode($id) . '&error=' . urlencode($e->getMessage()));
        }
    }

    public function runJobs(): void {
        csrf_check();
        $results = (new JobRunner())->runDue(10);
        $this->redirect('/admin/app-store/plugins?success=' . urlencode('已处理 ' . count($results) . ' 个任务分片'));
    }

    public function jobAction(): void {
        csrf_check();
        $jobId = (int)($_POST['job_id'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        try {
            $runner = new JobRunner();
            match ($action) {
                'retry' => $runner->retry($jobId),
                'cancel' => $runner->cancel($jobId),
                default => throw new \RuntimeException('未知任务操作'),
            };
            $this->redirect('/admin/app-store/plugins?success=' . urlencode('任务操作完成'));
        } catch (\Throwable $e) {
            $this->redirect('/admin/app-store/plugins?error=' . urlencode($e->getMessage()));
        }
    }

    private function getAppStorePluginUpdates(array $plugins, array $resources): array {
        $installedById = array_column($plugins, null, 'plugin_id');
        $updates = [];
        foreach ($resources as $resource) {
            if (!is_array($resource) || (int)($resource['id'] ?? 0) <= 0) {
                continue;
            }

            $slug = AppStoreCatalog::resourceSlug($resource, 'b2b_plugin');
            if (!isset($installedById[$slug]) || $installedById[$slug]['status'] === 'removed') {
                continue;
            }
            $localVersion = AppStoreCatalog::installedPluginVersion($slug);
            $version = AppStoreCatalog::updateVersion((string)($resource['version'] ?? ''), $localVersion ?? '');
            if ($version !== null) {
                $updates[$slug] = [
                    'resource_id' => (int)$resource['id'],
                    'installed_version' => $localVersion,
                    'version' => $version,
                ];
            }
        }
        return $updates;
    }

    private function makeAppStoreClient(Setting $settings): AppStoreClient {
        return new AppStoreClient('https://www.shopagg.com/api/shopagg-app-store', $settings->get('app_store_api_token', ''));
    }

    private function renderAdmin(string $title, string $view, array $data): void {
        $content = \App\Core\AdminPageRenderer::view($view, $data);
        \App\Core\AdminPageRenderer::render($title, $content);
    }
}

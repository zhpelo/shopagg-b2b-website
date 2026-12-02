<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Plugins\{PluginRegistry, PluginCache};

$db = Database::getInstance();
$db->enableExceptions(true);
$pluginDir = APP_ROOT . '/storage/plugins/core-observer';
mkdir($pluginDir . '/src', 0755, true);
$manifest = [
    'schema_version' => 1, 'id' => 'core-observer', 'name' => 'Core observer', 'vendor' => 'Fixture',
    'version' => '1.0.0', 'description' => 'Test event ordering',
    'autoload' => ['psr4' => ['CoreFixture\\' => 'src/']],
    'events' => ['media.uploaded' => ['handler' => 'CoreFixture\\Observer@uploaded'], 'product.saved' => ['handler' => 'CoreFixture\\Observer@saved'], 'post.saved' => ['handler' => 'CoreFixture\\Observer@postSaved']],
    'filters' => ['media.upload_result' => ['handler' => 'CoreFixture\\Observer@result']],
];
file_put_contents($pluginDir . '/src/Observer.php', <<<'PHP'
<?php
namespace CoreFixture;
final class Observer {
    public function uploaded(array $event): void {
        file_put_contents(APP_ROOT . $event['path'], 'processed', FILE_APPEND);
        // Reentrant media access from a plugin must not deadlock the upload lock.
        (new \App\Core\MediaManager())->summarize();
        file_put_contents(APP_ROOT . '/events.jsonl', json_encode(['event' => 'media.uploaded', 'data' => $event]) . "\n", FILE_APPEND);
    }
    public function result(array $item): array {
        $item['processing_messages'] = ['fixture processed'];
        return $item;
    }
    public function postSaved(array $event): void {
        file_put_contents(APP_ROOT . '/events.jsonl', json_encode(['event' => 'post.saved', 'data' => $event]) . "\n", FILE_APPEND);
    }
    public function saved(array $event): void {
        $other = new \SQLite3(APP_ROOT . '/storage/site.db', SQLITE3_OPEN_READONLY);
        $visible = $other->querySingle('SELECT title FROM products WHERE id=' . (int)$event['id']);
        $event['committed_title'] = $visible;
        $other->close();
        file_put_contents(APP_ROOT . '/events.jsonl', json_encode(['event' => 'product.saved', 'data' => $event]) . "\n", FILE_APPEND);
    }
}
PHP);
$registry = new PluginRegistry();
$registry->save($manifest);
$registry->setStatus('core-observer', 'enabled', '1.0.0');
(new PluginCache())->rebuild($registry->enabled());

$packageManifest = [
    'schema_version' => 1, 'id' => 'cleanup-fixture', 'name' => 'Cleanup fixture', 'vendor' => 'Fixture',
    'version' => '1.0.0', 'description' => 'Installation cleanup fixture',
    'requires' => ['shopagg' => '>=1.3.0', 'php' => '>=8.1.0'],
    'autoload' => ['psr4' => ['CleanupFixture\\' => 'src/']], 'lifecycle' => 'CleanupFixture\\Plugin',
];
$zip = new ZipArchive();
$zip->open(APP_ROOT . '/package.zip', ZipArchive::CREATE);
$zip->addFromString('plugin.json', json_encode($packageManifest));
$zip->addFromString('README.md', '# Fixture');
$zip->addFromString('src/Plugin.php', '<?php namespace CleanupFixture; final class Plugin implements \\App\\Plugins\\Contracts\\PluginInterface { public function activate(\\App\\Plugins\\PluginContext $c): void {} public function deactivate(\\App\\Plugins\\PluginContext $c): void {} public function uninstall(\\App\\Plugins\\PluginContext $c): void {} }');
$zip->close();

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aJ1sAAAAASUVORK5CYII=');
file_put_contents(APP_ROOT . '/image.png', $png);
file_put_contents(APP_ROOT . '/large.png', $png . str_repeat('x', 6 * 1024 * 1024));
file_put_contents(APP_ROOT . '/oversize.png', $png . str_repeat('x', 11 * 1024 * 1024));
file_put_contents(APP_ROOT . '/invalid.png', '<?php invalid image');
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) throw new RuntimeException('Cannot reserve local test port: ' . $error);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$environment = getenv();
$environment['SHOPAGG_TEST_ROOT'] = APP_ROOT;
$server = proc_open([PHP_BINARY, '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=40M', '-S', $address, __DIR__ . '/fixtures/http-router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', APP_ROOT . '/server.log', 'a'], 2 => ['file', APP_ROOT . '/server.log', 'a']], $pipes, $sourceRoot, $environment);
fclose($pipes[0]);
$base = 'http://' . $address;
function request(string $path, ?array $fields = null, array $headers = []): array {
    global $base;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $headers]);
    if ($fields !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);
    $raw = curl_exec($curl);
    if ($raw === false) throw new RuntimeException(curl_error($curl));
    $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $body = substr($raw, $headerSize);
    // This CLI driver spans many HTTP requests; assertions must observe the next request's state.
    \App\Core\RequestCache::clear();
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => $body, 'json' => json_decode($body, true)];
}
function eventRows(): array {
    if (!is_file(APP_ROOT . '/events.jsonl')) return [];
    return array_map(static fn(string $line): array => json_decode($line, true), file(APP_ROOT . '/events.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
}
try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        try { $ready = request('/ready')['body'] === 'ready'; } catch (Throwable) {}
        if ($ready) break;
        usleep(100000);
    }
    check($ready, 'Local server did not start: ' . file_get_contents(APP_ROOT . '/server.log'));
    $login = request('/subdir/admin/login', null, ['X-Test-Auth: anonymous']);
    check($login['status'] === 200 && !str_contains($login['body'], 'jodit.fat.min') && !str_contains($login['body'], 'Sortable.min.js'), 'Login must omit editing resources');
    check(request('/subdir/admin/media-library', null, ['X-Test-Auth: anonymous'])['status'] === 302, 'Authentication must run before media initialization');
    check(!is_dir(APP_ROOT . '/uploads') && !is_dir(APP_ROOT . '/storage/updates'), 'Login/unauthorized requests must not initialize optional services');
    check(request('/subdir/admin/media-library')['status'] === 200, 'Media library must initialize through the real route');
    $token = ['csrf' => 'fixture-token'];

    foreach (['/subdir/test/legacy-upload', '/subdir/admin/upload-image'] as $endpoint) {
        $response = request($endpoint, $token + ['image' => new CURLFile(APP_ROOT . '/large.png', 'image/png', 'large.png')]);
        check($response['status'] === 200, 'Unified upload failed: ' . $response['body']);
        $path = $endpoint === '/subdir/test/legacy-upload' ? $response['json'][1] : $response['json']['url'];
        check(is_file(APP_ROOT . $path), 'Upload must return an existing public path');
        $stmt = $db->prepare('SELECT size, original_name FROM media_files WHERE public_path=:path');
        $stmt->bindValue(':path', $path);
        $record = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        check($record !== false && $record['size'] === filesize(APP_ROOT . $path) && $record['original_name'] === 'large.png', 'Upload must index post-processor output immediately');
        if ($endpoint === '/subdir/admin/upload-image') check($response['json']['item']['processing_messages'] === ['fixture processed'], 'Upload result filter must survive');
        $rejected = request($endpoint, $token + ['image' => new CURLFile(APP_ROOT . '/oversize.png', 'image/png', 'too-big.png')]);
        check($endpoint === '/subdir/test/legacy-upload' ? $rejected['json'][0] === false : $rejected['status'] === 400, 'Both entry points must reject images over 10MB');
    }
    $events = eventRows();
    check(count($events) === 2, 'Upload event must fire once per successful upload');
    check(array_column(array_column($events, 'data'), 'source') === ['save_uploaded_image', 'media_manager'], 'Existing upload event sources must remain compatible');
    $response = request('/subdir/admin/media/upload', $token + ['response_format' => 'json', 'files[group][0]' => new CURLFile(APP_ROOT . '/image.png', 'image/png', 'nested.png'), 'files[group][1]' => new CURLFile(APP_ROOT . '/invalid.png', 'image/png', 'invalid.png')]);
    check($response['json']['success'] === true && count($response['json']['data']['uploaded']) === 1, 'Nested multipart uploads must retain partial-success behavior');
    check(count($response['json']['data']['messages']) > 1, 'Partial failure must include its error message');
    $response = request('/subdir/admin/media/connector', $token + ['action' => 'fileUpload', 'files[0]' => new CURLFile(APP_ROOT . '/image.png', 'image/png', 'editor.png')]);
    check($response['json']['success'] === true, 'Jodit multipart upload must remain compatible: ' . $response['body']);
    check(request('/subdir/admin/upload-image', ['image' => new CURLFile(APP_ROOT . '/image.png')])['status'] === 400, 'Upload must enforce CSRF');

    $productFields = ['title' => 'HTTP product', 'slug' => 'http-product', 'price_mode' => 'tier', 'price_min[0]' => '1', 'price_max[0]' => '10', 'price_value[0]' => '9'];
    $response = request('/subdir/admin/products/create', $token + $productFields);
    check($response['status'] === 302 && str_contains($response['headers'], 'Location: /subdir/admin/products'), 'Product create redirect must retain base path');
    $id = (int)$db->querySingle("SELECT id FROM products WHERE slug='http-product'");
    $events = eventRows();
    $savedEvents = array_values(array_filter($events, static fn(array $row): bool => $row['event'] === 'product.saved'));
    check(count($savedEvents) === 1 && $savedEvents[0]['data']['committed_title'] === 'HTTP product', 'Saved event must observe committed product data');
    $db->exec("CREATE TRIGGER http_fail_price BEFORE INSERT ON product_prices BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
    $response = request('/subdir/admin/products/edit?id=' . $id, $token + array_replace($productFields, ['title' => 'Should roll back']));
    check($response['status'] === 500 && $db->querySingle('SELECT title FROM products WHERE id=' . $id) === 'HTTP product', 'Controller save must use the atomic service');
    check(count(eventRows()) === count($events), 'Failed transaction must not dispatch product.saved');
    $db->exec('DROP TRIGGER http_fail_price');

    $settings = new App\Models\Setting();
    $settings->setMany(['company_bio' => 'Before', 'company_show_json' => '[]', 'company_certificates_json' => '[]']);
    $db->exec("CREATE TRIGGER http_fail_setting BEFORE INSERT ON settings WHEN NEW.key='company_bio' BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
    $response = request('/subdir/admin/settings-company', $token + ['company_bio' => 'After', 'show_img[0]' => '/uploads/show.png', 'cert_img[0]' => '/uploads/cert.png']);
    check($response['status'] === 500, 'Company settings failure must reach the error handler');
    check($settings->get('company_bio') === 'Before' && $settings->get('company_show_json') === '[]' && $settings->get('company_certificates_json') === '[]', 'Company media and text must roll back together through the controller');
    $db->exec('DROP TRIGGER http_fail_setting');
    $response = request('/subdir/admin/settings-translate', $token + ['translate_enabled' => '1', 'translate_languages[0]' => 'fr']);
    check($response['status'] === 302 && json_decode($settings->get('translate_languages'), true) === ['en', 'fr'], 'Translation normalization and redirect must remain compatible');

    $sliderFields = ['name' => 'HTTP slider', 'slug' => 'http-slider', 'item_image[0]' => '/uploads/before.png'];
    check(request('/subdir/admin/appearance/sliders/create', $token + $sliderFields)['status'] === 302, 'Slider create endpoint must remain compatible');
    $sliders = new App\Models\Slider();
    $sliderId = (int)$db->querySingle("SELECT id FROM sliders WHERE slug='http-slider'");
    $originalItems = $sliders->getItems($sliderId);
    $db->exec("CREATE TRIGGER http_fail_slider BEFORE INSERT ON slider_items BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
    $response = request('/subdir/admin/appearance/sliders/edit?id=' . $sliderId, $token + array_replace($sliderFields, ['name' => 'After']));
    check($response['status'] === 500 && $sliders->getById($sliderId)['name'] === 'HTTP slider' && $sliders->getItems($sliderId) === $originalItems, 'Slider controller must roll back metadata and replaced images');
    $db->exec('DROP TRIGGER http_fail_slider');

    $menus = new App\Models\Menu();
    $menuId = $menus->create(['name' => 'HTTP menu', 'slug' => 'http-menu']);
    $menuItemId = $menus->addItem($menuId, ['title' => 'Before', 'url' => '/']);
    $db->exec("CREATE TRIGGER http_fail_menu BEFORE UPDATE ON menu_items BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
    $response = request('/subdir/admin/appearance/menus/edit?id=' . $menuId, $token + ['name' => 'After', 'slug' => 'http-menu', 'menu_items_json' => json_encode([['id' => $menuItemId, 'title' => 'After', 'url' => '/']])]);
    check($response['status'] === 500 && $menus->getById($menuId)['name'] === 'HTTP menu' && $menus->getItemById($menuItemId)['title'] === 'Before', 'Menu controller must save metadata and items atomically');
    $db->exec('DROP TRIGGER http_fail_menu');

    $response = request('/subdir/admin/products/create', $token + array_replace($productFields, ['title' => 'Legacy upload product', 'slug' => 'legacy-product']) + ['new_images[0]' => new CURLFile(APP_ROOT . '/image.png', 'image/png', 'product-image.png')]);
    check($response['status'] === 302, 'Product form fallback upload must remain compatible');
    $images = json_decode($db->querySingle("SELECT images_json FROM products WHERE slug='legacy-product'"), true);
    $stmt = $db->prepare('SELECT COUNT(*) FROM media_files WHERE public_path=:path');
    $stmt->bindValue(':path', $images[0] ?? '');
    check((int)$stmt->execute()->fetchArray(SQLITE3_NUM)[0] === 1, 'Product fallback upload must maintain the same media index');

    file_put_contents(APP_ROOT . '/uploads/external.png', $png);
    check(request('/subdir/admin/media/reindex', [])['status'] === 400, 'Reindex must require CSRF');
    check(request('/subdir/admin/media/reindex', $token, ['X-Test-Auth: anonymous'])['status'] === 302, 'Reindex must require authentication');
    check(request('/subdir/admin/media/reindex', $token)['status'] === 302, 'Reindex must return to media page');
    check((int)$db->querySingle("SELECT COUNT(*) FROM media_files WHERE public_path='/uploads/external.png'") === 1, 'Reindex endpoint must import external file');
    $page = request('/subdir/admin/media');
    check($page['status'] === 200 && str_contains($page['body'], '同步外部文件'), 'Media page must expose the explicit sync action');

    foreach (['denied', 'partial', 'invalid', 'hash', 'success', 'success'] as $mode) {
        $response = request('/subdir/admin/app-store/plugins/install', $token + ['resource_id' => '1', 'fixture_mode' => $mode, 'from_detail' => '1']);
        check($response['status'] === 302, 'Install must redirect: ' . $response['body']);
        check(str_contains($response['headers'], $mode === 'success' ? '?success=' : '?error='), 'Install result mismatch: ' . $response['headers']);
        check((glob(APP_ROOT . '/storage/tmp/plugins/market-*.zip') ?: []) === [], 'Downloaded archive must be removed before redirect for ' . $mode);
        check((glob(APP_ROOT . '/storage/tmp/plugins/install-*', GLOB_ONLYDIR) ?: []) === [], 'Extraction workspace must be removed for ' . $mode);
    }
    check(is_file(APP_ROOT . '/storage/plugins/cleanup-fixture/plugin.json'), 'Real installer must complete successfully');
    check($registry->find('cleanup-fixture')['status'] === 'installed', 'Installation must preserve the disabled-by-default lifecycle');
    require __DIR__ . '/fixtures/lists-http.php';
    require __DIR__ . '/fixtures/common-http.php';
    echo "PASS HTTP: {$checks} checks; real multipart uploads and install redirects\n";
} finally {
    proc_terminate($server);
    proc_close($server);
}

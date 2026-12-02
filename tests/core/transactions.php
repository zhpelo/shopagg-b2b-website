<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Core\Transaction;
use App\Models\{Product, Setting, Menu, Slider};
use App\Services\ProductService;

$db = Database::getInstance();
// Exercise SQLite's false-return mode as used by the application, not only exceptions.
@$db->enableExceptions(false);
set_error_handler(static function (int $severity, string $message): bool {
    if (str_contains($message, 'injected failure')) return true;
    throw new ErrorException($message, 0, $severity);
});
$products = new Product();
$service = new ProductService($products, $db);
$data = ['title' => 'Before', 'slug' => 'transaction-fixture', 'summary' => '', 'content' => '', 'category_id' => 0, 'price_mode' => 'tier'];
$tier = ['min_qty' => 1, 'max_qty' => 10, 'price' => 12.5];
$id = $service->save($data, [$tier]);
$originalPrices = $products->getPrices($id);
$db->exec("CREATE TRIGGER fail_prices BEFORE INSERT ON product_prices BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
expectFailure(fn() => $service->save(array_replace($data, ['title' => 'After']), [$tier], $id), 'Product save should fail');
check($products->getById($id)['title'] === 'Before', 'Product metadata must roll back');
check($products->getPrices($id) === $originalPrices, 'Existing price IDs and values must survive failure');
expectFailure(fn() => $products->savePrices($id, [$tier]), 'Direct price API should fail');
check($products->getPrices($id) === $originalPrices, 'Direct price API must roll back its delete');
$beforeCount = $db->querySingle('SELECT COUNT(*) FROM products');
expectFailure(fn() => $service->save(array_replace($data, ['slug' => 'failed-create']), [$tier]), 'Create should fail atomically');
check($db->querySingle('SELECT COUNT(*) FROM products') === $beforeCount, 'Failed create must not leave a product');
$db->exec('DROP TRIGGER fail_prices');

$sku = ['sku_name' => 'Blue', 'min_qty' => 1, 'price' => 5, 'sort_order' => 0];
$service->save(array_replace($data, ['price_mode' => 'sku']), [$sku], $id);
$originalSkus = $products->getSkus($id);
$badSku = array_replace($sku, ['id' => 999999]);
expectFailure(fn() => $service->save(array_replace($data, ['title' => 'Bad SKU', 'price_mode' => 'sku']), [$badSku], $id), 'Invalid SKU must fail');
check($products->getById($id)['title'] === 'Before', 'SKU failure must roll back product metadata');
check($products->getSkus($id) === $originalSkus, 'Nested SKU savepoint must restore original rows');
$service->save(array_replace($data, ['price_mode' => 'sku']), [array_replace($sku, ['id' => $originalSkus[0]['id'], 'price' => 8])], $id);
check($products->getSkus($id)[0]['id'] === $originalSkus[0]['id'], 'SKU identity must remain stable');
foreach (['range', 'negotiable'] as $mode) {
    $service->save(array_replace($data, ['price_mode' => $mode, 'price_range_min' => 3, 'price_range_max' => 6]), [], $id);
    check($products->getById($id)['price_mode'] === $mode, 'Price mode must persist');
    check(count($products->getSkus($id)) === 1 && $products->getPrices($id) === $originalPrices, 'Switching modes must preserve inactive pricing data');
}

$settings = new Setting();
$settings->setMany(['audit_a' => 'before', 'audit_b' => 'before']);
$db->exec("CREATE TRIGGER fail_setting BEFORE INSERT ON settings WHEN NEW.key='audit_b' BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
expectFailure(fn() => $settings->setMany(['audit_a' => 'after', 'audit_b' => 'after']), 'Batch settings must fail');
check($settings->get('audit_a') === 'before' && $settings->get('audit_b') === 'before', 'All settings must roll back together');
$db->exec('DROP TRIGGER fail_setting');
Transaction::run($db, function () use ($db, $settings): void {
    $settings->set('outer', 'kept');
    expectFailure(fn() => Transaction::run($db, function () use ($settings): void {
        $settings->set('inner', 'discarded');
        throw new RuntimeException('abort inner');
    }), 'Nested transaction must fail');
    check($settings->get('outer') === 'kept' && $settings->get('inner') === '', 'Only inner work should roll back');
});
expectFailure(fn() => Transaction::run($db, function () use ($settings): void {
    $settings->setMany(['outer_failure' => 'discarded']);
    throw new RuntimeException('abort outer');
}), 'Outer transaction must fail');
check($settings->get('outer_failure') === '', 'Released inner savepoint must still roll back with outer transaction');

$sliders = new Slider();
$sliderData = ['name' => 'Before', 'slug' => 'slider-transaction'];
$sliderId = $sliders->saveWithItems($sliderData, [['image' => '/uploads/before.png']]);
$originalItems = $sliders->getItems($sliderId);
$db->exec("CREATE TRIGGER fail_slider BEFORE INSERT ON slider_items BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
expectFailure(fn() => $sliders->saveWithItems(array_replace($sliderData, ['name' => 'After']), [['image' => '/uploads/after.png']], $sliderId), 'Slider update must fail');
check($sliders->getById($sliderId)['name'] === 'Before' && $sliders->getItems($sliderId) === $originalItems, 'Slider and items must roll back');
$beforeCount = count($sliders->getAll());
expectFailure(fn() => $sliders->saveWithItems(['name' => 'Failed', 'slug' => 'failed-slider'], [['image' => '/uploads/after.png']]), 'Slider create must fail');
check(count($sliders->getAll()) === $beforeCount, 'No orphan slider after failed create');
$db->exec('DROP TRIGGER fail_slider');
$sliders->saveWithItems($sliderData, [], $sliderId);
check($sliders->getItems($sliderId) === [], 'Empty slider submission must still clear items');

$menus = new Menu();
$menuData = ['name' => 'Before', 'slug' => 'menu-transaction'];
$menuId = $menus->create($menuData);
$parentId = $menus->addItem($menuId, ['title' => 'Parent', 'url' => '/']);
$childId = $menus->addItem($menuId, ['title' => 'Child', 'url' => '/child', 'parent_id' => $parentId]);
$originalItems = $menus->getItems($menuId);
$db->exec("CREATE TRIGGER fail_menu BEFORE INSERT ON menu_items BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
expectFailure(fn() => $menus->saveWithItems($menuId, array_replace($menuData, ['name' => 'After']), [
    ['id' => $parentId, 'title' => 'Changed', 'url' => '/', 'children' => [['title' => 'New child', 'url' => '/new']]],
]), 'Nested menu insertion must fail');
check($menus->getById($menuId)['name'] === 'Before' && $menus->getItems($menuId) === $originalItems, 'Menu and nested items must roll back');
$db->exec('DROP TRIGGER fail_menu');
$otherMenu = $menus->create(['name' => 'Other', 'slug' => 'other-menu']);
$otherItem = $menus->addItem($otherMenu, ['title' => 'Other item', 'url' => '/other']);
expectFailure(fn() => $menus->saveWithItems($menuId, $menuData, [['id' => $otherItem, 'title' => 'Invalid', 'url' => '/']]), 'Foreign menu item must be rejected');
check($menus->getItemById($otherItem)['title'] === 'Other item', 'Foreign item must remain untouched');
$menus->saveWithItems($menuId, $menuData, [['id' => $childId, 'title' => 'Moved child', 'url' => '/child']]);
check(count($menus->getItems($menuId)) === 1 && $menus->getItemById($childId)['parent_id'] === 0, 'Moving a child and removing its old parent must preserve the child');
$menus->saveWithItems($menuId, $menuData, null);
check(count($menus->getItems($menuId)) === 1, 'Omitted tree must preserve menu items');
$menus->saveWithItems($menuId, $menuData, []);
check($menus->getItems($menuId) === [], 'Empty tree must clear menu items');
restore_error_handler();
echo "PASS transactions: {$checks} checks\n";

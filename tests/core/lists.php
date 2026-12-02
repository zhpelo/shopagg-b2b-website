<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Controllers\AdminController;
use App\Core\AdminPageRenderer;
use App\Core\Database;
use App\Core\Pagination;
use App\Core\Transaction;
use App\Models\{Category, Inquiry, Menu, Message, PostModel, Product, SiteSearch, Slider};

$_SERVER['REQUEST_URI'] = '/admin/login';
$_SESSION = ['csrf' => 'fixture'];
$controller = new AdminController();
$reflection = new ReflectionObject($controller);
foreach ($reflection->getProperties(ReflectionProperty::IS_PRIVATE) as $property) {
    if (!$property->isStatic()) check($property->getValue($controller) === null, 'Constructor must not initialize ' . $property->getName());
}
check(!is_dir(APP_ROOT . '/storage') && !is_dir(APP_ROOT . '/uploads'), 'Login controller construction must have no filesystem side effects');

$db = Database::getInstance();
$db->enableExceptions(true);
$products = new Product();
$posts = new PostModel();
$categories = new Category();
$messages = new Message();
$inquiries = new Inquiry();
$parent = $categories->create('Parent', 'parent');
$child = $categories->create('Child', 'child', 'product', $parent);
$postCategory = $categories->create('Articles', 'articles', 'post');
$emptyCategory = $categories->create('Empty', 'empty');
Transaction::run($db, function () use ($products, $posts, $messages, $inquiries, $parent, $child, $postCategory): void {
    for ($i = 1; $i <= 65; $i++) {
        $data = ['title' => 'List fixture ' . ($i % 5), 'slug' => 'product-' . $i, 'summary' => 'searchable', 'content' => 'Full content preserved',
            'images_json' => '["/uploads/cover.png"]', 'status' => ['active', 'inactive', 'draft', 'archived'][$i % 4], 'category_id' => $i % 2 ? $parent : $child];
        $id = $products->create($data);
        if ($i % 11 === 0) $products->softDelete($id);
        foreach (['post', 'case', 'page'] as $type) {
            $posts->create(array_replace($data, ['slug' => $type . '-' . $i, 'post_type' => $type, 'category_id' => $postCategory]));
        }
        $messages->create(['name' => 'Contact ' . $i, 'email' => 'fixture@example.test', 'message' => 'Message body']);
        $inquiryId = $inquiries->create(['name' => 'Contact ' . $i, 'email' => 'fixture@example.test', 'product_id' => $id]);
        if ($i % 2) $inquiries->updateStatus($inquiryId, 'quoted');
    }
});

function collectPages(callable $read): array {
    $first = $read(1);
    $items = $first['items'];
    for ($page = 2; $page <= $first['total_pages']; $page++) $items = array_merge($items, $read($page)['items']);
    check(count($items) === $first['total'], 'Page totals must match the number of rows');
    check(count(array_unique(array_column($items, 'id'))) === count($items), 'Pages must not overlap');
    return $items;
}
foreach (['latest', 'oldest', 'title_asc', 'title_desc', 'updated_desc', 'updated_asc', 'status_asc', 'category_asc', 'deleted_desc', 'invalid'] as $sort) {
    $filters = ['sort' => $sort];
    check(collectPages(fn($page) => $products->getAdminPage($filters, $page, 7)) === $products->getAdminList($filters), 'Product sort must be stable and compatible: ' . $sort);
}
foreach ([['trash' => true], ['status' => 'inactive'], ['status' => 'draft'], ['q' => 'fixture 2', 'category_id' => $child], ['q' => "' OR 1=1 --"]] as $filters) {
    check(collectPages(fn($page) => $products->getAdminPage($filters, $page, 3)) === $products->getAdminList($filters), 'Filtered page query must match legacy query');
}
check(collectPages(fn($page) => $products->getPage($page, 3, true)) === $products->getList(0, true), 'Public product pagination must exclude hidden/deleted records and preserve cover/content');
check(collectPages(fn($page) => $products->getPage($page, 3, true, $parent, true)) === $products->getByCategory($parent, 0, true), 'Descendant-category pagination must preserve existing semantics');
check(collectPages(fn($page) => $products->getPage($page, 3, true, $parent)) === $products->getByCategory($parent), 'Direct-category pagination must exclude descendants');
$all = $products->getAdminList();
$last = $products->getAdminPage([], PHP_INT_MAX, 20);
check($last['page'] === $last['total_pages'] && $last['items'] === array_slice($all, ($last['page'] - 1) * 20), 'Out-of-range pages must clamp before calculating offset');
check($products->getAdminPage([], -9, 0)['per_page'] === 1, 'Invalid page size must clamp to one');
check($products->getAdminPage([], 1, PHP_INT_MAX)['per_page'] === 100, 'Admin page size must be bounded');
$empty = $products->getAdminPage(['q' => 'does-not-exist'], PHP_INT_MAX);
check($empty === ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 20, 'total_pages' => 1], 'Empty pages must retain the shared response shape');
$selector = $products->searchForSelector(['trash' => true, 'page' => PHP_INT_MAX, 'per_page' => 999]);
check($selector['items'] === $products->getList(0, true) && $selector['per_page'] === 60, 'Selector must preserve active-only default and 60-row limit');
foreach (['post', 'case', 'page', 'invalid'] as $type) {
    check(collectPages(fn($page) => $posts->getPage($page, 9, false, $type)) === $posts->getList(0, false, $type), 'Content types must remain isolated: ' . $type);
    check(collectPages(fn($page) => $posts->getPage($page, 3, true, $type, $postCategory)) === $posts->getByCategory($postCategory, 0, $type), 'Public content categories must remain active only');
}
check(collectPages(fn($page) => $messages->getPage($page, 11)) === $messages->getAll(), 'Message bodies and list order must be preserved');
foreach (['', 'pending', 'quoted', 'missing'] as $status) {
    check(collectPages(fn($page) => $inquiries->getPage(['status' => $status], $page, 11)) === $inquiries->getList(['status' => $status]), 'Inquiry filters and product titles must be preserved');
}
$counts = $categories->getItemCounts('product');
foreach ([$parent, $child, $emptyCategory] as $id) check(($counts[$id] ?? 0) === $categories->countItems($id), 'Bulk category counts must preserve direct/all-status semantics');
check($categories->getItemCounts('post')[$postCategory] === $categories->countItems($postCategory, 'post'), 'Post category counts must preserve all content types');

// Instrument the database boundary to verify that lists/counts do bounded work.
class CountingDatabase extends SQLite3 {
    public array $queries = [];
    public function prepare(string $query): SQLite3Stmt|false { $this->queries[] = $query; return parent::prepare($query); }
    public function query(string $query): SQLite3Result|false { $this->queries[] = $query; return parent::query($query); }
}
$counter = new CountingDatabase(APP_ROOT . '/storage/site.db');
function useCounter(object $model, CountingDatabase $db): void {
    (new ReflectionProperty($model, 'db'))->setValue($model, $db);
    $db->queries = [];
}
foreach ([$products, $posts, $inquiries, $messages] as $model) {
    useCounter($model, $counter);
    $page = match (true) {
        $model instanceof Product => $model->getAdminPage([], 2, 5),
        $model instanceof Inquiry => $model->getPage([], 2, 5),
        default => $model->getPage(2, 5),
    };
    check(count($counter->queries) === 2 && count($page['items']) === 5 && str_contains($counter->queries[1], 'LIMIT :_page_limit OFFSET :_page_offset'), 'Each page must use one count and one bounded SELECT');
}
useCounter($categories, $counter);
$categories->getItemCounts();
check(count($counter->queries) === 1, 'Category counts must use one grouped query');
foreach ([new Menu(), new Slider()] as $model) {
    for ($i = 1; $i <= 35; $i++) {
        $id = $model->create(['name' => 'Fixture ' . $i, 'slug' => 'fixture-' . $i]);
        if ($i % 2) {
            $model->addItem($id, ['title' => 'Active', 'url' => '/', 'image' => '/uploads/cover.png', 'status' => 'active']);
            $model->addItem($id, ['title' => 'Hidden', 'url' => '/', 'image' => '/uploads/cover.png', 'status' => 'inactive']);
        }
    }
    $legacy = $model->getAll();
    $expected = [];
    foreach ($legacy as $item) $expected[] = $item + ['item_count' => count($model->getItems((int)$item['id']))];
    useCounter($model, $counter);
    check($model->getAllWithItemCounts() === $expected, 'Menu/slider counts must include zero and exclude inactive children');
    check(count($counter->queries) === 1, 'Menu/slider list counts must use one query regardless of list length');
}
$search = (new SiteSearch())->search('List fixture', 'post', PHP_INT_MAX, 999);
check($search['page'] === $search['total_pages'] && $search['per_page'] === 48, 'Search must preserve its 48-row cap and out-of-range handling');
check(Pagination::pageUrl(3, '/subdir/admin/products?q=steel+parts&status=active&category_id=7&sort=oldest&per_page=5&page=2&success=saved') === '/subdir/admin/products?q=steel%20parts&status=active&category_id=7&sort=oldest&per_page=5&page=3', 'Page links must preserve filters/base path and remove one-time notices');
check(str_starts_with(Pagination::pageUrl(2, '//example.test/path'), '/path?'), 'Page links must remain same-origin paths');

$_SESSION = ['admin_user' => 'fixture', 'admin_user_id' => 1, 'admin_role' => 'admin', 'csrf' => 'fixture'];
$_SERVER['REQUEST_URI'] = '/admin/products';
$_GET = [];
ob_start();
$controller->productList();
$html = ob_get_clean();
check(str_contains($html, 'data-pagination') && !str_contains($html, 'jodit.fat.min') && !str_contains($html, 'Sortable.min.js'), 'Plain list pages must have navigation without editor/drag assets');
check($reflection->getProperty('mediaManager')->getValue($controller) === null && $reflection->getProperty('updater')->getValue($controller) === null, 'List actions must not instantiate unrelated services');
check(!is_dir(APP_ROOT . '/uploads') && !is_dir(APP_ROOT . '/storage/updates') && !is_dir(APP_ROOT . '/storage/backups'), 'Ordinary list reads must not create media/update directories');
foreach (['productModel', 'mediaManager', 'updater'] as $name) {
    $getter = $reflection->getMethod($name);
    check($getter->invoke($controller) === $getter->invoke($controller), 'Lazy service must be created once: ' . $name);
}
check(is_dir(APP_ROOT . '/uploads') && is_dir(APP_ROOT . '/storage/updates') && is_dir(APP_ROOT . '/storage/backups'), 'Optional services must still initialize their directories when requested');
ob_start();
AdminPageRenderer::render('Legacy plugin', '<p>Plugin UI</p>', false);
$html = ob_get_clean();
check(str_contains($html, 'jodit.fat.min.js') && str_contains($html, 'Sortable.min.js'), 'Three-argument plugin renderer calls must retain vendor globals');
echo "PASS lists: {$checks} checks; page queries=2, grouped counts=1\n";

<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Core\{AdminForm, AdminPageRenderer, Database, RequestCache, Transaction, Tree};
use App\Models\{Category, Menu, PostModel, Product, Setting, Slider};
use App\Services\HomeDataProvider;

class ReadCountingDatabase extends SQLite3 {
    public array $reads = [];
    public function prepare(string $query): SQLite3Stmt|false {
        if (preg_match('/^\s*SELECT/i', $query)) $this->reads[] = $query;
        return parent::prepare($query);
    }
}
$original = Database::getInstance();
$db = new ReadCountingDatabase(APP_ROOT . '/storage/site.db');
$db->enableExceptions(true);
(new ReflectionProperty(Database::class, 'instance'))->setValue(null, $db);
$settings = new Setting();
$settings->setMany(['theme' => 'alpha', 'head_code' => 'old-head', 'footer_code' => 'old-footer']);
$db->reads = [];
check($settings->get('head_code') === 'old-head' && get_head_code() === 'old-head' && get_footer_code() === 'old-footer', 'Settings and code helpers share values');
check(_get_current_theme() === 'alpha' && str_ends_with(get_stylesheet_directory(), '/alpha') && str_ends_with(get_stylesheet_directory_uri(), '/alpha'), 'Theme helpers must agree');
check(count($db->reads) === 1, 'All settings consumers must use one query per request');
check($settings->get('missing', 'first') === 'first' && $settings->get('missing', 'second') === 'second', 'Cached missing keys must respect each caller default');
$settings->set('head_code', 'new-head');
check(get_head_code() === 'new-head', 'Setting writes must invalidate helper caches');
expectFailure(function () use ($db, $settings): void {
    Transaction::run($db, function () use ($settings): void {
        $settings->set('head_code', 'rolled-back');
        check(get_head_code() === 'rolled-back', 'Reads inside a transaction must see its writes');
        throw new RuntimeException('rollback fixture');
    });
}, 'Rollback fixture must fail');
check(get_head_code() === 'new-head', 'Rolled-back values must not remain cached');
Transaction::run($db, function () use ($db, $settings): void {
    $settings->set('head_code', 'outer');
    expectFailure(fn() => Transaction::run($db, function () use ($settings): void {
        $settings->set('head_code', 'inner');
        get_head_code();
        throw new RuntimeException('nested rollback');
    }), 'Inner savepoint must roll back');
    check(get_head_code() === 'outer', 'Nested rollback must reveal the outer value');
});
check(get_head_code() === 'outer', 'Committed settings must remain visible');
$other = new SQLite3(':memory:');
$other->exec('CREATE TABLE settings(key TEXT PRIMARY KEY, value TEXT); INSERT INTO settings VALUES (\'head_code\', \'other\')');
$otherSettings = new Setting();
(new ReflectionProperty($otherSettings, 'db'))->setValue($otherSettings, $other);
check($otherSettings->get('head_code') === 'other' && get_head_code() === 'outer', 'Caches must be isolated by connection');

foreach (['alpha', 'beta'] as $theme) {
    mkdir(APP_ROOT . '/themes/' . $theme, 0700, true);
    file_put_contents(APP_ROOT . '/themes/' . $theme . '/blocks.php', '<?php $GLOBALS["definitions_read"] = ($GLOBALS["definitions_read"] ?? 0) + 1; return ["hero"=>["fields"=>["title"=>["default"=>"' . $theme . '"],"flag"=>["default"=>"yes"]]]];');
}
check(block('hero', 'title') === 'alpha' && block_all('hero')['title'] === 'alpha', 'Field and full-block helpers must share defaults');
check($GLOBALS['definitions_read'] === 1, 'Block definitions must load once across readers');
check(save_user_block_values('alpha', ['hero' => ['title' => 'Override', 'flag' => '0']]), 'Block write must succeed');
check(block('hero', 'title') === 'Override' && block_all('hero')['flag'] === '0', 'Block writes must invalidate both readers and preserve zero values');
save_user_block_values('alpha', ['hero' => ['title' => '']]);
check(block('hero', 'title') === 'alpha', 'Empty overrides still fall back to theme defaults');
$settings->set('theme', 'beta');
check(block('hero', 'title') === 'beta' && str_ends_with(get_stylesheet_directory(), '/beta'), 'Theme switches must invalidate current-theme dependent values');
$settings->set('theme', 'alpha');
check(block_all('hero')['title'] === 'alpha', 'Switching back must not use the other theme\'s block cache');

$product = new Product();
$post = new PostModel();
$data = ['title' => 'Cached', 'slug' => 'cached', 'summary' => 'Body', 'content' => 'Full text', 'status' => 'active', 'category_id' => 0];
$id = $product->create($data);
$caseId = $post->create($data + ['post_type' => 'case']);
$db->reads = [];
$first = get_products(['limit' => 6]);
check($first === get_products(['limit' => '6', 'status' => 'active']) && count($db->reads) === 1, 'Equivalent product helper arguments must share one query');
$first[0]['title'] = 'Local change';
check(get_products(['limit' => 6])[0]['title'] === 'Cached', 'Caller mutations must not change cached values');
$product->update($id, array_replace($data, ['title' => 'Updated']));
check(get_products(['limit' => 6])[0]['title'] === 'Updated', 'Legacy model writes must invalidate theme queries');
$db->reads = [];
check(get_cases(['limit' => 6]) === get_posts(['limit' => 6, 'type' => 'case']) && count($db->reads) === 1, 'Cases and post helpers share normalized queries');
$post->update($caseId, array_replace($data, ['title' => 'New case']), 'case');
check(get_cases()[0]['title'] === 'New case', 'Content writes must invalidate cached case data');
$product->softDelete($id);
check(get_products() === [] && get_products_by_ids([$id]) === [], 'Deletion must remove records from cached public queries');
$product->restore($id);
check(count(get_products_by_ids((string)$id)) === 1, 'Restoration must invalidate selected-ID queries');

$nodes = [
    ['id' => 2, 'parent_id' => 1, 'name' => 'Child'], ['id' => 1, 'parent_id' => 0, 'name' => 'First'],
    ['id' => 4, 'parent_id' => 0, 'name' => 'Second'], ['id' => 3, 'parent_id' => 2, 'name' => 'Grandchild'],
    ['id' => 5, 'parent_id' => 99, 'name' => 'Orphan'],
];
$tree = Tree::build($nodes, 0, true, true);
check(array_column($tree, 'id') === [1, 4] && $tree[0]['children'][0]['children'][0]['level'] === 2, 'Tree grouping preserves sibling order, depth and reachable nodes');
check($tree[1]['children'] === [] && !isset(Tree::build($nodes)[1]['children']), 'Tree must preserve caller-specific leaf shape');
$cycle = Tree::build([['id' => 1, 'parent_id' => 2], ['id' => 2, 'parent_id' => 1]], 1);
check(count($cycle) === 1 && count($cycle[0]['children']) === 1 && !isset($cycle[0]['children'][0]['children']), 'Malformed cycles must terminate');
$category = new Category();
$parent = $category->create('Parent', 'parent');
$child = $category->create('Child', 'child', 'product', $parent);
check($category->getFlatTree()[1]['display_name'] === '── Child', 'Legacy flattened category names remain unchanged');

$product->update($id, array_replace($data, ['category_id' => $child]));
check(get_products_by_ids([$id])[0]['category_name'] === 'Child', 'Selected product helpers include category data');
$category->update($child, 'Renamed child', 'renamed-child', $parent);
check(get_products_by_ids([$id])[0]['category_name'] === 'Renamed child', 'Category renames must invalidate joined product data');
$postCategory = $category->create('Article category', 'article-category', 'post');
$post->update($caseId, array_replace($data, ['category_id' => $postCategory]), 'case');
get_cases();
$category->update($postCategory, 'Renamed article category', 'renamed-article-category');
check(get_cases()[0]['category_name'] === 'Renamed article category', 'Category renames must invalidate joined content data');
$category->delete($child);
$category->delete($postCategory);
check(get_products_by_ids([$id])[0]['category_id'] === 0 && get_cases()[0]['category_id'] === 0, 'Deleting categories must invalidate cleared product/content relations');

$menus = new Menu();
$menuId = $menus->createWithItems(['name' => 'Together', 'slug' => 'together'], [
    ['id' => -1, 'title' => 'Parent', 'url' => '/', 'children' => [['id' => -2, 'title' => 'Child', 'url' => '/child']]],
]);
$menu = $menus->getWithItems($menuId);
check($menu['items'][0]['children'][0]['title'] === 'Child', 'New menus must save metadata and nested items together');
$before = count($menus->getAll());
$db->exec("CREATE TRIGGER fail_menu_insert BEFORE INSERT ON menu_items WHEN NEW.title='Fail' BEGIN SELECT RAISE(ABORT, 'injected'); END");
expectFailure(fn() => $menus->createWithItems(['name' => 'Rollback', 'slug' => 'rollback'], [['title' => 'Saved first', 'url' => '/'], ['title' => 'Fail', 'url' => '/']]), 'Menu child failure must propagate');
check(count($menus->getAll()) === $before && (int)$db->querySingle("SELECT COUNT(*) FROM menu_items WHERE title='Saved first'") === 0, 'New menu transaction must roll back parent and previous children');
$db->exec('DROP TRIGGER fail_menu_insert');

require $sourceRoot . '/themes/default/functions.php';
check(get_menu_items('together')[0]['title'] === 'Parent', 'Legacy menu helper still formats trees');
$itemId = (int)$menu['items'][0]['id'];
$menus->updateItem($itemId, ['title' => 'Changed', 'url' => '/']);
check(get_menu_items('together')[0]['title'] === 'Changed', 'Menu helper caches invalidate after item writes');
$sliders = new Slider();
$sliderId = $sliders->create(['name' => 'Slider', 'slug' => 'test-slider']);
$slideId = $sliders->addItem($sliderId, ['image' => '/one.png', 'title' => 'One']);
check(get_carousel_products(3, 'test-slider')[0]['image'] === '/one.png', 'Carousel uses the existing slider adapter');
$sliders->updateItem($slideId, ['image' => '/two.png', 'title' => 'Two']);
check(get_carousel_products(3, 'test-slider')[0]['image'] === '/two.png', 'Carousel and slider helper caches invalidate together');

file_put_contents(APP_ROOT . '/themes/alpha/home.php', '');
file_put_contents(APP_ROOT . '/themes/alpha/style.css', '/* Theme Name: Old */');
$legacy = HomeDataProvider::load('alpha');
check(count($legacy['products']) === 1 && count($legacy['cases']) === 1 && isset($legacy['products'][0]['url']), 'Old home templates retain legacy product/case data');
file_put_contents(APP_ROOT . '/themes/alpha/style.css', "/* Theme Name: New\nHome Data: template\n*/");
$db->reads = [];
check(HomeDataProvider::load('alpha') === ['products' => [], 'cases' => []] && $db->reads === [], 'Opt-in home templates must not incur unused prefetch queries');

symlink($sourceRoot . '/themes/default', APP_ROOT . '/themes/default');
$settings->set('theme', 'default');
save_user_block_values('default', array_fill_keys(['home_featured', 'home_cases', 'home_articles', 'home_hero'], ['is_visible' => 'no']));
$db->reads = [];
$homeData = HomeDataProvider::load('default');
ob_start();
$site = [];
include $sourceRoot . '/themes/default/home.php';
ob_end_clean();
check(!array_filter($db->reads, static fn(string $query): bool => preg_match('/FROM (products|posts)\b/i', $query) === 1), 'Hidden default-home data blocks must not query products or posts');
check(AdminForm::returnPath('/admin/products', ['return_to' => '/admin/products?q=a&page=3']) === '/admin/products?q=a&page=3', 'Return path retains list context');
check(AdminForm::returnPath('/admin/products', ['return_to' => '/admin/posts']) === '/admin/products', 'Return path stays within the correct list');
check(AdminForm::savedPath('/admin/products', '/admin/products/edit', 42, []) === '/admin/products', 'Legacy saves retain default redirect');
check(str_starts_with(AdminForm::savedPath('/admin/products', '/admin/products/edit', 42, ['save_action' => 'continue']), '/admin/products/edit?id=42&return_to='), 'Continue action keeps edit ID and list return path');
$level = ob_get_level();
set_error_handler(static function (int $severity, string $message): never { throw new ErrorException($message, 0, $severity); });
try { expectFailure(fn() => AdminPageRenderer::view('missing-fixture'), 'Missing views must fail'); } finally { restore_error_handler(); }
check(ob_get_level() === $level, 'Shared rendering must clean its output buffer after failure');
echo "PASS common: {$checks} checks; settings query=1, tree shapes and rollback caches verified\n";

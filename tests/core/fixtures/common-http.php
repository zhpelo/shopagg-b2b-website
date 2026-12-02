<?php
function postEvents(): array { return array_values(array_filter(eventRows(), static fn(array $row): bool => $row['event'] === 'post.saved')); }
$initialEvents = count(postEvents());
foreach (['posts' => 'post', 'cases' => 'case', 'pages' => 'page'] as $resource => $type) {
    $before = count(postEvents());
    $returnPath = '/admin/' . $resource . '?page=2&per_page=5';
    $fields = $token + ['title' => 'Shared ' . $type, 'slug' => 'shared-' . $type, 'content' => '<p>Body</p>', 'summary' => 'Summary',
        'category_id' => (string)$postCategory, 'save_action' => 'continue', 'return_to' => $returnPath];
    check(request('/subdir/admin/' . $resource . '/create', ['title' => 'No CSRF'])['status'] === 400, 'Shared content writes still require CSRF');
    $created = request('/subdir/admin/' . $resource . '/create', $fields);
    $row = $db->querySingle("SELECT * FROM posts WHERE slug='shared-" . $type . "'", true);
    check($created['status'] === 302 && str_contains($created['headers'], '/subdir/admin/' . $resource . '/edit?id=' . $row['id']), 'Continue editing must retain the content-specific route');
    check($row['post_type'] === $type && (int)$row['category_id'] === ($type === 'post' ? $postCategory : 0), 'Content configuration preserves type and category rules');
    $edited = request('/subdir/admin/' . $resource . '/edit?id=' . $row['id'], array_replace($fields, ['title' => 'Edited ' . $type, 'save_action' => 'return']));
    check($edited['status'] === 302 && str_contains($edited['headers'], '/subdir' . $returnPath), 'Shared save must restore list context');
    $events = postEvents();
    check(count($events) === $before + ($type === 'post' ? 2 : 0), 'Only articles dispatch post.saved');
    if ($type === 'post') {
        $saved = array_slice($events, -2);
        check($saved[0]['data']['operation'] === 'created' && $saved[1]['data']['operation'] === 'updated'
            && $saved[1]['data']['type'] === 'post' && $saved[1]['data']['data']['title'] === 'Edited post', 'Existing post event fields and order remain unchanged');
    }
    $wrongRoute = $type === 'post' ? 'cases' : 'posts';
    $wrong = request('/subdir/admin/' . $wrongRoute . '/edit?id=' . $row['id'], array_replace($fields, ['title' => 'Wrong type']));
    check($wrong['status'] === 302 && $db->querySingle('SELECT title FROM posts WHERE id=' . (int)$row['id']) === 'Edited ' . $type, 'Shared editing must reject IDs from another content type');
    check(count(postEvents()) === count($events), 'Rejected edits must not report a saved event');
    $deleted = request('/subdir/admin/' . $resource . '/delete', $token + ['id' => (string)$row['id'], 'return_to' => $returnPath]);
    check($deleted['status'] === 302 && !$db->querySingle('SELECT id FROM posts WHERE id=' . (int)$row['id']), 'Shared delete retains type-specific behavior');
}

foreach (['product-categories' => ['product', 'products'], 'post-categories' => ['post', 'blog']] as $route => [$type, $permission]) {
    $staff = ['X-Test-Auth: staff', 'X-Test-Permissions: ' . $permission];
    $created = request('/subdir/admin/' . $route . '/create', $token + ['name' => 'Shared ' . $type, 'slug' => 'shared-category-' . $type], $staff);
    $row = $db->querySingle("SELECT * FROM product_categories WHERE slug='shared-category-" . $type . "'", true);
    check($created['status'] === 302 && $row['type'] === $type, 'Authorized staff can create their category type');
    check(request('/subdir/admin/' . $route . '/edit?id=' . $row['id'], null, $staff)['status'] === 200, 'Shared category editor retains its form');
    $updated = request('/subdir/admin/' . $route . '/edit?id=' . $row['id'], $token + ['name' => 'Edited category', 'slug' => $row['slug']], $staff);
    check($updated['status'] === 302 && $db->querySingle('SELECT name FROM product_categories WHERE id=' . (int)$row['id']) === 'Edited category', 'Shared category update preserves fields');
    $foreignId = $type === 'product' ? $postCategory : $parent;
    $foreign = request('/subdir/admin/' . $route . '/delete', $token + ['id' => (string)$foreignId], $staff);
    check($foreign['status'] === 302 && (int)$db->querySingle('SELECT COUNT(*) FROM product_categories WHERE id=' . $foreignId) === 1, 'Staff cannot cross the category type boundary through an ID');
    check(request('/subdir/admin/' . $route, null, ['X-Test-Auth: staff'])['status'] === 302, 'Existing module permissions remain enforced');
    $deleted = request('/subdir/admin/' . $route . '/delete', $token + ['id' => (string)$row['id']], $staff);
    check($deleted['status'] === 302 && !$db->querySingle('SELECT id FROM product_categories WHERE id=' . (int)$row['id']), 'Shared category deletion works for both types');
}

$beforeMenus = (int)$db->querySingle('SELECT COUNT(*) FROM menus');
$tree = [['id' => -1, 'title' => 'New parent', 'url' => '/', 'children' => [['id' => -2, 'title' => 'New child', 'url' => '/child']]]];
$created = request('/subdir/admin/appearance/menus/create', $token + ['name' => 'One-step menu', 'slug' => 'one-step', 'menu_items_json' => json_encode($tree), 'save_action' => 'return']);
$sharedMenuId = (int)$db->querySingle("SELECT id FROM menus WHERE slug='one-step'");
check($created['status'] === 302 && str_contains($created['headers'], '/subdir/admin/appearance/menus?success=') && $sharedMenuId > 0, 'Menu creation can save and return in one request');
check((int)$db->querySingle('SELECT COUNT(*) FROM menu_items WHERE menu_id=' . $sharedMenuId) === 2, 'One-step menu creation includes nested children');
$invalid = request('/subdir/admin/appearance/menus/create', $token + ['name' => 'Invalid', 'slug' => 'invalid-one-step', 'menu_items_json' => '{bad']);
check($invalid['status'] === 500 && (int)$db->querySingle('SELECT COUNT(*) FROM menus') === $beforeMenus + 1, 'Invalid menu data must not leave a parent record');
$db->exec("CREATE TRIGGER fail_shared_menu BEFORE INSERT ON menu_items WHEN NEW.title='Fail' BEGIN SELECT RAISE(ABORT, 'injected'); END");
$failed = request('/subdir/admin/appearance/menus/create', $token + ['name' => 'Failed', 'slug' => 'failed-one-step', 'menu_items_json' => json_encode([['title' => 'Fail', 'url' => '/']])]);
check($failed['status'] === 500 && !$db->querySingle("SELECT id FROM menus WHERE slug='failed-one-step'"), 'Failed one-step menu save must roll back entirely');
$db->exec('DROP TRIGGER fail_shared_menu');
$legacy = request('/subdir/admin/appearance/menus/create', $token + ['name' => 'Legacy create', 'slug' => 'legacy-create']);
check($legacy['status'] === 302 && str_contains($legacy['headers'], '/subdir/admin/appearance/menus/edit?id='), 'Legacy menu creation without items still redirects to editor');
$returnPath = '/admin/products?q=PG&sort=oldest&page=2&per_page=5';
$fields = $token + ['title' => 'Return product', 'slug' => 'shared-product', 'price_mode' => 'negotiable', 'return_to' => $returnPath, 'save_action' => 'continue'];
$created = request('/subdir/admin/products/create', $fields);
$sharedProductId = (int)$db->querySingle("SELECT id FROM products WHERE slug='shared-product'");
check($created['status'] === 302 && str_contains($created['headers'], '/subdir/admin/products/edit?id=' . $sharedProductId), 'Product creation supports continue editing');
$updated = request('/subdir/admin/products/edit?id=' . $sharedProductId, array_replace($fields, ['save_action' => 'return']));
check($updated['status'] === 302 && str_contains($updated['headers'], '/subdir' . $returnPath), 'Product save now retains filters, sort and page');

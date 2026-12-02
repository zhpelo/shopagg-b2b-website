<?php
// Included by http.php after the shared server is ready; all writes stay in its temporary site.
$products = new App\Models\Product();
$posts = new App\Models\PostModel();
$messages = new App\Models\Message();
$inquiries = new App\Models\Inquiry();
$categories = new App\Models\Category();
$parent = $categories->create('PG parent', 'pg-parent');
$child = $categories->create('PG child', 'pg-child', 'product', $parent);
$postCategory = $categories->create('PG articles', 'pg-articles', 'post');
App\Core\Transaction::run($db, function () use ($products, $posts, $messages, $inquiries, $parent, $child, $postCategory): void {
    for ($i = 1; $i <= 27; $i++) {
        $data = ['title' => 'PG fixture ' . $i, 'slug' => 'pg-product-' . $i, 'summary' => 'List fixture', 'content' => '<p>Editor fixture</p>',
            'status' => 'active', 'category_id' => $i % 2 ? $child : $parent];
        $id = $products->create($data);
        foreach (['post', 'case', 'page'] as $type) $posts->create(array_replace($data, ['slug' => 'pg-' . $type . '-' . $i, 'post_type' => $type, 'category_id' => $postCategory]));
        $messages->create(['name' => 'PG message ' . $i, 'email' => 'fixture@example.test', 'message' => 'Fixture body']);
        $inquiryId = $inquiries->create(['product_id' => $id, 'name' => 'PG inquiry ' . $i, 'email' => 'fixture@example.test']);
        $inquiries->updateStatus($inquiryId, 'quoted');
    }
});
function documentFor(string $html): DOMXPath {
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}
foreach (['products?q=PG&status=active&sort=oldest', 'posts?', 'cases?', 'pages?', 'messages?', 'inquiries?status=quoted'] as $path) {
    $response = request('/subdir/admin/' . $path . '&page=2&per_page=5');
    check($response['status'] === 200, 'Paginated admin route must render: ' . $path . ' ' . $response['body']);
    $xpath = documentFor($response['body']);
    check($xpath->query('//table/tbody/tr')->length === 5, 'Admin route must render only its requested page: ' . $path);
    $next = $xpath->query('//nav[@data-pagination]//a[@rel="next"]')->item(0);
    check($next && str_contains($next->getAttribute('href'), 'page=3') && str_contains($next->getAttribute('href'), 'per_page=5') && str_starts_with($next->getAttribute('href'), '/subdir/admin/'), 'Page links must retain size and subdirectory');
    check(!str_contains($response['body'], 'jodit.fat.min') && !str_contains($response['body'], 'Sortable.min.js'), 'Read-only lists must omit heavy vendors');
    if (str_starts_with($path, 'products')) {
        check(str_contains($next->getAttribute('href'), 'q=PG') && str_contains($next->getAttribute('href'), 'status=active') && str_contains($next->getAttribute('href'), 'sort=oldest'), 'Product navigation must retain all filters');
        $return = $xpath->query('//input[@name="return_to"]')->item(0);
        check($return && str_contains($return->getAttribute('value'), 'page=2'), 'Bulk actions must return to the same page');
    }
}
$empty = request('/subdir/admin/products?q=missing-fixture&page=999');
check($empty['status'] === 200 && !str_contains($empty['body'], 'data-pagination'), 'Empty list must not render dead navigation');
$last = request('/subdir/admin/products?q=PG&page=999&per_page=5');
check(documentFor($last['body'])->query('//table/tbody/tr')->length === 2, 'Out-of-range requests must render the last populated page');
$csv = request('/subdir/admin/inquiries/export?page=2&per_page=1');
check($csv['status'] === 200 && substr_count($csv['body'], 'PG inquiry') === 27, 'CSV export must still include all records');
$selector = request('/subdir/admin/products/selector?q=PG&page=2&per_page=5');
check($selector['status'] === 200 && count($selector['json']['products'] ?? []) === 5 && $selector['json']['pagination']['total'] === 27, 'Selector JSON contract must be unchanged');
foreach (['product-categories', 'post-categories', 'appearance/menus', 'appearance/sliders', 'settings-general', 'settings-translate', 'settings-company'] as $path) {
    $response = request('/subdir/admin/' . $path);
    check($response['status'] === 200, 'Batch counts and conditional settings must render: ' . $path . ' ' . $response['body']);
}
foreach (['products/create' => [true, true], 'posts/create' => [true, false], 'cases/create' => [true, false], 'pages/create' => [true, false],
    'appearance/sliders/create' => [false, true], 'appearance/menus/edit?id=' . $menuId => [false, true]] as $path => [$editor, $sortable]) {
    $response = request('/subdir/admin/' . $path);
    check($response['status'] === 200, 'Form must render after lazy initialization: ' . $path);
    check(str_contains($response['body'], 'jodit.fat.min.js') === $editor && str_contains($response['body'], 'jodit.fat.min.css') === $editor && str_contains($response['body'], 'Sortable.min.js') === $sortable, 'Form must request exactly its required vendors: ' . $path);
    if ($sortable) check(strpos($response['body'], 'Sortable.min.js') < strpos($response['body'], '</head>'), 'Sortable must stay available to existing inline view scripts');
}
check(!is_dir(APP_ROOT . '/storage/updates') && !is_dir(APP_ROOT . '/storage/backups'), 'All ordinary requests must leave the updater uninitialized');

mkdir(APP_ROOT . '/themes');
symlink($sourceRoot . '/themes/default', APP_ROOT . '/themes/default');
foreach (['products' => 'product', 'product-category/pg-parent' => 'product', 'blog?category=' . $postCategory => 'blog', 'cases' => 'case'] as $path => $detailPath) {
    $response = request('/subdir/' . $path . (str_contains($path, '?') ? '&' : '?') . 'page=2');
    check($response['status'] === 200, 'Default theme list must render: ' . $path . ' ' . $response['body']);
    $xpath = documentFor($response['body']);
    $urls = [];
    foreach ($xpath->query('//a[starts-with(@href, "/subdir/' . $detailPath . '/pg-")]') as $link) $urls[] = $link->getAttribute('href');
    check(count(array_unique($urls)) === 12, 'Default theme must render 12 distinct current-page items: ' . $path);
    $next = $xpath->query('//nav[@data-pagination]//a[@rel="next"]')->item(0);
    check($next && str_contains($next->getAttribute('href'), 'page=3'), 'Default theme must expose remaining items');
    if ($detailPath === 'blog') check(str_contains($next->getAttribute('href'), 'category=' . $postCategory), 'Blog pagination must preserve category filter');
    if ($detailPath === 'product') check(str_contains($response['body'], '?page=2'), 'Paginated products must expose their page URL');
}
$redirect = request('/subdir/products?category=' . $parent . '&page=2');
check($redirect['status'] === 301 && str_contains($redirect['headers'], '/subdir/product-category/pg-parent?page=2'), 'Legacy category URLs must preserve page on canonical redirect');
mkdir(APP_ROOT . '/themes/legacy');
file_put_contents(APP_ROOT . '/themes/legacy/style.css', '/* Theme Name: Legacy fixture */');
foreach (['product_list', 'post_list', 'case_list'] as $view) file_put_contents(APP_ROOT . '/themes/legacy/' . $view . '.php', '<?php echo "legacy-items=" . count($items);');
file_put_contents(APP_ROOT . '/themes/legacy/header.php', '');
file_put_contents(APP_ROOT . '/themes/legacy/footer.php', '');
$settings = new App\Models\Setting();
$settings->set('theme', 'legacy');
foreach (['products' => count($products->getList(0, true)), 'blog' => 27, 'cases' => 27] as $path => $count) {
    $response = request('/subdir/' . $path . '?page=2');
    check($response['status'] === 200 && str_contains($response['body'], 'legacy-items=' . $count), 'Themes without pagination support must retain complete lists: ' . $path);
}
$settings->set('theme', 'default');
// Mutations accept an optional same-list return path, retaining existing defaults.
foreach (['posts' => 'post', 'cases' => 'case', 'pages' => 'page'] as $route => $type) {
    $returnPath = '/admin/' . $route . '?page=2&per_page=5';
    $fields = $token + ['title' => 'Return fixture', 'slug' => 'return-' . $type, 'summary' => '', 'content' => 'Saved', 'return_to' => $returnPath];
    $created = request('/subdir/admin/' . $route . '/create', $fields);
    check($created['status'] === 302 && str_contains($created['headers'], '/subdir' . $returnPath), 'Create must retain the list page: ' . $route);
    $id = (int)$db->querySingle("SELECT id FROM posts WHERE slug='return-" . $type . "'");
    $form = request('/subdir/admin/' . $route . '/edit?id=' . $id . '&return_to=' . rawurlencode($returnPath));
    $input = documentFor($form['body'])->query('//input[@name="return_to"]')->item(0);
    check($input && $input->getAttribute('value') === $returnPath, 'Content forms must carry the return path');
    $updated = request('/subdir/admin/' . $route . '/edit?id=' . $id, $fields);
    check($updated['status'] === 302 && str_contains($updated['headers'], '/subdir' . $returnPath), 'Update must retain the list page: ' . $route);
    $deleted = request('/subdir/admin/' . $route . '/delete', $token + ['id' => (string)$id, 'return_to' => $returnPath]);
    check($deleted['status'] === 302 && str_contains($deleted['headers'], '/subdir' . $returnPath), 'Delete must retain the list page: ' . $route);
}
$id = $messages->create(['name' => 'Return message', 'email' => 'fixture@example.test', 'message' => 'Body']);
$returnPath = '/admin/messages?page=2&per_page=5';
$detail = request('/subdir/admin/messages/detail?id=' . $id . '&return_to=' . rawurlencode($returnPath));
check(str_contains($detail['body'], h('/subdir' . $returnPath)), 'Message detail must link back to its page');
$deleted = request('/subdir/admin/messages/delete', $token + ['id' => (string)$id, 'return_to' => $returnPath]);
check($deleted['status'] === 302 && str_contains($deleted['headers'], '/subdir' . $returnPath . '&success='), 'Message delete must retain pagination and success notice');
$id = $inquiries->create(['name' => 'Return inquiry', 'email' => 'fixture@example.test']);
$returnPath = '/admin/inquiries?status=pending&page=2&per_page=5';
$updated = request('/subdir/admin/inquiries/status', $token + ['id' => (string)$id, 'status' => 'quoted', 'return_to' => $returnPath]);
check($updated['status'] === 302 && str_contains($updated['headers'], '/subdir' . $returnPath), 'Inquiry status changes must retain the list filter');
$deleted = request('/subdir/admin/inquiries/delete', $token + ['id' => (string)$id, 'return_to' => $returnPath]);
check($deleted['status'] === 302 && str_contains($deleted['headers'], '/subdir' . $returnPath . '&success='), 'Inquiry delete must retain filters and success notice');
$unsafe = request('/subdir/admin/messages/delete', $token + ['id' => '0', 'return_to' => 'https://example.test/admin/posts?page=9']);
check($unsafe['status'] === 302 && str_contains($unsafe['headers'], '/subdir/admin/messages?success=') && !str_contains($unsafe['headers'], 'example.test'), "Return paths must be restricted to the action's list");
if (getenv('SHOPAGG_BROWSER_TEST') === '1') {
    $process = proc_open(['node', __DIR__ . '/../browser.mjs', $base, (string)$menuId], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $browserPipes, $sourceRoot);
    fclose($browserPipes[0]);
    check(proc_close($process) === 0, 'Browser interaction regression must pass');
}

export async function checkCommonFlows(page, base, check) {
    await page.goto(base + '/subdir/admin/products/create');
    await page.locator('.jodit-wysiwyg').waitFor();
    await page.evaluate(() => {
        window.originalFetch = window.fetch;
        window.pendingReads = [];
        window.fetch = (url, options) => {
            if (String(url).includes('/admin/products/selector') || String(url).includes('/admin/media-library?')) {
                return new Promise(resolve => window.pendingReads.push(payload => resolve(new Response(JSON.stringify(payload), {status: 200}))));
            }
            return window.originalFetch(url, options);
        };
        window.openProductSelector(() => {}, {perPage: 5});
    });
    await page.locator('#product-selector-search').fill('new');
    await page.waitForFunction(() => window.pendingReads.length === 2);
    await page.evaluate(() => window.pendingReads[1]({success: true, products: [{id: 200, title: 'Newest product'}], pagination: {page: 1, total: 1, total_pages: 1}}));
    await page.waitForFunction(() => document.querySelector('#product-selector-list').textContent.includes('Newest product'));
    await page.evaluate(async () => {
        window.pendingReads[0]({success: true, products: [{id: 100, title: 'Old product'}], pagination: {page: 1, total: 1, total_pages: 1}});
        await new Promise(requestAnimationFrame);
    });
    check((await page.locator('#product-selector-list').textContent()).includes('Newest product'), 'Late product search cannot overwrite the latest result');
    await page.keyboard.press('Escape');
    await page.evaluate(() => {
        window.pendingReads = [];
        window.openMediaLibrary(() => {}, true, {view: 'tiles'});
    });
    await page.locator('#media-library-search').fill('new');
    await page.waitForFunction(() => window.pendingReads.length === 2);
    await page.evaluate(() => window.pendingReads[1]({files: [{type: 'image', name: 'Newest media', public_path: '/uploads/external.png', size_formatted: '1 B'}]}));
    await page.waitForFunction(() => document.querySelector('#media-library-list').textContent.includes('Newest media'));
    await page.evaluate(async () => {
        window.pendingReads[0]({files: [{type: 'image', name: 'Old media', public_path: '/uploads/external.png', size_formatted: '1 B'}]});
        await new Promise(requestAnimationFrame);
    });
    check((await page.locator('#media-library-list').textContent()).includes('Newest media'), 'Late media searches cannot replace the current result');
    await page.keyboard.press('Escape');
    await page.evaluate(() => { window.fetch = window.originalFetch; });

    let uploadError = '';
    const onDialog = async dialog => { uploadError = dialog.message(); await dialog.accept(); };
    page.on('dialog', onDialog);
    await page.route('**/admin/upload-image', async route => {
        const failed = route.request().postData().includes('bad.png');
        await route.fulfill({status: failed ? 400 : 200, contentType: 'application/json', body: JSON.stringify(failed ? {error: 'Invalid fixture image'} : {url: '/uploads/external.png'})});
    });
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aJ1sAAAAASUVORK5CYII=', 'base64');
    await page.locator('#file-upload-input').setInputFiles([
        {name: 'good.png', mimeType: 'image/png', buffer: png}, {name: 'bad.png', mimeType: 'image/png', buffer: png},
    ]);
    await page.waitForFunction(() => document.querySelector('#media-container input[name="images[]"]'));
    check(await page.locator('#media-container input[name="images[]"]').count() === 1, 'Partial upload failures retain successful selections');
    check(uploadError === 'Invalid fixture image', 'Upload error adapters preserve server messages');
    await page.unroute('**/admin/upload-image');
    page.off('dialog', onDialog);

    await page.goto(base + '/subdir/admin/appearance/menus/create');
    check(await page.locator('#addMenuItemBtn').isVisible(), 'New menu exposes the same item editor immediately');
    await page.locator('input[name="name"]').fill('Browser complete menu');
    await page.locator('input[name="slug"]').fill('browser-complete-menu');
    await page.locator('#addMenuItemBtn').click();
    await page.locator('#itemTitle').fill('Browser parent');
    await page.locator('#itemUrl').fill('/');
    await page.locator('#itemModalSave').click();
    await page.locator('.add-child-btn').first().click();
    await page.locator('#itemTitle').fill('Browser child');
    await page.locator('#itemUrl').fill('/child');
    await page.locator('#itemModalSave').click();
    await page.locator('[name="save_action"][value="continue"]').click();
    await page.waitForURL('**/admin/appearance/menus/edit?**');
    check((await page.locator('#menuItemsList').textContent()).includes('Browser child'), 'One native submit persists the complete menu and nested child');
    await page.locator('[name="save_action"][value="return"]').click();
    await page.waitForURL('**/admin/appearance/menus?**');
    check(await page.getByText('Browser complete menu', {exact: true}).isVisible(), 'Menu can save and return through shared actions');

    await page.goto(base + '/subdir/admin/posts/create?return_to=' + encodeURIComponent('/admin/posts?page=2&per_page=5'));
    await page.locator('.jodit-wysiwyg').waitFor();
    await page.locator('input[name="title"]').fill('Browser shared article');
    await page.locator('input[name="slug"]').fill('browser-shared-article');
    await page.locator('.jodit-wysiwyg').fill('Browser body');
    await page.locator('[name="save_action"][value="continue"]').click();
    await page.waitForURL('**/admin/posts/edit?**');
    check(await page.locator('[role="status"]').textContent() === '已保存', 'Continue editing shows consistent save feedback');
    check(await page.locator('input[name="title"]').inputValue() === 'Browser shared article', 'Submission protection preserves actual form values');
    await page.locator('[name="save_action"][value="return"]').click();
    await page.waitForURL('**/admin/posts?page=2&per_page=5');
    check(true, 'Shared form action preserves pagination through create/edit/return');
}

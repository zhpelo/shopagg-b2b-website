import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import path from 'node:path';
import {checkCommonFlows} from './browser-common.mjs';

// Optional browser dependency: installed locally or supplied by the test environment.
const require = createRequire(process.env.PLAYWRIGHT_NODE_MODULES
    ? path.join(process.env.PLAYWRIGHT_NODE_MODULES, 'package.json') : import.meta.url);
const {chromium} = require('playwright');
const [base, menuId] = process.argv.slice(2);
assert.match(base, /^http:\/\/127\.0\.0\.1:\d+$/);
const browser = await chromium.launch({headless: true, executablePath: process.env.CHROME_PATH || undefined});
let checks = 0;
const check = (value, message) => { assert.ok(value, message); checks++; };
try {
    const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
    await context.route('**/*', route => route.request().url().startsWith(base + '/')
        ? route.continue() : route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.setDefaultNavigationTimeout(15000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/subdir/admin/products?q=PG&sort=oldest&page=2&per_page=5');
    check(await page.locator('table tbody tr').count() === 5, 'List renders a bounded page');
    check(await page.evaluate(() => typeof window.Jodit === 'undefined' && typeof window.Sortable === 'undefined'), 'List omits vendor execution');
    check(await page.evaluate(() => !document.querySelector('#media-library-modal').dataset.initialized && !document.querySelector('#product-selector-modal').dataset.initialized), 'Unused picker dialogs are not initialized');
    await page.locator('[data-bulk-select-all]').check();
    check(await page.locator('[data-bulk-item]:checked').count() === 5, 'Bulk selection remains scoped to the current page');
    await page.locator('[data-pagination] [rel=next]').click();
    check(page.url().includes('page=3') && page.url().includes('sort=oldest') && page.url().includes('q=PG'), 'Navigation preserves list filters');

    await page.goto(base + '/subdir/admin/products/create');
    await page.locator('.jodit-wysiwyg').waitFor();
    check(await page.evaluate(() => !!window.Sortable.get(document.querySelector('#media-container'))), 'Product image sorter is initialized');
    await page.locator('.jodit-wysiwyg').fill('Browser editor fixture');
    await page.waitForFunction(() => document.querySelector('.js-rich-editor').value.includes('Browser editor fixture'));
    check(true, 'Editor synchronizes content into the existing form field');
    // Repeated opens must not duplicate listeners or lose the callback.
    for (let i = 0; i < 2; i++) {
        await page.evaluate(() => {
            window.mediaCallbacks = 0;
            window.openMediaLibrary(() => { window.mediaCallbacks++; }, true, {directory: '', view: 'tiles'});
        });
        await page.locator('#media-library-modal .js-media-library-item').first().click();
        await page.locator('#confirm-media-selection').click();
        check(await page.evaluate(() => window.mediaCallbacks === 1), 'Media picker confirms once after each open');
        check(await page.locator('#media-library-modal').isHidden(), 'Media picker closes after selection');
    }
    for (let i = 0; i < 2; i++) {
        await page.evaluate(() => {
            window.productCallbacks = 0;
            window.openProductSelector(() => { window.productCallbacks++; }, {multiple: true, perPage: 5});
        });
        await page.locator('[data-product-selector-id]').first().click();
        await page.locator('#product-selector-confirm').click();
        check(await page.evaluate(() => window.productCallbacks === 1), 'Product picker confirms once after each open');
        check(await page.locator('#product-selector-modal').isHidden(), 'Product picker closes after selection');
    }
    await page.goto(base + '/subdir/admin/posts/create');
    await page.locator('.jodit-wysiwyg').waitFor();
    check(await page.evaluate(() => typeof window.Sortable === 'undefined' && !!window.Jodit), 'Content editor loads without dragging library');
    await page.goto(base + '/subdir/admin/appearance/menus/edit?id=' + menuId);
    check(await page.evaluate(() => !!window.Sortable.get(document.querySelector('#menuItemsList'))), 'Inline menu script can initialize Sortable immediately');
    await page.goto(base + '/subdir/admin/appearance/sliders/create');
    await page.locator('button[onclick="addSliderItem()"]').first().click();
    check(await page.locator('#slider-items-container .slider-item').count() === 1, 'Slider item creation still works');
    check(await page.evaluate(() => !!window.Sortable.get(document.querySelector('#slider-items-container')) && typeof window.Jodit === 'undefined'), 'Slider dragging loads without editor');
    await checkCommonFlows(page, base, check);
    check(errors.length === 0, 'No JavaScript errors: ' + errors.join('; '));
    console.log(`PASS browser: ${checks} checks; editors, sorters, pagination and repeated picker selection`);
} finally {
    await browser.close();
}

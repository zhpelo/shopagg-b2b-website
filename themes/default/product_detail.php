<?php
/**
 * 页面模板：产品详情（原生适配 shopagg-commerce 双模式零售插件）
 * 变量：$item（产品数据）、$images（图片列表）、$category（分类数据）。
 */
$category = $category ?? null;
$images = $images ?? [];
$hasGalleryNavigation = count($images) > 1;
$priceMode = normalize_product_price_mode((string)($price_mode ?? $item['price_mode'] ?? 'tier'));
$productSkus = is_array($product_skus ?? null) ? $product_skus : [];
$priceTiers = is_array($price_tiers ?? null) ? $price_tiers : [];
$sampleCurrency = normalize_currency_code((string)($currency ?? $site['currency'] ?? 'USD'), 'USD');
$activePrices = $priceMode === 'sku' ? $productSkus : $priceTiers;
$priceRangeMin = isset($item['price_range_min']) ? (float)$item['price_range_min'] : 0.0;
$priceRangeMax = isset($item['price_range_max']) ? (float)$item['price_range_max'] : 0.0;
if ($priceRangeMin > 0 && $priceRangeMax > 0 && $priceRangeMax < $priceRangeMin) {
    [$priceRangeMin, $priceRangeMax] = [$priceRangeMax, $priceRangeMin];
}
$hasPriceRange = $priceRangeMin > 0 && $priceRangeMax > 0;
$sampleBasePrice = !empty($activePrices) ? (float)($activePrices[0]['price'] ?? 0) : ($hasPriceRange ? $priceRangeMin : 25.0);
$samplePrice = number_format($sampleBasePrice * 2, 2, '.', '');
$related_products = is_array($related_products ?? null) ? $related_products : [];
$manualRelatedIds = trim((string)block('product_detail', 'related_product_ids'));
if ($manualRelatedIds !== '') {
    $manualRelatedProducts = get_products_by_ids($manualRelatedIds, true);
    $currentProductId = (int)($item['id'] ?? 0);
    $related_products = array_values(array_filter($manualRelatedProducts, static function (array $product) use ($currentProductId): bool {
        return (int)($product['id'] ?? 0) !== $currentProductId;
    }));
}
$related_products = array_slice($related_products, 0, lighthouse_theme_limit('product_detail', 4, 8));

// 通过官方标准 Filter 获取电商插件元数据（未安装插件时平滑回退 inquiry_only）
$commerce = plugin_filter('site.product.commerce_meta', [
    'enabled' => false,
    'mode' => 'inquiry_only',
    'has_buy_box' => false,
    'price_formatted' => '',
    'in_stock' => true,
    'payment_badges' => [],
], ['product' => $item]);

$saleMode = (!empty($commerce['has_buy_box']) && in_array($commerce['mode'] ?? '', ['hybrid', 'retail_only'], true))
    ? (string)$commerce['mode']
    : 'inquiry_only';
$isRetailOnly = ($saleMode === 'retail_only');
$isHybrid = ($saleMode === 'hybrid');
$isInquiryOnly = ($saleMode === 'inquiry_only');
$buyBoxHtml = !$isInquiryOnly ? plugin_slot('site.product.buy_box', ['product' => $item]) : '';
if ($buyBoxHtml === '' && !$isInquiryOnly) {
    $saleMode = 'inquiry_only';
    $isRetailOnly = false;
    $isHybrid = false;
    $isInquiryOnly = true;
}

$paymentBadges = is_array($commerce['payment_badges'] ?? null) ? $commerce['payment_badges'] : [];
$wa = $whatsapp ?? '';
$waDigits = preg_replace('/\D+/', '', $wa);
$waHref = !empty($waDigits) ? ('https://wa.me/' . $waDigits) : '#inquiry';
?>
<?php if (!empty($images)): ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11.2.10/swiper-bundle.min.css" integrity="sha384-gAPqlBuTCdtVcYt9ocMOYWrnBZ4XSL6q+4eXqwNycOr4iFczhNKtnYhF3NEXJM51" crossorigin="anonymous" referrerpolicy="no-referrer">
<?php endif; ?>

<section class="product-detail-page bg-slate-50 pt-6 pb-24 sm:pt-8 lg:pb-12" data-sale-mode="<?= h($saleMode) ?>">
    <div class="container mx-auto px-4 lg:px-8">
        <!-- Breadcrumb -->
        <nav class="text-sm mb-6 overflow-x-auto pb-1" aria-label="<?= h(block('ui_product_detail', 'label_d43fa44c', 'breadcrumb')) ?>">
            <ol class="flex min-w-max items-center space-x-2 text-slate-500">
                <li><a href="<?= h(url('/')) ?>" class="hover:text-brand-600"><?= h(block('ui_product_detail', 'label_52f50eae', 'Home')) ?></a></li>
                <li><i class="fas fa-chevron-right text-xs text-slate-300" aria-hidden="true"></i></li>
                <li><a href="<?= h(url('/products')) ?>" class="hover:text-brand-600"><?= h(block('ui_product_detail', 'label_cb2c4cad', 'Products')) ?></a></li>
                <?php if ($category): ?>
                    <li><i class="fas fa-chevron-right text-xs text-slate-300" aria-hidden="true"></i></li>
                    <li><a href="<?= h(product_category_url($category)) ?>" class="hover:text-brand-600"><?= h($category['name']) ?></a></li>
                <?php endif; ?>
                <li><i class="fas fa-chevron-right text-xs text-slate-300" aria-hidden="true"></i></li>
                <li class="text-slate-950 font-medium"><?= h($item['title']) ?></li>
            </ol>
        </nav>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start lg:gap-8">
            <!-- Left Column: Gallery + Long Description -->
            <div class="space-y-6 lg:col-span-7">
                <?php if (!empty($images)): ?>
                    <div class="product-gallery rounded-xl border border-slate-200 bg-white p-2 shadow-sm sm:p-3">
                        <div class="swiper main-swiper product-main-swiper relative rounded-lg overflow-hidden mb-3 bg-slate-100">
                            <div class="swiper-wrapper">
                                <?php foreach ($images as $index => $img): ?>
                                    <div class="swiper-slide aspect-square">
                                        <img src="<?= h(lighthouse_theme_media_url((string)$img)) ?>" alt="<?= h($item['title']) ?>" class="w-full h-full object-cover cursor-zoom-in" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>" decoding="async"
                                             <?= $index === 0 ? 'fetchpriority="high"' : '' ?>>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="pointer-events-none absolute right-3 top-3 z-10 inline-flex items-center gap-1.5 rounded-full bg-slate-900/65 px-2.5 py-1 text-xs font-medium text-white backdrop-blur-sm">
                                <i class="fas fa-magnifying-glass-plus text-[11px]" aria-hidden="true"></i>
                                <span data-gallery-counter>1 / <?= count($images) ?></span>
                            </div>
                            <?php if ($hasGalleryNavigation): ?>
                                <button type="button" class="swiper-button-next product-gallery__nav product-gallery__nav--next" aria-label="<?= h(block('ui_product_detail', 'label_bb0536da', 'Next product image')) ?>"></button>
                                <button type="button" class="swiper-button-prev product-gallery__nav product-gallery__nav--prev" aria-label="<?= h(block('ui_product_detail', 'label_ff5fa91a', 'Previous product image')) ?>"></button>
                            <?php endif; ?>
                        </div>
                        <?php if ($hasGalleryNavigation): ?>
                            <div class="swiper thumbs-swiper product-thumbs-swiper">
                                <div class="swiper-wrapper">
                                    <?php foreach ($images as $img): ?>
                                        <div class="swiper-slide product-gallery__thumb cursor-pointer overflow-hidden rounded-lg border-2 border-transparent opacity-65 transition [&.swiper-slide-thumb-active]:border-brand-600 [&.swiper-slide-thumb-active]:opacity-100">
                                            <img src="<?= h(lighthouse_theme_media_url((string)$img)) ?>" alt="<?= h($item['title']) ?>"
                                                 class="w-full h-full object-cover" loading="lazy" decoding="async">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Product Details / Specifications -->
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <h2 class="mb-4 text-xl font-bold text-slate-950"><?= h(block('product_detail', 'description_title')) ?></h2>
                    <div class="rich-content">
                        <?= process_rich_text($item['content']) ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Sticky Purchase & Inquiry Decision Card -->
            <aside class="product-detail-info lg:col-span-5 lg:sticky lg:top-24">
                <div class="product-detail-info__card rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:max-h-[calc(100vh-7rem)] lg:overflow-y-auto lg:p-6">
                    <!-- Category & Mode Badges -->
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <?php if ($category): ?>
                            <a href="<?= h(product_category_url($category)) ?>"
                               class="inline-flex items-center rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition-colors">
                                <i class="fas fa-folder mr-1.5" aria-hidden="true"></i><?= h($category['name']) ?>
                            </a>
                        <?php elseif (!empty($item['category_name'])): ?>
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">
                                <?= h((string)$item['category_name']) ?>
                            </span>
                        <?php endif; ?>

                        <?php if ($isHybrid): ?>
                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                Sample Ready · OEM/ODM
                            </span>
                        <?php elseif ($isRetailOnly): ?>
                            <span class="inline-flex items-center rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700">
                                Direct Order
                            </span>
                        <?php endif; ?>
                    </div>

                    <h1 class="mb-3 text-2xl font-bold leading-tight text-slate-950 lg:text-[26px]"><?= h($item['title']) ?></h1>

                    <?php if (!empty($item['summary'])): ?>
                        <p class="mb-5 text-sm leading-6 text-slate-600"><?= h($item['summary']) ?></p>
                    <?php endif; ?>

                    <?php if ($isHybrid): ?>
                        <!-- Hybrid Mode: Segmented Tab Switcher (Sample Direct Order vs Wholesale Quote) -->
                        <div class="mb-5 grid grid-cols-2 rounded-xl bg-slate-100 p-1" role="tablist" aria-label="Order Mode">
                            <button type="button" role="tab" id="tab-retail" aria-selected="true" aria-controls="panel-retail"
                                    data-mode-tab="retail"
                                    class="rounded-lg bg-white px-3 py-2 text-xs font-bold text-slate-950 shadow-sm transition sm:text-sm">
                                Buy Sample / Order
                            </button>
                            <button type="button" role="tab" id="tab-wholesale" aria-selected="false" aria-controls="panel-wholesale"
                                    data-mode-tab="wholesale"
                                    class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-600 transition hover:text-slate-900 sm:text-sm">
                                Wholesale / OEM
                            </button>
                        </div>

                        <div id="panel-retail" role="tabpanel" aria-labelledby="tab-retail" data-mode-panel="retail" data-primary-cta-anchor>
                            <?= $buyBoxHtml ?>
                            <div class="mt-4 flex items-center justify-between rounded-lg bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                                <span>Need bulk OEM/ODM pricing?</span>
                                <button type="button" data-switch-to-wholesale class="font-semibold text-brand-600 hover:underline">
                                    Wholesale Quote &rarr;
                                </button>
                            </div>
                        </div>

                        <div id="panel-wholesale" role="tabpanel" aria-labelledby="tab-wholesale" data-mode-panel="wholesale" hidden>
                            <?php if ($priceMode === 'sku' && !empty($productSkus)): ?>
                                <div class="mb-5 overflow-x-auto rounded-lg border border-slate-200">
                                    <table class="min-w-[360px] w-full text-left text-sm">
                                        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                                            <tr>
                                                <th class="px-3.5 py-2.5 font-semibold"><?= h(block('ui_product_detail', 'label_1c05b93a', 'SKU')) ?></th>
                                                <th class="px-3.5 py-2.5 font-semibold"><?= h(block('ui_product_detail', 'label_5753df2c', 'MOQ')) ?></th>
                                                <th class="px-3.5 py-2.5 text-right font-semibold"><?= h(block('ui_product_detail', 'label_dd3ec7ca', 'Price')) ?></th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php foreach ($productSkus as $sku): ?>
                                                <tr>
                                                    <td class="px-3.5 py-2.5 font-semibold text-slate-950"><?= h((string)($sku['sku_name'] ?? '')) ?></td>
                                                    <td class="px-3.5 py-2.5 text-slate-500"><?= h(number_format((float)($sku['min_qty'] ?? 0))) ?>+</td>
                                                    <td class="px-3.5 py-2.5 text-right font-bold text-slate-950"><?= h($sampleCurrency) ?> <?= h((string)($sku['price'] ?? '')) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php elseif ($priceMode === 'tier' && !empty($priceTiers)): ?>
                                <div class="mb-5 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                    <?php foreach ($priceTiers as $tier): ?>
                                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-center">
                                            <div class="text-base font-bold text-slate-950"><?= h($sampleCurrency) ?> <?= h((string)$tier['price']) ?></div>
                                            <div class="text-xs text-slate-500">
                                                <?= number_format((float)$tier['min_qty']) ?><?= !empty($tier['max_qty']) ? ('-' . number_format((float)$tier['max_qty'])) : '+' ?> <?= h(block('ui_product_detail', 'label_65b23062', 'Pieces')) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif ($priceMode === 'range' && $hasPriceRange): ?>
                                <div class="mb-5 rounded-lg border border-brand-100 bg-brand-50 p-4">
                                    <div class="text-xs font-semibold uppercase tracking-wider text-brand-600"><?= h(block('product_detail', 'price_range_label')) ?></div>
                                    <div class="mt-1 text-xl font-bold text-slate-950">
                                        <?= h($sampleCurrency) ?> <?= h(number_format($priceRangeMin, 2, '.', '')) ?> - <?= h($sampleCurrency) ?> <?= h(number_format($priceRangeMax, 2, '.', '')) ?>
                                    </div>
                                    <p class="mt-1 text-xs text-brand-700"><?= h(block('product_detail', 'price_range_note')) ?></p>
                                </div>
                            <?php else: ?>
                                <div class="mb-5 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                                    <?= h(block('product_detail', 'negotiable_text', 'Send your target quantity and customization requirements for factory-direct pricing.')) ?>
                                </div>
                            <?php endif; ?>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <button type="button" id="open-inquiry-modal" data-open-inquiry
                                        class="h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                                    <?= h(block('product_detail', 'inquiry_text')) ?>
                                </button>
                                <a href="<?= h($waHref) ?>" <?= !empty($waDigits) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                                   class="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-5 text-sm font-semibold text-emerald-700 transition hover:bg-emerald-100">
                                    <i class="fab fa-whatsapp text-base" aria-hidden="true"></i>
                                    <?= h(block('product_detail', 'chat_text')) ?>
                                </a>
                            </div>
                        </div>

                    <?php elseif ($isRetailOnly): ?>
                        <!-- Retail-Only Mode: Pure Direct Order (Zero B2B Clutter) -->
                        <div data-primary-cta-anchor>
                            <?= $buyBoxHtml ?>
                        </div>

                    <?php else: ?>
                        <!-- Inquiry-Only / No Commerce Plugin Mode: Pure B2B -->
                        <?php if ($priceMode === 'sku' && !empty($productSkus)): ?>
                            <div class="mb-5 overflow-x-auto rounded-lg border border-slate-200">
                                <table class="min-w-[360px] w-full text-left text-sm">
                                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                                        <tr>
                                            <th class="px-4 py-3 font-semibold"><?= h(block('ui_product_detail', 'label_1c05b93a', 'SKU')) ?></th>
                                            <th class="px-4 py-3 font-semibold"><?= h(block('ui_product_detail', 'label_5753df2c', 'MOQ')) ?></th>
                                            <th class="px-4 py-3 text-right font-semibold"><?= h(block('ui_product_detail', 'label_dd3ec7ca', 'Price')) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($productSkus as $sku): ?>
                                            <tr>
                                                <td class="px-4 py-3 font-semibold text-slate-950"><?= h((string)($sku['sku_name'] ?? '')) ?></td>
                                                <td class="px-4 py-3 text-slate-500"><?= h(number_format((float)($sku['min_qty'] ?? 0))) ?><?= h(block('ui_product_detail', 'label_440bcd59', '+ Pieces')) ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-slate-950"><?= h($sampleCurrency) ?> <?= h((string)($sku['price'] ?? '')) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php elseif ($priceMode === 'tier' && !empty($priceTiers)): ?>
                            <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <?php foreach ($priceTiers as $tier): ?>
                                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-center">
                                        <div class="text-lg font-bold text-slate-950"><?= h($sampleCurrency) ?> <?= h((string)$tier['price']) ?></div>
                                        <div class="text-xs text-slate-500">
                                            <?= number_format((float)$tier['min_qty']) ?><?= !empty($tier['max_qty']) ? ('-' . number_format((float)$tier['max_qty'])) : '+' ?> <?= h(block('ui_product_detail', 'label_65b23062', 'Pieces')) ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($priceMode === 'range' && $hasPriceRange): ?>
                            <div class="mb-5 rounded-lg border border-brand-100 bg-brand-50 p-4">
                                <div class="text-xs font-semibold uppercase tracking-wider text-brand-600"><?= h(block('product_detail', 'price_range_label')) ?></div>
                                <div class="mt-1.5 text-2xl font-bold text-slate-950">
                                    <?= h($sampleCurrency) ?> <?= h(number_format($priceRangeMin, 2, '.', '')) ?>
                                    <span class="text-slate-400">-</span>
                                    <?= h($sampleCurrency) ?> <?= h(number_format($priceRangeMax, 2, '.', '')) ?>
                                </div>
                                <p class="mt-1.5 text-xs text-brand-700"><?= h(block('product_detail', 'price_range_note')) ?></p>
                            </div>
                        <?php elseif ($priceMode === 'negotiable'): ?>
                            <div class="mb-5 rounded-lg border border-slate-200 bg-slate-50 p-4">
                                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500"><?= h(block('product_detail', 'negotiable_label')) ?></div>
                                <p class="mt-1.5 text-sm leading-6 text-slate-700"><?= h(block('product_detail', 'negotiable_text')) ?></p>
                            </div>
                        <?php endif; ?>

                        <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2" data-primary-cta-anchor>
                            <button type="button" id="open-inquiry-modal" data-open-inquiry
                                    class="h-11 rounded-lg bg-brand-600 px-6 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                                <?= h(block('product_detail', 'inquiry_text')) ?>
                            </button>
                            <a href="<?= h($waHref) ?>" <?= !empty($waDigits) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                               class="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-green-500 px-6 text-sm font-semibold text-white shadow-sm transition hover:bg-green-600">
                                <i class="fab fa-whatsapp" aria-hidden="true"></i>
                                <?= h(block('product_detail', 'chat_text')) ?>
                            </a>
                        </div>

                        <?php if ($priceMode === 'negotiable'): ?>
                            <div class="rounded-lg bg-slate-50 p-3.5 text-xs leading-6 text-slate-600">
                                <?= h(block('product_detail', 'negotiable_text')) ?>
                                <button type="button" data-open-inquiry class="font-semibold text-slate-950 underline hover:text-brand-600">
                                    <?= h(block('product_detail', 'inquiry_text')) ?>
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="rounded-lg bg-slate-50 p-3.5 text-xs text-slate-600">
                                <?= h(block('product_detail', 'sample_text')) ?> <span class="font-semibold"><?= h($sampleCurrency) ?> <?= h($samplePrice) ?><?= h(block('ui_product_detail', 'label_323b57b9', '/Pieces')) ?></span>!
                                <button type="button" data-open-inquiry class="font-semibold text-slate-950 underline hover:text-brand-600">
                                    <?= h(block('product_detail', 'sample_link_text')) ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <!-- Dynamic Trust & Payment Bar -->
                    <div class="mt-5 border-t border-slate-100 pt-4 space-y-3">
                        <?php if (!$isInquiryOnly && !empty($paymentBadges)): ?>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-[11px] font-medium text-slate-400">Accepted:</span>
                                <?php foreach ($paymentBadges as $badge): ?>
                                    <?php
                                    $badgeLabel = match (strtolower((string)$badge)) {
                                        'stripe' => 'Visa / Mastercard / Stripe',
                                        'paypal' => 'PayPal',
                                        'bank_transfer' => 'T/T Bank Wire',
                                        default => strtoupper((string)$badge),
                                    };
                                    ?>
                                    <span class="inline-flex items-center rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                        <?= h($badgeLabel) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-slate-500">
                            <?php if ($isRetailOnly): ?>
                                <span><i class="fas fa-lock mr-1 text-emerald-600" aria-hidden="true"></i>Secure Checkout</span>
                                <span><i class="fas fa-truck-fast mr-1 text-brand-600" aria-hidden="true"></i>Global Express</span>
                                <span><i class="fas fa-headset mr-1 text-slate-400" aria-hidden="true"></i>Direct Support</span>
                            <?php else: ?>
                                <span><i class="fas fa-check-circle mr-1 text-brand-600" aria-hidden="true"></i><?= h(block('ui_product_detail', 'label_c2137cef', 'ISO Certified')) ?></span>
                                <span><i class="fas fa-check-circle mr-1 text-brand-600" aria-hidden="true"></i><?= h(block('ui_product_detail', 'label_81636f4', 'OEM & ODM')) ?></span>
                                <span><i class="fas fa-clock mr-1 text-emerald-600" aria-hidden="true"></i>24h Response</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</section>

<!-- Mobile Sticky Bottom CTA Bar (shown only when primary CTA scrolls out of viewport) -->
<div id="mobile-sticky-cta"
     class="fixed inset-x-0 bottom-0 z-40 translate-y-full border-t border-slate-200 bg-white/95 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-[0_-4px_20px_rgba(15,23,42,0.08)] backdrop-blur-md transition-transform duration-200 lg:hidden"
     aria-hidden="true">
    <div class="flex items-center justify-between gap-3">
        <?php if ($isInquiryOnly): ?>
            <a href="<?= h($waHref) ?>" <?= !empty($waDigits) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
               class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-green-500 text-white" aria-label="WhatsApp">
                <i class="fab fa-whatsapp text-lg" aria-hidden="true"></i>
            </a>
            <button type="button" data-open-inquiry class="h-11 flex-1 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white">
                <?= h(block('product_detail', 'inquiry_text')) ?>
            </button>
        <?php else: ?>
            <div class="min-w-0">
                <div class="text-base font-extrabold leading-tight text-slate-950" data-sticky-price><?= h((string)($commerce['price_formatted'] ?? '')) ?></div>
                <div class="text-[11px] text-slate-500"><?= $isHybrid ? 'Sample / Direct' : 'Direct Order' ?></div>
            </div>
            <div class="flex items-center gap-2">
                <?php if ($isHybrid): ?>
                    <button type="button" data-open-inquiry class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700" aria-label="Request Wholesale Quote">
                        <i class="fas fa-envelope" aria-hidden="true"></i>
                    </button>
                <?php endif; ?>
                <button type="button" data-sticky-action="add_to_cart" class="h-11 rounded-lg bg-brand-600 px-4 text-xs font-semibold text-white">
                    Add to Cart
                </button>
                <button type="button" data-sticky-action="buy_now" class="h-11 rounded-lg bg-slate-950 px-4 text-xs font-semibold text-white">
                    Buy Now
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Related Products -->
<?php if (!empty($related_products)): ?>
<section class="bg-white py-10 sm:py-12">
    <div class="container mx-auto px-4 lg:px-8">
        <h2 class="text-2xl font-bold text-slate-950 text-center mb-8">
            <i class="fas fa-th-large mr-2 text-brand-600" aria-hidden="true"></i><?= h(block('product_detail', 'related_heading')) ?>
        </h2>
        <div class="grid grid-cols-2 gap-5 lg:grid-cols-4">
            <?php foreach ($related_products as $product): ?>
                <a href="<?= h($product['url']) ?>" class="group">
                    <div class="bg-white rounded-lg shadow-sm border border-slate-200 overflow-hidden hover:border-brand-200 hover:shadow-md transition-all">
                        <div class="aspect-square overflow-hidden bg-slate-100">
                            <img src="<?= h(get_image_url($product['cover'] ?? null, 400, 400, (string)($product['title'] ?? 'Product'))) ?>" alt="<?= h($product['title']) ?>"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform" loading="lazy" decoding="async">
                        </div>
                        <div class="p-4">
                            <h3 class="font-semibold text-slate-950 line-clamp-1 group-hover:text-brand-600 transition-colors">
                                <?= h($product['title']) ?>
                            </h3>
                            <?php if (!empty($product['summary'])): ?>
                                <p class="text-sm text-slate-500 mt-1 line-clamp-2"><?= h($product['summary']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Inquiry Modal (omitted entirely in retail_only mode) -->
<?php if (!$isRetailOnly && !empty($inquiry_form)): ?>
<div id="inquiry-modal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm close-inquiry-modal"></div>
    <div class="absolute inset-3 flex items-center justify-center md:inset-10 lg:inset-20">
        <div class="max-h-full w-full max-w-4xl overflow-y-auto rounded-xl bg-white shadow-xl">
            <div class="p-5 lg:p-8 relative">
                <button type="button" class="close-inquiry-modal absolute top-4 right-4 w-10 h-10 flex items-center justify-center rounded-lg hover:bg-slate-100 transition-colors" aria-label="Close">
                    <i class="fas fa-times text-slate-500" aria-hidden="true"></i>
                </button>
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                    <div class="lg:col-span-4 hidden lg:block">
                        <h2 class="text-2xl font-bold text-slate-950 mb-3"><?= h(block('product_detail', 'inquiry_text')) ?></h2>
                        <p class="text-slate-500 mb-6"><?= h(block('ui_product_detail', 'label_19950e3e', 'Thank you for your interest. Our team will review your requirements.')) ?></p>
                        <div class="space-y-3">
                            <div class="flex items-center text-slate-700"><i class="fas fa-check-circle text-brand-600 mr-3" aria-hidden="true"></i><?= h(block('ui_product_detail', 'label_c2137cef', 'ISO Certified')) ?></div>
                            <div class="flex items-center text-slate-700"><i class="fas fa-check-circle text-brand-600 mr-3" aria-hidden="true"></i><?= h(block('ui_product_detail', 'label_81636f4', 'OEM & ODM')) ?></div>
                            <div class="flex items-center text-slate-700"><i class="fas fa-check-circle text-brand-600 mr-3" aria-hidden="true"></i><?= h(block('ui_product_detail', 'label_5d5fd1ef', 'Global Presence')) ?></div>
                        </div>
                    </div>
                    <div class="lg:col-span-8">
                        <h2 class="text-2xl font-bold text-slate-950 mb-6 lg:hidden"><?= h(block('ui_product_detail', 'label_46718cba', 'Request Quote')) ?></h2>
                        <form method="post" action="<?= url('/inquiry') ?>">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="product_id" value="<?= h((string)$item['id']) ?>">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1"><?= h(block('ui_product_detail', 'label_c6e20d97', 'Your Name *')) ?></label>
                                    <input type="text" name="name" required placeholder="<?= h(block('ui_product_detail', 'label_fe2b40f', 'Full Name')) ?>" class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-colors">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1"><?= h(block('ui_product_detail', 'label_1ac07b9', 'Email Address *')) ?></label>
                                    <input type="email" name="email" required placeholder="<?= h(block('ui_product_detail', 'label_de23fd6', 'example@email.com')) ?>" class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-colors">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1"><?= h(block('ui_product_detail', 'label_c1bf0f5c', 'Company')) ?></label>
                                    <input type="text" name="company" placeholder="<?= h(block('ui_product_detail', 'label_9dffbda', 'Company Ltd.')) ?>" class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-colors">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1"><?= h(block('ui_product_detail', 'label_efa0b76d', 'Quantity Needed')) ?></label>
                                    <input type="text" name="quantity" placeholder="<?= h(block('ui_product_detail', 'label_91f6996b', 'e.g. 500 units')) ?>" class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-colors">
                                </div>
                            </div>
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-slate-700 mb-1"><?= h(block('ui_product_detail', 'label_4e26fc61', 'Requirements')) ?></label>
                                <textarea name="message" rows="4" placeholder="<?= h(block('ui_product_detail', 'label_303afb03', 'Project requirements, customization, etc.')) ?>" class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-colors resize-none"></textarea>
                            </div>
                            <button type="submit" class="w-full px-6 py-3 bg-brand-600 text-white font-semibold rounded-lg hover:bg-brand-700 transition-colors flex items-center justify-center gap-2 shadow-sm">
                                <i class="fas fa-paper-plane" aria-hidden="true"></i>
                                <?= h(block('ui_product_detail', 'label_cba8b492', 'Send My Inquiry')) ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Lightbox Modal -->
<?php if (!empty($images)): ?>
<div id="image-lightbox" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/90 backdrop-blur-sm" onclick="closeLightbox()"></div>
    <div class="absolute inset-4 flex items-center justify-center">
        <img id="lightbox-image" src="" alt="<?= h($item['title']) ?>" class="max-w-full max-h-full object-contain rounded-lg">
    </div>
    <button type="button" onclick="closeLightbox()" class="absolute top-4 right-4 w-12 h-12 flex items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20 transition-colors" aria-label="Close">
        <i class="fas fa-times text-xl" aria-hidden="true"></i>
    </button>
</div>

<script src="https://cdn.jsdelivr.net/npm/swiper@11.2.10/swiper-bundle.min.js" integrity="sha384-2UI1PfnXFjVMQ7/ZDEF70CR943oH3v6uZrFQGGqJYlvhh4g6z6uVktxYbOlAczav" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
(function() {
    const images = <?= json_encode(array_map(fn($img) => asset_url($img), $images), JSON_UNESCAPED_UNICODE) ?>;
    const lightbox = document.getElementById('image-lightbox');
    const lightboxImage = document.getElementById('lightbox-image');
    const counterEl = document.querySelector('[data-gallery-counter]');
    let lightboxIndex = 0;

    const hasMultipleImages = images.length > 1;
    let thumbsSwiper = null;
    if (hasMultipleImages && document.querySelector('.thumbs-swiper')) {
        thumbsSwiper = new Swiper('.thumbs-swiper', {
            spaceBetween: 10,
            slidesPerView: Math.min(images.length, 4),
            freeMode: true,
            watchSlidesProgress: true,
            slideToClickedSlide: true,
            breakpoints: {
                640: { slidesPerView: Math.min(images.length, 5) },
                1024: { slidesPerView: Math.min(images.length, 6) }
            }
        });
    }

    const mainSwiper = new Swiper('.main-swiper', {
        spaceBetween: 10,
        navigation: hasMultipleImages ? { nextEl: '.swiper-button-next', prevEl: '.swiper-button-prev' } : false,
        thumbs: thumbsSwiper ? { swiper: thumbsSwiper } : undefined,
        on: {
            slideChange: function() {
                if (counterEl) counterEl.textContent = (this.activeIndex + 1) + ' / ' + images.length;
            }
        }
    });

    function openLightboxAt(idx) {
        if (!lightbox || !lightboxImage || !images.length) return;
        lightboxIndex = (idx + images.length) % images.length;
        lightboxImage.src = images[lightboxIndex];
        lightbox.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    mainSwiper.slides.forEach((slide, index) => {
        slide.addEventListener('click', () => openLightboxAt(index));
    });

    window.closeLightbox = function() {
        if (!lightbox) return;
        lightbox.classList.add('hidden');
        document.body.style.overflow = '';
    };

    document.addEventListener('keydown', (e) => {
        if (!lightbox || lightbox.classList.contains('hidden')) return;
        if (e.key === 'Escape') window.closeLightbox();
        if (e.key === 'ArrowRight' && images.length > 1) openLightboxAt(lightboxIndex + 1);
        if (e.key === 'ArrowLeft' && images.length > 1) openLightboxAt(lightboxIndex - 1);
    });
})();
</script>
<?php endif; ?>

<script>
(function() {
    // 1. Hybrid mode segmented tabs
    const tabs = document.querySelectorAll('[data-mode-tab]');
    const panels = document.querySelectorAll('[data-mode-panel]');
    function activateTab(name) {
        tabs.forEach((btn) => {
            const active = btn.getAttribute('data-mode-tab') === name;
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
            btn.classList.toggle('bg-white', active);
            btn.classList.toggle('text-slate-950', active);
            btn.classList.toggle('shadow-sm', active);
            btn.classList.toggle('font-bold', active);
            btn.classList.toggle('text-slate-600', !active);
        });
        panels.forEach((p) => {
            p.hidden = p.getAttribute('data-mode-panel') !== name;
        });
    }
    tabs.forEach((btn) => btn.addEventListener('click', () => activateTab(btn.getAttribute('data-mode-tab'))));
    document.querySelectorAll('[data-switch-to-wholesale]').forEach((btn) => {
        btn.addEventListener('click', () => activateTab('wholesale'));
    });

    // 2. Inquiry modal triggers
    const inquiryModal = document.getElementById('inquiry-modal');
    if (inquiryModal) {
        document.querySelectorAll('[data-open-inquiry]').forEach((btn) => {
            btn.addEventListener('click', () => {
                inquiryModal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            });
        });
        document.querySelectorAll('.close-inquiry-modal').forEach((btn) => {
            btn.addEventListener('click', () => {
                inquiryModal.classList.add('hidden');
                document.body.style.overflow = '';
            });
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !inquiryModal.classList.contains('hidden')) {
                inquiryModal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        });
    }

    // 3. Mobile sticky bottom CTA bar (IntersectionObserver + SKU price sync + action delegation)
    const stickyBar = document.getElementById('mobile-sticky-cta');
    const anchor = document.querySelector('[data-primary-cta-anchor]');
    if (stickyBar && anchor && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            const visible = entries[0] && entries[0].isIntersecting;
            stickyBar.classList.toggle('translate-y-full', visible);
            stickyBar.setAttribute('aria-hidden', visible ? 'true' : 'false');
        }, { threshold: 0.1 });
        io.observe(anchor);
    }

    const stickyPrice = document.querySelector('[data-sticky-price]');
    document.addEventListener('sc:sku-change', (e) => {
        if (stickyPrice && e.detail && e.detail.priceFormatted) {
            stickyPrice.textContent = e.detail.priceFormatted;
        }
    });

    document.querySelectorAll('[data-sticky-action]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (document.getElementById('panel-retail') && document.getElementById('panel-retail').hidden) {
                activateTab('retail');
            }
            document.dispatchEvent(new CustomEvent('sc:trigger-action', {
                detail: { action: btn.getAttribute('data-sticky-action') }
            }));
        });
    });
})();
</script>

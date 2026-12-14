<?php
$returnPath = $returnPath ?? '/admin/products';
$priceMode = normalize_product_price_mode((string)($product['price_mode'] ?? 'tier'));
$siteCurrency = normalize_currency_code((string)($siteCurrency ?? 'USD'), 'USD');
$priceRangeMin = $product['price_range_min'] ?? '';
$priceRangeMax = $product['price_range_max'] ?? '';
?>
<!-- 页面头部 -->
<div class="page-header">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex items-center gap-4">
            <div>
                <h1 class="flex items-center gap-2 text-2xl font-bold text-white">
                    <span class="inline-flex h-5 w-5 items-center justify-center mr-2"><i class="fas fa-<?= isset($product) ? 'edit' : 'plus' ?>"></i></span>
                    <?= isset($product) ? '编辑产品' : '添加产品' ?>
                </h1>
                <p class="mt-1 text-sm text-white/80"><?= isset($product) ? '修改产品信息' : '创建新的产品' ?></p>
            </div>
        </div>
        <div class="header-actions flex items-center gap-3">
            <a href="<?= h(url($returnPath)) ?>" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-indigo-600 shadow-sm transition hover:bg-slate-50">
                <span class="inline-flex h-5 w-5 items-center justify-center"><i class="fas fa-arrow-left"></i></span>
                <span>返回列表</span>
            </a>
        </div>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div class="relative mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm text-emerald-800 shadow-sm">
        <button type="button" class="absolute right-3 top-3 inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 transition hover:bg-emerald-200" data-dismiss-parent aria-label="关闭提示">
            <i class="fas fa-times text-xs"></i>
        </button>
        <?= h($_GET['success']) ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= h(url($action)) ?>" enctype="multipart/form-data" id="product-form" class="modern-form">
    <input type="hidden" name="return_to" value="<?= h($returnPath) ?>">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">

    <div class="grid gap-6 xl:grid-cols-12">
        <!-- 左侧栏 -->
        <div class="xl:col-span-8">
            <!-- 标题和描述 -->
            <div class="card mb-5 p-8">
                <div class="section-title">
                    <span class="icon-box primary"><i class="fas fa-info-circle"></i></span>
                    基本信息
                </div>
                <div class="space-y-5">
                    <label class="block space-y-2">
                        <span class="text-sm font-medium text-slate-700">产品标题</span>
                        <input id="product-title" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="title" value="<?= h($product['title'] ?? '') ?>" placeholder="输入产品标题" required data-slug-source>
                    </label>
                    <div class="space-y-2">
                        <label class="text-sm font-medium text-slate-700" for="content-input">产品描述</label>
                        <div id="editor-wrapper">
                            <textarea id="content-input" name="content" class="js-rich-editor" data-editor-height="300"><?= h(process_rich_text($product['content'] ?? '')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 媒体文件 -->
            <div class="card mb-5 p-8">
                <div class="section-title">
                    <span class="icon-box info"><i class="fas fa-images"></i></span>
                    媒体文件
                </div>

                <?php $images = $product['images'] ?? []; ?>
                <div id="media-grid-wrap" class="<?= empty($images) ? 'hidden' : '' ?>">
                    <div id="media-container" class="mb-4">
                        <?php foreach ($images as $img): ?>
                            <div class="media-item" data-url="<?= h($img) ?>">
                                <img src="<?= h(url($img)) ?>">
                                <input type="hidden" name="images[]" value="<?= h($img) ?>">
                                <button type="button" class="media-remove-btn remove-media" aria-label="移除图片">
                                    <i class="fas fa-times text-xs"></i>
                                </button>
                            </div>
                        <?php endforeach; ?>

                        <!-- 网格末尾的添加按钮 -->
                        <div class="media-add-btn open-media-library-btn flex items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 text-slate-400 transition hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-500" id="grid-add-btn">
                            <span class="text-3xl font-light">+</span>
                        </div>
                    </div>
                </div>

                <!-- 空占位区域 -->
                <div id="media-empty-placeholder" class="media-placeholder <?= !empty($images) ? 'hidden' : '' ?>">
                    <div class="flex flex-wrap items-center justify-center gap-3">
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50">
                            <input class="hidden" type="file" name="new_images[]" multiple accept="image/*" id="file-upload-input">
                            <i class="fas fa-upload text-xs"></i>
                            <span>上传新文件</span>
                        </label>
                        <button type="button" class="open-media-library-btn inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50">
                            <i class="fas fa-photo-video text-xs"></i>
                            <span>选择现有文件</span>
                        </button>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">支持 JPG、PNG、GIF、WebP 格式图片</p>
                </div>
                <p class="mt-4 text-xs text-slate-500">拖拽调整顺序后，首张图片会作为产品主展示图使用。</p>
            </div>

            <!-- 价格 -->
            <div class="card mb-5 p-8">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="section-title mb-0">
                        <span class="icon-box success"><i class="fas fa-dollar-sign"></i></span>
                        价格设置
                    </div>
                    <div class="rounded-2xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                        所有价格货币：<strong><?= h($siteCurrency) ?></strong>，可在 <a class="font-semibold underline" href="<?= url('/admin/settings-general') ?>">系统设置</a> 修改。
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-1 rounded-2xl border border-slate-200 bg-slate-50 p-1">
                    <label class="price-mode-option inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition <?= $priceMode === 'tier' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' ?>" data-price-mode-option="tier">
                        <input class="sr-only" type="radio" name="price_mode" value="tier" <?= $priceMode === 'tier' ? 'checked' : '' ?>>
                        <i class="fas fa-layer-group text-xs"></i>
                        <span>阶梯价格</span>
                    </label>
                    <label class="price-mode-option inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition <?= $priceMode === 'sku' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' ?>" data-price-mode-option="sku">
                        <input class="sr-only" type="radio" name="price_mode" value="sku" <?= $priceMode === 'sku' ? 'checked' : '' ?>>
                        <i class="fas fa-barcode text-xs"></i>
                        <span>多规格价格</span>
                    </label>
                    <label class="price-mode-option inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition <?= $priceMode === 'range' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' ?>" data-price-mode-option="range">
                        <input class="sr-only" type="radio" name="price_mode" value="range" <?= $priceMode === 'range' ? 'checked' : '' ?>>
                        <i class="fas fa-arrows-left-right text-xs"></i>
                        <span>价格区间</span>
                    </label>
                    <label class="price-mode-option inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition <?= $priceMode === 'negotiable' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' ?>" data-price-mode-option="negotiable">
                        <input class="sr-only" type="radio" name="price_mode" value="negotiable" <?= $priceMode === 'negotiable' ? 'checked' : '' ?>>
                        <i class="fas fa-handshake text-xs"></i>
                        <span>面谈价格</span>
                    </label>
                </div>

                <?php $tierDisabled = $priceMode === 'tier' ? '' : ' disabled'; ?>
                <div id="price-tier-panel" data-price-mode-panel="tier" class="mt-5 <?= $priceMode === 'tier' ? '' : 'hidden' ?>">
                    <div id="price-tier-wrap">
                        <?php
                        $tierData = !empty($prices) ? $prices : [['min_qty' => '', 'max_qty' => '', 'price' => '']];
                        foreach ($tierData as $tier):
                        ?>
                            <div class="price-tier-row mb-3 grid gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.2fr)_56px] md:items-end">
                                <label class="space-y-2">
                                    <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">最小数量</span>
                                    <input class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" name="price_min[]" type="number" min="1" value="<?= h((string)$tier['min_qty']) ?>" required<?= $tierDisabled ?>>
                                </label>
                                <label class="space-y-2">
                                    <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">最大数量</span>
                                    <input class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" name="price_max[]" type="number" min="1" placeholder="可空" value="<?= h((string)($tier['max_qty'] ?? '')) ?>"<?= $tierDisabled ?>>
                                </label>
                                <label class="space-y-2">
                                    <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">单价</span>
                                    <input class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" name="price_value[]" type="number" min="0" step="0.01" value="<?= h((string)($tier['price'] ?? '')) ?>" required<?= $tierDisabled ?>>
                                </label>
                                <div class="flex md:justify-end">
                                    <button type="button" class="remove-price-tier inline-flex h-11 w-11 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-500 transition hover:bg-rose-100" aria-label="删除阶梯价格"<?= $tierDisabled ?>>
                                        <i class="fas fa-trash-alt text-sm"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="mt-3 inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-medium text-emerald-700 transition hover:bg-emerald-100" id="add-price-tier">
                        <i class="fas fa-plus text-xs"></i>
                        <span>新增阶梯价格</span>
                    </button>
                </div>

                <?php $skuDisabled = $priceMode === 'sku' ? '' : ' disabled'; ?>
                <div id="sku-price-panel" data-price-mode-panel="sku" class="mt-5 <?= $priceMode === 'sku' ? '' : 'hidden' ?>">
                    <div class="mb-4 grid gap-3 rounded-2xl border border-sky-100 bg-sky-50 p-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end">
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-500">批量单价</span>
                            <input class="w-full rounded-xl border border-sky-100 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-sky-400 focus:ring-2 focus:ring-sky-100" type="number" min="0" step="0.01" data-sku-bulk-price placeholder="留空不修改"<?= $skuDisabled ?>>
                        </label>
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-500">批量起订量</span>
                            <input class="w-full rounded-xl border border-sky-100 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-sky-400 focus:ring-2 focus:ring-sky-100" type="number" min="1" data-sku-bulk-min placeholder="留空不修改"<?= $skuDisabled ?>>
                        </label>
                        <button type="button" id="apply-sku-bulk" class="inline-flex items-center justify-center gap-2 rounded-xl border border-sky-200 bg-white px-4 py-2.5 text-sm font-semibold text-sky-700 transition hover:bg-sky-100"<?= $skuDisabled ?>>
                            <i class="fas fa-wand-magic-sparkles text-xs"></i>
                            <span>应用到选中SKU</span>
                        </button>
                    </div>

                    <div id="sku-price-wrap">
                        <?php
                        $skuData = !empty($skus) ? $skus : [['sku_name' => '', 'min_qty' => '', 'price' => '']];
                        foreach ($skuData as $sku):
                        ?>
                            <div class="sku-price-row mb-3 grid gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 md:grid-cols-[44px_minmax(0,1.4fr)_minmax(0,0.9fr)_minmax(0,1fr)_56px] md:items-end">
                                <input type="hidden" name="sku_id[]" value="<?= (int)($sku['id'] ?? 0) ?>"<?= $skuDisabled ?>>
                                <label class="flex h-11 items-center justify-center md:mb-0">
                                    <input type="checkbox" class="sku-select h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-200"<?= $skuDisabled ?>>
                                </label>
                                <label class="space-y-2">
                                    <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">SKU名称</span>
                                    <input class="sku-name-input w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-sky-400 focus:ring-2 focus:ring-sky-100" name="sku_name[]" value="<?= h((string)($sku['sku_name'] ?? '')) ?>" placeholder="如：Red / XL" required<?= $skuDisabled ?>>
                                </label>
                                <label class="space-y-2">
                                    <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">起订量</span>
                                    <input class="sku-min-input w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-sky-400 focus:ring-2 focus:ring-sky-100" name="sku_min_qty[]" type="number" min="1" value="<?= h((string)($sku['min_qty'] ?? '')) ?>" required<?= $skuDisabled ?>>
                                </label>
                                <label class="space-y-2">
                                    <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">单价</span>
                                    <input class="sku-price-input w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-sky-400 focus:ring-2 focus:ring-sky-100" name="sku_price[]" type="number" min="0" step="0.01" value="<?= h((string)($sku['price'] ?? '')) ?>" required<?= $skuDisabled ?>>
                                </label>
                                <div class="flex md:justify-end">
                                    <button type="button" class="remove-sku-price inline-flex h-11 w-11 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-500 transition hover:bg-rose-100" aria-label="删除SKU价格"<?= $skuDisabled ?>>
                                        <i class="fas fa-trash-alt text-sm"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="mt-3 inline-flex items-center gap-2 rounded-xl border border-sky-200 bg-sky-50 px-4 py-2.5 text-sm font-medium text-sky-700 transition hover:bg-sky-100" id="add-sku-price"<?= $skuDisabled ?>>
                        <i class="fas fa-plus text-xs"></i>
                        <span>新增SKU价格</span>
                    </button>
                </div>

                <?php $rangeDisabled = $priceMode === 'range' ? '' : ' disabled'; ?>
                <div id="price-range-panel" data-price-mode-panel="range" class="mt-5 <?= $priceMode === 'range' ? '' : 'hidden' ?>">
                    <div class="grid gap-3 rounded-2xl border border-violet-100 bg-violet-50 p-4 md:grid-cols-2">
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.16em] text-violet-500">最低价</span>
                            <input class="w-full rounded-xl border border-violet-100 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-violet-400 focus:ring-2 focus:ring-violet-100" name="price_range_min" type="number" min="0" step="0.01" value="<?= h((string)$priceRangeMin) ?>" required<?= $rangeDisabled ?>>
                        </label>
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.16em] text-violet-500">最高价</span>
                            <input class="w-full rounded-xl border border-violet-100 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-violet-400 focus:ring-2 focus:ring-violet-100" name="price_range_max" type="number" min="0" step="0.01" value="<?= h((string)$priceRangeMax) ?>" required<?= $rangeDisabled ?>>
                        </label>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">前台将显示为“<?= h($siteCurrency) ?> 最低价 - <?= h($siteCurrency) ?> 最高价”。如果最高价小于最低价，保存时会自动调换。</p>
                </div>

                <div id="negotiable-price-panel" data-price-mode-panel="negotiable" class="mt-5 <?= $priceMode === 'negotiable' ? '' : 'hidden' ?>">
                    <div class="rounded-2xl border border-amber-100 bg-amber-50 p-4 text-sm leading-6 text-amber-700">
                        <div class="mb-1 font-semibold text-amber-800">
                            <i class="fas fa-handshake mr-2 text-xs"></i>面谈价格
                        </div>
                        <p>该模式不需要填写具体金额。前台产品详情页会展示“面谈价格”，并引导客户提交询盘或通过 WhatsApp 咨询。</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 右侧栏 -->
        <div class="xl:col-span-4">
            <?= plugin_slot('admin.product.sidebar', ['product' => $product ?? [], 'categories' => $categories ?? []]) ?>
            <!-- 状态 -->
            <div class="card mb-5 p-6">
                <div class="section-title">
                    <span class="icon-box warning"><i class="fas fa-toggle-on"></i></span>
                    发布状态
                </div>
                <select class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-amber-400 focus:ring-2 focus:ring-amber-100" name="status">
                    <option value="draft" <?= ($product['status'] ?? '') === 'draft' ? 'selected' : '' ?>>📝 草稿</option>
                    <option value="active" <?= ($product['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>✅ 已上架</option>
                    <option value="inactive" <?= ($product['status'] ?? '') === 'inactive' || ($product['status'] ?? '') === 'archived' ? 'selected' : '' ?>>⬇️ 已下架</option>
                </select>
            </div>

            <!-- 类别和摘要 -->
            <div class="card mb-5 p-6">
                <div class="section-title">
                    <span class="icon-box primary"><i class="fas fa-cog"></i></span>
                    产品设置
                </div>

                <div class="space-y-5">
                    <label class="block space-y-2">
                        <span class="text-sm font-medium text-slate-700">别名 (Slug)</span>
                        <input id="product-slug" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 font-mono text-sm focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="slug" value="<?= h($product['slug'] ?? '') ?>" placeholder="product-slug" data-slug-input spellcheck="false" autocapitalize="off" pattern="[a-z0-9-]+" title="仅支持小写字母、数字和连字符 -">
                        <p class="text-xs text-slate-500">仅支持小写字母、数字和连字符 `-`，留空则自动生成</p>
                    </label>

                    <label class="block space-y-2">
                        <span class="text-sm font-medium text-slate-700">产品摘要</span>
                        <textarea class="min-h-[96px] w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="summary" rows="2" placeholder="简短描述产品特点"><?= h($product['summary'] ?? '') ?></textarea>
                    </label>

                    <label class="block space-y-2">
                        <span class="text-sm font-medium text-slate-700">产品分类</span>
                        <span class="relative block">
                            <i class="fas fa-folder-tree pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                            <select class="w-full rounded-xl border border-slate-200 bg-white py-3 pl-10 pr-4 text-sm text-slate-700 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="category_id">
                                <option value="0">选择分类</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" <?= (int)($product['category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
                                        <?= h($cat['display_name'] ?? $cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </span>
                        <p class="text-xs text-slate-500">按父子层级显示分类，子分类会自动缩进。</p>
                    </label>
                </div>
            </div>

            <!-- 产品组织 -->
            <div class="card mb-5 p-6">
                <button type="button" class="section-title w-full cursor-pointer justify-between rounded-xl border-0 bg-transparent p-0 m-0 text-left" aria-expanded="false" aria-controls="product-organization-panel" data-collapsible-trigger>
                    <span class="flex items-center gap-3">
                        <span class="icon-box info"><i class="fas fa-sitemap"></i></span>
                        <span>产品组织</span>
                    </span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-50 text-slate-400 transition">
                        <i class="fas fa-chevron-down text-xs transition-transform" data-collapsible-icon></i>
                    </span>
                </button>

                <div id="product-organization-panel" class="hidden space-y-4" data-collapsible-panel>
                    <label class="block space-y-2 mt-3">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">产品类型</span>
                        <input class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 focus:border-sky-400 focus:ring-2 focus:ring-sky-100" name="product_type" value="<?= h($product['product_type'] ?? '') ?>" placeholder="如：服装、电子产品">
                    </label>
                    <label class="block space-y-2">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">供应商/厂商</span>
                        <input class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 focus:border-sky-400 focus:ring-2 focus:ring-sky-100" name="vendor" value="<?= h($product['vendor'] ?? '') ?>" placeholder="厂商名称">
                    </label>
                    <label class="block space-y-2">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">标签</span>
                        <input class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 focus:border-sky-400 focus:ring-2 focus:ring-sky-100" name="tags" value="<?= h($product['tags'] ?? '') ?>" placeholder="用逗号分隔多个标签">
                    </label>
                </div>
            </div>

            <!-- SEO 设置 -->
            <div class="card mb-5 p-6">
                <button type="button" class="section-title w-full cursor-pointer justify-between rounded-xl border-0 bg-transparent p-0 m-0 text-left" aria-expanded="false" aria-controls="product-seo-panel" data-collapsible-trigger>
                    <span class="flex items-center gap-3">
                        <span class="icon-box success"><i class="fas fa-search"></i></span>
                        <span>SEO 设置</span>
                    </span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-50 text-slate-400 transition">
                        <i class="fas fa-chevron-down text-xs transition-transform" data-collapsible-icon></i>
                    </span>
                </button>

                <div id="product-seo-panel" class="hidden" data-collapsible-panel>
                    <label class="block space-y-2 mt-3">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">SEO 标题</span>
                        <input class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" name="seo_title" value="<?= h($product['seo_title'] ?? '') ?>" placeholder="页面标题 (留空使用产品标题)">
                    </label>
                    <label class="block space-y-2">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">SEO 关键词</span>
                        <input class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" name="seo_keywords" value="<?= h($product['seo_keywords'] ?? '') ?>" placeholder="关键词1, 关键词2">
                    </label>
                    <label class="block space-y-2">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">SEO 描述</span>
                        <textarea class="min-h-[96px] w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" name="seo_description" rows="2" placeholder="页面描述 (留空使用产品摘要)"><?= h($product['seo_description'] ?? '') ?></textarea>
                    </label>
                </div>
            </div>

            <!-- 提交按钮 -->
            <div class="">
                <?php include __DIR__ . '/../partials/save-actions.php'; ?>
            </div>
        </div>
    </div>
</form>

<?php
$returnPath = $returnPath ?? '/admin/inquiries';
$searchKeyword = (string)($searchKeyword ?? '');
$buildInquiryUrl = static function (string $statusVal) use ($searchKeyword): string {
    $params = [];
    if ($statusVal !== '') $params['status'] = $statusVal;
    if ($searchKeyword !== '') $params['q'] = $searchKeyword;
    return url('/admin/inquiries' . ($params !== [] ? '?' . http_build_query($params) : ''));
};
?>
<!-- 页面头部 -->
<div class="page-header">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex items-center gap-4">
            <div>
                <h1 class="flex items-center gap-2 text-2xl font-bold text-white">
                    <span class="inline-flex h-5 w-5 items-center justify-center mr-2"><i class="fas fa-file-invoice"></i></span>
                    询单管理
                </h1>
                <p class="mt-1 text-sm text-white/80">共收到 <?= (int)($pagination['total'] ?? count($inquiries)) ?> 条询单</p>
            </div>
        </div>
        <div class="header-actions flex items-center gap-3">
            <a href="<?= url('/admin/inquiries/export') ?>" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-indigo-600 shadow-sm transition hover:bg-slate-50">
                <span class="inline-flex h-5 w-5 items-center justify-center"><i class="fas fa-download"></i></span>
                <span>导出 CSV</span>
            </a>
        </div>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div class="relative rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm text-emerald-800 shadow-sm">
        <button type="button" class="absolute right-3 top-3 inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 transition hover:bg-emerald-200" data-dismiss-parent aria-label="关闭提示">
            <i class="fas fa-times text-xs"></i>
        </button>
        <?= h($_GET['success']) ?>
    </div>
<?php endif; ?>

<!-- 状态筛选 + 关键词搜索 -->
<div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
    <div class="modern-tabs !mb-0">
        <a href="<?= h($buildInquiryUrl('')) ?>" class="<?= empty($current_status) ? 'is-active' : '' ?>">
            <span class="inline-flex h-4 w-4 items-center justify-center mr-1"><i class="fas fa-list"></i></span>全部
        </a>
        <a href="<?= h($buildInquiryUrl('pending')) ?>" class="<?= $current_status === 'pending' ? 'is-active' : '' ?>">
            <span class="inline-flex h-4 w-4 items-center justify-center mr-1"><i class="fas fa-clock"></i></span>待处理
        </a>
        <a href="<?= h($buildInquiryUrl('contacted')) ?>" class="<?= $current_status === 'contacted' ? 'is-active' : '' ?>">
            <span class="inline-flex h-4 w-4 items-center justify-center mr-1"><i class="fas fa-phone"></i></span>已联系
        </a>
        <a href="<?= h($buildInquiryUrl('quoted')) ?>" class="<?= $current_status === 'quoted' ? 'is-active' : '' ?>">
            <span class="inline-flex h-4 w-4 items-center justify-center mr-1"><i class="fas fa-file-invoice-dollar"></i></span>已报价
        </a>
        <a href="<?= h($buildInquiryUrl('closed')) ?>" class="<?= $current_status === 'closed' ? 'is-active' : '' ?>">
            <span class="inline-flex h-4 w-4 items-center justify-center mr-1"><i class="fas fa-check-circle"></i></span>已关闭
        </a>
    </div>
    <form method="get" action="<?= url('/admin/inquiries') ?>" class="flex items-center gap-2">
        <?php if (!empty($current_status)): ?>
            <input type="hidden" name="status" value="<?= h($current_status) ?>">
        <?php endif; ?>
        <input type="search" name="q" value="<?= h($searchKeyword) ?>" placeholder="搜索客户姓名、邮箱、公司、产品..." class="w-64 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-700 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100">
        <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700">
            <i class="fas fa-search text-xs"></i>搜索
        </button>
        <?php if ($searchKeyword !== ''): ?>
            <a href="<?= h(url('/admin/inquiries' . (!empty($current_status) ? '?status=' . rawurlencode($current_status) : ''))) ?>" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-50">重置</a>
        <?php endif; ?>
    </form>
</div>

<?php if (empty($inquiries)): ?>
    <!-- 空状态 -->
    <div class="card">
        <div class="empty-state">
            <span class="inline-flex h-5 w-5 items-center justify-center"><i class="fas fa-file-invoice"></i></span>
            <p>暂无相关询单记录</p>
        </div>
    </div>
<?php else: ?>
    <!-- 询单列表 -->
    <form method="post" action="<?= url('/admin/inquiries/bulk') ?>" class="admin-table">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="return_to" value="<?= h($returnPath) ?>">
        <div class="flex flex-col gap-3 border-b border-slate-100 bg-white px-4 py-3.5 lg:flex-row lg:items-center lg:justify-between">
            <div class="text-sm text-slate-500">勾选询单后执行批量操作</div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" name="bulk_action" value="contacted" data-bulk-action class="inline-flex items-center gap-1.5 rounded-xl bg-sky-50 px-3.5 py-2 text-xs font-semibold text-sky-700 transition hover:bg-sky-100 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fas fa-phone text-[11px]"></i>批量标为已联系
                </button>
                <button type="submit" name="bulk_action" value="quoted" data-bulk-action class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fas fa-file-invoice-dollar text-[11px]"></i>批量标为已报价
                </button>
                <button type="submit" name="bulk_action" value="closed" data-bulk-action class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-200 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fas fa-check-circle text-[11px]"></i>批量标为已关闭
                </button>
                <button type="submit" name="bulk_action" value="delete" data-bulk-action data-confirm-message="确定要删除所选询单吗？此操作不可恢复。" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fas fa-trash-alt text-[11px]"></i>批量删除
                </button>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm text-slate-700">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="w-12">
                            <label class="inline-flex cursor-pointer items-center">
                                <input type="checkbox" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" data-bulk-select-all>
                            </label>
                        </th>
                        <th>客户信息</th>
                        <th>需求产品</th>
                        <th>询单内容</th>
                        <th>状态</th>
                        <th>来源</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inquiries as $row): ?>
                        <tr>
                            <td>
                                <input type="checkbox" name="inquiry_ids[]" value="<?= (int)$row['id'] ?>" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" data-bulk-item>
                            </td>
                            <td>
                                <div class="flex items-center">
                                    <div class="icon-box mr-3 size-11 rounded-[10px] flex items-center justify-center text-white font-semibold shrink-0 bg-indigo-600">
                                        <?= strtoupper(mb_substr($row['name'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <strong><?= h($row['name']) ?></strong>
                                        <p class="text-xs text-slate-500"><?= h($row['email']) ?></p>
                                        <p class="text-xs text-slate-600"><?= h($row['company']) ?><?= !empty($row['phone']) ? ' / ' . h($row['phone']) : '' ?></p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="inline-flex rounded-full bg-cyan-50 px-3 py-1 text-xs font-semibold text-cyan-700"><?= h($row['product_title'] ?? '通用咨询') ?></span>
                                <p class="mt-1 text-xs text-slate-500">
                                    <span class="inline-flex h-4 w-4 items-center justify-center"><i class="fas fa-cubes"></i></span>
                                    数量: <?= h($row['quantity'] ?: '未指定') ?>
                                </p>
                            </td>
                            <td>
                                <div class="max-w-[280px] whitespace-normal text-slate-600">
                                    <?= nl2br(h($row['message'])) ?>
                                </div>
                                <p class="mt-2 text-xs text-slate-500">
                                    <span class="inline-flex h-4 w-4 items-center justify-center"><i class="far fa-clock"></i></span>
                                    <?= format_date($row['created_at']) ?>
                                </p>
                            </td>
                            <td>
                                <?php
                                $status_styles = [
                                    'pending' => ['bg' => 'rgba(255, 193, 7, 0.15)', 'color' => '#d39e00', 'icon' => 'clock'],
                                    'contacted' => ['bg' => 'rgba(23, 162, 184, 0.15)', 'color' => '#17a2b8', 'icon' => 'phone'],
                                    'quoted' => ['bg' => 'rgba(40, 167, 69, 0.15)', 'color' => '#28a745', 'icon' => 'file-invoice-dollar'],
                                    'closed' => ['bg' => 'rgba(108, 117, 125, 0.15)', 'color' => '#6c757d', 'icon' => 'check-circle']
                                ];
                                $status_labels = [
                                    'pending' => '待处理',
                                    'contacted' => '已联系',
                                    'quoted' => '已报价',
                                    'closed' => '已关闭'
                                ];
                                $style = $status_styles[$row['status']] ?? $status_styles['pending'];
                                ?>
                                <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-semibold" style="background: <?= $style['bg'] ?>; color: <?= $style['color'] ?>;">
                                    <span class="inline-flex h-4 w-4 items-center justify-center"><i class="fas fa-<?= $style['icon'] ?>"></i></span>
                                    <?= $status_labels[$row['status']] ?? $row['status'] ?>
                                </span>
                            </td>
                            <td>
                                <p class="text-xs text-slate-500">
                                    <span class="inline-flex h-4 w-4 items-center justify-center"><i class="fas fa-map-marker-alt"></i></span>
                                    IP: <?= h($row['ip']) ?>
                                </p>
                                <?php if (!empty($row['source_url'])): ?>
                                    <a href="<?= h($row['source_url']) ?>" target="_blank" class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-700">
                                        <span class="inline-flex h-4 w-4 items-center justify-center"><i class="fas fa-external-link-alt"></i></span>
                                        查看来源
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <a href="<?= h(url('/admin/inquiries/detail?id=' . (int)$row['id'] . '&return_to=' . rawurlencode($returnPath))) ?>" class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 transition hover:bg-cyan-100" title="查看详情">
                                        <span class="inline-flex h-5 w-5 items-center justify-center"><i class="fas fa-eye"></i></span>
                                    </a>
                                    <div class="group relative">
                                        <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900" aria-haspopup="true" aria-expanded="false">
                                            <span class="inline-flex h-4 w-4 items-center justify-center"><i class="fas fa-ellipsis-v"></i></span>
                                        </button>
                                        <div class="invisible absolute right-0 top-full z-20 mt-2 w-52 translate-y-1 rounded-2xl border border-slate-200 bg-white p-2 opacity-0 shadow-xl transition duration-150 group-hover:visible group-hover:translate-y-0 group-hover:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100">
                                            <a href="<?= h(url('/admin/inquiries/detail?id=' . (int)$row['id'] . '&return_to=' . rawurlencode($returnPath))) ?>" class="flex items-center rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">
                                                <span class="inline-flex h-4 w-4 items-center justify-center text-sky-600 mr-2"><i class="fas fa-eye"></i></span>
                                                查看详情
                                            </a>
                                            <div class="my-1 h-px bg-slate-200"></div>
                                            <button type="button" data-post-action="<?= url('/admin/inquiries/status') ?>" data-post-payload="<?= h(json_encode(['return_to' => $returnPath, 'id' => (int)$row['id'], 'status' => 'contacted'])) ?>" class="flex w-full items-center rounded-xl px-3 py-2.5 text-left text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">
                                                <span class="inline-flex h-4 w-4 items-center justify-center text-sky-600 mr-2"><i class="fas fa-phone"></i></span>
                                                标记为已联系
                                            </button>
                                            <button type="button" data-post-action="<?= url('/admin/inquiries/status') ?>" data-post-payload="<?= h(json_encode(['return_to' => $returnPath, 'id' => (int)$row['id'], 'status' => 'quoted'])) ?>" class="flex w-full items-center rounded-xl px-3 py-2.5 text-left text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">
                                                <span class="inline-flex h-4 w-4 items-center justify-center text-emerald-600 mr-2"><i class="fas fa-file-invoice-dollar"></i></span>
                                                标记为已报价
                                            </button>
                                            <button type="button" data-post-action="<?= url('/admin/inquiries/status') ?>" data-post-payload="<?= h(json_encode(['return_to' => $returnPath, 'id' => (int)$row['id'], 'status' => 'closed'])) ?>" class="flex w-full items-center rounded-xl px-3 py-2.5 text-left text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">
                                                <span class="inline-flex h-4 w-4 items-center justify-center text-slate-500 mr-2"><i class="fas fa-check-circle"></i></span>
                                                标记为已关闭
                                            </button>
                                            <div class="my-1 h-px bg-slate-200"></div>
                                            <button type="button" data-post-action="<?= url('/admin/inquiries/delete') ?>" data-post-payload="<?= h(json_encode(['return_to' => $returnPath, 'id' => (int)$row['id']])) ?>" class="flex w-full items-center rounded-xl px-3 py-2.5 text-left text-sm font-medium text-rose-600 transition hover:bg-rose-50" data-confirm-message="确定要删除此询单吗？">
                                                <span class="inline-flex h-4 w-4 items-center justify-center mr-2"><i class="fas fa-trash"></i></span>
                                                删除询单
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
<?php endif; ?>

<?php require APP_ROOT . '/app/views/admin/partials/pagination.php'; ?>

<?php if (isset($pagination) && $pagination['total_pages'] > 1): ?>
<nav class="mt-6 flex flex-wrap items-center justify-between gap-3" aria-label="列表分页" data-pagination>
    <span class="text-sm text-slate-500">共 <?= (int)$pagination['total'] ?> 条，第 <?= (int)$pagination['page'] ?> / <?= (int)$pagination['total_pages'] ?> 页</span>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($pagination['page'] > 1): ?>
            <a class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" href="<?= h(\App\Core\Pagination::pageUrl(1)) ?>">首页</a>
            <a class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" rel="prev" href="<?= h(\App\Core\Pagination::pageUrl($pagination['page'] - 1)) ?>">上一页</a>
        <?php endif; ?>
        <?php for ($pageNumber = max(1, $pagination['page'] - 2); $pageNumber <= min($pagination['total_pages'], $pagination['page'] + 2); $pageNumber++): ?>
            <a class="rounded-xl border border-slate-200 px-3 py-2 text-sm <?= $pageNumber === $pagination['page'] ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700' ?>" <?= $pageNumber === $pagination['page'] ? 'aria-current="page"' : '' ?> href="<?= h(\App\Core\Pagination::pageUrl($pageNumber)) ?>"><?= $pageNumber ?></a>
        <?php endfor; ?>
        <?php if ($pagination['page'] < $pagination['total_pages']): ?>
            <a class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" rel="next" href="<?= h(\App\Core\Pagination::pageUrl($pagination['page'] + 1)) ?>">下一页</a>
            <a class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" href="<?= h(\App\Core\Pagination::pageUrl($pagination['total_pages'])) ?>">末页</a>
        <?php endif; ?>
    </div>
</nav>
<?php endif; ?>

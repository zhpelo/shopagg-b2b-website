<?php if (isset($pagination) && $pagination['total_pages'] > 1): ?>
<nav class="mt-10 flex flex-wrap items-center justify-center gap-2" aria-label="Pagination" data-pagination>
    <?php if ($pagination['page'] > 1): ?>
        <a class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-gray-600" rel="prev" href="<?= h(\App\Core\Pagination::pageUrl($pagination['page'] - 1)) ?>" aria-label="Previous page">&larr;</a>
    <?php endif; ?>
    <?php
    $pageNumbers = array_unique(array_merge([1], range(max(1, $pagination['page'] - 2), min($pagination['total_pages'], $pagination['page'] + 2)), [$pagination['total_pages']]));
    $previousPage = 0;
    foreach ($pageNumbers as $pageNumber):
    ?>
        <?php if ($previousPage && $pageNumber > $previousPage + 1): ?><span aria-hidden="true">&hellip;</span><?php endif; ?>
        <a class="rounded-lg border px-4 py-2 <?= $pageNumber === $pagination['page'] ? 'border-brand-600 bg-brand-600 text-white' : 'border-gray-200 bg-white text-gray-600' ?>" <?= $pageNumber === $pagination['page'] ? 'aria-current="page"' : '' ?> href="<?= h(\App\Core\Pagination::pageUrl($pageNumber)) ?>"><?= $pageNumber ?></a>
    <?php $previousPage = $pageNumber; endforeach; ?>
    <?php if ($pagination['page'] < $pagination['total_pages']): ?>
        <a class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-gray-600" rel="next" href="<?= h(\App\Core\Pagination::pageUrl($pagination['page'] + 1)) ?>" aria-label="Next page">&rarr;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

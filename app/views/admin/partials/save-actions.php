<?php $saveActions = ($defaultSaveAction ?? 'return') === 'continue'
    ? ['continue' => '保存并继续编辑', 'return' => '保存并返回']
    : ['return' => '保存并返回', 'continue' => '保存并继续编辑']; ?>
<div class="flex flex-wrap gap-2" data-save-actions>
    <?php foreach ($saveActions as $saveAction => $saveLabel): ?>
        <button type="submit" name="save_action" value="<?= h($saveAction) ?>" class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-indigo-700">
            <i class="fas fa-save"></i><span><?= h($saveLabel) ?></span>
        </button>
    <?php endforeach; ?>
</div>

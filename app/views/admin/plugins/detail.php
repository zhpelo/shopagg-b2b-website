<?php
$plugin = is_array($plugin ?? null) ? $plugin : [];
$sections = is_array($plugin['sections'] ?? null) ? $plugin['sections'] : [];
$resourceId = (int)($plugin['id'] ?? 0);
$name = (string)($plugin['name'] ?? '未命名插件');
$version = (string)($plugin['version'] ?? '');
$vendor = (string)($plugin['vendor'] ?? $plugin['author'] ?? $plugin['developer'] ?? 'SHOPAGG');
$description = trim((string)($plugin['description'] ?? $plugin['short_description'] ?? ''));
$image = (string)($plugin['cover_image'] ?? '');
$iconImage = (string)($plugin['icon_image'] ?? $plugin['icon_url'] ?? '');
$isFree = !empty($plugin['is_free']) || (float)($plugin['price'] ?? 0) <= 0;
$formattedPrice = trim((string)($plugin['price_formatted'] ?? ''));
$priceText = $isFree ? '免费' : ($formattedPrice !== '' ? $formattedPrice : '¥' . number_format((float)($plugin['price'] ?? 0), 2));
$pluginAccess = is_array($pluginAccess ?? null) ? $pluginAccess : ['status' => ($isFree ? 'download' : (!empty($hasToken) ? 'purchase' : 'token_required')), 'bound_domain' => ''];
$access = (string)($pluginAccess['status'] ?? 'token_required');
$boundDomain = (string)($pluginAccess['bound_domain'] ?? '');
$siteDomain = (string)($siteDomain ?? base_url());
$licenseSite = $isFree ? '无需授权' : ($boundDomain !== '' ? $boundDomain : (in_array($access, ['purchase', 'download'], true) ? '未绑定' : '未验证'));
$installedPlugin = is_array($installedPlugin ?? null) ? $installedPlugin : null;
$installedVersion = (string)($installedPlugin['installed_version'] ?? '');
$details = trim((string)($plugin['details'] ?? $sections['description'] ?? $description));
$details = preg_replace('~<\s*br\s*/?\s*>|</\s*(?:p|div|li|h[1-6])\s*>~i', "\n", $details) ?? $details;
$details = trim(html_entity_decode(strip_tags($details), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$installation = trim((string)($sections['installation'] ?? ''));
$changelog = trim((string)($sections['changelog'] ?? ''));
$returnTo = '/admin/app-store/plugins/' . $resourceId;
?>
<div class="space-y-6">
    <?php if (isset($_GET['success'])): ?>
        <div class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-100 text-emerald-600"><i class="fas fa-check"></i></span>
            <span><?= h($_GET['success']) ?></span>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <div class="flex items-center gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-rose-100 text-rose-600"><i class="fas fa-triangle-exclamation"></i></span>
            <span><?= h($_GET['error']) ?></span>
        </div>
    <?php endif; ?>

    <?php
    if (!empty($wechatPay)) {
        require APP_ROOT . '/app/views/admin/app-store/partials/wechat-pay-banner.php';
    }
    ?>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="grid lg:grid-cols-2">
            <div class="relative aspect-[16/10] overflow-hidden bg-gradient-to-br from-indigo-50 via-violet-100 to-indigo-300">
                <?php if ($image !== ''): ?>
                    <img class="h-full w-full object-cover object-top" src="<?= h($image) ?>" alt="">
                <?php else: ?>
                    <div class="flex h-full flex-col items-center justify-center gap-4 text-indigo-600" aria-hidden="true">
                        <i class="fas fa-plug text-6xl"></i>
                        <span class="text-xl font-bold tracking-wide">SHOPAGG</span>
                    </div>
                <?php endif; ?>
                <div class="absolute left-5 top-5 flex flex-wrap gap-2">
                    <span class="bg-white px-3 py-1.5 text-sm font-semibold text-slate-800 shadow-sm">插件</span>
                    <span class="px-3 py-1.5 text-sm font-semibold text-white shadow-sm <?= $isFree ? 'bg-emerald-500' : 'bg-indigo-600' ?>"><?= h($priceText) ?></span>
                </div>
            </div>

            <div class="flex flex-col p-6 sm:p-8">
                <a class="text-sm font-semibold text-slate-500 hover:text-slate-900" href="<?= url('/admin/app-store?type=plugin') ?>"><i class="fas fa-arrow-left mr-2" aria-hidden="true"></i>返回应用商店</a>
                <div class="mt-6 flex items-center gap-4">
                    <?php if ($iconImage !== ''): ?>
                        <img class="h-16 w-16 shrink-0 rounded-2xl border border-slate-200 bg-white object-cover shadow-sm" src="<?= h($iconImage) ?>" alt="<?= h($name) ?>">
                    <?php else: ?>
                        <span class="inline-flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-indigo-50 text-indigo-600" aria-hidden="true">
                            <i class="fas fa-plug text-2xl"></i>
                        </span>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <h1 class="text-2xl font-bold text-slate-900 sm:text-3xl"><?= h($name) ?></h1>
                        <p class="mt-1 text-sm text-slate-500"><?= $version !== '' ? '最新版本 v' . h($version) . ' · ' : '' ?><?= h($vendor) ?></p>
                    </div>
                </div>
                <p class="mt-6 text-base leading-7 text-slate-600"><?= h($description !== '' ? $description : '暂无插件简介') ?></p>

                <div class="mt-6 grid grid-cols-3 gap-3 text-sm">
                    <div class="rounded-lg bg-slate-50 px-4 py-3"><p class="text-xs text-slate-400">安装量</p><p class="mt-1 font-semibold text-slate-800"><?= number_format(max(0, (int)($plugin['installs_count'] ?? 0))) ?></p></div>
                    <div class="rounded-lg bg-slate-50 px-4 py-3"><p class="text-xs text-slate-400">本地状态</p><p class="mt-1 font-semibold text-slate-800"><?= $installedPlugin === null ? '未安装' : (!empty($needsUpdate) ? '可更新' : '已安装' . ($installedVersion !== '' ? ' · v' . h($installedVersion) : '')) ?></p></div>
                    <div class="rounded-lg bg-slate-50 px-4 py-3"><p class="text-xs text-slate-400">授权站点</p><p class="mt-1 truncate font-semibold text-slate-800"><?= h($licenseSite) ?></p></div>
                </div>

                <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                    <?php if ($access === 'token_required'): ?>
                        <p class="font-semibold text-amber-700">当前站点还未绑定 API Token。</p>
                        <p class="mt-1">请先连接 SHOPAGG 账户，绑定成功后将自动返回本页继续购买或安装。</p>
                    <?php elseif ($access === 'invalid_token'): ?>
                        <p class="font-semibold text-amber-700">当前 API Token 无效或已失效。</p>
                        <p class="mt-1">请重新生成并绑定拥有该插件授权的 SHOPAGG 账户 Token。</p>
                    <?php elseif ($access === 'domain_mismatch'): ?>
                        <p class="font-semibold text-amber-700">插件授权已绑定到其他站点。</p>
                        <p class="mt-1">已绑定 <?= h($boundDomain) ?>，当前站点为 <?= h($siteDomain) ?>。</p>
                    <?php elseif ($access === 'check_failed'): ?>
                        <p class="font-semibold text-amber-700">暂时无法验证插件授权。</p>
                        <p class="mt-1">请点击下方按钮重试或稍后再试。</p>
                    <?php elseif ($access === 'purchase'): ?>
                        <p class="font-semibold text-amber-700">此插件需要购买授权。</p>
                        <p class="mt-1">授权会按当前站点域名绑定：<?= h($siteDomain) ?></p>
                    <?php elseif ($installedPlugin !== null): ?>
                        <p class="font-semibold text-emerald-700"><?= !empty($needsUpdate) ? '当前插件有新版本可更新。' : '此插件已经安装到本地。' ?></p>
                    <?php else: ?>
                        <p class="font-semibold text-emerald-700">当前账户可以下载此插件。</p>
                        <p class="mt-1">点击下载安装后，系统会自动校验签名并安装到插件目录。</p>
                    <?php endif; ?>
                </div>

                <div class="mt-auto space-y-3 pt-6">
                    <?php if (in_array($access, ['token_required', 'invalid_token'], true)): ?>
                        <?php
                        $oauthReturnTo = $returnTo;
                        $oauthButtonLabel = $access === 'invalid_token' ? '重新一键授权 SHOPAGG 账户' : '使用 SHOPAGG 账户一键授权';
                        $oauthButtonClass = 'inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-3 font-semibold text-white hover:bg-indigo-700';
                        require APP_ROOT . '/app/views/admin/app-store/partials/oauth-connect-button.php';
                        ?>
                        <a class="block text-center text-xs font-semibold text-slate-500 hover:text-slate-800" href="<?= url('/admin/app-store/settings?return_to=' . rawurlencode($returnTo)) ?>">
                            或手动填写 API Token
                        </a>
                    <?php elseif ($access === 'check_failed'): ?>
                        <a class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-5 py-3 font-semibold text-slate-700 hover:bg-slate-50" href="<?= url($returnTo) ?>">
                            <i class="fas fa-rotate" aria-hidden="true"></i>重新检查授权
                        </a>
                    <?php elseif ($access === 'purchase'): ?>
                        <form action="<?= url('/admin/app-store/plugins/purchase') ?>" method="post" class="space-y-3">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="resource_id" value="<?= $resourceId ?>">
                            <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                            <select name="payment_method" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100">
                                <option value="alipay">支付宝</option>
                                <option value="wechat">微信支付（扫码付款）</option>
                            </select>
                            <button class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-amber-500 px-5 py-3 font-semibold text-white hover:bg-amber-600" type="submit">
                                <i class="fas fa-credit-card" aria-hidden="true"></i>立即购买授权 · <?= h($priceText) ?>
                            </button>
                        </form>
                    <?php elseif ($access === 'download' && ($installedPlugin === null || !empty($needsUpdate))): ?>
                        <form action="<?= url('/admin/app-store/plugins/install') ?>" method="post">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="resource_id" value="<?= $resourceId ?>">
                            <input type="hidden" name="from_detail" value="1">
                            <button class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-3 font-semibold text-white hover:bg-indigo-700" type="submit"><i class="fas fa-download" aria-hidden="true"></i><?= $installedPlugin === null ? '下载安装' : '安装最新版本' ?></button>
                        </form>
                    <?php elseif ($installedPlugin !== null): ?>
                        <a class="inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 px-5 py-3 font-semibold text-white hover:bg-indigo-700" href="<?= url('/admin/app-store/plugins') ?>">管理已安装插件</a>
                    <?php endif; ?>
                    <?php if ($installedPlugin !== null && !empty($needsUpdate)): ?><a class="block text-center text-sm font-semibold text-slate-500 hover:text-slate-800" href="<?= url('/admin/app-store/plugins') ?>">管理已安装插件</a><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php
    $pluginScreenshots = [];
    foreach ((array)($plugin['screenshots'] ?? []) as $shot) {
        if (is_string($shot) && trim($shot) !== '') {
            $pluginScreenshots[] = ['url' => trim($shot), 'caption' => ''];
        } elseif (is_array($shot) && trim((string)($shot['url'] ?? '')) !== '') {
            $pluginScreenshots[] = [
                'url' => trim((string)$shot['url']),
                'caption' => trim((string)($shot['caption'] ?? '')),
            ];
        }
    }
    ?>
    <?php if ($pluginScreenshots !== []): ?>
        <section class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="text-lg font-bold text-slate-900">插件截图</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <?php foreach ($pluginScreenshots as $shot): ?>
                    <figure class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                        <a href="<?= h($shot['url']) ?>" target="_blank" rel="noreferrer">
                            <img src="<?= h($shot['url']) ?>" alt="<?= h($shot['caption'] !== '' ? $shot['caption'] : $name) ?>" class="aspect-[16/10] w-full object-cover object-top" loading="lazy">
                        </a>
                        <?php if ($shot['caption'] !== ''): ?>
                            <figcaption class="px-4 py-3 text-sm text-slate-600"><?= h($shot['caption']) ?></figcaption>
                        <?php endif; ?>
                    </figure>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
        <h2 class="text-lg font-bold text-slate-900">插件详情</h2>
        <p class="mt-4 whitespace-pre-line text-sm leading-7 text-slate-600"><?= h($details !== '' ? $details : ($description !== '' ? $description : '暂无详情内容')) ?></p>
        <?php if ($installation !== ''): ?>
            <div class="mt-6 border-t border-slate-100 pt-6"><h3 class="font-semibold text-slate-900">安装说明</h3><p class="mt-2 whitespace-pre-line text-sm leading-7 text-slate-600"><?= h(strip_tags($installation)) ?></p></div>
        <?php endif; ?>
        <?php if ($changelog !== ''): ?>
            <div class="mt-6 border-t border-slate-100 pt-6"><h3 class="font-semibold text-slate-900">更新日志</h3><p class="mt-2 whitespace-pre-line text-sm leading-7 text-slate-600"><?= h(strip_tags($changelog)) ?></p></div>
        <?php endif; ?>
    </section>
</div>

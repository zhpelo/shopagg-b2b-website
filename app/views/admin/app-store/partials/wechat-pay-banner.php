<?php
/**
 * Shared WeChat Pay QR code + automatic license polling banner for App Store detail pages.
 *
 * @var array $wechatPay
 * @var int $resourceId
 * @var string $returnTo
 */
if (empty($wechatPay) || !is_array($wechatPay)) {
    return;
}

$codeUrl = (string)($wechatPay['code_url'] ?? '');
$orderId = (string)($wechatPay['order_id'] ?? '');
$resourceName = (string)($wechatPay['resource_name'] ?? 'SHOPAGG 应用商店资源');
$qrSvg = $codeUrl !== '' ? \App\Services\QrCodeSvg::render($codeUrl, 176) : '';
$checkUrl = url('/admin/app-store/licenses/check?resource_id=' . (int)$resourceId);
?>
<div id="app-store-wechat-pay-banner" class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-900" data-check-url="<?= h($checkUrl) ?>">
    <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
        <?php if ($qrSvg !== ''): ?>
            <div class="shrink-0 self-center rounded-xl border border-emerald-200 bg-white p-3 shadow-sm sm:self-start">
                <?= $qrSvg ?>
                <p class="mt-2 text-center text-xs font-semibold text-emerald-700">微信扫一扫付款</p>
            </div>
        <?php endif; ?>

        <div class="min-w-0 flex-1 space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="text-base font-bold text-emerald-900">微信支付订单已创建：<?= h($resourceName) ?></p>
                    <p class="mt-1 text-xs text-emerald-700">订单号：<span class="font-mono font-semibold"><?= h($orderId) ?></span></p>
                </div>
                <form action="<?= url('/admin/app-store/wechat-pay/dismiss') ?>" method="post">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="resource_id" value="<?= (int)$resourceId ?>">
                    <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                    <button type="submit" class="rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">关闭提示</button>
                </form>
            </div>

            <p id="wechat-pay-poll-status" class="flex items-center gap-2 text-emerald-800">
                <i class="fas fa-circle-notch fa-spin text-emerald-600" aria-hidden="true"></i>
                <span>等待微信扫码支付，付款成功后页面将自动解锁下载安装…</span>
            </p>

            <div class="flex flex-wrap items-center gap-2">
                <button id="wechat-pay-check-now" type="button" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                    <i class="fas fa-rotate" aria-hidden="true"></i>
                    我已完成支付，立即检查授权
                </button>
                <?php if ($codeUrl !== ''): ?>
                    <button type="button" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-white px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100" onclick="if(navigator.clipboard){navigator.clipboard.writeText(this.dataset.url).then(()=>{this.textContent='已复制支付链接';});}" data-url="<?= h($codeUrl) ?>">
                        <i class="fas fa-copy" aria-hidden="true"></i>
                        复制支付链接
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($qrSvg === '' && $codeUrl !== ''): ?>
                <p class="break-all rounded-lg bg-white px-3 py-2 font-mono text-xs text-emerald-900"><?= h($codeUrl) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
    const banner = document.getElementById('app-store-wechat-pay-banner');
    if (!banner) return;
    const checkUrl = banner.getAttribute('data-check-url');
    const statusEl = document.getElementById('wechat-pay-poll-status');
    const checkBtn = document.getElementById('wechat-pay-check-now');
    let attempts = 0;
    let timer = null;
    let inFlight = false;

    async function checkLicense(manual) {
        if (inFlight || !checkUrl) return;
        inFlight = true;
        if (manual && checkBtn) {
            checkBtn.disabled = true;
        }
        try {
            const res = await fetch(checkUrl, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.status === 'download') {
                if (timer) clearInterval(timer);
                if (statusEl) {
                    statusEl.innerHTML = '<i class="fas fa-circle-check text-emerald-600"></i><span>支付成功，已检测到有效授权！正在刷新页面解锁下载…</span>';
                }
                window.setTimeout(function () { window.location.reload(); }, 600);
                return;
            }
            if (manual && statusEl) {
                statusEl.innerHTML = '<i class="fas fa-clock text-emerald-600"></i><span>暂未检测到已生效授权，若刚完成付款请等待数秒后自动刷新或再次点击检查。</span>';
            }
        } catch (e) {
            // Keep polling quietly on transient network hiccups
        } finally {
            inFlight = false;
            if (manual && checkBtn) {
                checkBtn.disabled = false;
            }
        }
    }

    if (checkBtn) {
        checkBtn.addEventListener('click', function () { checkLicense(true); });
    }

    timer = window.setInterval(function () {
        if (document.hidden) return;
        attempts++;
        if (attempts > 100) {
            clearInterval(timer);
            if (statusEl) {
                statusEl.innerHTML = '<i class="fas fa-clock text-emerald-600"></i><span>自动轮询已暂停，完成支付后请点击上方“立即检查授权”。</span>';
            }
            return;
        }
        checkLicense(false);
    }, 3000);
})();
</script>

<?php
/**
 * Reusable Google-style popup button for one-click SHOPAGG account authorization.
 *
 * @var string $oauthReturnTo
 * @var string $oauthButtonLabel
 * @var string $oauthButtonClass
 */
$oauthReturnTo = isset($oauthReturnTo) && is_string($oauthReturnTo) ? $oauthReturnTo : '/admin/app-store/settings';
$oauthButtonLabel = isset($oauthButtonLabel) && is_string($oauthButtonLabel) ? $oauthButtonLabel : '使用 SHOPAGG 账户一键授权';
$oauthButtonClass = isset($oauthButtonClass) && is_string($oauthButtonClass)
    ? $oauthButtonClass
    : 'inline-flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-3 font-semibold text-white transition hover:bg-indigo-700';
$popupUrl = url('/admin/app-store/oauth/start?mode=popup&return_to=' . rawurlencode($oauthReturnTo));
$redirectUrl = url('/admin/app-store/oauth/start?mode=redirect&return_to=' . rawurlencode($oauthReturnTo));
?>
<button
    type="button"
    class="<?= h($oauthButtonClass) ?>"
    data-shopagg-oauth-popup="<?= h($popupUrl) ?>"
    data-shopagg-oauth-redirect="<?= h($redirectUrl) ?>"
>
    <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
    <span><?= h($oauthButtonLabel) ?></span>
</button>
<script>
(function () {
    if (window.__shopaggOAuthBound) return;
    window.__shopaggOAuthBound = true;

    document.addEventListener('click', function (event) {
        const btn = event.target.closest('[data-shopagg-oauth-popup]');
        if (!btn) return;
        event.preventDefault();

        const popupUrl = btn.getAttribute('data-shopagg-oauth-popup');
        const redirectUrl = btn.getAttribute('data-shopagg-oauth-redirect');
        const width = 520;
        const height = 680;
        const left = Math.max(0, Math.round(window.screenX + (window.outerWidth - width) / 2));
        const top = Math.max(0, Math.round(window.screenY + (window.outerHeight - height) / 2));
        const features = 'width=' + width + ',height=' + height + ',left=' + left + ',top=' + top + ',resizable=yes,scrollbars=yes';

        const popup = window.open(popupUrl, 'shopagg_app_store_oauth', features);
        if (!popup || popup.closed || typeof popup.closed === 'undefined') {
            window.location.href = redirectUrl;
        } else {
            popup.focus();
        }
    });

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin) return;
        const data = event.data;
        if (!data || data.type !== 'shopagg_oauth_result') return;

        const target = data.redirect_url || window.location.href;
        window.location.href = target;
    });
})();
</script>

<?php
declare(strict_types=1);

namespace App\Services;

/**
 * OAuth 2.0 Authorization Code + PKCE (S256) client state manager for one-click SHOPAGG account linking.
 */
final class AppStoreOAuthService {
    public const AUTHORIZE_URL = 'https://www.shopagg.com/app-store/authorize';
    private const SESSION_KEY = 'app_store_oauth';
    private const STATE_TTL_SECONDS = 600;

    public static function startAuthorization(
        string $mode,
        string $returnTo,
        string $siteName,
        string $siteUrl,
        string $callbackUrl,
        string $authorizeBaseUrl = self::AUTHORIZE_URL
    ): string {
        $normalizedMode = $mode === 'popup' ? 'popup' : 'redirect';
        $safeReturnTo = AppStorePurchaseService::safeReturnPath($returnTo, '/admin/app-store/settings');
        $state = bin2hex(random_bytes(24));
        $codeVerifier = self::base64UrlEncode(random_bytes(48));
        $codeChallenge = self::codeChallenge($codeVerifier);

        $_SESSION[self::SESSION_KEY] = [
            'state' => $state,
            'code_verifier' => $codeVerifier,
            'callback_url' => $callbackUrl,
            'mode' => $normalizedMode,
            'return_to' => $safeReturnTo,
            'created_at' => time(),
        ];

        $query = http_build_query([
            'callback_url' => $callbackUrl,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'site_name' => mb_substr(trim($siteName), 0, 100),
            'site_url' => mb_substr(trim($siteUrl), 0, 255),
        ]);

        return $authorizeBaseUrl . (str_contains($authorizeBaseUrl, '?') ? '&' : '?') . $query;
    }

    /**
     * Validate and atomically consume the pending OAuth state stored in session.
     *
     * @return array{state: string, code_verifier: string, callback_url: string, mode: string, return_to: string, created_at: int}
     */
    public static function consumePendingState(string $returnedState): array {
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        if (!is_array($pending)) {
            throw new \RuntimeException('授权会话不存在或已过期，请重新点击一键授权。');
        }

        $createdAt = (int)($pending['created_at'] ?? 0);
        if ($createdAt <= 0 || (time() - $createdAt) > self::STATE_TTL_SECONDS) {
            throw new \RuntimeException('授权已超时（超过 10 分钟），请重新点击一键授权。');
        }

        $expectedState = (string)($pending['state'] ?? '');
        if ($expectedState === '' || $returnedState === '' || !hash_equals($expectedState, $returnedState)) {
            throw new \RuntimeException('授权状态校验失败（state 不匹配），请重新发起授权。');
        }

        return [
            'state' => $expectedState,
            'code_verifier' => (string)($pending['code_verifier'] ?? ''),
            'callback_url' => (string)($pending['callback_url'] ?? ''),
            'mode' => (string)($pending['mode'] ?? 'redirect'),
            'return_to' => AppStorePurchaseService::safeReturnPath((string)($pending['return_to'] ?? ''), '/admin/app-store/settings'),
            'created_at' => $createdAt,
        ];
    }

    public static function peekModeAndReturnTo(): array {
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($pending)) {
            return ['mode' => 'redirect', 'return_to' => '/admin/app-store/settings'];
        }
        return [
            'mode' => (string)($pending['mode'] ?? 'redirect'),
            'return_to' => AppStorePurchaseService::safeReturnPath((string)($pending['return_to'] ?? ''), '/admin/app-store/settings'),
        ];
    }

    public static function codeChallenge(string $verifier): string {
        return self::base64UrlEncode(hash('sha256', $verifier, true));
    }

    private static function base64UrlEncode(string $binary): string {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}

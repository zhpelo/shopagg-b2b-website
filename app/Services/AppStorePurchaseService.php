<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Shared App Store license verification, purchase initiation, WeChat Pay session state,
 * and safe return_to handling for both themes and plugins.
 */
final class AppStorePurchaseService {
    private const SESSION_KEY = 'app_store_wechat_pay';
    private const WECHAT_PAY_TTL = 1800;

    /**
     * Resolve whether the current site can download, must purchase, or needs token setup.
     */
    public static function resolveAccess(AppStoreClient $client, int $resourceId, array $resource, string $siteDomain): array {
        if (!$client->hasToken()) {
            return ['status' => 'token_required', 'bound_domain' => ''];
        }

        $requiresLicense = $resource['license_required'] ?? (empty($resource['is_free']) && (float)($resource['price'] ?? 0) > 0);
        if (!$requiresLicense) {
            self::clearWechatPayState($resourceId);
            return ['status' => 'download', 'bound_domain' => ''];
        }

        $response = $client->verifyResourceLicense($resourceId);
        $license = is_array($response['data'] ?? null) ? $response['data'] : [];
        if (($response['status'] ?? 0) === 401) {
            return ['status' => 'invalid_token', 'bound_domain' => ''];
        }
        if (($response['status'] ?? 0) === 403 && ($license['valid'] ?? null) === false) {
            return ['status' => 'purchase', 'bound_domain' => ''];
        }
        if (empty($response['ok']) || ($license['valid'] ?? null) !== true) {
            return ['status' => 'check_failed', 'bound_domain' => ''];
        }

        $currentDomain = self::normalizeDomain($siteDomain);
        $boundDomain = (string)($license['bound_domain'] ?? '');
        $matches = $boundDomain === '' || $boundDomain === $currentDomain;
        if ($matches) {
            self::clearWechatPayState($resourceId);
        }

        return [
            'status' => $matches ? 'download' : 'domain_mismatch',
            'bound_domain' => $boundDomain,
        ];
    }

    /**
     * Create an App Store order and initiate Alipay or WeChat Pay.
     *
     * @return array{mode: 'owned'|'alipay'|'wechat', form_html?: string, wechat_pay?: array<string, mixed>, message: string}
     */
    public static function initiatePurchase(
        AppStoreClient $client,
        int $resourceId,
        string $paymentMethod,
        string $resourceType,
        string $fallbackName
    ): array {
        if (!in_array($paymentMethod, ['alipay', 'wechat'], true)) {
            $paymentMethod = 'alipay';
        }

        $orderResponse = $client->createOrder($resourceId);
        if (empty($orderResponse['ok'])) {
            throw new \RuntimeException(self::responseMessage($orderResponse));
        }

        $orderPayload = is_array($orderResponse['data'] ?? null) ? $orderResponse['data'] : [];
        if (!empty($orderPayload['owned'])) {
            self::clearWechatPayState($resourceId);
            return [
                'mode' => 'owned',
                'message' => '该资源已拥有授权，可以直接下载安装',
            ];
        }

        $order = is_array($orderPayload['order'] ?? null) ? $orderPayload['order'] : [];
        $orderId = (string)($order['id'] ?? '');
        if ($orderId === '') {
            throw new \RuntimeException('App Store 订单创建成功但未返回订单号');
        }

        $payResponse = $client->payOrder($orderId, $paymentMethod);
        if (empty($payResponse['ok'])) {
            throw new \RuntimeException(self::responseMessage($payResponse));
        }

        $payPayload = is_array($payResponse['data'] ?? null) ? $payResponse['data'] : [];
        if ($paymentMethod === 'alipay') {
            $formHtml = (string)($payPayload['form_html'] ?? '');
            if ($formHtml === '') {
                throw new \RuntimeException('支付宝支付表单生成失败');
            }
            return [
                'mode' => 'alipay',
                'form_html' => $formHtml,
                'message' => '',
            ];
        }

        $codeUrl = (string)($payPayload['code_url'] ?? '');
        if ($codeUrl === '') {
            throw new \RuntimeException('微信支付二维码生成失败');
        }

        $wechatState = [
            'resource_id' => $resourceId,
            'resource_type' => $resourceType,
            'order_id' => $orderId,
            'resource_name' => (string)($orderPayload['resource_name'] ?? $fallbackName),
            'code_url' => $codeUrl,
            'created_at' => time(),
        ];
        $_SESSION[self::SESSION_KEY] = $wechatState;

        return [
            'mode' => 'wechat',
            'wechat_pay' => $wechatState,
            'message' => '微信支付订单已创建，请使用微信扫描下方二维码完成付款',
        ];
    }

    /**
     * Return active WeChat Pay session state scoped to the given resource (or any if null).
     */
    public static function wechatPayState(?int $resourceId = null, ?string $resourceType = null): ?array {
        $state = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($state)) {
            return null;
        }
        if (isset($state['created_at']) && (time() - (int)$state['created_at']) > self::WECHAT_PAY_TTL) {
            unset($_SESSION[self::SESSION_KEY]);
            return null;
        }
        if ($resourceId !== null && isset($state['resource_id']) && (int)$state['resource_id'] !== $resourceId) {
            return null;
        }
        if ($resourceType !== null && isset($state['resource_type']) && (string)$state['resource_type'] !== $resourceType) {
            return null;
        }
        return $state;
    }

    public static function clearWechatPayState(?int $resourceId = null): void {
        $state = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($state)) {
            return;
        }
        if ($resourceId === null || !isset($state['resource_id']) || (int)$state['resource_id'] === $resourceId) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    public static function safeReturnPath(string $raw, string $fallback = '/admin/app-store'): string {
        $raw = trim($raw);
        if ($raw === '') {
            return $fallback;
        }

        $parts = parse_url($raw);
        if (!is_array($parts)) {
            return $fallback;
        }

        $path = (string)($parts['path'] ?? '');
        $basePath = base_path();
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        if (!str_starts_with($path, '/admin/app-store')) {
            return $fallback;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        return $path . $query;
    }

    public static function pathWithMessage(string $path, string $key, string $message): string {
        $separator = str_contains($path, '?') ? '&' : '?';
        return $path . $separator . rawurlencode($key) . '=' . urlencode($message);
    }

    public static function responseMessage(array $response): string {
        $data = $response['data'] ?? null;
        if (is_array($data) && isset($data['message']) && trim((string)$data['message']) !== '') {
            return (string)$data['message'];
        }
        if (($response['message'] ?? '') !== '') {
            return (string)$response['message'];
        }
        $status = (int)($response['status'] ?? 0);
        return $status > 0 ? 'App Store 请求失败，HTTP ' . $status : 'App Store 请求失败';
    }

    public static function renderAlipayForm(string $formHtml, string $returnPath, string $resourceLabel = '主题或插件'): void {
        $backUrl = url($returnPath);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
        echo '<title>正在跳转支付宝</title>';
        echo '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#f8fafc;color:#0f172a;margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh}.box{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:32px;box-shadow:0 18px 50px rgba(15,23,42,.08);max-width:520px;text-align:center}.box p{color:#64748b;line-height:1.7}.back{display:inline-block;margin-top:16px;color:#4f46e5;font-size:14px;font-weight:600;text-decoration:none}</style>';
        echo '</head><body><div class="box"><h1>正在跳转支付宝</h1><p>支付完成后返回详情页刷新，即可立即下载安装已授权的' . h($resourceLabel) . '。</p>';
        echo '<a class="back" href="' . h($backUrl) . '">返回详情页</a>';
        echo $formHtml;
        echo '</div></body></html>';
        exit;
    }

    public static function normalizeDomain(string $siteDomain): string {
        $host = strtolower((string)parse_url($siteDomain, PHP_URL_HOST));
        $path = trim((string)parse_url($siteDomain, PHP_URL_PATH), '/');
        return $path === '' ? $host : $host . '/' . $path;
    }
}

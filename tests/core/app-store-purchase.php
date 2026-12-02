<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Services\AppStorePurchaseService;
use App\Services\QrCodeSvg;

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $checks++;
};

// 1. QR Code SVG generation for WeChat Pay URLs
$wechatUrl = 'weixin://wxpay/bizpayurl?pr=ShopAggTest20261203';
$matrix = QrCodeSvg::encodeMatrix($wechatUrl);
$check(is_array($matrix) && count($matrix) >= 29, 'WeChat Pay URL encodes into valid QR matrix');
$size = count($matrix);
// Top-left 7x7 finder corners must be dark
$check($matrix[0][0] && $matrix[0][6] && $matrix[6][0] && $matrix[6][6] && $matrix[3][3], 'Finder pattern corners and center are dark');
$check(!$matrix[1][1] && !$matrix[1][5] && !$matrix[5][1], 'Finder pattern inner ring is light');
// Dark module at (size - 8, 8)
$check($matrix[$size - 8][8] === true, 'QR dark module is set');

$svg = QrCodeSvg::render($wechatUrl, 176);
$check(str_starts_with($svg, '<svg ') && str_contains($svg, 'width="176"') && str_contains($svg, '</svg>'), 'QR SVG renders valid markup');
$check(QrCodeSvg::render('') === '', 'Empty payload returns empty SVG');
$check(QrCodeSvg::render(str_repeat('a', 300)) === '', 'Oversized payload degrades gracefully');

// 2. Safe return_to validation (prevents open redirects)
$check(AppStorePurchaseService::safeReturnPath('/admin/app-store/themes/12') === '/admin/app-store/themes/12', 'Allows theme detail return path');
$check(AppStorePurchaseService::safeReturnPath('/admin/app-store/plugins/8?tab=1') === '/admin/app-store/plugins/8?tab=1', 'Allows plugin detail return path with query');
$check(AppStorePurchaseService::safeReturnPath('https://evil.example/admin/app-store/themes/1') === '/admin/app-store/themes/1', 'Strips external host while keeping safe local path');
$check(AppStorePurchaseService::safeReturnPath('/admin/settings-general', '/admin/app-store') === '/admin/app-store', 'Rejects non-app-store paths');
$check(AppStorePurchaseService::safeReturnPath('javascript:alert(1)', '/admin/app-store') === '/admin/app-store', 'Rejects javascript URI');

// 3. Domain normalization matches license check rules
$check(AppStorePurchaseService::normalizeDomain('https://ShopAgg.Example.COM/') === 'shopagg.example.com', 'Normalizes host to lowercase');
$check(AppStorePurchaseService::normalizeDomain('https://Example.COM/b2b/') === 'example.com/b2b', 'Preserves subdirectory path');

// 4. WeChat Pay session scoping & clearing
$_SESSION = [];
$_SESSION['app_store_wechat_pay'] = [
    'resource_id' => 42,
    'resource_type' => 'plugin',
    'order_id' => 'ORD-2026-001',
    'resource_name' => 'Pro Inquiry Plugin',
    'code_url' => $wechatUrl,
    'created_at' => time(),
];
$check(AppStorePurchaseService::wechatPayState(42, 'plugin') !== null, 'Returns WeChat Pay state for matching plugin');
$check(AppStorePurchaseService::wechatPayState(99, 'plugin') === null, 'Isolates WeChat Pay state across different resource IDs');
$check(AppStorePurchaseService::wechatPayState(42, 'theme') === null, 'Isolates WeChat Pay state across resource types');

AppStorePurchaseService::clearWechatPayState(99);
$check(AppStorePurchaseService::wechatPayState(42, 'plugin') !== null, 'Clearing unrelated resource keeps active state');
AppStorePurchaseService::clearWechatPayState(42);
$check(AppStorePurchaseService::wechatPayState(42, 'plugin') === null, 'Clearing matching resource removes state');

// Expired state auto-clears
$_SESSION['app_store_wechat_pay'] = [
    'resource_id' => 42,
    'resource_type' => 'plugin',
    'created_at' => time() - 2000,
];
$check(AppStorePurchaseService::wechatPayState(42, 'plugin') === null, 'Expired WeChat Pay session auto-clears');

echo "PASS app-store-purchase: {$checks} checks; QR SVG, safe return_to, domain normalization, WeChat Pay scoping\n";

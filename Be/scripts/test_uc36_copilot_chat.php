<?php

/**
 * Script kiểm thử UC36: Chat AI Copilot cho quản lý (qua HTTP thật + Sanctum middleware + RateLimiter).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc36_copilot_chat.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com / 123456 (không có quyền 141)
 *   - thukho@gmail.com  / 123456 (không có quyền 141)
 *   - Tự tạo + dọn tài khoản tạm vai trò ke-toan, truong-ca (có quyền 141, non-master)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ChucVu;
use App\Models\KhachHang;
use App\Models\NhaCungCap;
use App\Models\NhanVien;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

$baseUrl = 'http://127.0.0.1:8000/api';
$passed = 0;
$failed = 0;

function httpReq(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $raw, true) ?? ['raw' => $raw]];
}

function check(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== KIỂM THỬ UC36 CHAT AI COPILOT QUẢN LÝ ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuNgan = $login('thungan@gmail.com', '123456');
$tokenThuKho  = $login('thukho@gmail.com', '123456');

$ts = time();
$keToanRoleId  = ChucVu::where('slug_chuc_vu', 'ke-toan')->value('id');
$truongCaRoleId= ChucVu::where('slug_chuc_vu', 'truong-ca')->value('id');

$keToanTemp = NhanVien::create([
    'ho_va_ten'     => 'UC36 Ke Toan',
    'email'         => "uc36_kt_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0984000111',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $keToanRoleId,
]);

$truongCaTemp = NhanVien::create([
    'ho_va_ten'     => 'UC36 Truong Ca',
    'email'         => "uc36_tc_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0984000222',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $truongCaRoleId,
]);

$tokenKeToan   = $login($keToanTemp->email, 'StrongPass1');
$tokenTruongCa = $login($truongCaTemp->email, 'StrongPass1');

check((bool) $tokenThuNgan && (bool) $tokenThuKho && (bool) $tokenKeToan && (bool) $tokenTruongCa, '0. Login các vai trò thành công');

$observedLiveSource = 'unknown';
$observedFallbackReason = 'none';

try {
    // 1. Vai trò không có quyền 141 bị chặn
    [$cTn, $dTn] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', ['question' => 'Doanh thu hôm nay?'], $tokenThuNgan);
    check(($dTn['status'] ?? 1) === 0 || in_array($cTn, [401, 403], true), '1a. Thu ngân bị chặn khỏi Copilot chat (quyền 141)', json_encode($dTn));

    [$cTk, $dTk] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', ['question' => 'Tồn kho sao?'], $tokenThuKho);
    check(($dTk['status'] ?? 1) === 0 || in_array($cTk, [401, 403], true), '1b. Thủ kho bị chặn khỏi Copilot chat (quyền 141)', json_encode($dTk));

    // 2. Kế toán gọi thành công, trả về cấu trúc đầy đủ & hoạt động cả khi fallback
    [$cKt, $dKt] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', [
        'question' => 'Tóm tắt doanh thu, lãi gộp và nguyên liệu sắp thiếu?',
        'history'  => [
            ['role' => 'user', 'content' => str_repeat('A', 450)],
        ],
    ], $tokenKeToan);

    $observedLiveSource     = $dKt['source'] ?? 'unknown';
    $observedFallbackReason = $dKt['fallback_reason'] ?? 'none';

    check(
        $cKt === 200
        && ($dKt['status'] ?? 0) === 1
        && !empty($dKt['reply'])
        && in_array($dKt['source'] ?? '', ['gemini', 'fallback'], true)
        && !empty($dKt['tu_ngay'])
        && !empty($dKt['den_ngay'])
        && is_array($dKt['context_summary'] ?? null),
        '2. Kế toán (quyền 141) gọi /admin/ai/copilot/chat thành công',
        "http={$cKt} body=" . json_encode($dKt)
    );

    // 3. Kiểm tra prompt ngữ cảnh gửi Gemini không chứa tên/SĐT/email nhân viên, khách hàng, SĐT NCC
    $svc = app(\App\Services\AiCopilotService::class);
    $ref = new ReflectionClass($svc);
    $mCollect = $ref->getMethod('collectAggregatedMetrics');
    $mCollect->setAccessible(true);
    $mFormat = $ref->getMethod('formatContextPrompt');
    $mFormat->setAccessible(true);
    $metrics = $mCollect->invoke($svc, now()->subDays(6)->startOfDay(), now()->endOfDay());
    $ctxPrompt = $mFormat->invoke($svc, $metrics, now()->subDays(6)->format('Y-m-d'), now()->format('Y-m-d'));

    $sampleCustomer = KhachHang::whereNotNull('so_dien_thoai')->first();
    $sampleStaff    = NhanVien::where('email', 'thungan@gmail.com')->first();
    $sampleNcc      = NhaCungCap::whereNotNull('so_dien_thoai')->where('so_dien_thoai', '!=', '')->first();

    $hasPii = false;
    if ($sampleCustomer && ($sampleCustomer->email && str_contains($ctxPrompt, $sampleCustomer->email) || $sampleCustomer->so_dien_thoai && str_contains($ctxPrompt, $sampleCustomer->so_dien_thoai))) {
        $hasPii = true;
    }
    if ($sampleStaff && (str_contains($ctxPrompt, $sampleStaff->email) || str_contains($ctxPrompt, $sampleStaff->ho_va_ten))) {
        $hasPii = true;
    }
    if ($sampleNcc && str_contains($ctxPrompt, $sampleNcc->so_dien_thoai)) {
        $hasPii = true;
    }
    check(!$hasPii && mb_strlen($ctxPrompt, 'UTF-8') <= 5005, '3. Ngữ cảnh gửi Gemini không chứa PII và nằm trong giới hạn kích thước', 'len=' . mb_strlen($ctxPrompt, 'UTF-8'));

    // 4. Validate độ dài câu hỏi (> 500 ký tự -> 422) & history (> 6 lượt -> 422)
    [$cLong, $dLong] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', [
        'question' => str_repeat('x', 501),
    ], $tokenKeToan);
    check($cLong === 422, '4a. Câu hỏi > 500 ký tự bị chặn 422', "http={$cLong}");

    $tooManyHistory = array_fill(0, 7, ['role' => 'user', 'content' => 'hi']);
    [$cHist, ] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', [
        'question' => 'Hỏi ngắn',
        'history'  => $tooManyHistory,
    ], $tokenKeToan);
    check($cHist === 422, '4b. History > 6 lượt bị chặn 422', "http={$cHist}");

    // 5. Throttle 10 request/phút bằng token truong-ca (request 1..10 -> 200, request 11 -> 429 tiếng Việt)
    $allTenOk = true;
    for ($i = 1; $i <= 10; $i++) {
        [$cLoop, ] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', ['question' => "Hỏi nhanh lần {$i}"], $tokenTruongCa);
        if ($cLoop !== 200) {
            $allTenOk = false;
            break;
        }
    }
    [$cEleven, $dEleven] = httpReq('POST', $baseUrl . '/admin/ai/copilot/chat', ['question' => 'Hỏi lần 11 vượt ngưỡng'], $tokenTruongCa);
    check(
        $allTenOk && $cEleven === 429 && str_contains((string) ($dEleven['message'] ?? ''), '10'),
        '5. Throttle giới hạn 10 request/phút -> lần 11 trả 429 tiếng Việt',
        "allTenOk=" . ($allTenOk ? 'true' : 'false') . " http11={$cEleven} msg=" . ($dEleven['message'] ?? '')
    );

    // 6. Barista BE filter: chỉ giữ ID món tinh_trang = 1, loại bỏ ID ngoài menu hoặc món tắt
    $baristaSvc = app(\App\Services\AiBaristaService::class);
    $activeSp   = \App\Models\SanPham::where('tinh_trang', 1)->first();
    $inactiveSp = \App\Models\SanPham::where('tinh_trang', 0)->first();
    $fakeActiveList = \App\Models\SanPham::where('tinh_trang', 1)->get();
    $filtered = $baristaSvc->filterActiveRecommendations(
        [9999999, $inactiveSp ? $inactiveSp->id : 9999998, $activeSp->id, $activeSp->id],
        $fakeActiveList
    );
    check(
        $filtered->count() === 1 && (int) $filtered->first()->id === (int) $activeSp->id,
        '6. AI Barista filter loại bỏ ID ngoài menu/tinh_trang=0 và giữ đúng giá DB'
    );
} finally {
    RateLimiter::clear('ai-copilot:' . $keToanTemp->id);
    RateLimiter::clear('ai-copilot:' . $truongCaTemp->id);
    foreach ([$keToanTemp, $truongCaTemp] as $nv) {
        $nv->tokens()->delete();
        $nv->forceDelete();
    }
}

echo "[LIVE-GEMINI] source={$observedLiveSource}, fallback_reason={$observedFallbackReason}\n";
echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

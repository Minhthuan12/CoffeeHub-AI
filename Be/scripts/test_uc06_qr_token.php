<?php

/**
 * Script kiểm thử UC06: qr_token bàn chống giả số bàn, tạo lại QR & phân quyền 136 (HTTP thật + middleware).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc06_qr_token.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com     / 123456 (Thu ngân, không có quyền 136)
 *   - hung.nguyen@gmail.com / 123456 (Admin thường, is_master=0, có quyền 136)
 *   - Tài khoản có slug truong-ca (is_master=0, có quyền 136)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\Ban;
use App\Models\ChiTietHoaDon;
use App\Models\ChucVu;
use App\Models\HoaDon;
use App\Models\NhanVien;
use App\Models\SanPham;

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

echo "=== KIỂM THỬ UC06 QR_TOKEN BÀN CHỐNG GIẢ SỐ BÀN ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuNgan = $login('thungan@gmail.com', '123456');
$tokenAdmin   = $login('hung.nguyen@gmail.com', '123456');

$truongCaRole = ChucVu::where('slug_chuc_vu', 'truong-ca')->first();
$truongCaUser = $truongCaRole ? NhanVien::where('id_chuc_vu', $truongCaRole->id)->where('tinh_trang', 1)->first() : null;
$tokenTruongCa = $truongCaUser ? $login($truongCaUser->email, '123456') : null;

check(!empty($tokenThuNgan) && !empty($tokenAdmin), 'Login Thu ngan & Admin OK');

$bans = Ban::orderBy('id')->take(2)->get();
$banA = $bans[0];
$banB = $bans[1];
$sp = SanPham::where('tinh_trang', 1)->first();

$createdOrderIds = [];
$createdSessionIds = [];
$origTokenA = $banA->qr_token;

try {
    // 1. /ban/by-token trả đúng bàn A, sai token trả 403
    [$cTokOk, $dTokOk] = httpReq('GET', $baseUrl . '/ban/by-token/' . urlencode($banA->qr_token));
    check($cTokOk === 200 && (int) ($dTokOk['data']['id'] ?? 0) === (int) $banA->id, '1a. /ban/by-token hợp lệ trả đúng Bàn A');

    [$cTokBad, $dTokBad] = httpReq('GET', $baseUrl . '/ban/by-token/token_gia_mao_khong_ton_tai');
    check($cTokBad === 403 && ($dTokBad['status'] ?? 1) === 0, '1b. /ban/by-token sai trả HTTP 403');

    // 2. Từ chối đặt đơn bằng id_ban / ban cũ không có qr_token (403)
    [$cLegacy, $dLegacy] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'id_ban'      => $banA->id,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    check($cLegacy === 403 && ($dLegacy['status'] ?? 1) === 0, '2. Đặt đơn QR chỉ có id_ban (kiểu ?ban= cũ) bị chặn HTTP 403');

    // 3. Token bàn A không dùng được để đặt món cho bàn B (gửi qr_token của A + id_ban của B -> 403)
    [$cMismatch, $dMismatch] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $banA->qr_token,
        'id_ban'      => $banB->id,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    check($cMismatch === 403 && ($dMismatch['status'] ?? 1) === 0, '3. Token bàn A gửi kèm id_ban bàn B bị chặn HTTP 403');

    // 4. Token bàn A đặt đơn hợp lệ -> ghi nhận đúng id_ban = banA->id
    [$cOkOrder, $dOkOrder] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $banA->qr_token,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $ordId1 = $dOkOrder['order_id'] ?? null;
    if ($ordId1) {
        $createdOrderIds[] = $ordId1;
    }
    check($cOkOrder === 200 && (int) ($dOkOrder['id_ban'] ?? 0) === (int) $banA->id, '4. Đặt đơn bằng qr_token Bàn A thành công đúng Bàn A');

    // 5. AI Barista session resolves table_id qua qr_token, không nhận table_id giả mạo
    [$cAiGood, $dAiGood] = httpReq('POST', $baseUrl . '/ai/session/create', ['qr_token' => $banA->qr_token]);
    if (!empty($dAiGood['session_id'])) {
        $createdSessionIds[] = $dAiGood['session_id'];
    }
    check($cAiGood === 200 && (int) ($dAiGood['table_id'] ?? 0) === (int) $banA->id, '5a. AI /session/create nhận qr_token gán đúng table_id Bàn A');

    [$cAiSpoof, $dAiSpoof] = httpReq('POST', $baseUrl . '/ai/session/create', ['table_id' => $banB->id]);
    if (!empty($dAiSpoof['session_id'])) {
        $createdSessionIds[] = $dAiSpoof['session_id'];
    }
    check($cAiSpoof === 200 && empty($dAiSpoof['table_id']), '5b. AI /session/create bỏ qua table_id trần từ client');

    // 6. Phân quyền 136 & vô hiệu hóa token cũ sau tao-lai-qr
    [$cDeny136, $dDeny136] = httpReq('POST', $baseUrl . '/admin/ban/tao-lai-qr', ['id' => $banA->id], $tokenThuNgan);
    check(
        in_array($cDeny136, [401, 403], true) || (($dDeny136['status'] ?? 1) === 0 && str_contains($dDeny136['message'] ?? '', 'quyền')),
        '6a. Thu ngân gọi /admin/ban/tao-lai-qr bị middleware checkLogin:136 chặn',
        json_encode($dDeny136)
    );

    $managerToken = $tokenTruongCa ?: $tokenAdmin;
    $managerLabel = $tokenTruongCa ? 'Trưởng ca' : 'Admin';
    [$cRegen, $dRegen] = httpReq('POST', $baseUrl . '/admin/ban/tao-lai-qr', ['id' => $banA->id], $managerToken);
    $newTokenA = $dRegen['data']['qr_token'] ?? '';
    check($cRegen === 200 && ($dRegen['status'] ?? 0) === 1 && $newTokenA !== '' && $newTokenA !== $origTokenA, "6b. {$managerLabel} tạo lại QR thành công (đổi token mới)");

    [$cOldAfterRegen, ] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $origTokenA,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    check($cOldAfterRegen === 403, '6c. Token cũ sau khi tạo lại QR bị từ chối HTTP 403');

    [$cNewAfterRegen, $dNewOrder] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $newTokenA,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    if (!empty($dNewOrder['order_id'])) {
        $createdOrderIds[] = $dNewOrder['order_id'];
    }
    check($cNewAfterRegen === 200 && ($dNewOrder['status'] ?? 0) === 1, '6d. Token mới đặt đơn thành công');
} finally {
    if (!empty($origTokenA) && isset($banA)) {
        Ban::where('id', $banA->id)->update(['qr_token' => $origTokenA]);
    }
    foreach ($createdOrderIds as $id) {
        ChiTietHoaDon::where('id_hoa_don', $id)->forceDelete();
        HoaDon::where('id', $id)->forceDelete();
    }
    if (!empty($createdSessionIds)) {
        AiChatMessage::whereIn('session_id', $createdSessionIds)->delete();
        AiChatSession::whereIn('id', $createdSessionIds)->delete();
    }
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

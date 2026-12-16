<?php

/**
 * Script kiểm thử Đợt 3 Phần 1 qua HTTP thật + Sanctum middleware (1.1, 1.2, 1.3, 1.4, 1.5, 1.7).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_dot3_phan1.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com / 123456 (Thu ngân, is_master = 0)
 *   - cuong.ho@gmail.com / 123456 (Admin master, is_master = 1)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Ban;
use App\Models\ChiTietHoaDon;
use App\Models\ChucVu;
use App\Models\HoaDon;
use App\Models\KhachHang;
use App\Models\NhanVien;
use App\Models\PhienCa;
use App\Models\SanPham;
use Illuminate\Support\Facades\Hash;

$baseUrl = 'http://127.0.0.1:8000/api';
$passed = 0;
$failed = 0;
$failures = [];

function httpCall(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
    ];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'http' => $status,
        'raw'  => $raw,
        'json' => $raw ? json_decode($raw, true) : null,
    ];
}

function assertCheck(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $msg = $label . ($detail ? " => {$detail}" : '');
        $failures[] = $msg;
        echo "[FAIL] {$msg}\n";
    }
}

function loginNv(string $baseUrl, string $email, string $pw = '123456'): array
{
    return httpCall('POST', "{$baseUrl}/admin/nhan-vien/login", ['email' => $email, 'password' => $pw]);
}

echo "=== KIỂM THỬ ĐỢT 3 PHẦN 1 QUA HTTP MIDDLEWARE ===\n";

$serverUp = false;
for ($i = 0; $i < 10; $i++) {
    $ping = httpCall('GET', "{$baseUrl}/menu/public");
    if ($ping['http'] === 200) {
        $serverUp = true;
        break;
    }
    usleep(300000);
}
if (!$serverUp) {
    fwrite(STDERR, "Server http://127.0.0.1:8000 is not responding.\n");
    exit(1);
}

$tnLogin = loginNv($baseUrl, 'thungan@gmail.com');
$tnToken = $tnLogin['json']['token'] ?? null;
$masterLogin = loginNv($baseUrl, 'cuong.ho@gmail.com');
$masterToken = $masterLogin['json']['token'] ?? null;
assertCheck(!empty($tnToken) && !empty($masterToken), 'Thu ngan (non-master) and Master tokens acquired');

// ------------------------------------------------------------------
// 1.3: VietQR config single source & InHoaDon / QR URL
// ------------------------------------------------------------------
echo "\n--- 1.3: Nguồn cấu hình VietQR tập trung ---\n";
$qrCfg = httpCall('GET', "{$baseUrl}/vietqr/config");
assertCheck(
    $qrCfg['http'] === 200
    && !empty($qrCfg['json']['status'])
    && ($qrCfg['json']['data']['account_no'] ?? '') === config('vietqr.account_no')
    && ($qrCfg['json']['data']['account_name'] ?? '') === config('vietqr.account_name'),
    '1.3a. GET /api/vietqr/config khớp với config/vietqr.php',
    json_encode($qrCfg['json'])
);

// Check FE source no longer hardcodes 06468111 or VO MINH THUAN
$feMenuContent = file_get_contents(__DIR__ . '/../../Fe/src/components/KhachHang/Menu/index.vue');
$feBillContent = file_get_contents(__DIR__ . '/../../Fe/src/components/Admin/InHoaDon/index.vue');
assertCheck(
    !str_contains($feMenuContent, '06468111') && !str_contains($feMenuContent, 'VO%20MINH%20THUAN')
    && !str_contains($feBillContent, '06468111') && !str_contains($feBillContent, 'VO%20MINH%20THUAN'),
    '1.3b. FE KhachHang/Menu và Admin/InHoaDon không còn hardcode 06468111 hay VO MINH THUAN'
);

// ------------------------------------------------------------------
// 1.1 & 1.2: Tùy chọn món lịch sử khách & InHoaDon phương thức + QR
// ------------------------------------------------------------------
echo "\n--- 1.1 & 1.2: Tùy chọn món (tuy_chon) & InHoaDon ---\n";
$createdOrderId = null;
$custEmail = null;
$emptyBan = Ban::where('tinh_trang', 1)->whereNotIn('id', HoaDon::where('tinh_trang', 0)->pluck('id_ban')->toArray())->first()
    ?? Ban::whereNotIn('id', HoaDon::where('tinh_trang', 0)->pluck('id_ban')->toArray())->first();
$spTest = SanPham::where('tinh_trang', 1)->first();
$origBanStatus = $emptyBan?->tinh_trang;
$origBanSt2 = $emptyBan?->tinh_trang;
$prevOpenShifts = collect();
$shiftId = null;
$openHd = null;
$lockedNv = null;
$tcUser = null;

try {
    $custEmail = 'test_dot3_cust_' . time() . '@coffeehub.local';
    $custPhone = '098' . rand(1000000, 9999999);
    $regCust = httpCall('POST', "{$baseUrl}/khach-hang/dang-ky", [
        'ho_va_ten'     => 'Khách Test Đợt 3',
        'email'         => $custEmail,
        'so_dien_thoai' => $custPhone,
        'password'      => 'KhachDot3Pass1',
    ]);
    $custToken = $regCust['json']['token'] ?? null;
    assertCheck(!empty($custToken), '1.1-pre. Đăng ký khách hàng test thành công');

    if ($emptyBan && $spTest && $custToken) {
    $qrOrder = httpCall('POST', "{$baseUrl}/orders/qr-create", [
        'qr_token'    => $emptyBan->qr_token,
        'phuong_thuc' => 'VIETQR',
        'items'       => [
            [
                'id_san_pham' => $spTest->id,
                'so_luong'    => 1,
                'tuy_chon'    => [
                    'size'     => 'L',
                    'da'       => '50%',
                    'duong'    => '70%',
                    'toppings' => ['tran_chau_den'],
                ],
            ],
        ],
    ], $custToken);
    $createdOrderId = $qrOrder['json']['order_id'] ?? null;
    assertCheck(!empty($createdOrderId), '1.1a. Tạo đơn QR kèm tùy chọn thành công', json_encode($qrOrder['json']));

    $lichSu = httpCall('GET', "{$baseUrl}/khach-hang/lich-su-don", null, $custToken);
    $foundOrd = null;
    foreach ($lichSu['json']['data'] ?? [] as $ord) {
        if ((int) $ord['id'] === (int) $createdOrderId) {
            $foundOrd = $ord;
            break;
        }
    }
    $tc = $foundOrd['items'][0]['tuy_chon'] ?? null;
    assertCheck(
        is_array($tc) && !empty($tc['size']['ma']) && !empty($tc['da']['ten']) && !empty($tc['duong']['ten']) && !empty($tc['toppings'][0]['ten']),
        '1.1b. /khach-hang/lich-su-don trả đủ cấu trúc tuy_chon (*.ma, *.ten, toppings[].ten)',
        json_encode($tc, JSON_UNESCAPED_UNICODE)
    );

    $statusRes = httpCall('GET', "{$baseUrl}/orders/{$createdOrderId}/status?t=" . urlencode($emptyBan->qr_token));
    assertCheck(
        !empty($statusRes['json']['order']['vietqr_url']) && str_contains($statusRes['json']['order']['vietqr_url'], config('vietqr.account_no')),
        '1.3c. /orders/{id}/status trả vietqr_url theo config/vietqr.php'
    );

    $inHd = httpCall('GET', "{$baseUrl}/admin/hoa-don/in-hoa-don/{$createdOrderId}", null, $tnToken);
    assertCheck(
        $inHd['http'] === 200
        && (int) ($inHd['json']['hoa_don']['phuong_thuc_thanh_toan'] ?? 0) === 2
        && str_contains($inHd['json']['vietqr_url'] ?? '', config('vietqr.account_no')),
        '1.2 & 1.3d. /admin/hoa-don/in-hoa-don/{id} trả đúng phuong_thuc_thanh_toan=2 và vietqr_url từ config'
    );

    ChiTietHoaDon::where('id_hoa_don', $createdOrderId)->delete();
    HoaDon::where('id', $createdOrderId)->forceDelete();
    Ban::where('id', $emptyBan->id)->update(['tinh_trang' => $origBanStatus]);
}
KhachHang::where('email', $custEmail)->delete();

// ------------------------------------------------------------------
// 1.4: Chặn chốt ca khi còn hóa đơn tinh_trang = 0 thuộc ca đó
// ------------------------------------------------------------------
echo "\n--- 1.4: Chặn chốt ca khi còn hóa đơn đang mở (tinh_trang = 0) ---\n";
$tnAcc = NhanVien::where('email', 'thungan@gmail.com')->first();
// Ensure Thu ngan does not have leftover open PhienCa from before
$prevOpenShifts = PhienCa::where('id_nhan_vien', $tnAcc->id)->where('trang_thai', 1)->get();
foreach ($prevOpenShifts as $ps) {
    $ps->update(['trang_thai' => 2, 'thoi_gian_dong_ca' => now()]);
}

$moCaRes = httpCall('POST', "{$baseUrl}/admin/phien-ca/mo-ca", ['tien_dau_ca' => 500000], $tnToken);
$shiftId = $moCaRes['json']['data']['id'] ?? null;
assertCheck($moCaRes['http'] === 200 && !empty($moCaRes['json']['status']) && $shiftId, '1.4a. Thu ngân mở phiên ca thành công', json_encode($moCaRes['json']));

if ($shiftId && $emptyBan) {
    $origBanSt2 = $emptyBan->tinh_trang;
    $moBanRes = httpCall('GET', "{$baseUrl}/admin/hoa-don/mo-ban/{$emptyBan->id}", null, $tnToken);
    assertCheck($moBanRes['http'] === 200 && !empty($moBanRes['json']['status']), '1.4b. Thu ngân mở bàn tạo hóa đơn tinh_trang=0', json_encode($moBanRes['json']));

    $openHd = HoaDon::where('id_ban', $emptyBan->id)->where('tinh_trang', 0)->latest()->first();

    $previewRes = httpCall('GET', "{$baseUrl}/admin/phien-ca/du-lieu-chot-ca/{$shiftId}", null, $tnToken);
    $previewCodes = array_column($previewRes['json']['data']['open_invoices'] ?? [], 'ma_hoa_don');
    assertCheck($openHd && in_array($openHd->ma_hoa_don, $previewCodes, true), '1.4c. du-lieu-chot-ca liệt kê mã hóa đơn mở trong open_invoices');

    $chotBlocked = httpCall('POST', "{$baseUrl}/admin/phien-ca/chot-ca", [
        'id_phien_ca'      => $shiftId,
        'tien_mat_thuc_te' => 500000,
    ], $tnToken);
    $blockedCodes = array_column($chotBlocked['json']['open_invoices'] ?? [], 'ma_hoa_don');
    assertCheck(
        $chotBlocked['http'] === 422 && empty($chotBlocked['json']['status']) && $openHd && in_array($openHd->ma_hoa_don, $blockedCodes, true),
        '1.4d. chot-ca trả HTTP 422 kèm mã hóa đơn đang mở',
        json_encode($chotBlocked['json'])
    );

    // Close/pay that open invoice then retry chot-ca
    $payRes = httpCall('POST', "{$baseUrl}/admin/hoa-don/xac-nhan-thanh-toan", [
        'id_hoa_don'             => $openHd->id,
        'phuong_thuc_thanh_toan' => 1,
    ], $tnToken);
    assertCheck($payRes['http'] === 200 && !empty($payRes['json']['status']), '1.4e. Thanh toán hóa đơn đang mở xong');

    $chotOk = httpCall('POST', "{$baseUrl}/admin/phien-ca/chot-ca", [
        'id_phien_ca'      => $shiftId,
        'tien_mat_thuc_te' => 500000,
    ], $tnToken);
    assertCheck($chotOk['http'] === 200 && !empty($chotOk['json']['status']), '1.4f. chot-ca thành công khi không còn hóa đơn tinh_trang=0', json_encode($chotOk['json']));

    if ($openHd) {
        ChiTietHoaDon::where('id_hoa_don', $openHd->id)->delete();
        HoaDon::where('id', $openHd->id)->forceDelete();
    }
    Ban::where('id', $emptyBan->id)->update(['tinh_trang' => $origBanSt2]);
    PhienCa::where('id', $shiftId)->forceDelete();
}
// Restore any prior open shifts if any
foreach ($prevOpenShifts as $ps) {
    $ps->update(['trang_thai' => 1, 'thoi_gian_dong_ca' => null]);
}

// ------------------------------------------------------------------
// 1.5: UC01 khóa nhân viên tinh_trang = 0 ở login & checkLogin token cũ
// ------------------------------------------------------------------
echo "\n--- 1.5: UC01 Chặn tài khoản nhân viên tinh_trang = 0 ---\n";
$thuNganRoleId = ChucVu::where('slug_chuc_vu', 'thu-ngan')->value('id') ?? 6;
$lockedEmail = 'test_locked_nv_' . time() . '@coffeehub.local';
$lockedNv = NhanVien::create([
    'ho_va_ten'     => 'Nhân Viên Khóa Test',
    'email'         => $lockedEmail,
    'password'      => Hash::make('NvLock123'),
    'so_dien_thoai' => '0971112233',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $thuNganRoleId,
    'is_master'     => 0,
]);

$nvLoginOk = loginNv($baseUrl, $lockedEmail, 'NvLock123');
$nvToken = $nvLoginOk['json']['token'] ?? null;
assertCheck(!empty($nvToken), '1.5a. Nhân viên tinh_trang=1 đăng nhập nhận token OK');

$beforeLockCall = httpCall('GET', "{$baseUrl}/admin/ban/get-data", null, $nvToken);
assertCheck($beforeLockCall['http'] === 200, '1.5b. Token truy cập /admin/ban/get-data OK trước khi khóa');

// Khóa tài khoản qua API (change-status với Master token)
$lockCall = httpCall('POST', "{$baseUrl}/admin/nhan-vien/change-status", ['id' => $lockedNv->id], $masterToken);
assertCheck($lockCall['http'] === 200 && NhanVien::find($lockedNv->id)->tinh_trang === 0, '1.5c. Khóa tài khoản nhân viên -> tinh_trang = 0');

$existingTokenBlocked = httpCall('GET', "{$baseUrl}/admin/ban/get-data", null, $nvToken);
assertCheck(
    $existingTokenBlocked['http'] === 403 && empty($existingTokenBlocked['json']['status']) && str_contains($existingTokenBlocked['json']['message'] ?? '', 'khóa'),
    '1.5d. Token đang có bị từ chối ở checkLoginMiddleWare (HTTP 403 - Tài khoản đã bị khóa)',
    json_encode($existingTokenBlocked['json'])
);

$checkLoginBlocked = httpCall('GET', "{$baseUrl}/check-login", null, $nvToken);
assertCheck(
    $checkLoginBlocked['http'] === 403 && empty($checkLoginBlocked['json']['status']),
    '1.5e. GET /check-login cũng từ chối token nhân viên bị khóa'
);

$reloginBlocked = loginNv($baseUrl, $lockedEmail, 'NvLock123');
assertCheck(
    $reloginBlocked['http'] === 403 && empty($reloginBlocked['json']['status']) && str_contains($reloginBlocked['json']['message'] ?? '', 'khóa'),
    '1.5f. Đăng nhập lại khi tinh_trang=0 bị chặn với thông báo "Tài khoản đã bị khóa"',
    json_encode($reloginBlocked['json'])
);

$lockedNv->forceDelete();

// ------------------------------------------------------------------
// 1.7: Kiểm tra Dashboard APIs trả dữ liệu thật (Trưởng ca non-master)
// ------------------------------------------------------------------
echo "\n--- 1.7: Kiểm tra các API Dashboard thật ---\n";
$tcRoleId = ChucVu::where('slug_chuc_vu', 'truong-ca')->value('id') ?? 2;
$tcEmail = 'temp_tc_dash_' . time() . '@coffeehub.local';
$tcUser = NhanVien::create([
    'ho_va_ten'     => 'Trưởng Ca Dash',
    'email'         => $tcEmail,
    'password'      => Hash::make('123456'),
    'so_dien_thoai' => '0961112233',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $tcRoleId,
    'is_master'     => 0,
]);
$tcToken = loginNv($baseUrl, $tcEmail, '123456')['json']['token'] ?? null;
foreach ([
    '/admin/thong-ke/kpi-dashboard',
    '/admin/thong-ke/doanh-thu-7-ngay',
    '/admin/thong-ke/doanh-thu-danh-muc-dashboard',
    '/admin/thong-ke/hoa-don-gan-nhat',
    '/admin/thong-ke/phan-cong-ca-lam-hom-nay',
] as $ep) {
    $r = httpCall('GET', $baseUrl . $ep, null, $tcToken);
    assertCheck($r['http'] === 200 && !empty($r['json']['status']), "1.7. {$ep} returns real JSON status=1");
}
} finally {
    if ($createdOrderId) {
        ChiTietHoaDon::where('id_hoa_don', $createdOrderId)->delete();
        HoaDon::where('id', $createdOrderId)->forceDelete();
    }
    if ($custEmail) {
        KhachHang::where('email', $custEmail)->delete();
    }
    if ($openHd) {
        ChiTietHoaDon::where('id_hoa_don', $openHd->id)->delete();
        HoaDon::where('id', $openHd->id)->forceDelete();
    }
    if ($shiftId) {
        PhienCa::where('id', $shiftId)->forceDelete();
    }
    if ($emptyBan && $origBanStatus !== null) {
        Ban::where('id', $emptyBan->id)->update(['tinh_trang' => $origBanStatus]);
    }
    foreach ($prevOpenShifts as $ps) {
        $ps->update(['trang_thai' => 1, 'thoi_gian_dong_ca' => null]);
    }
    if ($lockedNv) {
        $lockedNv->tokens()->delete();
        $lockedNv->forceDelete();
    }
    if ($tcUser) {
        $tcUser->tokens()->delete();
        $tcUser->forceDelete();
    }
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo " - {$f}\n";
    }
    exit(1);
}
exit(0);

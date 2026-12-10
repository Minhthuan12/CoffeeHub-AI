<?php

/**
 * Script kiểm thử M3: Đóng & phân quyền các route POS, KDS, /lay-giao-dich, AI KPI & bảo vệ /orders/{id}/status bằng qr_token.
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_m_route_security.php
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
use App\Models\SanPham;
use Illuminate\Support\Facades\Hash;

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

function isDenied(int $code, array $json): bool
{
    return in_array($code, [401, 403], true) || ($json['status'] ?? 1) === 0;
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

echo "=== KIỂM THỬ M3: BẢO MẬT & PHÂN QUYỀN ROUTE POS / KDS / ĐỐI SOÁT / ORDER STATUS ===\n";

$loginNv = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$ts = time();
$phaCheRoleId   = ChucVu::where('slug_chuc_vu', 'pha-che')->value('id');
$truongCaRoleId = ChucVu::where('slug_chuc_vu', 'truong-ca')->value('id');
$keToanRoleId   = ChucVu::where('slug_chuc_vu', 'ke-toan')->value('id');

$phaCheTemp = NhanVien::create([
    'ho_va_ten'     => 'M3 Pha Che',
    'email'         => "m3_pc_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0985000111',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $phaCheRoleId,
]);

$truongCaTemp = NhanVien::create([
    'ho_va_ten'     => 'M3 Truong Ca',
    'email'         => "m3_tc_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0985000222',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $truongCaRoleId,
]);

$keToanTemp = NhanVien::create([
    'ho_va_ten'     => 'M3 Ke Toan',
    'email'         => "m3_kt_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0985000333',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $keToanRoleId,
]);

$custEmail = "m3_cust_{$ts}@coffeehub.local";
[$cReg, $dReg] = httpReq('POST', $baseUrl . '/khach-hang/dang-ky', [
    'ho_va_ten'     => 'Khach M3 Test',
    'email'         => $custEmail,
    'so_dien_thoai' => '0985' . rand(100000, 999999),
    'password'      => 'KhachStrong1',
]);

$tokenKhach    = $dReg['token'] ?? null;
$tokenThuNgan  = $loginNv('thungan@gmail.com', '123456');
$tokenThuKho   = $loginNv('thukho@gmail.com', '123456');
$tokenPhaChe   = $loginNv($phaCheTemp->email, 'StrongPass1');
$tokenTruongCa = $loginNv($truongCaTemp->email, 'StrongPass1');
$tokenKeToan   = $loginNv($keToanTemp->email, 'StrongPass1');

check(
    (bool) $tokenKhach && (bool) $tokenThuNgan && (bool) $tokenThuKho && (bool) $tokenPhaChe && (bool) $tokenTruongCa && (bool) $tokenKeToan,
    '0. Login khách hàng và 5 vai trò nhân viên non-master OK'
);

$banA = Ban::where('tinh_trang', 1)->first();
$banB = Ban::where('tinh_trang', 1)->where('id', '!=', $banA?->id)->first();
$sp   = SanPham::where('tinh_trang', 1)->first();

$createdHdIds = [];

try {
    // Tạo 2 hóa đơn test (chờ duyệt & đã duyệt xuống KDS) trực tiếp cho Bàn A
    $hdPending = HoaDon::create([
        'ma_hoa_don'             => 'HD-M3P-' . $ts,
        'tien_truoc_giam'        => 25000,
        'so_tien_giam'           => 0,
        'tong_tien'              => 25000,
        'phuong_thuc_thanh_toan' => 2,
        'yeu_cau_tien_mat'       => 0,
        'tinh_trang'             => 0,
        'id_ban'                 => $banA->id,
        'id_khach_hang'          => 1,
        'id_phan_cong_ca_lam'    => 1,
    ]);
    $createdHdIds[] = $hdPending->id;

    $hdReject = HoaDon::create([
        'ma_hoa_don'             => 'HD-M3R-' . $ts,
        'tien_truoc_giam'        => 25000,
        'so_tien_giam'           => 0,
        'tong_tien'              => 25000,
        'phuong_thuc_thanh_toan' => 2,
        'yeu_cau_tien_mat'       => 0,
        'tinh_trang'             => 0,
        'id_ban'                 => $banA->id,
        'id_khach_hang'          => 1,
        'id_phan_cong_ca_lam'    => 1,
    ]);
    $createdHdIds[] = $hdReject->id;

    $ctKds = ChiTietHoaDon::create([
        'id_hoa_don'  => $hdPending->id,
        'id_san_pham' => $sp->id,
        'so_luong'    => 1,
        'don_gia'     => 25000,
        'tinh_trang'  => 0,
    ]);

    // 1. Không token bị chặn ở tất cả route POS / KDS / đối soát / AI KPI
    $endpoints = [
        ['GET',  '/pos/orders/pending'],
        ['POST', "/pos/orders/{$hdPending->id}/approve"],
        ['POST', "/pos/orders/{$hdReject->id}/reject"],
        ['GET',  '/kds/queue'],
        ['POST', "/kds/orders/{$ctKds->id}/start"],
        ['POST', "/kds/orders/{$ctKds->id}/complete"],
        ['GET',  '/lay-giao-dich'],
        ['GET',  '/ai/recommendation/analytics'],
        ['GET',  '/ai/copilot/inventory-forecast'],
    ];

    foreach ($endpoints as [$m, $p]) {
        [$c, $d] = httpReq($m, $baseUrl . $p, []);
        check(isDenied($c, $d), "1. Không token bị chặn: {$m} {$p}", "http={$c} body=" . json_encode($d));

        [$ck, $dk] = httpReq($m, $baseUrl . $p, [], $tokenKhach);
        check(isDenied($ck, $dk), "2. Token khách hàng bị chặn: {$m} {$p}", "http={$ck} body=" . json_encode($dk));
    }

    // Bảo đảm hóa đơn chưa bị ai duyệt lậu
    $hdPending->refresh();
    check((int) $hdPending->tinh_trang === 0, '2b. Hóa đơn vẫn giữ tinh_trang = 0 sau khi bị khách/ẩn danh gọi');

    // 3. Thủ kho bị chặn CẢ POS approve/reject/pending LẪN KDS start/complete/queue
    foreach ($endpoints as [$m, $p]) {
        [$ctk, $dtk] = httpReq($m, $baseUrl . $p, [], $tokenThuKho);
        check(isDenied($ctk, $dtk), "3. Thủ kho bị chặn: {$m} {$p}", "http={$ctk} body=" . json_encode($dtk));
    }

    // 4. Pha chế: KDS được phép, POS approve/reject bị chặn
    [$cPcPending, $dPcPending] = httpReq('GET', $baseUrl . '/pos/orders/pending', null, $tokenPhaChe);
    check(isDenied($cPcPending, $dPcPending), '4a. Pha chế bị chặn /pos/orders/pending');

    [$cPcApprove, $dPcApprove] = httpReq('POST', $baseUrl . "/pos/orders/{$hdPending->id}/approve", [], $tokenPhaChe);
    check(isDenied($cPcApprove, $dPcApprove), '4b. Pha chế bị chặn /pos/orders/{id}/approve');

    [$cPcQueue, $dPcQueue] = httpReq('GET', $baseUrl . '/kds/queue', null, $tokenPhaChe);
    check($cPcQueue === 200 && ($dPcQueue['status'] ?? 0) === 1, '4c. Pha chế gọi GET /kds/queue thành công');

    // 4d. Kế toán: được xem /pos/orders/pending nhưng bị chặn approve/reject đơn QR (R4)
    [$cKtPending, $dKtPending] = httpReq('GET', $baseUrl . '/pos/orders/pending', null, $tokenKeToan);
    check($cKtPending === 200 && ($dKtPending['status'] ?? 0) === 1, '4d. Kế toán xem được GET /pos/orders/pending');

    [$cKtApprove, $dKtApprove] = httpReq('POST', $baseUrl . "/pos/orders/{$hdPending->id}/approve", [], $tokenKeToan);
    check(isDenied($cKtApprove, $dKtApprove), '4e. Kế toán bị chặn POST /pos/orders/{id}/approve (mã 90)');

    [$cKtReject, $dKtReject] = httpReq('POST', $baseUrl . "/pos/orders/{$hdReject->id}/reject", ['ly_do' => 'Test'], $tokenKeToan);
    check(isDenied($cKtReject, $dKtReject), '4f. Kế toán bị chặn POST /pos/orders/{id}/reject (mã 90)');

    // 5. Thu ngân: POS pending/approve/reject được phép; KDS & AI bị chặn
    [$cTnQueue, $dTnQueue] = httpReq('GET', $baseUrl . '/kds/queue', null, $tokenThuNgan);
    check(isDenied($cTnQueue, $dTnQueue), '5a. Thu ngân bị chặn GET /kds/queue');

    [$cTnPending, $dTnPending] = httpReq('GET', $baseUrl . '/pos/orders/pending', null, $tokenThuNgan);
    check($cTnPending === 200 && ($dTnPending['status'] ?? 0) === 1, '5b. Thu ngân gọi GET /pos/orders/pending thành công');

    [$cTnApprove, $dTnApprove] = httpReq('POST', $baseUrl . "/pos/orders/{$hdPending->id}/approve", ['payment_method' => 'VIETQR'], $tokenThuNgan);
    $hdPending->refresh();
    $ctKds->refresh();
    check($cTnApprove === 200 && ($dTnApprove['status'] ?? 0) === 1 && (int) $hdPending->tinh_trang === 1 && (int) $ctKds->tinh_trang === 1, '5c. Thu ngân approve đơn thành công và chuyển sang KDS');

    [$cTnReject, $dTnReject] = httpReq('POST', $baseUrl . "/pos/orders/{$hdReject->id}/reject", ['ly_do' => 'Test M3'], $tokenThuNgan);
    check($cTnReject === 200 && ($dTnReject['status'] ?? 0) === 1, '5d. Thu ngân reject đơn thành công');

    [$cTnComplete, $dTnComplete] = httpReq('POST', $baseUrl . "/kds/orders/{$ctKds->id}/complete", [], $tokenThuNgan);
    check(isDenied($cTnComplete, $dTnComplete), '5e. Thu ngân bị chặn POST /kds/orders/{id}/complete');

    [$cTnAi, $dTnAi] = httpReq('GET', $baseUrl . '/ai/recommendation/analytics', null, $tokenThuNgan);
    check(isDenied($cTnAi, $dTnAi), '5f. Thu ngân bị chặn /ai/recommendation/analytics');

    // Pha chế start -> complete món vừa được thu ngân duyệt
    [$cPcStart, $dPcStart] = httpReq('POST', $baseUrl . "/kds/orders/{$ctKds->id}/start", [], $tokenPhaChe);
    check($cPcStart === 200 && ($dPcStart['status'] ?? 0) === 1, '6a. Pha chế gọi POST /kds/orders/{id}/start thành công');

    [$cPcComplete, $dPcComplete] = httpReq('POST', $baseUrl . "/kds/orders/{$ctKds->id}/complete", [], $tokenPhaChe);
    check($cPcComplete === 200 && ($dPcComplete['status'] ?? 0) === 1, '6b. Pha chế gọi POST /kds/orders/{id}/complete thành công');

    // 7. Trưởng ca (non-master) truy cập AI analytics & forecast OK
    [$cTcAi1, $dTcAi1] = httpReq('GET', $baseUrl . '/ai/recommendation/analytics', null, $tokenTruongCa);
    [$cTcAi2, $dTcAi2] = httpReq('GET', $baseUrl . '/ai/copilot/inventory-forecast', null, $tokenTruongCa);
    check(
        $cTcAi1 === 200 && ($dTcAi1['status'] ?? 0) === 1 && $cTcAi2 === 200 && ($dTcAi2['status'] ?? 0) === 1,
        '7. Trưởng ca truy cập AI analytics & inventory-forecast thành công'
    );

    // 8. /orders/{id}/status yêu cầu đúng qr_token của bàn
    [$cStNoTok, ] = httpReq('GET', $baseUrl . "/orders/{$hdPending->id}/status");
    check($cStNoTok === 403, '8a. /orders/{id}/status thiếu qr_token bị chặn 403', "http={$cStNoTok}");

    [$cStWrongTok, ] = httpReq('GET', $baseUrl . "/orders/{$hdPending->id}/status?t=INVALID_TOKEN_M3");
    check($cStWrongTok === 403, '8b. /orders/{id}/status sai qr_token bị chặn 403', "http={$cStWrongTok}");

    [$cStBanB, ] = httpReq('GET', $baseUrl . "/orders/{$hdPending->id}/status?t=" . urlencode($banB->qr_token));
    check($cStBanB === 403, '8c. /orders/{id}/status dùng qr_token của Bàn B xem đơn Bàn A bị chặn 403', "http={$cStBanB}");

    [$cStGood, $dStGood] = httpReq('GET', $baseUrl . "/orders/{$hdPending->id}/status?t=" . urlencode($banA->qr_token));
    check($cStGood === 200 && ($dStGood['status'] ?? 0) === 1, '8d. /orders/{id}/status dùng đúng qr_token Bàn A thành công');
} finally {
    ChiTietHoaDon::whereIn('id_hoa_don', $createdHdIds)->delete();
    HoaDon::whereIn('id', $createdHdIds)->forceDelete();
    KhachHang::where('email', $custEmail)->forceDelete();
    foreach ([$phaCheTemp, $truongCaTemp, $keToanTemp] as $nv) {
        $nv->tokens()->delete();
        $nv->forceDelete();
    }
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

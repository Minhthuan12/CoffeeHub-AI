<?php

/**
 * Script kiểm thử HTTP thật cho UC15, UC18 (Khách hàng tại bàn) và UC33 lõi cảnh báo tồn tối thiểu.
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_u_uc15_18_33.php
 *
 * Tài khoản yêu cầu:
 *   - thukho@gmail.com / 123456 (Thủ kho, is_master = 0, quyền 29)
 *   - thungan@gmail.com / 123456 (Thu ngân, is_master = 0, không có quyền 29)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Ban;
use App\Models\ChiTietHoaDon;
use App\Models\HoaDon;
use App\Models\NhaCungCap;
use App\Models\NguyenLieu;
use App\Models\SanPham;
use App\Models\Voucher;

$baseUrl = 'http://127.0.0.1:8000/api';
$passed = 0;
$failed = 0;
$failures = [];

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
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $failures[] = $label . ($detail ? " ({$detail})" : '');
        echo "[FAIL] {$label}" . ($detail ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== KIỂM THỬ HTTP UC15, UC18 & UC33 CẢNH BÁO TỒN KHO ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuKho = $login('thukho@gmail.com', '123456');
$tokenThuNgan = $login('thungan@gmail.com', '123456');
check($tokenThuKho && $tokenThuNgan, 'Login Thủ kho & Thu ngân OK');

$createdHoaDonIds = [];
$createdVoucherIds = [];
$createdNlIds = [];

try {
    $openBanIds = HoaDon::where('tinh_trang', 0)->whereNotNull('id_ban')->pluck('id_ban')->toArray();
    $ban = Ban::whereNotIn('id', $openBanIds)->first() ?? Ban::first();
    $sp = SanPham::where('tinh_trang', 1)->where('gia_ban', '>', 0)->first();
    $ncc = NhaCungCap::first();

    check($ban && $sp && $ncc, 'Chuẩn bị dữ liệu nền Ban, SanPham, NhaCungCap OK');

    $cleanupOrder = function (?int $id) use (&$createdHoaDonIds) {
        if ($id) {
            ChiTietHoaDon::where('id_hoa_don', $id)->forceDelete();
            HoaDon::where('id', $id)->forceDelete();
            $createdHoaDonIds = array_values(array_diff($createdHoaDonIds, [$id]));
        }
    };

    // ------------------------------------------------------------------
    // UC15: Khách hàng tại bàn chọn phương thức thanh toán khi tạo đơn QR
    // ------------------------------------------------------------------
    echo "\n--- UC15: Chọn phương thức thanh toán khi tạo đơn QR ---\n";

    [$cCash, $dCash] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $hdCashId = $dCash['order_id'] ?? null;
    if ($hdCashId) {
        $createdHoaDonIds[] = $hdCashId;
    }
    $hdCash = $hdCashId ? HoaDon::find($hdCashId) : null;
    check(
        $cCash === 200 && ($dCash['status'] ?? 0) === 1 && ($dCash['phuong_thuc'] ?? '') === 'TIEN_MAT'
        && $hdCash && (int) $hdCash->phuong_thuc_thanh_toan === 1 && (int) $hdCash->yeu_cau_tien_mat === 1,
        'UC15a. Tạo đơn QR với TIEN_MAT -> lưu phuong_thuc_thanh_toan=1, yeu_cau_tien_mat=1',
        json_encode($dCash)
    );
    $cleanupOrder($hdCashId);

    [$cQr, $dQr] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => 'VIETQR',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $hdQrId = $dQr['order_id'] ?? null;
    if ($hdQrId) {
        $createdHoaDonIds[] = $hdQrId;
    }
    $hdQr = $hdQrId ? HoaDon::find($hdQrId) : null;
    check(
        $cQr === 200 && ($dQr['status'] ?? 0) === 1 && ($dQr['phuong_thuc'] ?? '') === 'VIETQR'
        && !empty($dQr['vietqr_url'])
        && $hdQr && (int) $hdQr->phuong_thuc_thanh_toan === 2 && (int) $hdQr->yeu_cau_tien_mat === 0,
        'UC15b. Tạo đơn QR với VIETQR -> lưu phuong_thuc_thanh_toan=2, yeu_cau_tien_mat=0 & sinh vietqr_url',
        json_encode($dQr)
    );
    $cleanupOrder($hdQrId);

    [$cInv, $dInv] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => 'UNKNOWN_PAY',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $hdInvId = $dInv['order_id'] ?? null;
    if ($hdInvId) {
        $createdHoaDonIds[] = $hdInvId;
    }
    check(
        $cInv === 422 && ($dInv['status'] ?? 1) === 0 && empty($hdInvId),
        'UC15c. Phương thức không hợp lệ (UNKNOWN_PAY) bị chặn HTTP 422, không tự gán VIETQR',
        json_encode($dInv)
    );
    $cleanupOrder($hdInvId);

    [$cEmptyPay, $dEmptyPay] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => '',
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $hdEmptyPayId = $dEmptyPay['order_id'] ?? null;
    if ($hdEmptyPayId) {
        $createdHoaDonIds[] = $hdEmptyPayId;
    }
    check(
        $cEmptyPay === 422 && ($dEmptyPay['status'] ?? 1) === 0 && empty($hdEmptyPayId),
        'UC15d. Phương thức rỗng ("") bị chặn HTTP 422, không tạo hóa đơn',
        json_encode($dEmptyPay)
    );
    $cleanupOrder($hdEmptyPayId);

    // ------------------------------------------------------------------
    // UC18: Kiểm tra & áp dụng Voucher khi tạo đơn QR (không tin giá client)
    // ------------------------------------------------------------------
    echo "\n--- UC18: POST /api/voucher/check & áp dụng voucher khi tạo đơn QR ---\n";

    $ts = time();
    $vValid = Voucher::create([
        'ma_voucher'         => 'U18OK' . $ts,
        'loai_giam'          => 1, // %
        'so_giam_gia'        => 20, // 20%
        'so_tien_toi_da'     => 10000,
        'don_hang_toi_thieu' => (float) $sp->gia_ban * 2, // cần ít nhất 2 ly
        'thoi_gian_bat_dau'  => now()->subDay(),
        'thoi_gian_ket_thuc' => now()->addDay(),
    ]);
    $vExpired = Voucher::create([
        'ma_voucher'         => 'U18EXP' . $ts,
        'loai_giam'          => 2, // fixed amount
        'so_giam_gia'        => 5000,
        'so_tien_toi_da'     => 5000,
        'don_hang_toi_thieu' => 0,
        'thoi_gian_bat_dau'  => now()->subDays(10),
        'thoi_gian_ket_thuc' => now()->subDay(),
    ]);
    $createdVoucherIds[] = $vValid->id;
    $createdVoucherIds[] = $vExpired->id;

    $twoCupTotal = (float) $sp->gia_ban * 2;
    $expectedDiscount = min($twoCupTotal * 0.2, 10000.0, $twoCupTotal);

    [$cVOk, $dVOk] = httpReq('POST', $baseUrl . '/voucher/check', [
        'ma_voucher' => $vValid->ma_voucher,
        'tong_tien'  => $twoCupTotal,
    ]);
    check(
        $cVOk === 200 && ($dVOk['status'] ?? 0) === 1
        && abs((float) ($dVOk['so_tien_giam'] ?? -1) - $expectedDiscount) < 0.01,
        'UC18a. /voucher/check mã hợp lệ tính đúng số tiền giảm',
        json_encode($dVOk)
    );

    [$cVExp, $dVExp] = httpReq('POST', $baseUrl . '/voucher/check', [
        'ma_voucher' => $vExpired->ma_voucher,
        'tong_tien'  => $twoCupTotal,
    ]);
    check(
        ($dVExp['status'] ?? 1) === 0 && str_contains($dVExp['message'] ?? '', 'hết hạn'),
        'UC18b. /voucher/check từ chối mã đã hết hạn',
        json_encode($dVExp)
    );

    [$cVMin, $dVMin] = httpReq('POST', $baseUrl . '/voucher/check', [
        'ma_voucher' => $vValid->ma_voucher,
        'tong_tien'  => (float) $sp->gia_ban, // chỉ 1 ly < don_hang_toi_thieu
    ]);
    check(
        ($dVMin['status'] ?? 1) === 0 && str_contains($dVMin['message'] ?? '', 'tối thiểu'),
        'UC18c. /voucher/check từ chối khi chưa đủ đơn tối thiểu',
        json_encode($dVMin)
    );

    [$cVNone, $dVNone] = httpReq('POST', $baseUrl . '/voucher/check', [
        'ma_voucher' => 'KHONG_TON_TAI_' . $ts,
        'tong_tien'  => $twoCupTotal,
    ]);
    check(
        ($dVNone['status'] ?? 1) === 0 && str_contains($dVNone['message'] ?? '', 'không tồn tại'),
        'UC18d. /voucher/check báo lỗi với mã không tồn tại'
    );

    // Tạo đơn QR gửi giá giả & giảm giá giả từ client + mã voucher hợp lệ -> BE phải tự tính đúng
    [$cQrVOk, $dQrVOk] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'     => $ban->qr_token,
        'phuong_thuc'  => 'VIETQR',
        'ma_voucher'   => $vValid->ma_voucher,
        'so_tien_giam' => 9999999,
        'tong_tien'    => 1,
        'items'        => [[
            'id_san_pham' => $sp->id,
            'so_luong'    => 2,
            'don_gia'     => 1, // cố tình giả giá 1đ
        ]],
    ]);
    $hdVOkId = $dQrVOk['order_id'] ?? null;
    if ($hdVOkId) {
        $createdHoaDonIds[] = $hdVOkId;
    }
    $hdVOk = $hdVOkId ? HoaDon::find($hdVOkId) : null;
    check(
        $cQrVOk === 200 && $hdVOk
        && (int) $hdVOk->id_voucher === (int) $vValid->id
        && abs((float) $hdVOk->tien_truoc_giam - $twoCupTotal) < 0.01
        && abs((float) $hdVOk->so_tien_giam - $expectedDiscount) < 0.01
        && abs((float) $hdVOk->tong_tien - ($twoCupTotal - $expectedDiscount)) < 0.01,
        'UC18e. qr-create áp voucher hợp lệ và tự tính giá/giảm giá theo DB (bỏ qua giá giả client)',
        json_encode($dQrVOk)
    );
    $cleanupOrder($hdVOkId);

    // Tạo đơn QR với mã hết hạn -> không giảm giá
    [$cQrVExp, $dQrVExp] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => 'VIETQR',
        'ma_voucher'  => $vExpired->ma_voucher,
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $hdVExpId = $dQrVExp['order_id'] ?? null;
    if ($hdVExpId) {
        $createdHoaDonIds[] = $hdVExpId;
    }
    $hdVExp = $hdVExpId ? HoaDon::find($hdVExpId) : null;
    check(
        $cQrVExp === 200 && $hdVExp && $hdVExp->id_voucher === null
        && (float) $hdVExp->so_tien_giam == 0.0
        && abs((float) $hdVExp->tong_tien - (float) $sp->gia_ban) < 0.01,
        'UC18f. qr-create không áp giảm giá khi voucher hết hạn'
    );
    $cleanupOrder($hdVExpId);

    // Tạo đơn QR chưa đủ đơn tối thiểu -> không giảm giá
    [$cQrVMin, $dQrVMin] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => 'VIETQR',
        'ma_voucher'  => $vValid->ma_voucher,
        'items'       => [['id_san_pham' => $sp->id, 'so_luong' => 1]],
    ]);
    $hdVMinId = $dQrVMin['order_id'] ?? null;
    if ($hdVMinId) {
        $createdHoaDonIds[] = $hdVMinId;
    }
    $hdVMin = $hdVMinId ? HoaDon::find($hdVMinId) : null;
    check(
        $cQrVMin === 200 && $hdVMin && $hdVMin->id_voucher === null && (float) $hdVMin->so_tien_giam == 0.0,
        'UC18g. qr-create không áp giảm giá khi đơn chưa đạt mức tối thiểu voucher'
    );
    $cleanupOrder($hdVMinId);

    // ------------------------------------------------------------------
    // UC33: Cảnh báo tồn kho tối thiểu (GET /api/admin/nguyen-lieu/canh-bao-ton)
    // ------------------------------------------------------------------
    echo "\n--- UC33 Lõi cảnh báo: GET /api/admin/nguyen-lieu/canh-bao-ton ---\n";

    $nlBelow = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC33 Bien Duoi ' . $ts,
        'don_vi_tinh'     => 'kg',
        'so_luong_ton'    => 2.500,
        'muc_canh_bao'    => 4.000,
        'gia_nhap'        => 50000,
        'tinh_trang'      => 1,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $nlEqual = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC33 Bien Bang ' . $ts,
        'don_vi_tinh'     => 'kg',
        'so_luong_ton'    => 4.000,
        'muc_canh_bao'    => 4.000,
        'gia_nhap'        => 50000,
        'tinh_trang'      => 1,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $nlAbove = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC33 Bien Tren ' . $ts,
        'don_vi_tinh'     => 'kg',
        'so_luong_ton'    => 4.001,
        'muc_canh_bao'    => 4.000,
        'gia_nhap'        => 50000,
        'tinh_trang'      => 1,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $nlInactive = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC33 Tam Tat ' . $ts,
        'don_vi_tinh'     => 'kg',
        'so_luong_ton'    => 0,
        'muc_canh_bao'    => 5.000,
        'gia_nhap'        => 50000,
        'tinh_trang'      => 0,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $createdNlIds = [$nlBelow->id, $nlEqual->id, $nlAbove->id, $nlInactive->id];

    [$cTk, $dTk] = httpReq('GET', $baseUrl . '/admin/nguyen-lieu/canh-bao-ton', null, $tokenThuKho);
    $alertIds = array_map('intval', array_column($dTk['data'] ?? [], 'id'));
    check(
        $cTk === 200 && ($dTk['status'] ?? 0) === 1
        && in_array($nlBelow->id, $alertIds, true)
        && in_array($nlEqual->id, $alertIds, true)
        && !in_array($nlAbove->id, $alertIds, true)
        && !in_array($nlInactive->id, $alertIds, true),
        'UC33-core-1. Thủ kho xem /canh-bao-ton 200; đúng biên (< và == muc_canh_bao có mặt; > và tinh_trang=0 bị loại)',
        json_encode($alertIds)
    );

    [$cTnDeny, $dTnDeny] = httpReq('GET', $baseUrl . '/admin/nguyen-lieu/canh-bao-ton', null, $tokenThuNgan);
    check(
        empty($dTnDeny['status']) && str_contains($dTnDeny['message'] ?? '', 'quyền'),
        'UC33-core-2. Thu ngân gọi /canh-bao-ton bị middleware checkLogin:29 chặn',
        json_encode($dTnDeny)
    );
} finally {
    if (!empty($createdHoaDonIds)) {
        ChiTietHoaDon::whereIn('id_hoa_don', $createdHoaDonIds)->forceDelete();
        HoaDon::whereIn('id', $createdHoaDonIds)->forceDelete();
    }
    if (!empty($createdVoucherIds)) {
        Voucher::whereIn('id', $createdVoucherIds)->forceDelete();
    }
    if (!empty($createdNlIds)) {
        NguyenLieu::whereIn('id', $createdNlIds)->forceDelete();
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

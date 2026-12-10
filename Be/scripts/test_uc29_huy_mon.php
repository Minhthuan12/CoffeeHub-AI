<?php

/**
 * Script kiểm thử UC29: Hủy món sau khi gửi bếp (qua HTTP thật + Sanctum middleware).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc29_huy_mon.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com     / 123456 (Thu ngân: quyền 138, không có 139)
 *   - thukho@gmail.com      / 123456 (Thủ kho: không có 138, 139)
 *   - hung.nguyen@gmail.com / 123456 (Admin non-master: có 138, 139)
 *   - Tài khoản truong-ca + pha-che
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Ban;
use App\Models\ChiTietHoaDon;
use App\Models\ChucVu;
use App\Models\HoaDon;
use App\Models\NhanVien;
use App\Models\PhienCa;
use App\Models\SanPham;
use App\Models\YeuCauHuyMon;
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

echo "=== KIỂM THỬ UC29 HỦY MÓN SAU KHI GỬI BẾP ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuNgan = $login('thungan@gmail.com', '123456');
$tokenThuKho  = $login('thukho@gmail.com', '123456');
$tokenMaster  = $login('cuong.ho@gmail.com', '123456');

$truongCaRoleId = ChucVu::where('slug_chuc_vu', 'truong-ca')->value('id');
$phaCheRoleId   = ChucVu::where('slug_chuc_vu', 'pha-che')->value('id');
$ts = time();

// Tạo user truong-ca & pha-che tạm (non-master) để kiểm thử đúng vai trò
$truongCaTemp = NhanVien::create([
    'ho_va_ten'     => 'UC29 Truong Ca',
    'email'         => "uc29_tc_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0983000111',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $truongCaRoleId,
]);
$phaCheTemp = NhanVien::create([
    'ho_va_ten'     => 'UC29 Pha Che',
    'email'         => "uc29_pc_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0983000222',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $phaCheRoleId,
]);

$tokenTruongCa = $login($truongCaTemp->email, 'StrongPass1');
$tokenPhaChe   = $login($phaCheTemp->email, 'StrongPass1');

check($tokenThuNgan && $tokenThuKho && $tokenTruongCa && $tokenPhaChe && $tokenMaster, 'Login 5 roles OK');

$ban = Ban::first();
$spList = SanPham::where('tinh_trang', 1)->take(2)->get();
$sp1 = $spList[0];
$sp2 = $spList[1] ?? $spList[0];

$createdHdIds = [];
$createdPhienCaIds = [];
$prevOpenShifts = PhienCa::where('trang_thai', PhienCa::TRANG_THAI_DANG_MO)->get();
foreach ($prevOpenShifts as $ps) {
    $ps->update(['trang_thai' => PhienCa::TRANG_THAI_DA_CHOT, 'thoi_gian_dong_ca' => now()]);
}

try {
    // 1. Thủ kho & Pha chế gọi hủy món / duyệt -> bị chặn
    $hd1 = HoaDon::create([
        'ma_hoa_don'          => 'HD-UC29A-' . rand(100, 999),
        'tien_truoc_giam'     => 25000,
        'so_tien_giam'        => 0,
        'tong_tien'           => 25000,
        'tinh_trang'          => 0,
        'id_ban'              => $ban->id,
        'id_khach_hang'       => 1,
        'id_phan_cong_ca_lam' => 1,
    ]);
    $createdHdIds[] = $hd1->id;

    $ct1 = ChiTietHoaDon::create([
        'id_hoa_don'  => $hd1->id,
        'id_san_pham' => $sp1->id,
        'so_luong'    => 2,
        'don_gia'     => 10000,
        'tinh_trang'  => ChiTietHoaDon::TRANG_THAI_DANG_PHA_CHE,
    ]);
    $ct2 = ChiTietHoaDon::create([
        'id_hoa_don'  => $hd1->id,
        'id_san_pham' => $sp2->id,
        'so_luong'    => 1,
        'don_gia'     => 5000,
        'tinh_trang'  => ChiTietHoaDon::TRANG_THAI_DA_XONG,
    ]);

    [, $dKho] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ct1->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Thu kho thu huy',
    ], $tokenThuKho);
    check(($dKho['status'] ?? 1) === 0, '1a. Thủ kho gọi /huy-mon/yeu-cau bị chặn');

    [, $dPc] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ct1->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Pha che thu huy',
    ], $tokenPhaChe);
    check(($dPc['status'] ?? 1) === 0, '1b. Pha chế gọi /huy-mon/yeu-cau bị chặn');

    // 2. Hủy món đã hoàn thành (tinh_trang = 2) -> 422
    [$cDoneBlock, ] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ct2->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Huy mon da xong',
    ], $tokenThuNgan);
    check($cDoneBlock === 422, '2. Hủy món bếp đã hoàn thành (tinh_trang=2) bị chặn 422');

    // 3. Thu ngân gửi yêu cầu hủy 1/2 số lượng -> chờ duyệt; tự duyệt bị chặn; Trưởng ca duyệt OK
    [$cReqPartial, $dReqPartial] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ct1->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Khách giảm còn 1 ly',
    ], $tokenThuNgan);
    $ycPartialId = $dReqPartial['data']['id'] ?? null;
    check($cReqPartial === 200 && $ycPartialId && (int) $dReqPartial['data']['trang_thai'] === 0, '3a. Thu ngân gửi yêu cầu hủy 1 phần -> trang_thai=0');

    // KDS hiện nhãn cho_huy = true
    [, $dKds] = httpReq('GET', $baseUrl . '/kds/queue', null, $tokenPhaChe);
    $foundKds = collect($dKds['data'] ?? [])->firstWhere('id', $ct1->id);
    check($foundKds && !empty($foundKds['cho_huy']), '3b. KDS /kds/queue gắn cờ cho_huy = true cho món đang chờ hủy');

    // Thu ngân tự duyệt bị chặn
    [, $dSelfDeny] = httpReq('POST', $baseUrl . '/admin/huy-mon/duyet', ['id' => $ycPartialId], $tokenThuNgan);
    check(($dSelfDeny['status'] ?? 1) === 0 && str_contains($dSelfDeny['message'] ?? '', 'quyền'), '3c. Thu ngân gọi /duyet bị middleware 139 chặn');

    // Trưởng ca duyệt hủy 1 phần -> so_luong 2->1, tổng hóa đơn còn 15,000
    [$cApprovePartial, $dApprovePartial] = httpReq('POST', $baseUrl . '/admin/huy-mon/duyet', ['id' => $ycPartialId], $tokenTruongCa);
    $ct1->refresh();
    $hd1->refresh();
    check(
        $cApprovePartial === 200 && (int) $ct1->so_luong === 1 && (float) $hd1->tong_tien === 15000.0,
        '3d. Trưởng ca duyệt hủy 1 phần -> SL giảm còn 1, tong_tien cập nhật còn 15,000',
        json_encode($dApprovePartial)
    );

    // 4. Bếp bấm xong trong lúc đang chờ duyệt -> duyệt tự động từ chối với lý do "Bếp đã hoàn thành món"
    [$cReqRace, $dReqRace] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ct1->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Khach doi y lan 2',
    ], $tokenThuNgan);
    $ycRaceId = $dReqRace['data']['id'] ?? null;
    $ct1->update(['tinh_trang' => ChiTietHoaDon::TRANG_THAI_DA_XONG]); // Bếp vừa bấm xong
    [$cApproveRace, $dApproveRace] = httpReq('POST', $baseUrl . '/admin/huy-mon/duyet', ['id' => $ycRaceId], $tokenTruongCa);
    $ycRace = YeuCauHuyMon::find($ycRaceId);
    check(
        $cApproveRace === 422 && (int) $ycRace->trang_thai === 2 && $ycRace->ly_do_tu_choi === 'Bếp đã hoàn thành món',
        '4. Bếp bấm xong trong lúc chờ -> duyệt tự từ chối với "Bếp đã hoàn thành món"'
    );

    // 5. Hủy làm mất điều kiện tối thiểu voucher (BANMOI: don_hang_toi_thieu = 20,000, giảm 10,000)
    $hdVoucher = HoaDon::create([
        'ma_hoa_don'          => 'HD-UC29V-' . rand(100, 999),
        'tien_truoc_giam'     => 25000,
        'so_tien_giam'        => 10000,
        'tong_tien'           => 15000,
        'id_voucher'          => 3, // BANMOI
        'tinh_trang'          => 0,
        'id_ban'              => $ban->id,
        'id_khach_hang'       => 1,
        'id_phan_cong_ca_lam' => 1,
    ]);
    $createdHdIds[] = $hdVoucher->id;
    $ctV1 = ChiTietHoaDon::create([
        'id_hoa_don' => $hdVoucher->id, 'id_san_pham' => $sp1->id, 'so_luong' => 1, 'don_gia' => 15000, 'tinh_trang' => 1,
    ]);
    $ctV2 = ChiTietHoaDon::create([
        'id_hoa_don' => $hdVoucher->id, 'id_san_pham' => $sp2->id, 'so_luong' => 1, 'don_gia' => 10000, 'tinh_trang' => 1,
    ]);

    // Trưởng ca (có 139) tạo yêu cầu -> tự động duyệt ngay & ghi log đầy đủ!
    [$cAuto, $dAuto] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ctV2->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Hết siro',
    ], $tokenTruongCa);
    $hdVoucher->refresh();
    $ctV2->refresh();
    check(
        $cAuto === 200 && !empty($dAuto['auto_approved']) && (int) $ctV2->tinh_trang === ChiTietHoaDon::TRANG_THAI_DA_HUY
        && $hdVoucher->id_voucher === null && (float) $hdVoucher->so_tien_giam === 0.0 && (float) $hdVoucher->tong_tien === 15000.0,
        '5. Người có 139 tạo được duyệt ngay + hủy làm mất điều kiện tối thiểu voucher -> bỏ voucher (15,000đ)'
    );
    HoaDon::whereIn('id', $createdHdIds)->update(['created_at' => now()->subMinutes(5)]);

    // 6. Đơn đã thanh toán tiền mặt trong phiên ca -> hủy món hoàn tiền mặt -> Z-Report trừ đúng + thống kê bỏ món đã hủy
    $todayStr = date('Y-m-d');
    [, $dTkBefore] = httpReq('GET', $baseUrl . "/admin/thong-ke/doanh-thu-7-ngay?tu_ngay={$todayStr}&den_ngay={$todayStr}", null, $tokenMaster);
    $revBefore = (float) ($dTkBefore['list'][0]['tong_doanh_thu'] ?? 0);

    [$cOpenShift, $dOpenShift] = httpReq('POST', $baseUrl . '/admin/phien-ca/mo-ca', ['tien_dau_ca' => 100000], $tokenThuNgan);
    $shiftId = $dOpenShift['data']['id'] ?? null;
    if ($shiftId) {
        $createdPhienCaIds[] = $shiftId;
    }

    $hdPaid = HoaDon::create([
        'ma_hoa_don'             => 'HD-UC29CASH-' . rand(100, 999),
        'tien_truoc_giam'        => 100000,
        'so_tien_giam'           => 0,
        'tong_tien'              => 100000,
        'phuong_thuc_thanh_toan' => 1, // Tiền mặt
        'tinh_trang'             => 1, // Đã thanh toán
        'id_ban'                 => $ban->id,
        'id_khach_hang'          => 1,
        'id_phan_cong_ca_lam'    => 1,
        'id_phien_ca'            => $shiftId,
    ]);
    $createdHdIds[] = $hdPaid->id;

    $ctKeep = ChiTietHoaDon::create([
        'id_hoa_don' => $hdPaid->id, 'id_san_pham' => $sp1->id, 'so_luong' => 1, 'don_gia' => 60000, 'tinh_trang' => 2,
    ]);
    $ctCancelFull = ChiTietHoaDon::create([
        'id_hoa_don' => $hdPaid->id, 'id_san_pham' => $sp2->id, 'so_luong' => 1, 'don_gia' => 40000, 'tinh_trang' => 1,
    ]);

    [, $dYcCash] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ctCancelFull->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Hoan tien mat 40k',
    ], $tokenThuNgan);
    $ycCashId = $dYcCash['data']['id'] ?? null;

    [$cAprCash, $dAprCash] = httpReq('POST', $baseUrl . '/admin/huy-mon/duyet', [
        'id'             => $ycCashId,
        'hinh_thuc_hoan' => 1,
    ], $tokenTruongCa);
    $hdPaid->refresh();
    $ctCancelFull->refresh();
    check(
        $cAprCash === 200 && (int) $ctCancelFull->tinh_trang === 3
        && (float) $hdPaid->tong_tien === 60000.0 && (float) ($dAprCash['data']['so_tien_hoan'] ?? 0) === 40000.0,
        '6a. Duyệt hủy đơn tiền mặt -> hoàn tiền mặt 40,000đ, tổng đơn còn 60,000đ'
    );

    // Chốt ca -> tiền đầu ca 100k + thu tiền mặt gộp 100k - hoàn tiền hủy món 40k = 160,000đ
    [$cChot, $dChot] = httpReq('POST', $baseUrl . '/admin/phien-ca/chot-ca', [
        'id_phien_ca'      => $shiftId,
        'tien_mat_thuc_te' => 160000,
    ], $tokenThuNgan);
    check(
        $cChot === 200
        && (float) ($dChot['data']['tong_thu_tien_mat'] ?? 0) === 100000.0
        && (float) ($dChot['hoan_tien_huy_mon'] ?? 0) === 40000.0
        && (float) ($dChot['data']['tien_mat_he_thong'] ?? 0) === 160000.0,
        '6b. Chốt ca tính chuẩn (đầu ca 100k + thu 100k - hoàn hủy món 40k = 160k, không trừ trùng)',
        json_encode($dChot)
    );

    // Z-Report hiện hoàn tiền hủy món & sản phẩm bán bỏ qua dòng tinh_trang = 3
    [$cZ, $dZ] = httpReq('GET', $baseUrl . "/admin/phien-ca/z-report/{$shiftId}", null, $tokenThuNgan);
    $zProducts = $dZ['data']['san_pham_ban'] ?? [];
    $foundCancelledInZ = collect($zProducts)->first(fn ($r) => (float) ($r['tong_tien_mon'] ?? 0) == 40000.0 && $r['ten_san_pham'] === $sp2->ten_san_pham && $sp1->id !== $sp2->id);
    check(
        $cZ === 200 && (float) ($dZ['data']['hoan_tien_huy_mon'] ?? 0) === 40000.0 && !$foundCancelledInZ,
        '6c. Z-Report trả hoan_tien_huy_mon=40,000 và bỏ qua món đã hủy (tinh_trang=3)'
    );

    // Thống kê doanh thu theo ngày hôm nay chỉ tăng thêm đúng 60,000 (không tính 40,000 của dòng đã hủy)
    $today = date('Y-m-d');
    [$cTk, $dTk] = httpReq('GET', $baseUrl . "/admin/thong-ke/doanh-thu-7-ngay?tu_ngay={$today}&den_ngay={$today}", null, $tokenMaster);
    $revToday = (float) ($dTk['list'][0]['tong_doanh_thu'] ?? 0);
    $revDelta = round($revToday - $revBefore, 2);
    check($cTk === 200 && $revDelta === 60000.0, '7. Thống kê doanh thu chỉ tính +60,000đ (không tính dòng Đã hủy 40,000đ)', "before={$revBefore} actual={$revToday} delta={$revDelta}");

    // 8. Kiểm tra liên ca: Hóa đơn tiền mặt ở ca A (đã chốt), hủy món + hoàn tiền mặt duyệt ở ca B
    [, $dOpenA] = httpReq('POST', $baseUrl . '/admin/phien-ca/mo-ca', ['tien_dau_ca' => 50000], $tokenThuNgan);
    $shiftAId = $dOpenA['data']['id'] ?? null;
    if ($shiftAId) {
        $createdPhienCaIds[] = $shiftAId;
    }

    $hdShiftA = HoaDon::create([
        'ma_hoa_don'             => 'HD-UC29SHIFTA-' . rand(100, 999),
        'tien_truoc_giam'        => 80000,
        'so_tien_giam'           => 0,
        'tong_tien'              => 80000,
        'phuong_thuc_thanh_toan' => 1, // Tiền mặt
        'tinh_trang'             => 1, // Đã thanh toán
        'id_ban'                 => $ban->id,
        'id_khach_hang'          => 1,
        'id_phan_cong_ca_lam'    => 1,
        'id_phien_ca'            => $shiftAId,
    ]);
    $createdHdIds[] = $hdShiftA->id;

    ChiTietHoaDon::create([
        'id_hoa_don' => $hdShiftA->id, 'id_san_pham' => $sp1->id, 'so_luong' => 1, 'don_gia' => 50000, 'tinh_trang' => 2,
    ]);
    $ctShiftACancel = ChiTietHoaDon::create([
        'id_hoa_don' => $hdShiftA->id, 'id_san_pham' => $sp2->id, 'so_luong' => 1, 'don_gia' => 30000, 'tinh_trang' => 1,
    ]);

    // Chốt ca A: đầu ca 50k + thu 80k = 130,000đ
    [$cChotA, $dChotA] = httpReq('POST', $baseUrl . '/admin/phien-ca/chot-ca', [
        'id_phien_ca'      => $shiftAId,
        'tien_mat_thuc_te' => 130000,
    ], $tokenThuNgan);
    $cashSysAClosed = (float) ($dChotA['data']['tien_mat_he_thong'] ?? 0);

    // Mở ca B (tiền đầu ca 200k), thu ngân tạo yêu cầu hủy món trên hóa đơn ca A, trưởng ca duyệt hoàn tiền mặt 30k trong ca B
    [, $dOpenB] = httpReq('POST', $baseUrl . '/admin/phien-ca/mo-ca', ['tien_dau_ca' => 200000], $tokenThuNgan);
    $shiftBId = $dOpenB['data']['id'] ?? null;
    if ($shiftBId) {
        $createdPhienCaIds[] = $shiftBId;
    }

    [, $dYcAB] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ctShiftACancel->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Huy mon lien ca A sang B',
    ], $tokenThuNgan);
    $ycABId = $dYcAB['data']['id'] ?? null;

    [$cAprAB, $dAprAB] = httpReq('POST', $baseUrl . '/admin/huy-mon/duyet', [
        'id'             => $ycABId,
        'hinh_thuc_hoan' => 1, // Hoàn tiền mặt trong ca B
    ], $tokenTruongCa);

    // Kiểm tra Z-Report ca A: không thay đổi (tiền mặt hệ thống vẫn = 130k, hoàn tiền hủy món = 0)
    [$cZA, $dZA] = httpReq('GET', $baseUrl . "/admin/phien-ca/z-report/{$shiftAId}", null, $tokenThuNgan);
    check(
        $cChotA === 200 && $cashSysAClosed === 130000.0
        && $cAprAB === 200 && (int) ($dAprAB['data']['id_phien_ca'] ?? 0) === (int) $shiftBId
        && $cZA === 200
        && (float) ($dZA['data']['phien_ca']['tien_mat_he_thong'] ?? 0) === 130000.0
        && (float) ($dZA['data']['phien_ca']['tong_thu_tien_mat'] ?? 0) === 80000.0
        && (float) ($dZA['data']['hoan_tien_huy_mon'] ?? 0) === 0.0,
        '8a. Liên ca: Z-Report ca A giữ nguyên tiền mặt hệ thống 130,000đ và hoan_tien_huy_mon=0',
        json_encode($dZA['data'] ?? $dZA)
    );

    // Chốt ca B (đầu ca 200k + thu 0 - hoàn tiền mặt 30k = 170,000đ) và kiểm tra Z-Report ca B
    [$cChotB, $dChotB] = httpReq('POST', $baseUrl . '/admin/phien-ca/chot-ca', [
        'id_phien_ca'      => $shiftBId,
        'tien_mat_thuc_te' => 170000,
    ], $tokenThuNgan);
    [$cZB, $dZB] = httpReq('GET', $baseUrl . "/admin/phien-ca/z-report/{$shiftBId}", null, $tokenThuNgan);
    check(
        $cChotB === 200
        && (float) ($dChotB['data']['tong_thu_tien_mat'] ?? 0) === 0.0
        && (float) ($dChotB['hoan_tien_huy_mon'] ?? 0) === 30000.0
        && (float) ($dChotB['data']['tien_mat_he_thong'] ?? 0) === 170000.0
        && $cZB === 200 && (float) ($dZB['data']['hoan_tien_huy_mon'] ?? 0) === 30000.0,
        '8b. Liên ca: Z-Report & chốt ca B trừ đúng khoản hoàn 30,000đ (còn 170,000đ)',
        json_encode($dChotB)
    );

    // 9. Hoàn bằng chuyển khoản (hinh_thuc_hoan = 2) không ảnh hưởng tiền mặt ca nào
    [, $dOpenC] = httpReq('POST', $baseUrl . '/admin/phien-ca/mo-ca', ['tien_dau_ca' => 100000], $tokenThuNgan);
    $shiftCId = $dOpenC['data']['id'] ?? null;
    if ($shiftCId) {
        $createdPhienCaIds[] = $shiftCId;
    }

    $hdShiftC = HoaDon::create([
        'ma_hoa_don'             => 'HD-UC29CK-' . rand(100, 999),
        'tien_truoc_giam'        => 60000,
        'so_tien_giam'           => 0,
        'tong_tien'              => 60000,
        'phuong_thuc_thanh_toan' => 1, // Tiền mặt thu lúc đầu 60k
        'tinh_trang'             => 1,
        'id_ban'                 => $ban->id,
        'id_khach_hang'          => 1,
        'id_phan_cong_ca_lam'    => 1,
        'id_phien_ca'            => $shiftCId,
    ]);
    $createdHdIds[] = $hdShiftC->id;

    ChiTietHoaDon::create([
        'id_hoa_don' => $hdShiftC->id, 'id_san_pham' => $sp1->id, 'so_luong' => 1, 'don_gia' => 40000, 'tinh_trang' => 2,
    ]);
    $ctShiftCCancel = ChiTietHoaDon::create([
        'id_hoa_don' => $hdShiftC->id, 'id_san_pham' => $sp2->id, 'so_luong' => 1, 'don_gia' => 20000, 'tinh_trang' => 1,
    ]);

    [, $dYcCK] = httpReq('POST', $baseUrl . '/admin/huy-mon/yeu-cau', [
        'id_chi_tiet_hoa_don' => $ctShiftCCancel->id,
        'so_luong_huy'        => 1,
        'ly_do'               => 'Hoan chuyen khoan khong tru tien mat ca',
    ], $tokenThuNgan);
    $ycCKId = $dYcCK['data']['id'] ?? null;

    [$cAprCK, $dAprCK] = httpReq('POST', $baseUrl . '/admin/huy-mon/duyet', [
        'id'             => $ycCKId,
        'hinh_thuc_hoan' => 2, // Chuyển khoản
    ], $tokenTruongCa);

    [$cChotC, $dChotC] = httpReq('POST', $baseUrl . '/admin/phien-ca/chot-ca', [
        'id_phien_ca'      => $shiftCId,
        'tien_mat_thuc_te' => 160000,
    ], $tokenThuNgan);
    [$cZC, $dZC] = httpReq('GET', $baseUrl . "/admin/phien-ca/z-report/{$shiftCId}", null, $tokenThuNgan);
    check(
        $cAprCK === 200 && (float) ($dAprCK['data']['so_tien_hoan'] ?? 0) === 20000.0
        && $cChotC === 200
        && (float) ($dChotC['data']['tong_thu_tien_mat'] ?? 0) === 60000.0
        && (float) ($dChotC['hoan_tien_huy_mon'] ?? 0) === 0.0
        && (float) ($dChotC['data']['tien_mat_he_thong'] ?? 0) === 160000.0
        && $cZC === 200 && (float) ($dZC['data']['hoan_tien_huy_mon'] ?? 0) === 0.0,
        '9. Hoàn chuyển khoản (hinh_thuc_hoan=2) không làm thay đổi tiền mặt ca (hệ thống=160k, hoàn tiền mặt=0)',
        json_encode($dChotC)
    );
} finally {
    YeuCauHuyMon::whereIn('id_hoa_don', $createdHdIds)->delete();
    ChiTietHoaDon::whereIn('id_hoa_don', $createdHdIds)->delete();
    HoaDon::whereIn('id', $createdHdIds)->forceDelete();
    PhienCa::whereIn('id', $createdPhienCaIds)->forceDelete();
    foreach ($prevOpenShifts as $ps) {
        $ps->update(['trang_thai' => PhienCa::TRANG_THAI_DANG_MO, 'thoi_gian_dong_ca' => null]);
    }
    foreach ([$truongCaTemp, $phaCheTemp] as $nv) {
        $nv->tokens()->delete();
        $nv->forceDelete();
    }
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

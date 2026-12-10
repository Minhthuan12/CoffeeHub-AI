<?php

/**
 * Script kiểm thử UC24: BOM theo size (ALL / riêng), snapshot giá vốn (gia_von),
 * báo cáo lãi gộp & phân quyền 140 (HTTP thật + middleware + BOM service).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc24_bom_size_cogs.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com  / 123456 (Thu ngân: không có 140)
 *   - cuong.ho@gmail.com / 123456 (Master Admin: có toàn quyền)
 *   - Tài khoản role ke-toan (có 140)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Ban;
use App\Models\ChiTietHoaDon;
use App\Models\ChucVu;
use App\Models\CongThucMon;
use App\Models\DanhMuc;
use App\Models\HoaDon;
use App\Models\NhaCungCap;
use App\Models\NguyenLieu;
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

echo "=== KIỂM THỬ UC24 BOM THEO SIZE, GIÁ VỐN & LÃI GỘP ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuNgan = $login('thungan@gmail.com', '123456');
$tokenMaster  = $login('cuong.ho@gmail.com', '123456');

$keToanRoleId = ChucVu::where('slug_chuc_vu', 'ke-toan')->value('id');
$ts = time();
$keToanTemp = NhanVien::create([
    'ho_va_ten'     => 'UC24 Ke Toan',
    'email'         => "uc24_kt_{$ts}@coffeehub.local",
    'password'      => Hash::make('StrongPass1'),
    'so_dien_thoai' => '0984000111',
    'tinh_trang'    => 1,
    'id_chuc_vu'    => $keToanRoleId,
]);
$tokenKeToan = $login($keToanTemp->email, 'StrongPass1');

check($tokenThuNgan && $tokenKeToan && $tokenMaster, 'Login 3 roles OK');

$createdNlIds = [];
$createdSpIds = [];
$createdHdIds = [];

try {
    $dm = DanhMuc::first();
    $ncc = NhaCungCap::first();
    $ban = Ban::first();

    // 2 nguyên liệu test với giá nhập khác nhau
    $nl1 = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC24 Bean Espresso',
        'don_vi_tinh'     => 'g',
        'so_luong_ton'    => 100.0,
        'muc_canh_bao'    => 10,
        'gia_nhap'        => 200.0,
        'tinh_trang'      => 1,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $nl2 = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC24 Milk Foam',
        'don_vi_tinh'     => 'ml',
        'so_luong_ton'    => 100.0,
        'muc_canh_bao'    => 10,
        'gia_nhap'        => 100.0,
        'tinh_trang'      => 1,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $createdNlIds = [$nl1->id, $nl2->id];

    // SP A: có ALL (10g NL1 + 10ml NL2) VÀ công thức riêng size L (chỉ dùng 25g NL1, KHÔNG dùng NL2)
    $spA = SanPham::create([
        'ten_san_pham'    => 'UC24 Tra Ca Phe Custom L',
        'slug_san_pham'   => "uc24-a-{$ts}",
        'ma_code'         => 'UC24A-' . rand(100, 999),
        'mo_ta'           => 'Test UC24',
        'kich_thuoc'      => 'S',
        'gia_ban'         => 30000,
        'hinh_anh'        => 'test.jpg',
        'tinh_trang'      => 1,
        'tu_dong_tam_tat' => 0,
        'id_danh_muc'     => $dm->id,
    ]);
    // SP B: chỉ có công thức ALL (20g NL1) -> test UC33 vẫn chạy qua size L
    $spB = SanPham::create([
        'ten_san_pham'    => 'UC24 Only ALL',
        'slug_san_pham'   => "uc24-b-{$ts}",
        'ma_code'         => 'UC24B-' . rand(100, 999),
        'mo_ta'           => 'Test UC24',
        'kich_thuoc'      => 'S',
        'gia_ban'         => 25000,
        'hinh_anh'        => 'test.jpg',
        'tinh_trang'      => 1,
        'tu_dong_tam_tat' => 0,
        'id_danh_muc'     => $dm->id,
    ]);
    $createdSpIds = [$spA->id, $spB->id];

    $today = date('Y-m-d');
    [, $dProfitBefore] = httpReq('GET', $baseUrl . "/admin/thong-ke/bao-cao-lai-gop?tu_ngay={$today}&den_ngay={$today}", null, $tokenKeToan);
    $sumBefore = $dProfitBefore['summary'] ?? [];

    // Thêm công thức qua HTTP API thật
    [$c1, ] = httpReq('POST', $baseUrl . '/admin/cong-thuc-mon/store', [
        'id_san_pham' => $spA->id, 'id_nguyen_lieu' => $nl1->id, 'so_luong' => 10, 'don_vi' => 'g', 'size' => 'ALL',
    ], $tokenMaster);
    [$c2, ] = httpReq('POST', $baseUrl . '/admin/cong-thuc-mon/store', [
        'id_san_pham' => $spA->id, 'id_nguyen_lieu' => $nl2->id, 'so_luong' => 10, 'don_vi' => 'ml', 'size' => 'ALL',
    ], $tokenMaster);
    [$c3, ] = httpReq('POST', $baseUrl . '/admin/cong-thuc-mon/store', [
        'id_san_pham' => $spA->id, 'id_nguyen_lieu' => $nl1->id, 'so_luong' => 25, 'don_vi' => 'g', 'size' => 'L',
    ], $tokenMaster);
    check($c1 === 200 && $c2 === 200 && $c3 === 200, '1a. Tạo công thức ALL và size L qua HTTP thành công');

    // Trùng (id_san_pham, id_nguyen_lieu, size='L') bị chặn 422
    [$cDup, ] = httpReq('POST', $baseUrl . '/admin/cong-thuc-mon/store', [
        'id_san_pham' => $spA->id, 'id_nguyen_lieu' => $nl1->id, 'so_luong' => 30, 'don_vi' => 'g', 'size' => 'L',
    ], $tokenMaster);
    check($cDup === 422, '1b. Unique (id_san_pham, id_nguyen_lieu, size) chặn tạo trùng với 422');

    CongThucMon::create([
        'id_san_pham' => $spB->id, 'id_nguyen_lieu' => $nl1->id, 'size' => 'L', 'so_luong' => 42.2, 'don_vi' => 'g',
    ]);

    // 2. Tạo hóa đơn với 1 ly spA size L (chỉ trừ 25g NL1 = 5000đ) và 1 ly spA size M (dùng ALL * 1.3 = 13g NL1 + 13ml NL2 -> COGS = 13*200 + 13*100 = 3900đ)
    $hd = HoaDon::create([
        'ma_hoa_don'          => 'HD-UC24-' . rand(100, 999),
        'tien_truoc_giam'     => 95000,
        'so_tien_giam'        => 0,
        'tong_tien'           => 95000,
        'tinh_trang'          => 1,
        'phuong_thuc_thanh_toan' => 1,
        'id_ban'              => $ban->id,
        'id_khach_hang'       => 1,
        'id_phan_cong_ca_lam' => 1,
    ]);
    $createdHdIds[] = $hd->id;

    $ctL = ChiTietHoaDon::create([
        'id_hoa_don'  => $hd->id,
        'id_san_pham' => $spA->id,
        'so_luong'    => 1,
        'don_gia'     => 40000,
        'tinh_trang'  => 1,
        'tuy_chon'    => ['size' => ['ma' => 'L', 'ten' => 'Size Lớn (L)', 'gia' => 10000]],
    ]);
    $ctM = ChiTietHoaDon::create([
        'id_hoa_don'  => $hd->id,
        'id_san_pham' => $spA->id,
        'so_luong'    => 1,
        'don_gia'     => 35000,
        'tinh_trang'  => 1,
        'tuy_chon'    => ['size' => ['ma' => 'M', 'ten' => 'Size Vừa (M)', 'gia' => 5000]],
    ]);
    // Dòng cũ không trừ BOM -> gia_von = NULL
    $ctNull = ChiTietHoaDon::create([
        'id_hoa_don'  => $hd->id,
        'id_san_pham' => $spA->id,
        'so_luong'    => 1,
        'don_gia'     => 20000,
        'tinh_trang'  => 2,
        'gia_von'     => null,
    ]);

    [$cDoneL, ] = httpReq('POST', $baseUrl . "/kds/orders/{$ctL->id}/complete", [], $tokenMaster);
    $nl1->refresh();
    $nl2->refresh();
    $ctL->refresh();
    check(
        $cDoneL === 200 && (float) $nl1->so_luong_ton === 75.0 && (float) $nl2->so_luong_ton === 100.0 && (float) $ctL->gia_von === 5000.0,
        '2a. Món có công thức riêng size L chỉ trừ công thức size L (25g NL1, 0ml NL2) & gia_von=5,000',
        "nl1={$nl1->so_luong_ton}, nl2={$nl2->so_luong_ton}, gv={$ctL->gia_von}"
    );

    [$cDoneM, ] = httpReq('POST', $baseUrl . "/kds/orders/{$ctM->id}/complete", [], $tokenMaster);
    $nl1->refresh();
    $nl2->refresh();
    $ctM->refresh();
    // NL1 còn 75 - 13 = 62, NL2 còn 100 - 13 = 87, gia_von M = 13*200 + 13*100 = 3900
    check(
        $cDoneM === 200 && (float) $nl1->so_luong_ton === 62.0 && (float) $nl2->so_luong_ton === 87.0 && (float) $ctM->gia_von === 3900.0,
        '2b. Món không có công thức riêng size M dùng ALL × hệ số 1.3 (13g NL1, 13ml NL2) & gia_von=3,900',
        "nl1={$nl1->so_luong_ton}, nl2={$nl2->so_luong_ton}, gv={$ctM->gia_von}"
    );

    // 3. Phân quyền 140: kế toán xem được báo cáo lãi gộp & COGS sản phẩm, thu ngân bị chặn
    [, $dSpKt] = httpReq('GET', $baseUrl . '/admin/san-pham/get-data', null, $tokenKeToan);
    [, $dSpTn] = httpReq('GET', $baseUrl . '/admin/san-pham/get-data', null, $tokenThuNgan);
    check(
        !empty($dSpKt['can_view_cogs']) && empty($dSpTn['can_view_cogs']),
        '3a. Kế toán (140) xem được COGS sản phẩm; Thu ngân không thấy COGS'
    );

    [, $dProfitDeny] = httpReq('GET', $baseUrl . '/admin/thong-ke/bao-cao-lai-gop', null, $tokenThuNgan);
    check(($dProfitDeny['status'] ?? 1) === 0, '3b. Thu ngân gọi /bao-cao-lai-gop bị chặn bởi middleware 140');

    $today = date('Y-m-d');
    [$cProfitOk, $dProfitOk] = httpReq('GET', $baseUrl . "/admin/thong-ke/bao-cao-lai-gop?tu_ngay={$today}&den_ngay={$today}", null, $tokenKeToan);
    $sum = $dProfitOk['summary'] ?? [];
    $dRev  = round((float) ($sum['doanh_thu_co_gia_von'] ?? 0) - (float) ($sumBefore['doanh_thu_co_gia_von'] ?? 0), 2);
    $dCogs = round((float) ($sum['tong_gia_von'] ?? 0) - (float) ($sumBefore['tong_gia_von'] ?? 0), 2);
    $dLai  = round((float) ($sum['lai_gop'] ?? 0) - (float) ($sumBefore['lai_gop'] ?? 0), 2);
    $dNull = (int) ($sum['so_dong_chua_co_gia_von'] ?? 0) - (int) ($sumBefore['so_dong_chua_co_gia_von'] ?? 0);
    // Delta doanh thu có giá vốn = 40000 + 35000 = 75000; COGS = 5000 + 3900 = 8900; Lãi gộp = 66100; dòng NULL tăng = 1 (20000)
    check(
        $cProfitOk === 200
        && $dRev === 75000.0
        && $dCogs === 8900.0
        && $dLai === 66100.0
        && $dNull === 1
        && str_contains(strtolower($sum['ghi_chu'] ?? ''), 'chưa có giá vốn'),
        '4. Báo cáo lãi gộp chính xác (+75k - +8.9k = +66.1k) và đếm riêng +1 dòng chưa có giá vốn',
        json_encode(['dRev' => $dRev, 'dCogs' => $dCogs, 'dLai' => $dLai, 'dNull' => $dNull])
    );

    // 5. UC33 vẫn chạy: cho NL1 về 0 qua bán spB size L (42.2 + thêm 1 lần = về 0)
    $ctB1 = ChiTietHoaDon::create([
        'id_hoa_don'  => $hd->id,
        'id_san_pham' => $spB->id,
        'so_luong'    => 2,
        'don_gia'     => 25000,
        'tinh_trang'  => 1,
        'tuy_chon'    => ['size' => ['ma' => 'L', 'ten' => 'Size Lớn (L)', 'gia' => 10000]],
    ]);
    httpReq('POST', $baseUrl . "/kds/orders/{$ctB1->id}/complete", [], $tokenMaster);
    $nl1->refresh();
    $spA->refresh();
    $spB->refresh();
    check(
        (float) $nl1->so_luong_ton === 0.0 && (int) $spA->tinh_trang === 0 && (int) $spB->tinh_trang === 0,
        '5. UC33 vẫn tự tắt sản phẩm dùng nguyên liệu về 0 qua BOM theo size'
    );
} finally {
    ChiTietHoaDon::whereIn('id_hoa_don', $createdHdIds)->delete();
    HoaDon::whereIn('id', $createdHdIds)->forceDelete();
    if (!empty($createdSpIds)) {
        CongThucMon::whereIn('id_san_pham', $createdSpIds)->forceDelete();
        SanPham::whereIn('id', $createdSpIds)->forceDelete();
    }
    if (!empty($createdNlIds)) {
        NguyenLieu::whereIn('id', $createdNlIds)->forceDelete();
    }
    $keToanTemp->tokens()->delete();
    $keToanTemp->forceDelete();
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

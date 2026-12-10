<?php

/**
 * Script kiểm thử UC33: Tự tắt/bật món theo tồn nguyên liệu (qua HTTP thật + Sanctum middleware).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc33_tu_tat_mon.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com / 123456 (Thu ngân, is_master = 0)
 *   - thukho@gmail.com  / 123456 (Thủ kho, is_master = 0)
 *   - cuong.ho@gmail.com / 123456 (Master Admin, is_master = 1)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Ban;
use App\Models\ChiTietHoaDon;
use App\Models\ChiTietPhieuNhap;
use App\Models\ChiTietPhieuXuatKho;
use App\Models\CongThucMon;
use App\Models\DanhMuc;
use App\Models\HoaDon;
use App\Models\NhaCungCap;
use App\Models\NguyenLieu;
use App\Models\PhieuNhapKho;
use App\Models\PhieuXuatKho;
use App\Models\SanPham;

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

echo "=== KIỂM THỬ UC33 TỰ TẮT / BẬT MÓN THEO TỒN NGUYÊN LIỆU ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuNgan = $login('thungan@gmail.com', '123456');
$tokenThuKho  = $login('thukho@gmail.com', '123456');
$tokenMaster  = $login('cuong.ho@gmail.com', '123456');
check($tokenThuNgan && $tokenThuKho && $tokenMaster, 'Login 3 roles (Thu ngan, Thu kho, Master) OK');

$createdSpIds = [];
$createdNlIds = [];
$createdHoaDonIds = [];
$createdPnIds = [];
$createdPxIds = [];

try {
    $danhMuc = DanhMuc::first();
    $ncc = NhaCungCap::first();
    $openBanIds = HoaDon::where('tinh_trang', 0)->whereNotNull('id_ban')->pluck('id_ban')->toArray();
    $ban = Ban::whereNotIn('id', $openBanIds)->first() ?? Ban::first();

    // Tạo nguyên liệu test tồn ban đầu = 10
    $nl = NguyenLieu::create([
        'ten_nguyen_lieu' => 'UC33 Test Bean',
        'don_vi_tinh'     => 'g',
        'so_luong_ton'    => 10,
        'muc_canh_bao'    => 2,
        'gia_nhap'        => 1000,
        'tinh_trang'      => 1,
        'id_nha_cung_cap' => $ncc->id,
    ]);
    $createdNlIds[] = $nl->id;

    // SP1: có công thức dùng 10g NL -> bán 1 ly hết sạch NL -> tự tắt
    $spAuto = SanPham::create([
        'ten_san_pham'    => 'UC33 Mon Auto',
        'slug_san_pham'   => 'uc33-mon-auto-' . time(),
        'ma_code'         => 'UC33A-' . rand(100, 999),
        'mo_ta'           => 'Test UC33',
        'kich_thuoc'      => 'S',
        'gia_ban'         => 25000,
        'hinh_anh'        => 'test.jpg',
        'tinh_trang'      => 1,
        'tu_dong_tam_tat' => 0,
        'id_danh_muc'     => $danhMuc->id,
    ]);
    $createdSpIds[] = $spAuto->id;

    // SP2: bị quản lý tắt tay trước đó (tinh_trang=0, tu_dong_tam_tat=0), dùng cùng NL
    $spManual = SanPham::create([
        'ten_san_pham'    => 'UC33 Mon Tat Tay',
        'slug_san_pham'   => 'uc33-mon-manual-' . time(),
        'ma_code'         => 'UC33M-' . rand(100, 999),
        'mo_ta'           => 'Test UC33',
        'kich_thuoc'      => 'S',
        'gia_ban'         => 25000,
        'hinh_anh'        => 'test.jpg',
        'tinh_trang'      => 0,
        'tu_dong_tam_tat' => 0,
        'id_danh_muc'     => $danhMuc->id,
    ]);
    $createdSpIds[] = $spManual->id;

    // SP3: chưa có công thức -> không bao giờ bị tự tắt
    $spNoRecipe = SanPham::create([
        'ten_san_pham'    => 'UC33 Mon Khong Cong Thuc',
        'slug_san_pham'   => 'uc33-mon-norecipe-' . time(),
        'ma_code'         => 'UC33N-' . rand(100, 999),
        'mo_ta'           => 'Test UC33',
        'kich_thuoc'      => 'S',
        'gia_ban'         => 20000,
        'hinh_anh'        => 'test.jpg',
        'tinh_trang'      => 1,
        'tu_dong_tam_tat' => 0,
        'id_danh_muc'     => $danhMuc->id,
    ]);
    $createdSpIds[] = $spNoRecipe->id;

    CongThucMon::create([
        'id_san_pham'    => $spAuto->id,
        'id_nguyen_lieu' => $nl->id,
        'so_luong'       => 10,
        'don_vi'         => 'g',
    ]);
    CongThucMon::create([
        'id_san_pham'    => $spManual->id,
        'id_nguyen_lieu' => $nl->id,
        'so_luong'       => 5,
        'don_vi'         => 'g',
    ]);

    // 1. Trước khi hết nguyên liệu: menu public & POS đều thấy spAuto & spNoRecipe, không thấy spManual
    [$cMenu1, $dMenu1] = httpReq('GET', $baseUrl . '/menu/public');
    $idsMenu1 = array_column($dMenu1['data'] ?? [], 'id');
    check(
        $cMenu1 === 200 && in_array($spAuto->id, $idsMenu1) && in_array($spNoRecipe->id, $idsMenu1) && !in_array($spManual->id, $idsMenu1),
        '1. /menu/public hiện món hoạt động, ẩn món tắt tay'
    );

    // Đặt đơn QR chứa spAuto, duyệt đơn -> hoàn thành pha chế qua KDS (trừ BOM)
    [$cQr, $dQr] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'   => $ban->qr_token,
        'phuong_thuc'=> 'TIEN_MAT',
        'items'      => [['id_san_pham' => $spAuto->id, 'so_luong' => 1]],
    ]);
    $hdId = $dQr['order_id'] ?? null;
    if ($hdId) {
        $createdHoaDonIds[] = $hdId;
    }
    check($cQr === 200 && $hdId, '2a. Tạo đơn QR cho món còn nguyên liệu thành công', json_encode($dQr));

    [$cApr, $dApr] = httpReq('POST', $baseUrl . "/pos/orders/{$hdId}/approve", ['xac_nhan_thu_tien' => true], $tokenThuNgan);
    check($cApr === 200 && ($dApr['status'] ?? 0) == 1, '2b. Duyệt đơn chuyển bếp KDS OK');

    $ctRow = ChiTietHoaDon::where('id_hoa_don', $hdId)->where('id_san_pham', $spAuto->id)->orderByDesc('id')->first();
    [$cDone, $dDone] = httpReq('POST', $baseUrl . "/kds/orders/{$ctRow->id}/complete", [], $tokenMaster);
    check($cDone === 200 && ($dDone['status'] ?? 0) == 1, '2c. Barista hoàn tất món trừ BOM -> NL về 0');

    $nl->refresh();
    $spAuto->refresh();
    $spManual->refresh();
    $spNoRecipe->refresh();
    check((float) $nl->so_luong_ton == 0.0, '3a. Tồn nguyên liệu về 0 sau BOM', "actual={$nl->so_luong_ton}");
    check((int) $spAuto->tinh_trang === 0 && (int) $spAuto->tu_dong_tam_tat === 1, '3b. Món dùng nguyên liệu về 0 tự tắt (tinh_trang=0, tu_dong_tam_tat=1)');
    check((int) $spManual->tinh_trang === 0 && (int) $spManual->tu_dong_tam_tat === 0, '3c. Món tắt tay giữ nguyên tu_dong_tam_tat=0');
    check((int) $spNoRecipe->tinh_trang === 1, '3d. Món chưa có công thức không bị tự tắt');

    // 4. Sau khi tự tắt: menu public & POS ẩn spAuto; đặt qua QR / POS bị 422
    [$cMenu2, $dMenu2] = httpReq('GET', $baseUrl . '/menu/public');
    $idsMenu2 = array_column($dMenu2['data'] ?? [], 'id');
    check(!in_array($spAuto->id, $idsMenu2), '4a. /menu/public ẩn món vừa bị tự tắt');

    [$cPosList, $dPosList] = httpReq('GET', $baseUrl . '/admin/san-pham/get-data-active', null, $tokenThuNgan);
    $idsPos = array_column($dPosList['data'] ?? [], 'id');
    check($cPosList === 200 && !in_array($spAuto->id, $idsPos), '4b. POS /san-pham/get-data-active ẩn món đang tắt');

    [$cQrBlock, $dQrBlock] = httpReq('POST', $baseUrl . '/orders/qr-create', [
        'qr_token'    => $ban->qr_token,
        'phuong_thuc' => 'TIEN_MAT',
        'items'       => [['id_san_pham' => $spAuto->id, 'so_luong' => 1]],
    ]);
    check($cQrBlock === 422 && str_contains($dQrBlock['message'] ?? '', $spAuto->ten_san_pham), '4c. POST /orders/qr-create từ chối món tắt với 422 kèm tên món');

    // Tạo hóa đơn POS mở để test POS them-mon & store
    $hdPos = HoaDon::create([
        'ma_hoa_don'          => 'HD-UC33-' . rand(100, 999),
        'tong_tien'           => 0,
        'tien_truoc_giam'     => 0,
        'so_tien_giam'        => 0,
        'tinh_trang'          => 0,
        'id_ban'              => $ban->id,
        'id_khach_hang'       => 1,
        'id_phan_cong_ca_lam' => 1,
    ]);
    $createdHoaDonIds[] = $hdPos->id;

    [$cThemMon, $dThemMon] = httpReq('POST', $baseUrl . '/admin/chi-tiet-hoa-don/them-mon', [
        'id_hd'       => $ban->id,
        'id_san_pham' => $spAuto->id,
        'so_luong'    => 1,
        'don_gia'     => 25000,
    ], $tokenThuNgan);
    check($cThemMon === 422 && str_contains($dThemMon['message'] ?? '', $spAuto->ten_san_pham), '4d. POS them-mon từ chối món tắt với 422 kèm tên món');

    [$cStoreCt, $dStoreCt] = httpReq('POST', $baseUrl . '/admin/chi-tiet-hoa-don/store', [
        'id_hoa_don'  => $hdPos->id,
        'id_san_pham' => $spAuto->id,
        'so_luong'    => 1,
        'don_gia'     => 25000,
    ], $tokenMaster);
    check($cStoreCt === 422 && str_contains($dStoreCt['message'] ?? '', $spAuto->ten_san_pham), '4e. chi-tiet-hoa-don/store từ chối món tắt với 422 kèm tên món');

    // 5. Nhập kho -> tồn > 0 -> spAuto tự bật, spManual VẪN tắt!
    [$cPn, $dPn] = httpReq('POST', $baseUrl . '/admin/phieu-nhap-kho/store', [
        'id_nha_cung_cap' => $ncc->id,
        'ghi_chu'         => 'UC33 nhap kho test',
        'chi_tiet'        => [['id_nguyen_lieu' => $nl->id, 'so_luong' => 20, 'don_gia' => 1000]],
    ], $tokenMaster);
    $pnId = $dPn['id_phieu'] ?? null;
    if ($pnId) {
        $createdPnIds[] = $pnId;
    }
    [$cChotPn, $dChotPn] = httpReq('POST', $baseUrl . '/admin/phieu-nhap-kho/chot-phieu', ['id' => $pnId], $tokenMaster);
    check($cChotPn === 200 && ($dChotPn['status'] ?? 0) == 1, '5a. Chốt phiếu nhập kho thành công');

    $nl->refresh();
    $spAuto->refresh();
    $spManual->refresh();
    check((float) $nl->so_luong_ton == 20.0, '5b. Tồn kho sau nhập = 20');
    check((int) $spAuto->tinh_trang === 1 && (int) $spAuto->tu_dong_tam_tat === 0, '5c. Món tự tắt trước đó tự bật lại (tinh_trang=1, tu_dong_tam_tat=0)');
    check((int) $spManual->tinh_trang === 0 && (int) $spManual->tu_dong_tam_tat === 0, '5d. Món quản lý tắt tay KHÔNG bị tự bật khi nhập kho');

    // 6. Xuất kho làm tồn về 0 -> spAuto tự tắt; hủy chốt xuất kho -> spAuto tự bật lại
    [$cPx, $dPx] = httpReq('POST', $baseUrl . '/admin/phieu-xuat-kho/store', [
        'ly_do_xuat' => 'Hu hong test',
        'ghi_chu'    => 'UC33 xuat kho test',
        'chi_tiet'   => [['id_nguyen_lieu' => $nl->id, 'so_luong' => 20, 'don_gia' => 1000]],
    ], $tokenThuKho);
    $pxId = $dPx['id_phieu'] ?? null;
    if ($pxId) {
        $createdPxIds[] = $pxId;
    }
    [$cChotPx, $dChotPx] = httpReq('POST', $baseUrl . '/admin/phieu-xuat-kho/chot-phieu', ['id' => $pxId], $tokenThuKho);
    check($cChotPx === 200 && ($dChotPx['status'] ?? 0) == 1, '6a. Thủ kho chốt phiếu xuất hết 20g OK');

    $spAuto->refresh();
    check((int) $spAuto->tinh_trang === 0 && (int) $spAuto->tu_dong_tam_tat === 1, '6b. Sau xuất kho về 0, món tự tắt lại');

    [$cHuyPx, $dHuyPx] = httpReq('POST', $baseUrl . '/admin/phieu-xuat-kho/huy-chot-phieu', ['id' => $pxId], $tokenThuKho);
    check($cHuyPx === 200 && ($dHuyPx['status'] ?? 0) == 1, '6c. Hủy chốt phiếu xuất hoàn kho OK');

    $spAuto->refresh();
    check((int) $spAuto->tinh_trang === 1 && (int) $spAuto->tu_dong_tam_tat === 0, '6d. Hoàn kho xong món tự bật lại');

    // 7. Đổi trạng thái tay (changeStatus) từ tắt->bật reset tu_dong_tam_tat = 0
    $spAuto->update(['tinh_trang' => 0, 'tu_dong_tam_tat' => 1]);
    [$cCs, $dCs] = httpReq('POST', $baseUrl . '/admin/san-pham/change-status', ['id' => $spAuto->id], $tokenMaster);
    $spAuto->refresh();
    check($cCs === 200 && (int) $spAuto->tinh_trang === 1 && (int) $spAuto->tu_dong_tam_tat === 0, '7. Đổi trạng thái tay reset cờ tu_dong_tam_tat về 0');
} finally {
    // Dọn dẹp toàn bộ dữ liệu test
    foreach ($createdPnIds as $id) {
        ChiTietPhieuNhap::where('id_phieu_nhap', $id)->forceDelete();
        PhieuNhapKho::where('id', $id)->forceDelete();
    }
    foreach ($createdPxIds as $id) {
        ChiTietPhieuXuatKho::where('id_phieu_xuat', $id)->forceDelete();
        PhieuXuatKho::where('id', $id)->forceDelete();
    }
    foreach ($createdHoaDonIds as $id) {
        ChiTietHoaDon::where('id_hoa_don', $id)->forceDelete();
        HoaDon::where('id', $id)->forceDelete();
    }
    if (!empty($createdSpIds)) {
        CongThucMon::whereIn('id_san_pham', $createdSpIds)->forceDelete();
        SanPham::whereIn('id', $createdSpIds)->forceDelete();
    }
    if (!empty($createdNlIds)) {
        NguyenLieu::whereIn('id', $createdNlIds)->forceDelete();
    }
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\NhanVien;
use App\Models\NhaCungCap;
use App\Models\NguyenLieu;
use App\Models\PhieuNhapKho;
use App\Models\ChiTietPhieuNhapKho;
use App\Models\PhieuXuatKho;
use App\Models\ChiTietPhieuXuatKho;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use App\Http\Controllers\PhieuNhapKhoController;
use App\Http\Controllers\PhieuXuatKhoController;

echo "=== BẮT ĐẦU KIỂM THỬ NGHIỆP VỤ NHẬP / XUẤT KHO (UC31) ===\n";

// 1. Setup Auth
$nhanVien = NhanVien::first();
if (!$nhanVien) {
    echo "LỖI: Không tìm thấy nhân viên nào trong database!\n";
    exit(1);
}
Auth::guard('sanctum')->setUser($nhanVien);
echo "[1] Nhân viên kiểm thử: " . $nhanVien->ho_va_ten . " (ID: " . $nhanVien->id . ")\n";

// 2. Tìm hoặc tạo NCC và Nguyên liệu
$ncc = NhaCungCap::first();
if (!$ncc) {
    $ncc = NhaCungCap::create([
        'ma_so_thue'      => 'MST-TEST-001',
        'ten_nha_cung_cap' => 'Công Ty Cung Cấp Cà Phê Test',
        'nguoi_lien_he'    => 'Nguyễn Test',
        'so_dien_thoai'   => '0901234567',
        'email'           => 'ncc_test@example.com',
        'dia_chi'         => 'Hà Nội',
        'tinh_trang'      => 1,
    ]);
}
echo "[2] Nhà cung cấp: " . $ncc->ten_cong_ty . " (ID: " . $ncc->id . ")\n";

$nl = NguyenLieu::first();
if (!$nl) {
    $nl = NguyenLieu::create([
        'ma_nguyen_lieu'  => 'NL-TEST-001',
        'ten_nguyen_lieu' => 'Hạt Cà Phê Robusta Test',
        'id_don_vi_tinh'  => 1,
        'so_luong_ton'    => 10.0,
        'gia_nhap'        => 50000,
        'tinh_trang'      => 1,
    ]);
}
$initialStock = (float) $nl->so_luong_ton;
echo "[3] Nguyên liệu test: " . $nl->ten_nguyen_lieu . " | Tồn ban đầu: " . $initialStock . "\n";

$nhapController = new PhieuNhapKhoController();
$xuatController = new PhieuXuatKhoController();

// Snapshot để dọn sạch DB sau khi chạy script
$origStockSnapshot = (float) $nl->so_luong_ton;
$createdPnId = null;
$createdPxId = null;

try {
// 4. Test Tạo Phiếu Nhập Kho (Lưu nháp, tình trạng = 0)
$reqTaoNhap = Request::create('/api/admin/phieu-nhap-kho/store', 'POST', [
    'id_nha_cung_cap' => $ncc->id,
    'ghi_chu'         => 'Phiếu nhập test tự động',
    'chi_tiet'        => [
        [
            'id_nguyen_lieu' => $nl->id,
            'so_luong'       => 20.0,
            'don_gia'        => 45000,
        ]
    ]
]);
$resTaoNhap = $nhapController->store($reqTaoNhap);
$dataTaoNhap = json_decode($resTaoNhap->getContent(), true);
echo "[4] Tạo phiếu nhập: " . $dataTaoNhap['message'] . " | Mã phiếu: " . $dataTaoNhap['data']['ma_phieu_nhap'] . "\n";
assert($dataTaoNhap['status'] === 1, "Tạo phiếu nhập phải thành công");
$phieuNhapId = $dataTaoNhap['data']['id'];
$createdPnId = $phieuNhapId;

// Kiểm tra tồn kho trước khi chốt -> vẫn giữ nguyên
$nl->refresh();
echo "    -> Tồn kho trước chốt: " . $nl->so_luong_ton . " (Kỳ vọng: " . $initialStock . ")\n";
assert(abs((float)$nl->so_luong_ton - $initialStock) < 0.0005, "Tồn kho chưa được tăng khi ở trạng thái nháp");

// 5. Test Chốt Phiếu Nhập -> Tồn kho tăng
$reqChotNhap = Request::create('/api/admin/phieu-nhap-kho/chot-phieu', 'POST', [
    'id' => $phieuNhapId
]);
$resChotNhap = $nhapController->chotPhieu($reqChotNhap);
$dataChotNhap = json_decode($resChotNhap->getContent(), true);
echo "[5] Chốt phiếu nhập: " . $dataChotNhap['message'] . "\n";
assert($dataChotNhap['status'] === 1, "Chốt phiếu nhập phải thành công");

$nl->refresh();
$expectedStockAfterNhap = $initialStock + 20.0;
echo "    -> Tồn kho sau chốt nhập: " . $nl->so_luong_ton . " (Kỳ vọng: " . $expectedStockAfterNhap . ")\n";
assert(abs((float)$nl->so_luong_ton - $expectedStockAfterNhap) < 0.0005, "Tồn kho phải tăng đúng 20 đơn vị");

// 6. Test Tạo Phiếu Xuất Kho Thủ Công (Lưu nháp)
$reqTaoXuat = Request::create('/api/admin/phieu-xuat-kho/store', 'POST', [
    'ly_do_xuat' => 'Hao hụt tự nhiên trong pha chế & bay hơi',
    'ghi_chu'    => 'Phiếu xuất test tự động',
    'chi_tiet'   => [
        [
            'id_nguyen_lieu' => $nl->id,
            'so_luong'       => 8.0,
            'don_gia'        => 45000,
        ]
    ]
]);
$resTaoXuat = $xuatController->store($reqTaoXuat);
$dataTaoXuat = json_decode($resTaoXuat->getContent(), true);
echo "[6] Tạo phiếu xuất: " . $dataTaoXuat['message'] . " | Mã phiếu: " . $dataTaoXuat['data']['ma_phieu_xuat'] . "\n";
assert($dataTaoXuat['status'] === 1, "Tạo phiếu xuất phải thành công");
$phieuXuatId = $dataTaoXuat['data']['id'];
$createdPxId = $phieuXuatId;

// Kiểm tra tồn kho trước chốt xuất -> vẫn giữ nguyên
$nl->refresh();
assert(abs((float)$nl->so_luong_ton - $expectedStockAfterNhap) < 0.0005, "Tồn kho chưa được giảm khi phiếu xuất ở trạng thái nháp");

// 7. Test kiểm tra vượt quá tồn kho
// Thêm 1 chi tiết số lượng siêu lớn (999999) rồi thử chốt
ChiTietPhieuXuatKho::create([
    'id_phieu_xuat'  => $phieuXuatId,
    'id_nguyen_lieu' => $nl->id,
    'so_luong'       => 999999,
    'don_gia'        => 45000,
    'thanh_tien'     => 999999 * 45000,
]);
$reqChotOver = Request::create('/api/admin/phieu-xuat-kho/chot-phieu', 'POST', ['id' => $phieuXuatId]);
$resChotOver = $xuatController->chotPhieu($reqChotOver);
$dataChotOver = json_decode($resChotOver->getContent(), true);
echo "[7] Thử chốt xuất vượt quá tồn: " . $dataChotOver['message'] . " (Status = " . $dataChotOver['status'] . ")\n";
assert($dataChotOver['status'] === 0, "Chốt xuất vượt tồn kho phải bị từ chối");

// Xóa chi tiết thừa vừa thêm để chốt hợp lệ
ChiTietPhieuXuatKho::where('id_phieu_xuat', $phieuXuatId)->where('so_luong', 999999)->delete();

// 8. Chốt phiếu xuất hợp lệ (xuất 8.0)
$resChotHopLe = $xuatController->chotPhieu($reqChotOver);
$dataChotHopLe = json_decode($resChotHopLe->getContent(), true);
echo "[8] Chốt phiếu xuất hợp lệ: " . $dataChotHopLe['message'] . "\n";
assert($dataChotHopLe['status'] === 1, "Chốt xuất hợp lệ phải thành công");

$nl->refresh();
$expectedStockAfterXuat = $expectedStockAfterNhap - 8.0;
echo "    -> Tồn kho sau chốt xuất: " . $nl->so_luong_ton . " (Kỳ vọng: " . $expectedStockAfterXuat . ")\n";
assert(abs((float)$nl->so_luong_ton - $expectedStockAfterXuat) < 0.0005, "Tồn kho phải giảm đúng 8 đơn vị");

// 9. Test Hủy chốt phiếu xuất -> Hoàn lại tồn kho
$reqHuyChot = Request::create('/api/admin/phieu-xuat-kho/huy-chot-phieu', 'POST', ['id' => $phieuXuatId]);
$resHuyChot = $xuatController->huyChotPhieu($reqHuyChot);
$dataHuyChot = json_decode($resHuyChot->getContent(), true);
echo "[9] Hủy chốt phiếu xuất: " . $dataHuyChot['message'] . "\n";
assert($dataHuyChot['status'] === 1, "Hủy chốt phiếu xuất phải thành công");

$nl->refresh();
echo "    -> Tồn kho sau hủy chốt: " . $nl->so_luong_ton . " (Kỳ vọng hoàn lại: " . $expectedStockAfterNhap . ")\n";
assert(abs((float)$nl->so_luong_ton - $expectedStockAfterNhap) < 0.0005, "Tồn kho phải được hoàn lại đúng sau khi hủy chốt");

// 10. Chốt lại phiếu xuất để kiểm tra lọc lịch sử theo ngày
$xuatController->chotPhieu($reqChotOver);

// 11. Test Lọc Lịch Sử Nhập / Xuất theo ngày
$today = date('Y-m-d');
$reqLocNhap = Request::create('/api/admin/phieu-nhap-kho/get-data', 'GET', [
    'tu_ngay'  => $today,
    'den_ngay' => $today,
]);
$resLocNhap = $nhapController->getData($reqLocNhap);
$dataLocNhap = json_decode($resLocNhap->getContent(), true);
echo "[10] Lọc phiếu nhập hôm nay ($today): Có " . count($dataLocNhap['data']) . " phiếu\n";
assert(count($dataLocNhap['data']) >= 1, "Phải tìm thấy ít nhất 1 phiếu nhập hôm nay");

$reqLocXuat = Request::create('/api/admin/phieu-xuat-kho/get-data', 'GET', [
    'tu_ngay'  => $today,
    'den_ngay' => $today,
]);
$resLocXuat = $xuatController->getData($reqLocXuat);
$dataLocXuat = json_decode($resLocXuat->getContent(), true);
echo "[11] Lọc phiếu xuất hôm nay ($today): Có " . count($dataLocXuat['data']) . " phiếu\n";
assert(count($dataLocXuat['data']) >= 1, "Phải tìm thấy ít nhất 1 phiếu xuất hôm nay");

echo "=== TẤT CẢ 11/11 BƯỚC TEST NGHIỆP VỤ NHẬP / XUẤT KHO PASSED 100% ===\n";
} finally {
    if ($createdPxId) {
        \Illuminate\Support\Facades\DB::table('chi_tiet_phieu_xuat_khos')->where('id_phieu_xuat', $createdPxId)->delete();
        \Illuminate\Support\Facades\DB::table('phieu_xuat_khos')->where('id', $createdPxId)->delete();
    }
    if ($createdPnId) {
        \Illuminate\Support\Facades\DB::table('chi_tiet_phieu_nhaps')->where('id_phieu_nhap', $createdPnId)->delete();
        \Illuminate\Support\Facades\DB::table('phieu_nhap_khos')->where('id', $createdPnId)->delete();
    }
    NguyenLieu::where('id', $nl->id)->update(['so_luong_ton' => $origStockSnapshot]);
}

<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ChucNangController;
use App\Http\Controllers\ChucVuController;
use App\Http\Controllers\NhanVienController;
use App\Http\Controllers\ChiTietPhanQuyenController;
use App\Http\Controllers\DanhMucController;
use App\Http\Controllers\SanPhamController;
use App\Http\Controllers\KhuVucBanController;
use App\Http\Controllers\BanController;
use App\Http\Controllers\KhachHangController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\HoaDonController;
use App\Http\Controllers\ChiTietHoaDonController;
use App\Http\Controllers\GiaoDichController;
use App\Http\Controllers\OrderApiController;
use App\Http\Controllers\CongThucMonController;
use App\Http\Controllers\NguyenLieuController;
use App\Http\Controllers\NhaCungCapController;
use App\Http\Controllers\PhieuNhapKhoController;
use App\Http\Controllers\ChiTietPhieuNhapController;
use App\Http\Controllers\AiBaristaController;
use App\Http\Controllers\ThongKeController;
use App\Http\Controllers\PhienCaController;
use App\Http\Controllers\PhieuXuatKhoController;
use App\Http\Controllers\KiemKeKhoController;
use App\Http\Controllers\HuyMonController;
use App\Http\Controllers\KhachHangAuthController;
use App\Http\Controllers\CaLamViecController;
use App\Http\Controllers\PhanCongCaLamController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// ==========================================
// PUBLIC ROUTES (Không cần đăng nhập)
// ==========================================
Route::post('/admin/nhan-vien/login', [NhanVienController::class, 'login']);
Route::post('/admin/nhan-vien/dang-ky', [NhanVienController::class, 'dangKy']);
Route::post('/admin/dang-ky', [NhanVienController::class, 'dangKy']);
Route::get('/admin/chuc-vu/public-active', [ChucVuController::class, 'getDataActive']);
Route::get('/check-login', [NhanVienController::class, 'checkLogin']);
Route::post('/quen-mat-khau', [NhanVienController::class, 'quenMatKhau']);
Route::post('/dat-mat-khau-moi', [NhanVienController::class, 'datMatKhauMoi']);
Route::get('/lay-giao-dich', [GiaoDichController::class, 'getData'])->middleware(['checkLogin:96,122', 'throttle:vietqr-sync']);

// ==========================================
// TÀI KHOẢN KHÁCH HÀNG THÀNH VIÊN (UC01, UC02, UC03, UC04, UC05)
// ==========================================
Route::prefix('khach-hang')->group(function () {
    // Công khai
    Route::post('/dang-ky', [KhachHangAuthController::class, 'dangKy']);
    Route::post('/dang-nhap', [KhachHangAuthController::class, 'dangNhap']);
    Route::get('/check-login', [KhachHangAuthController::class, 'checkLogin']);

    // Yêu cầu token khách hàng thành viên
    Route::middleware('checkLoginKhachHang')->group(function () {
        Route::post('/dang-xuat', [KhachHangAuthController::class, 'dangXuat']);
        Route::post('/doi-mat-khau', [KhachHangAuthController::class, 'doiMatKhau']);
        Route::get('/ho-so', [KhachHangAuthController::class, 'getProfile']);
        Route::post('/cap-nhat-ho-so', [KhachHangAuthController::class, 'updateProfile']);
        Route::get('/lich-su-don', [KhachHangAuthController::class, 'getLichSuDon']);
    });
});

// Public Menu & Bàn cho Khách quét mã QR
Route::get('/menu/public', [SanPhamController::class, 'getDataActive']);
Route::get('/menu/danh-muc', [DanhMucController::class, 'getData']);
Route::get('/ban/public', [BanController::class, 'getBanTrangThai']);
Route::get('/ban/by-token/{token}', [BanController::class, 'getByToken']);
Route::get('/vietqr/config', [OrderApiController::class, 'getVietQrConfig']);

// Quy trình Pay-First & Đặt món QR tại bàn
Route::post('/orders/qr-create', [OrderApiController::class, 'createQrOrder']);
Route::get('/orders/{id}/status', [OrderApiController::class, 'getOrderStatus']);
Route::post('/voucher/check', [VoucherController::class, 'kiemTraVoucherPublic']);
Route::get('/pos/orders/pending', [OrderApiController::class, 'getPendingQrOrders'])->middleware('checkLogin:122,97');
Route::post('/pos/orders/{id}/approve', [OrderApiController::class, 'approveOrderPayment'])->middleware('checkLogin:90');
Route::post('/pos/orders/{id}/reject', [OrderApiController::class, 'rejectOrder'])->middleware('checkLogin:90');

// Quầy Barista (KDS Realtime) & Kho Định lượng (BOM)
Route::get('/kds/queue', [OrderApiController::class, 'getKdsQueue'])->middleware('checkLogin:114');
Route::post('/kds/orders/{id}/start', [OrderApiController::class, 'startMakingOrder'])->middleware('checkLogin:114,115');
Route::post('/kds/orders/{id}/complete', [OrderApiController::class, 'completeOrder'])->middleware('checkLogin:115');
Route::get('/inventory/recipes', [OrderApiController::class, 'getBomRecipes'])->middleware('checkLogin:63');
Route::get('/inventory/items', [OrderApiController::class, 'getInventoryItems'])->middleware('checkLogin:29');

// ==========================================
// AI BARISTA ASSISTANT & COPILOT (UC08 & UC36)
// ==========================================
Route::prefix('ai')->group(function () {
    Route::post('/session/create', [AiBaristaController::class, 'createSession']);
    Route::post('/chat', [AiBaristaController::class, 'chat']);
    Route::get('/session/{id}/history', [AiBaristaController::class, 'getSessionHistory']);
    Route::post('/recommendation/purchase', [AiBaristaController::class, 'markPurchased']);
    Route::get('/recommendation/analytics', [AiBaristaController::class, 'getAnalytics'])->middleware('checkLogin:127');
    Route::get('/copilot/inventory-forecast', [AiBaristaController::class, 'getCopilotForecast'])->middleware('checkLogin:127,141');
});

// ==========================================
// PROTECTED ROUTES (Cần đăng nhập / Phân quyền)
// ==========================================
Route::prefix('admin')->group(function () {

    // Chức năng
    Route::prefix('chuc-nang')->group(function () {
        Route::get('/get-data', [ChucNangController::class, 'getData'])->middleware('checkLogin:1');
        Route::post('/store', [ChucNangController::class, 'store'])->middleware('checkLogin:2');
        Route::post('/delete', [ChucNangController::class, 'destroy'])->middleware('checkLogin:3');
        Route::post('/update', [ChucNangController::class, 'update'])->middleware('checkLogin:4');
    });

    // Chi tiết phân quyền
    Route::prefix('chi-tiet-phan-quyen')->group(function () {
        Route::post('/danh-sach-da-cap', [ChiTietPhanQuyenController::class, 'getQuyenDaCap'])->middleware('checkLogin:5');
        Route::post('/cap-quyen', [ChiTietPhanQuyenController::class, 'capQuyen'])->middleware('checkLogin:6');
    });

    // Chức vụ
    Route::prefix('chuc-vu')->group(function () {
        Route::get('/get-data', [ChucVuController::class, 'getData'])->middleware('checkLogin:7');
        Route::get('/get-data-active', [ChucVuController::class, 'getDataActive'])->middleware('checkLogin:8');
        Route::post('/store', [ChucVuController::class, 'store'])->middleware('checkLogin:10');
        Route::post('/delete', [ChucVuController::class, 'destroy'])->middleware('checkLogin:12');
        Route::post('/update', [ChucVuController::class, 'update'])->middleware('checkLogin:13');
        Route::post('/change-status', [ChucVuController::class, 'changeStatus'])->middleware('checkLogin:14');
    });

    // Nhân viên
    Route::prefix('nhan-vien')->group(function () {
        Route::get('/get-data', [NhanVienController::class, 'getData'])->middleware('checkLogin:15');
        Route::get('/get-data-active', [NhanVienController::class, 'getDataActive'])->middleware('checkLogin:16');
        Route::post('/store', [NhanVienController::class, 'store'])->middleware('checkLogin:18');
        Route::post('/delete', [NhanVienController::class, 'destroy'])->middleware('checkLogin:20');
        Route::post('/update', [NhanVienController::class, 'update'])->middleware('checkLogin:21');
        Route::post('/change-status', [NhanVienController::class, 'changeStatus'])->middleware('checkLogin:22');
        Route::post('/mo-khoa', [NhanVienController::class, 'moKhoaDangNhap'])->middleware('checkLogin:137');
    });

    // Trang cá nhân nhân viên
    Route::prefix('trang-ca-nhan')->group(function () {
        Route::get('/thong-tin', [NhanVienController::class, 'getProfile'])->middleware('checkLogin:123');
        Route::post('/cap-nhat-thong-tin', [NhanVienController::class, 'updateProfile'])->middleware('checkLogin:124');
        Route::post('/doi-mat-khau', [NhanVienController::class, 'changePassword'])->middleware('checkLogin:125');
    });

    // Nhà cung cấp
    Route::prefix('nha-cung-cap')->group(function () {
        Route::get('/get-data', [NhaCungCapController::class, 'getData'])->middleware('checkLogin:23');
        Route::get('/get-data-active', [NhaCungCapController::class, 'getDataActive'])->middleware('checkLogin:24');
        Route::post('/store', [NhaCungCapController::class, 'store'])->middleware('checkLogin:25');
        Route::post('/delete', [NhaCungCapController::class, 'destroy'])->middleware('checkLogin:26');
        Route::post('/update', [NhaCungCapController::class, 'update'])->middleware('checkLogin:27');
        Route::post('/change-status', [NhaCungCapController::class, 'changeStatus'])->middleware('checkLogin:28');
    });

    // Nguyên liệu
    Route::prefix('nguyen-lieu')->group(function () {
        Route::get('/get-data', [NguyenLieuController::class, 'getData'])->middleware('checkLogin:29');
        Route::get('/canh-bao-ton', [NguyenLieuController::class, 'canhBaoTon'])->middleware('checkLogin:29');
        Route::get('/get-data-active', [NguyenLieuController::class, 'getDataActive'])->middleware('checkLogin:30');
        Route::post('/store', [NguyenLieuController::class, 'store'])->middleware('checkLogin:31');
        Route::post('/delete', [NguyenLieuController::class, 'destroy'])->middleware('checkLogin:32');
        Route::post('/update', [NguyenLieuController::class, 'update'])->middleware('checkLogin:33');
        Route::post('/change-status', [NguyenLieuController::class, 'changeStatus'])->middleware('checkLogin:34');
    });

    // Phiếu nhập kho & Chi tiết phiếu nhập
    Route::prefix('phieu-nhap-kho')->group(function () {
        Route::get('/get-data', [PhieuNhapKhoController::class, 'getData'])->middleware('checkLogin:46');
        Route::post('/store', [PhieuNhapKhoController::class, 'store'])->middleware('checkLogin:48');
        Route::post('/chot-phieu', [PhieuNhapKhoController::class, 'chotPhieu'])->middleware('checkLogin:50');
        Route::post('/huy-chot-phieu', [PhieuNhapKhoController::class, 'huyChotPhieu'])->middleware('checkLogin:50');
        Route::post('/delete', [PhieuNhapKhoController::class, 'destroy'])->middleware('checkLogin:49');
        Route::post('/update', [PhieuNhapKhoController::class, 'update'])->middleware('checkLogin:50');
    });

    Route::prefix('chi-tiet-phieu-nhap')->group(function () {
        Route::get('/get-data', [ChiTietPhieuNhapController::class, 'getData'])->middleware('checkLogin:47');
        Route::get('/get-theo-phieu-nhap/{id}', [ChiTietPhieuNhapController::class, 'getTheoPhieuNhap'])->middleware('checkLogin:47');
        Route::post('/store', [ChiTietPhieuNhapController::class, 'store'])->middleware('checkLogin:51');
        Route::post('/delete', [ChiTietPhieuNhapController::class, 'destroy'])->middleware('checkLogin:52');
    });

    // Phiếu xuất kho thủ công (UC31)
    Route::prefix('phieu-xuat-kho')->group(function () {
        Route::get('/get-data', [PhieuXuatKhoController::class, 'getData'])->middleware('checkLogin:131');
        Route::get('/get-theo-phieu-xuat/{id}', [PhieuXuatKhoController::class, 'getTheoPhieuXuat'])->middleware('checkLogin:131');
        Route::post('/store', [PhieuXuatKhoController::class, 'store'])->middleware('checkLogin:131');
        Route::post('/chot-phieu', [PhieuXuatKhoController::class, 'chotPhieu'])->middleware('checkLogin:131');
        Route::post('/huy-chot-phieu', [PhieuXuatKhoController::class, 'huyChotPhieu'])->middleware('checkLogin:131');
        Route::post('/delete', [PhieuXuatKhoController::class, 'destroy'])->middleware('checkLogin:131');
        Route::post('/them-chi-tiet', [PhieuXuatKhoController::class, 'themChiTiet'])->middleware('checkLogin:131');
        Route::post('/xoa-chi-tiet', [PhieuXuatKhoController::class, 'xoaChiTiet'])->middleware('checkLogin:131');
    });

    // Kiểm kê kho định kỳ & Lịch sử tồn kho (UC32)
    Route::prefix('kiem-ke-kho')->group(function () {
        Route::get('/get-data', [KiemKeKhoController::class, 'getData'])->middleware('checkLogin:132');
        Route::get('/chi-tiet/{id}', [KiemKeKhoController::class, 'chiTiet'])->middleware('checkLogin:132');
        Route::post('/store', [KiemKeKhoController::class, 'store'])->middleware('checkLogin:133');
        Route::post('/cap-nhat-chi-tiet', [KiemKeKhoController::class, 'capNhatChiTiet'])->middleware('checkLogin:133');
        Route::post('/gui-duyet', [KiemKeKhoController::class, 'guiDuyet'])->middleware('checkLogin:133');
        Route::post('/tu-choi', [KiemKeKhoController::class, 'tuChoi'])->middleware('checkLogin:134');
        Route::post('/duyet-phieu', [KiemKeKhoController::class, 'duyetPhieu'])->middleware('checkLogin:134');
        Route::post('/huy-phieu', [KiemKeKhoController::class, 'huyPhieu'])->middleware('checkLogin:133,134');
        Route::get('/lich-su-ton', [KiemKeKhoController::class, 'lichSuTon'])->middleware('checkLogin:135');
    });

    // Ca làm việc & Phân công ca làm (UC35)
    Route::prefix('ca-lam-viec')->group(function () {
        Route::get('/get-data', [CaLamViecController::class, 'getData'])->middleware('checkLogin:35');
        Route::get('/get-data-active', [CaLamViecController::class, 'getDataActive'])->middleware('checkLogin:36');
        Route::post('/store', [CaLamViecController::class, 'store'])->middleware('checkLogin:37');
        Route::post('/delete', [CaLamViecController::class, 'destroy'])->middleware('checkLogin:38');
        Route::post('/update', [CaLamViecController::class, 'update'])->middleware('checkLogin:39');
        Route::post('/change-status', [CaLamViecController::class, 'changeStatus'])->middleware('checkLogin:40');
    });

    Route::prefix('phan-cong-ca-lam')->group(function () {
        Route::get('/get-data', [PhanCongCaLamController::class, 'getData'])->middleware('checkLogin:41');
        Route::post('/store', [PhanCongCaLamController::class, 'store'])->middleware('checkLogin:42');
        Route::post('/delete', [PhanCongCaLamController::class, 'destroy'])->middleware('checkLogin:43');
        Route::post('/update', [PhanCongCaLamController::class, 'update'])->middleware('checkLogin:44');
        Route::post('/change-status', [PhanCongCaLamController::class, 'changeStatus'])->middleware('checkLogin:45');
        Route::post('/lich-tuan', [PhanCongCaLamController::class, 'lichTuan'])->middleware('checkLogin:41,126');
        Route::post('/dang-ky-ca-nhan', [PhanCongCaLamController::class, 'dangKyCaNhan'])->middleware('checkLogin:126');
        Route::post('/phan-cong-cong-ty', [PhanCongCaLamController::class, 'phanCongCongTy'])->middleware('checkLogin:42');
    });

    // Danh mục
    Route::prefix('danh-muc')->group(function () {
        Route::get('/get-data', [DanhMucController::class, 'getData'])->middleware('checkLogin:53');
        Route::post('/store', [DanhMucController::class, 'store'])->middleware('checkLogin:54');
        Route::post('/delete', [DanhMucController::class, 'destroy'])->middleware('checkLogin:55');
        Route::post('/update', [DanhMucController::class, 'update'])->middleware('checkLogin:56');
        Route::post('/change-status', [DanhMucController::class, 'changeStatus'])->middleware('checkLogin:57');
    });

    // Sản phẩm
    Route::prefix('san-pham')->group(function () {
        Route::get('/get-data', [SanPhamController::class, 'getData'])->middleware('checkLogin:58');
        Route::get('/get-data-active', [SanPhamController::class, 'getDataActive'])->middleware('checkLogin:128');
        Route::post('/store', [SanPhamController::class, 'store'])->middleware('checkLogin:59');
        Route::post('/delete', [SanPhamController::class, 'destroy'])->middleware('checkLogin:60');
        Route::post('/update', [SanPhamController::class, 'update'])->middleware('checkLogin:61');
        Route::post('/change-status', [SanPhamController::class, 'changeStatus'])->middleware('checkLogin:62');
    });

    // Công thức món (BOM)
    Route::prefix('cong-thuc-mon')->group(function () {
        Route::get('/get-data', [CongThucMonController::class, 'getData'])->middleware('checkLogin:63');
        Route::post('/store', [CongThucMonController::class, 'store'])->middleware('checkLogin:64');
        Route::post('/delete', [CongThucMonController::class, 'destroy'])->middleware('checkLogin:65');
        Route::post('/update', [CongThucMonController::class, 'update'])->middleware('checkLogin:66');
    });

    // Khu vực bàn
    Route::prefix('khu-vuc-ban')->group(function () {
        Route::get('/get-data', [KhuVucBanController::class, 'getData'])->middleware('checkLogin:67');
        Route::post('/store', [KhuVucBanController::class, 'store'])->middleware('checkLogin:68');
        Route::post('/delete', [KhuVucBanController::class, 'destroy'])->middleware('checkLogin:69');
        Route::post('/update', [KhuVucBanController::class, 'update'])->middleware('checkLogin:70');
    });

    // Bàn
    Route::prefix('ban')->group(function () {
        Route::get('/get-data', [BanController::class, 'getData'])->middleware('checkLogin:71');
        Route::post('/store', [BanController::class, 'store'])->middleware('checkLogin:72');
        Route::post('/delete', [BanController::class, 'destroy'])->middleware('checkLogin:73');
        Route::post('/update', [BanController::class, 'update'])->middleware('checkLogin:74');
        Route::post('/change-status', [BanController::class, 'changeStatus'])->middleware('checkLogin:75');
        Route::post('/tao-lai-qr', [BanController::class, 'taoLaiQr'])->middleware('checkLogin:136');
        Route::get('/ban-hang/get-data', [BanController::class, 'getBanTrangThai'])->middleware('checkLogin:109');
    });

    // Khách hàng
    Route::prefix('khach-hang')->group(function () {
        Route::get('/get-data', [KhachHangController::class, 'getData'])->middleware('checkLogin:76');
        Route::post('/store', [KhachHangController::class, 'store'])->middleware('checkLogin:77');
        Route::post('/delete', [KhachHangController::class, 'destroy'])->middleware('checkLogin:78');
        Route::post('/update', [KhachHangController::class, 'update'])->middleware('checkLogin:79');
        Route::post('/tim-khach-hang', [KhachHangController::class, 'timKhachHang'])->middleware('checkLogin:120');
        Route::post('/change-status', [KhachHangController::class, 'changeStatus'])->middleware('checkLogin:80');
    });

    // Voucher
    Route::prefix('voucher')->group(function () {
        Route::get('/get-data', [VoucherController::class, 'getData'])->middleware('checkLogin:81');
        Route::post('/store', [VoucherController::class, 'store'])->middleware('checkLogin:82');
        Route::post('/delete', [VoucherController::class, 'destroy'])->middleware('checkLogin:83');
        Route::post('/update', [VoucherController::class, 'update'])->middleware('checkLogin:84');
        Route::post('/ap-dung', [VoucherController::class, 'apDungVoucher'])->middleware('checkLogin:116');
        Route::post('/huy-voucher', [VoucherController::class, 'huyVoucher'])->middleware('checkLogin:117');
    });

    // Hóa đơn & Chi tiết hóa đơn
    Route::prefix('hoa-don')->group(function () {
        Route::get('/get-data', [HoaDonController::class, 'getData'])->middleware('checkLogin:85');
        Route::get('/mo-ban/{id_ban}', [HoaDonController::class, 'moBan'])->middleware('checkLogin:113');
        Route::get('/get-hoa-don/{id_ban}', [HoaDonController::class, 'getHoaDonTheoBan'])->middleware('checkLogin:118');
        Route::post('/thanh-toan', [HoaDonController::class, 'thanhToan'])->middleware('checkLogin:122');
        Route::post('/xac-nhan-thanh-toan', [HoaDonController::class, 'xacNhanThanhToan'])->middleware('checkLogin:122');
        Route::post('/store', [HoaDonController::class, 'store'])->middleware('checkLogin:87');
        Route::post('/delete', [HoaDonController::class, 'destroy'])->middleware('checkLogin:88');
        Route::post('/update', [HoaDonController::class, 'update'])->middleware('checkLogin:89');
        Route::post('/change-status', [HoaDonController::class, 'changeStatus'])->middleware('checkLogin:90');
        Route::get('/in-hoa-don/{id}', [HoaDonController::class, 'inHoaDon'])->middleware('checkLogin:122');
    });

    Route::prefix('chi-tiet-hoa-don')->group(function () {
        Route::post('/them-mon', [ChiTietHoaDonController::class, 'themMon'])->middleware('checkLogin:112');
        Route::get('/get-data', [ChiTietHoaDonController::class, 'getData'])->middleware('checkLogin:86');
        Route::get('/get-theo-hoa-don/{id_hoa_don}', [ChiTietHoaDonController::class, 'getTheoHoaDon'])->middleware('checkLogin:121');
        Route::get('/get-theo-ban/{id}', [ChiTietHoaDonController::class, 'getTheoBan'])->middleware('checkLogin:110');
        Route::get('/in-pha-che/{id}', [ChiTietHoaDonController::class, 'inPhaChe'])->middleware('checkLogin:111');
        Route::post('/store', [ChiTietHoaDonController::class, 'store'])->middleware('checkLogin:91');
        Route::post('/update', [ChiTietHoaDonController::class, 'update'])->middleware('checkLogin:119');
        Route::post('/delete', [ChiTietHoaDonController::class, 'destroy'])->middleware('checkLogin:92');
        Route::get('/bep-che-bien', [ChiTietHoaDonController::class, 'bepCheBien'])->middleware('checkLogin:114');
        Route::post('/xong-mon', [ChiTietHoaDonController::class, 'xongMon'])->middleware('checkLogin:115');
    });

    // Hủy món sau khi gửi bếp (UC29)
    Route::prefix('huy-mon')->group(function () {
        Route::get('/get-data', [HuyMonController::class, 'getData'])->middleware('checkLogin:138,139');
        Route::post('/yeu-cau', [HuyMonController::class, 'yeuCau'])->middleware('checkLogin:138');
        Route::post('/duyet', [HuyMonController::class, 'duyet'])->middleware('checkLogin:139');
        Route::post('/tu-choi', [HuyMonController::class, 'tuChoi'])->middleware('checkLogin:139');
    });

    // Thống kê & Báo cáo Dashboard
    Route::prefix('thong-ke')->group(function () {
        Route::post('/doanh-thu-ban-theo-ngay', [ThongKeController::class, 'thongKeDoanhThuBanTheoNgay'])->middleware('checkLogin:99');
        Route::post('/san-pham-da-ban-theo-ngay', [ThongKeController::class, 'thongKeSanPhamDaBan'])->middleware('checkLogin:100');
        Route::post('/nguyen-lieu-da-nhap', [ThongKeController::class, 'nguyenLieuDaNhap'])->middleware('checkLogin:101');
        Route::post('/doanh-thu-theo-danh-muc', [ThongKeController::class, 'doanhThuTheoDanhMuc'])->middleware('checkLogin:102');
        Route::post('/doanh-thu-theo-khu-vuc', [ThongKeController::class, 'doanhThuTheoKhuVuc'])->middleware('checkLogin:103');
        Route::get('/doanh-thu-7-ngay', [ThongKeController::class, 'doanhThu7NgayGanNhat'])->middleware('checkLogin:104');
        Route::get('/doanh-thu-danh-muc-dashboard', [ThongKeController::class, 'doanhThuTheoDanhMucDashboard'])->middleware('checkLogin:105');
        Route::get('/doanh-thu-theo-thang', [ThongKeController::class, 'doanhThuTheoThang'])->middleware('checkLogin:106');
        Route::get('/hoa-don-gan-nhat', [ThongKeController::class, 'hoaDonGanNhat'])->middleware('checkLogin:107');
        Route::get('/phan-cong-ca-lam-hom-nay', [ThongKeController::class, 'phanCongCaLamHomNay'])->middleware('checkLogin:108');
        Route::get('/kpi-dashboard', [ThongKeController::class, 'thongKeKpiDashboard'])->middleware('checkLogin:127');
        Route::post('/nguyen-lieu-da-xuat', [ThongKeController::class, 'nguyenLieuDaXuat'])->middleware('checkLogin:101');
        Route::post('/chi-tiet-xuat-kho-nguyen-lieu', [ThongKeController::class, 'chiTietXuatKhoNguyenLieu'])->middleware('checkLogin:101');
        Route::get('/bao-cao-lai-gop', [ThongKeController::class, 'baoCaoLaiGop'])->middleware('checkLogin:140');
    });

    // Quản lý Phiên Ca & Giao Ca (UC30)
    Route::prefix('phien-ca')->group(function () {
        Route::get('/ca-hien-tai', [PhienCaController::class, 'kiemTraCaHienTai'])->middleware('checkLogin:129,130');
        Route::post('/mo-ca', [PhienCaController::class, 'moCa'])->middleware('checkLogin:129');
        Route::get('/du-lieu-chot-ca/{id?}', [PhienCaController::class, 'duLieuChotCa'])->middleware('checkLogin:129');
        Route::post('/chot-ca', [PhienCaController::class, 'chotCa'])->middleware('checkLogin:129');
        Route::get('/z-report/{id}', [PhienCaController::class, 'zReport'])->middleware('checkLogin:129,130');
        Route::get('/lich-su', [PhienCaController::class, 'lichSu'])->middleware('checkLogin:130');
    });

    // AI Copilot Chat cho Quản lý (UC36)
    Route::prefix('ai')->group(function () {
        Route::post('/copilot/chat', [AiBaristaController::class, 'copilotChat'])
            ->middleware(['checkLogin:141', 'throttle:ai-copilot']);
    });
});

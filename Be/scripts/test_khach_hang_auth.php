<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\KhachHang;
use App\Models\NhanVien;
use App\Models\HoaDon;
use App\Models\Ban;
use App\Models\SanPham;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use App\Http\Controllers\KhachHangAuthController;
use App\Http\Controllers\OrderApiController;
use App\Http\Middleware\checkLoginMiddleWare;
use App\Http\Middleware\CheckLoginKhachHangMiddleware;

echo "=== BẮT ĐẦU KIỂM THỬ TÀI KHOẢN KHÁCH HÀNG THÀNH VIÊN ===\n";

$authController = new KhachHangAuthController();
$orderController = new OrderApiController();

$testPhone = '0988776655';
$testPass  = 'MatKhau123';

// Dọn dẹp dữ liệu test cũ nếu có
$oldUser = KhachHang::where('so_dien_thoai', $testPhone)->first();
if ($oldUser) {
    HoaDon::where('id_khach_hang', $oldUser->id)->forceDelete();
    $oldUser->tokens()->delete();
    $oldUser->forceDelete();
}

// -------------------------------------------------------------
// 1. UC04: Đăng ký thành viên mới bằng SĐT + Mật khẩu
// -------------------------------------------------------------
echo "\n--- [1] UC04: ĐĂNG KÝ TÀI KHOẢN THÀNH VIÊN ---\n";
$reqDangKy = Request::create('/api/khach-hang/dang-ky', 'POST', [
    'so_dien_thoai' => $testPhone,
    'password'      => $testPass,
    'ho_va_ten'     => 'Nguyễn Văn Test Member',
    'email'         => 'testmember@example.com',
]);
$resDangKy = $authController->dangKy($reqDangKy);
$dataDangKy = json_decode($resDangKy->getContent(), true);

echo "Kết quả đăng ký: " . $dataDangKy['message'] . " (Status: " . $dataDangKy['status'] . ")\n";
assert($dataDangKy['status'] === 1, "Đăng ký phải thành công");
assert(!empty($dataDangKy['token']), "Phải trả về token Sanctum");
$user = KhachHang::find($dataDangKy['user']['id']);
assert($user !== null, "User phải tồn tại trong DB");
assert(Hash::check($testPass, $user->password), "Mật khẩu trong DB phải được hash an toàn");
echo "-> Mật khẩu hash trong DB: " . substr($user->password, 0, 15) . "... (Bảo mật ĐẠT)\n";

// Thử đăng ký lại cùng số điện thoại (phải bị chặn)
$resDangKyTrung = $authController->dangKy($reqDangKy);
$dataDangKyTrung = json_decode($resDangKyTrung->getContent(), true);
echo "Thử đăng ký trùng SĐT: " . $dataDangKyTrung['message'] . " (Status: " . $dataDangKyTrung['status'] . ")\n";
assert($dataDangKyTrung['status'] === 0, "Đăng ký trùng số điện thoại phải bị từ chối");

// -------------------------------------------------------------
// 2. UC01: Đăng nhập thành viên
// -------------------------------------------------------------
echo "\n--- [2] UC01: ĐĂNG NHẬP THÀNH VIÊN ---\n";
// 2.1 Đăng nhập sai mật khẩu
$reqLoginSai = Request::create('/api/khach-hang/dang-nhap', 'POST', [
    'so_dien_thoai' => $testPhone,
    'password'      => 'SaiMatKhau123',
]);
$resLoginSai = $authController->dangNhap($reqLoginSai);
$dataLoginSai = json_decode($resLoginSai->getContent(), true);
echo "Đăng nhập sai mật khẩu: " . $dataLoginSai['message'] . " (Status: " . $dataLoginSai['status'] . ")\n";
assert($dataLoginSai['status'] === 0, "Đăng nhập sai mật khẩu phải bị từ chối");

// 2.2 Đăng nhập đúng mật khẩu
$reqLoginDung = Request::create('/api/khach-hang/dang-nhap', 'POST', [
    'so_dien_thoai' => $testPhone,
    'password'      => $testPass,
]);
$resLoginDung = $authController->dangNhap($reqLoginDung);
$dataLoginDung = json_decode($resLoginDung->getContent(), true);
echo "Đăng nhập đúng mật khẩu: " . $dataLoginDung['message'] . "\n";
assert($dataLoginDung['status'] === 1, "Đăng nhập phải thành công");
$customerToken = $dataLoginDung['token'];

// -------------------------------------------------------------
// 3. Phân tách quyền: Khách hàng tuyệt đối không vào được Admin
// -------------------------------------------------------------
echo "\n--- [3] BẢO MẬT & PHÂN TÁCH GUARD (KHÁCH KHÔNG VÀO ĐƯỢC ADMIN) ---\n";
// Đặt Auth context là khách hàng
Auth::guard('sanctum')->setUser($user);

$adminMiddleware = new checkLoginMiddleWare();
$reqAdmin = Request::create('/api/admin/trang-ca-nhan/thong-tin', 'GET');
$resAdmin = $adminMiddleware->handle($reqAdmin, function () {
    return response()->json(['status' => 1, 'message' => 'LỖI BẢO MẬT: Khách hàng đã lọt vào admin!']);
});
$dataAdmin = json_decode($resAdmin->getContent(), true);
echo "Kiểm tra chặn khách vào API Admin: Status code = " . $resAdmin->getStatusCode() . " | " . ($dataAdmin['message'] ?? $dataAdmin['messages'] ?? '') . "\n";
assert($resAdmin->getStatusCode() === 403, "Khách hàng phải nhận 403 Forbidden khi truy cập API admin");
assert($dataAdmin['status'] === 0, "Status phải bằng 0");

// -------------------------------------------------------------
// 4. UC05: Xem và sửa hồ sơ cá nhân
// -------------------------------------------------------------
echo "\n--- [4] UC05: XEM & SỬA HỒ SƠ THÀNH VIÊN ---\n";
$reqProfile = Request::create('/api/khach-hang/ho-so', 'GET');
$resProfile = $authController->getProfile($reqProfile);
$dataProfile = json_decode($resProfile->getContent(), true);
echo "Xem hồ sơ: " . $dataProfile['data']['ho_va_ten'] . " | SĐT: " . $dataProfile['data']['so_dien_thoai'] . " | Điểm: " . $dataProfile['data']['diem_tich_luy'] . "\n";
assert($dataProfile['status'] === 1, "Xem hồ sơ phải thành công");

// Sửa hồ sơ
$reqUpdate = Request::create('/api/khach-hang/cap-nhat-ho-so', 'POST', [
    'ho_va_ten' => 'Nguyễn Văn Đã Đổi Tên',
    'email'     => 'newemail@example.com',
]);
$resUpdate = $authController->updateProfile($reqUpdate);
$dataUpdate = json_decode($resUpdate->getContent(), true);
echo "Sửa hồ sơ: " . $dataUpdate['message'] . " -> Tên mới: " . $dataUpdate['data']['ho_va_ten'] . "\n";
assert($dataUpdate['status'] === 1, "Cập nhật hồ sơ phải thành công");
$user->refresh();
assert($user->ho_va_ten === 'Nguyễn Văn Đã Đổi Tên', "Tên trong DB phải được cập nhật");

// -------------------------------------------------------------
// 5. UC03: Đổi mật khẩu thành viên
// -------------------------------------------------------------
echo "\n--- [5] UC03: ĐỔI MẬT KHẨU THÀNH VIÊN ---\n";
// 5.1 Đổi với mật khẩu cũ sai
$reqDoiSai = Request::create('/api/khach-hang/doi-mat-khau', 'POST', [
    'mat_khau_cu'               => 'SaiCu123',
    'mat_khau_moi'              => 'Moi654321',
    'mat_khau_moi_confirmation' => 'Moi654321',
]);
$resDoiSai = $authController->doiMatKhau($reqDoiSai);
$dataDoiSai = json_decode($resDoiSai->getContent(), true);
echo "Đổi với mật khẩu cũ sai: " . $dataDoiSai['message'] . " (Status: " . $dataDoiSai['status'] . ")\n";
assert($dataDoiSai['status'] === 0, "Đổi sai mật khẩu cũ phải bị từ chối");

// 5.2 Đổi mật khẩu thành công
$reqDoiDung = Request::create('/api/khach-hang/doi-mat-khau', 'POST', [
    'mat_khau_cu'               => $testPass,
    'mat_khau_moi'              => 'Moi654321',
    'mat_khau_moi_confirmation' => 'Moi654321',
]);
$resDoiDung = $authController->doiMatKhau($reqDoiDung);
$dataDoiDung = json_decode($resDoiDung->getContent(), true);
echo "Đổi mật khẩu đúng: " . $dataDoiDung['message'] . "\n";
assert($dataDoiDung['status'] === 1, "Đổi mật khẩu phải thành công");

// Đăng nhập lại với mật khẩu mới
$reqLoginMoi = Request::create('/api/khach-hang/dang-nhap', 'POST', [
    'so_dien_thoai' => $testPhone,
    'password'      => 'Moi654321',
]);
$resLoginMoi = $authController->dangNhap($reqLoginMoi);
$dataLoginMoi = json_decode($resLoginMoi->getContent(), true);
echo "Đăng nhập lại với mật khẩu mới: " . $dataLoginMoi['message'] . "\n";
assert($dataLoginMoi['status'] === 1, "Đăng nhập mật khẩu mới phải thành công");

// -------------------------------------------------------------
// 6. Đặt món QR: Khách vãng lai (không đăng nhập)
// -------------------------------------------------------------
echo "\n--- [6] ĐẶT MÓN QR: KHÁCH VÃNG LAI (KHÔNG CẦN ĐĂNG NHẬP) ---\n";
Auth::guard('sanctum')->forgetUser(); // Xóa auth context

$ban = Ban::first() ?: Ban::create(['ten_ban' => 'Bàn Test 99', 'id_khu_vuc' => 1, 'tinh_trang' => 1]);
$sanPham = SanPham::first();

$reqOrderGuest = Request::create('/api/orders/qr-create', 'POST', [
    'qr_token'       => $ban->qr_token,
    'payment_method' => 'VIETQR',
    'items'          => [
        [
            'id_san_pham' => $sanPham ? $sanPham->id : 1,
            'so_luong'    => 1,
            'don_gia'     => 35000,
            'tuy_chon'    => ['size' => ['label' => 'M', 'gia' => 0]],
            'ghi_chu'     => 'Khách vãng lai gọi'
        ]
    ]
]);
$resOrderGuest = $orderController->createQrOrder($reqOrderGuest);
$dataOrderGuest = json_decode($resOrderGuest->getContent(), true);
echo "Đặt món khách vãng lai: " . $dataOrderGuest['message'] . " | Mã đơn: " . $dataOrderGuest['ma_hoa_don'] . "\n";
assert($dataOrderGuest['status'] === 1, "Khách vãng lai phải đặt món thành công không cần login");

$hdGuest = HoaDon::find($dataOrderGuest['order_id']);
echo "-> ID Khách Hàng của đơn vãng lai: " . $hdGuest->id_khach_hang . " (1 = Khách Vãng Lai)\n";
assert((int)$hdGuest->id_khach_hang === 1, "Đơn vãng lai phải gắn id_khach_hang = 1");

// Hoàn tất thanh toán đơn vãng lai
$reqApproveGuest = Request::create('/api/pos/orders/' . $hdGuest->id . '/approve', 'POST');
$orderController->approveOrderPayment($reqApproveGuest, $hdGuest->id);

// -------------------------------------------------------------
// 7. Đặt món QR: Khách thành viên đã đăng nhập -> Tự động gắn đơn & tích điểm
// -------------------------------------------------------------
echo "\n--- [7] ĐẶT MÓN QR: KHÁCH THÀNH VIÊN ĐÃ ĐĂNG NHẬP ---\n";
// Set auth context lại là khách thành viên
Auth::guard('sanctum')->setUser($user);

$reqOrderMember = Request::create('/api/orders/qr-create', 'POST', [
    'qr_token'       => $ban->qr_token,
    'payment_method' => 'VIETQR',
    'items'          => [
        [
            'id_san_pham' => $sanPham ? $sanPham->id : 1,
            'so_luong'    => 2,
            'don_gia'     => 45000,
            'tuy_chon'    => ['size' => ['label' => 'L', 'gia' => 5000]],
            'ghi_chu'     => 'Khách thành viên gọi'
        ]
    ]
]);
$resOrderMember = $orderController->createQrOrder($reqOrderMember);
$dataOrderMember = json_decode($resOrderMember->getContent(), true);
echo "Đặt món thành viên: " . $dataOrderMember['message'] . " | Mã đơn: " . $dataOrderMember['ma_hoa_don'] . "\n";
assert($dataOrderMember['status'] === 1, "Khách thành viên phải đặt món thành công");

$hdMember = HoaDon::find($dataOrderMember['order_id']);
echo "-> ID Khách Hàng của đơn thành viên: " . $hdMember->id_khach_hang . " (Kỳ vọng: " . $user->id . ")\n";
assert((int)$hdMember->id_khach_hang === (int)$user->id, "Đơn của thành viên phải tự động gắn id_khach_hang vào tài khoản!");

// 7.2 Thu ngân duyệt đơn -> Tự động tích điểm cho thành viên
$reqApprove = Request::create('/api/pos/orders/' . $hdMember->id . '/approve', 'POST');
$resApprove = $orderController->approveOrderPayment($reqApprove, $hdMember->id);
$dataApprove = json_decode($resApprove->getContent(), true);
echo "Thu ngân duyệt thanh toán đơn: " . $dataApprove['message'] . "\n";

$user->refresh();
echo "-> Điểm tích lũy thành viên sau khi duyệt đơn: " . $user->diem_tich_luy . " điểm (Đã cộng điểm tự động)\n";
assert((int)$user->diem_tich_luy > 0, "Khách thành viên phải được cộng điểm tích lũy sau khi hoàn tất đơn");

// -------------------------------------------------------------
// 8. Lịch sử đơn hàng của thành viên
// -------------------------------------------------------------
echo "\n--- [8] LỊCH SỬ ĐƠN HÀNG CỦA THÀNH VIÊN ---\n";
$reqHistory = Request::create('/api/khach-hang/lich-su-don', 'GET');
$resHistory = $authController->getLichSuDon($reqHistory);
$dataHistory = json_decode($resHistory->getContent(), true);
echo "Số lượng đơn trong lịch sử của thành viên: " . count($dataHistory['data']) . " đơn\n";
assert(count($dataHistory['data']) >= 1, "Phải tìm thấy đơn vừa đặt trong lịch sử của thành viên");
$donMoiNhat = $dataHistory['data'][0];
echo "-> Đơn mới nhất: Mã " . $donMoiNhat['ma_hoa_don'] . " | Bàn: " . $donMoiNhat['ten_ban'] . " | Tổng tiền: " . number_format($donMoiNhat['tong_tien']) . " đ | Số món: " . count($donMoiNhat['items']) . "\n";
assert(!empty($donMoiNhat['items']), "Đơn hàng phải chứa danh sách món chi tiết");

// -------------------------------------------------------------
// 9. UC02: Đăng xuất thành viên
// -------------------------------------------------------------
echo "\n--- [9] UC02: ĐĂNG XUẤT THÀNH VIÊN ---\n";
$reqLogout = Request::create('/api/khach-hang/dang-xuat', 'POST');
$resLogout = $authController->dangXuat($reqLogout);
$dataLogout = json_decode($resLogout->getContent(), true);
echo "Đăng xuất: " . $dataLogout['message'] . " (Status: " . $dataLogout['status'] . ")\n";
assert($dataLogout['status'] === 1, "Đăng xuất phải thành công");

echo "\n=== TẤT CẢ 9/9 BƯỚC TEST NGHIỆP VỤ TÀI KHOẢN THÀNH VIÊN PASSED 100% ===\n";

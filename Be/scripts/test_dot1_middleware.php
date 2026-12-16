<?php

/**
 * Script kiểm thử thủ công Đợt 1 (UC35, checkLogin:129/130/131, UC03 StrongPassword, UC36, UC16 VietQR).
 * Chạy qua HTTP thật + Sanctum middleware (KHÔNG gọi controller trực tiếp trừ hàm đối soát nội bộ để mô phỏng callback ngân hàng).
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_dot1_middleware.php
 *
 * Tài khoản yêu cầu (từ DB seed):
 *   - thungan@gmail.com / 123456 (Thu ngân, is_master = 0)
 *   - thukho@gmail.com / 123456 (Thủ kho, is_master = 0)
 *   - hung.nguyen@gmail.com / 123456 (Admin thường, is_master = 0)
 *   - cuong.ho@gmail.com / 123456 (Admin master, is_master = 1 - dùng để test tạo NV kiểm tra StrongPassword)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Http\Controllers\GiaoDichController;
use App\Models\Ban;
use App\Models\CaLamViec;
use App\Models\ChiTietHoaDon;
use App\Models\CongThucMon;
use App\Models\GiaoDich;
use App\Models\HoaDon;
use App\Models\KhachHang;
use App\Models\NhanVien;
use App\Models\PhanCongCaLam;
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
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'http'  => $status,
        'errno' => $errno,
        'error' => $err,
        'raw'   => $raw,
        'json'  => $raw ? json_decode($raw, true) : null,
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

function loginNhanVien(string $baseUrl, string $email, string $password): ?string
{
    $res = httpCall('POST', "{$baseUrl}/admin/nhan-vien/login", [
        'email'    => $email,
        'password' => $password,
    ]);
    if (!empty($res['json']['status']) && !empty($res['json']['token'])) {
        return $res['json']['token'];
    }
    return null;
}

echo "=== KIỂM THỬ HTTP THẬT QUA MIDDLEWARE (ĐỢT 1 + PHẦN A) ===\n";

CaLamViec::withTrashed()->where('ten_ca', 'like', 'Ca Test%')->forceDelete();
foreach (HoaDon::where('ma_hoa_don', 'like', 'HD-TEST%')->get() as $oldHd) {
    ChiTietHoaDon::where('id_hoa_don', $oldHd->id)->delete();
    $oldHd->forceDelete();
}
$origBan1Status = Ban::where('id', 1)->value('tinh_trang');
$origThuNganPwHash = NhanVien::where('email', 'thungan@gmail.com')->value('password');
$cleanupCustEmail = null;
$cleanupNvEmail = null;
$cleanupOrderId = null;
$cleanupRefs = [];
$cleanupBanId = null;
$cleanupBanOrigStatus = null;

try {
    Ban::where('id', 1)->update(['tinh_trang' => 1]);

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

$thuNganAcc = NhanVien::where('email', 'thungan@gmail.com')->first();
$thuKhoAcc  = NhanVien::where('email', 'thukho@gmail.com')->first();
$adminAcc   = NhanVien::where('email', 'hung.nguyen@gmail.com')->first();
$masterAcc  = NhanVien::where('email', 'cuong.ho@gmail.com')->first();

assertCheck($thuNganAcc && (int) $thuNganAcc->is_master === 0, 'Account thungan@gmail.com is non-master (is_master=0)');
assertCheck($thuKhoAcc && (int) $thuKhoAcc->is_master === 0, 'Account thukho@gmail.com is non-master (is_master=0)');
assertCheck($adminAcc && (int) $adminAcc->is_master === 0, 'Account hung.nguyen@gmail.com is non-master (is_master=0)');
assertCheck($masterAcc && (int) $masterAcc->is_master === 1, 'Account cuong.ho@gmail.com is master (is_master=1)');

$thuNganToken = loginNhanVien($baseUrl, 'thungan@gmail.com', '123456');
$thuKhoToken  = loginNhanVien($baseUrl, 'thukho@gmail.com', '123456');
$adminToken   = loginNhanVien($baseUrl, 'hung.nguyen@gmail.com', '123456');
$masterToken  = loginNhanVien($baseUrl, 'cuong.ho@gmail.com', '123456');

assertCheck(!empty($thuNganToken), 'Login Thu ngan via /api/admin/nhan-vien/login');
assertCheck(!empty($thuKhoToken), 'Login Thu kho via /api/admin/nhan-vien/login');
assertCheck(!empty($adminToken), 'Login Admin non-master via /api/admin/nhan-vien/login');
assertCheck(!empty($masterToken), 'Login Master Admin via /api/admin/nhan-vien/login');

// ------------------------------------------------------------------
// MỤC 2: Middleware checkLogin:129, 130, 131
// ------------------------------------------------------------------
echo "\n--- MỤC 2: Middleware checkLogin (129, 130, 131) ---\n";

$noTokenPhienCa = httpCall('GET', "{$baseUrl}/admin/phien-ca/ca-hien-tai");
assertCheck(empty($noTokenPhienCa['json']['status']), 'No token blocked on /admin/phien-ca/ca-hien-tai');

$badTokenKho = httpCall('GET', "{$baseUrl}/admin/phieu-xuat-kho/get-data", null, 'invalid-token-xyz');
assertCheck(empty($badTokenKho['json']['status']), 'Invalid token blocked on /admin/phieu-xuat-kho/get-data');

$tnCaHienTai = httpCall('GET', "{$baseUrl}/admin/phien-ca/ca-hien-tai", null, $thuNganToken);
assertCheck(($tnCaHienTai['http'] === 200) && !empty($tnCaHienTai['json']['status']), 'Thu ngan allowed GET /admin/phien-ca/ca-hien-tai (129,130)');

$tnLichSu = httpCall('GET', "{$baseUrl}/admin/phien-ca/lich-su", null, $thuNganToken);
assertCheck(($tnLichSu['http'] === 200) && !empty($tnLichSu['json']['status']), 'Thu ngan allowed GET /admin/phien-ca/lich-su (130)');

$tnKhoGet = httpCall('GET', "{$baseUrl}/admin/phieu-xuat-kho/get-data", null, $thuNganToken);
assertCheck(empty($tnKhoGet['json']['status']) && str_contains($tnKhoGet['json']['message'] ?? '', 'quyền'), 'Thu ngan DENIED GET /admin/phieu-xuat-kho/get-data (131)');

$tkKhoGet = httpCall('GET', "{$baseUrl}/admin/phieu-xuat-kho/get-data", null, $thuKhoToken);
assertCheck(($tkKhoGet['http'] === 200) && !empty($tkKhoGet['json']['status']), 'Thu kho allowed GET /admin/phieu-xuat-kho/get-data (131)');

$tkCaHienTai = httpCall('GET', "{$baseUrl}/admin/phien-ca/ca-hien-tai", null, $thuKhoToken);
assertCheck(empty($tkCaHienTai['json']['status']) && str_contains($tkCaHienTai['json']['message'] ?? '', 'quyền'), 'Thu kho DENIED GET /admin/phien-ca/ca-hien-tai (129,130)');

$tkMoCa = httpCall('POST', "{$baseUrl}/admin/phien-ca/mo-ca", ['tien_dau_ca' => 100000], $thuKhoToken);
assertCheck(empty($tkMoCa['json']['status']) && str_contains($tkMoCa['json']['message'] ?? '', 'quyền'), 'Thu kho DENIED POST /admin/phien-ca/mo-ca (129)');

$tkLichSu = httpCall('GET', "{$baseUrl}/admin/phien-ca/lich-su", null, $thuKhoToken);
assertCheck(empty($tkLichSu['json']['status']) && str_contains($tkLichSu['json']['message'] ?? '', 'quyền'), 'Thu kho DENIED GET /admin/phien-ca/lich-su (130)');

// ------------------------------------------------------------------
// MỤC 1: UC35 CaLamViec & PhanCongCaLam qua middleware
// ------------------------------------------------------------------
echo "\n--- MỤC 1: UC35 CaLamViec & PhanCongCaLam ---\n";

$tnListCa = httpCall('GET', "{$baseUrl}/admin/ca-lam-viec/get-data", null, $thuNganToken);
assertCheck(($tnListCa['http'] === 200) && !empty($tnListCa['json']['status']), 'Thu ngan allowed GET /admin/ca-lam-viec/get-data (35)');

$tkActiveCa = httpCall('GET', "{$baseUrl}/admin/ca-lam-viec/get-data-active", null, $thuKhoToken);
assertCheck(($tkActiveCa['http'] === 200) && !empty($tkActiveCa['json']['status']), 'Thu kho allowed GET /admin/ca-lam-viec/get-data-active (36)');

$tnStoreCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/store", [
    'ten_ca' => 'Ca Test Deny',
    'gio_bat_dau' => '18:00',
    'gio_ket_thuc' => '22:00',
    'tinh_trang' => 1,
], $thuNganToken);
assertCheck(empty($tnStoreCa['json']['status']) && str_contains($tnStoreCa['json']['message'] ?? '', 'quyền'), 'Thu ngan DENIED POST /admin/ca-lam-viec/store (37)');

$badCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/store", [
    'ten_ca' => 'Ca Sai Gio',
    'gio_bat_dau' => '20:00',
    'gio_ket_thuc' => '18:00',
    'tinh_trang' => 1,
], $adminToken);
assertCheck(empty($badCa['json']['status']) && str_contains($badCa['json']['message'] ?? '', 'sau giờ'), 'UC35 rejects gio_ket_thuc <= gio_bat_dau');

$goodCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/store", [
    'ten_ca' => 'Ca Test Middleware',
    'gio_bat_dau' => '18:00',
    'gio_ket_thuc' => '22:00',
    'tinh_trang' => 1,
], $adminToken);
$createdCaId = $goodCa['json']['data']['id'] ?? null;
assertCheck(($goodCa['http'] === 200) && !empty($goodCa['json']['status']) && $createdCaId, 'Admin non-master POST /admin/ca-lam-viec/store (37)');

$overlapCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/store", [
    'ten_ca' => 'Ca Test Overlap',
    'gio_bat_dau' => '19:00',
    'gio_ket_thuc' => '23:00',
    'tinh_trang' => 1,
], $adminToken);
$overlapCaId = $overlapCa['json']['data']['id'] ?? null;

if ($createdCaId) {
    $updCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/update", [
        'id' => $createdCaId,
        'ten_ca' => 'Ca Test Updated',
        'gio_bat_dau' => '18:30',
        'gio_ket_thuc' => '22:00',
        'tinh_trang' => 1,
    ], $adminToken);
    assertCheck(($updCa['http'] === 200) && !empty($updCa['json']['status']), 'Admin non-master POST /admin/ca-lam-viec/update (38)');

    $chgCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/change-status", ['id' => $createdCaId], $adminToken);
    assertCheck(($chgCa['http'] === 200) && !empty($chgCa['json']['status']), 'Admin non-master POST /admin/ca-lam-viec/change-status (39)');
    httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/change-status", ['id' => $createdCaId], $adminToken);

    $assignCo = httpCall('POST', "{$baseUrl}/admin/phan-cong-ca-lam/phan-cong-cong-ty", [
        'id_ca_lam_viec' => $createdCaId,
        'ngay_lam' => '2099-01-20',
        'id_nhan_vien_list' => [$thuKhoAcc->id],
    ], $adminToken);
    assertCheck(($assignCo['http'] === 200) && !empty($assignCo['json']['status']), 'Admin non-master POST /admin/phan-cong-ca-lam/phan-cong-cong-ty (42)');

    $lichTuan = httpCall('POST', "{$baseUrl}/admin/phan-cong-ca-lam/lich-tuan", [
        'tu_ngay' => '2099-01-19',
        'den_ngay' => '2099-01-25',
    ], $thuNganToken);
    assertCheck(($lichTuan['http'] === 200) && !empty($lichTuan['json']['status']), 'Thu ngan POST /admin/phan-cong-ca-lam/lich-tuan (41,126)');

    $selfReg = httpCall('POST', "{$baseUrl}/admin/phan-cong-ca-lam/dang-ky-ca-nhan", [
        'id_ca_lam_viec' => $createdCaId,
        'ngay_lam' => '2099-01-21',
        'dang_ky' => true,
    ], $thuNganToken);
    assertCheck(($selfReg['http'] === 200) && !empty($selfReg['json']['status']), 'Thu ngan POST /admin/phan-cong-ca-lam/dang-ky-ca-nhan (126)');

    if ($overlapCaId) {
        $selfConflict = httpCall('POST', "{$baseUrl}/admin/phan-cong-ca-lam/dang-ky-ca-nhan", [
            'id_ca_lam_viec' => $overlapCaId,
            'ngay_lam' => '2099-01-21',
            'dang_ky' => true,
        ], $thuNganToken);
        assertCheck(empty($selfConflict['json']['status']) && str_contains(mb_strtolower($selfConflict['json']['message'] ?? ''), 'trùng'), 'UC35 blocks overlapping shift registration');
    }

    $selfUnreg = httpCall('POST', "{$baseUrl}/admin/phan-cong-ca-lam/dang-ky-ca-nhan", [
        'id_ca_lam_viec' => $createdCaId,
        'ngay_lam' => '2099-01-21',
        'dang_ky' => false,
    ], $thuNganToken);
    assertCheck(($selfUnreg['http'] === 200) && !empty($selfUnreg['json']['status']), 'Thu ngan cancels own shift registration (126)');

    PhanCongCaLam::withTrashed()->where('id_ca_lam_viec', $createdCaId)->forceDelete();
    $delCa = httpCall('POST', "{$baseUrl}/admin/ca-lam-viec/delete", ['id' => $createdCaId], $adminToken);
    assertCheck(($delCa['http'] === 200) && !empty($delCa['json']['status']), 'Admin non-master POST /admin/ca-lam-viec/delete (38)');
    CaLamViec::withTrashed()->whereIn('id', array_filter([$createdCaId, $overlapCaId]))->forceDelete();
}

// ------------------------------------------------------------------
// MỤC 3 + A4: UC03 Đổi mật khẩu + StrongPassword trên tất cả điểm tạo/reset
// ------------------------------------------------------------------
echo "\n--- MỤC 3 + A4: StrongPassword thống nhất ---\n";

$wrongOldPw = httpCall('POST', "{$baseUrl}/admin/trang-ca-nhan/doi-mat-khau", [
    'mat_khau_cu' => 'sai_mat_khau',
    'mat_khau_moi' => 'MatKhauMoi9',
    're_mat_khau_moi' => 'MatKhauMoi9',
], $thuNganToken);
assertCheck($wrongOldPw['http'] === 400 && empty($wrongOldPw['json']['status']), 'UC03 NV rejects wrong old password (HTTP 400)');

$weakPw = httpCall('POST', "{$baseUrl}/admin/trang-ca-nhan/doi-mat-khau", [
    'mat_khau_cu' => '123456',
    'mat_khau_moi' => 'abc123',
    're_mat_khau_moi' => 'abc123',
], $thuNganToken);
assertCheck($weakPw['http'] === 422, 'UC03 NV rejects weak password < 8 chars (HTTP 422)');

$noUpperPw = httpCall('POST', "{$baseUrl}/admin/trang-ca-nhan/doi-mat-khau", [
    'mat_khau_cu' => '123456',
    'mat_khau_moi' => 'abcdefgh1',
    're_mat_khau_moi' => 'abcdefgh1',
], $thuNganToken);
assertCheck($noUpperPw['http'] === 422, 'UC03 NV rejects password without uppercase (HTTP 422)');

$goodPw = httpCall('POST', "{$baseUrl}/admin/trang-ca-nhan/doi-mat-khau", [
    'mat_khau_cu' => '123456',
    'mat_khau_moi' => 'MatKhauMoi9',
    're_mat_khau_moi' => 'MatKhauMoi9',
], $thuNganToken);
assertCheck($goodPw['http'] === 200 && !empty($goodPw['json']['status']), 'UC03 NV accepts strong 8-char password (HTTP 200)');

$oldLoginAfter = loginNhanVien($baseUrl, 'thungan@gmail.com', '123456');
$newLoginAfter = loginNhanVien($baseUrl, 'thungan@gmail.com', 'MatKhauMoi9');
assertCheck($oldLoginAfter === null, 'UC03 NV old password no longer works after change');
assertCheck(!empty($newLoginAfter), 'UC03 NV new password succeeds on login');

$samePw = httpCall('POST', "{$baseUrl}/admin/trang-ca-nhan/doi-mat-khau", [
    'mat_khau_cu' => 'MatKhauMoi9',
    'mat_khau_moi' => 'MatKhauMoi9',
    're_mat_khau_moi' => 'MatKhauMoi9',
], $newLoginAfter ?: $thuNganToken);
assertCheck($samePw['http'] === 400 && empty($samePw['json']['status']), 'UC03 NV rejects new password == old password (HTTP 400)');

    NhanVien::where('email', 'thungan@gmail.com')->update([
        'password'          => $origThuNganPwHash ?: Hash::make('123456'),
        'so_lan_sai'        => 0,
        'bi_khoa_dang_nhap' => 0,
        'khoa_den_luc'      => null,
    ]);

    // A4: Customer registration StrongPassword
    $testEmail = 'test_uc03_' . time() . '@coffeehub.local';
    $cleanupCustEmail = $testEmail;
$testPhone = '099' . rand(1000000, 9999999);
$regWeak = httpCall('POST', "{$baseUrl}/khach-hang/dang-ky", [
    'ho_va_ten' => 'Khach Weak',
    'email' => $testEmail,
    'so_dien_thoai' => $testPhone,
    'password' => '123456',
]);
assertCheck($regWeak['http'] === 422, 'A4 Customer register rejects weak password 123456 (HTTP 422)');

$regCust = httpCall('POST', "{$baseUrl}/khach-hang/dang-ky", [
    'ho_va_ten' => 'Khach Test UC03',
    'email' => $testEmail,
    'so_dien_thoai' => $testPhone,
    'password' => 'KhachTest123',
]);
$custToken = $regCust['json']['token'] ?? null;
assertCheck(($regCust['http'] === 200 || $regCust['http'] === 201) && !empty($custToken), 'A4 Customer register accepts StrongPassword (KhachTest123)');
if ($custToken) {
    $custWeak = httpCall('POST', "{$baseUrl}/khach-hang/doi-mat-khau", [
        'mat_khau_cu' => 'KhachTest123',
        'mat_khau_moi' => 'weakpw1',
        'mat_khau_moi_confirmation' => 'weakpw1',
    ], $custToken);
    assertCheck($custWeak['http'] === 422, 'UC03 Customer rejects weak password (HTTP 422)');

    $custStrong = httpCall('POST', "{$baseUrl}/khach-hang/doi-mat-khau", [
        'mat_khau_cu' => 'KhachTest123',
        'mat_khau_moi' => 'KhachMoi99',
        'mat_khau_moi_confirmation' => 'KhachMoi99',
    ], $custToken);
    assertCheck($custStrong['http'] === 200 && !empty($custStrong['json']['status']), 'UC03 Customer accepts 8-char mixed password (HTTP 200)');
}
KhachHang::where('email', $testEmail)->delete();

// A4: Forgot-password reset StrongPassword
$resetWeak = httpCall('POST', "{$baseUrl}/dat-mat-khau-moi", [
    'hash_reset' => 'nonexistent-token',
    'password' => 'weak123',
    're_password' => 'weak123',
]);
assertCheck($resetWeak['http'] === 422, 'A4 Forgot-password reset rejects weak password (HTTP 422)');

    // A4: Employee store & public register StrongPassword
    $nvEmail = 'nv_strong_' . time() . '@coffeehub.local';
    $cleanupNvEmail = $nvEmail;
$nvWeak = httpCall('POST', "{$baseUrl}/admin/nhan-vien/store", [
    'ho_va_ten' => 'Nguyen Van Test',
    'email' => $nvEmail,
    'password' => '123456',
    'so_dien_thoai' => '0981234567',
    'tinh_trang' => 1,
    'id_chuc_vu' => 3,
], $masterToken);
assertCheck($nvWeak['http'] === 422, 'A4 Employee store rejects weak password (HTTP 422)');

$nvStrong = httpCall('POST', "{$baseUrl}/admin/nhan-vien/store", [
    'ho_va_ten' => 'Nguyen Van Test',
    'email' => $nvEmail,
    'password' => 'NvStrong123',
    'so_dien_thoai' => '0981234567',
    'tinh_trang' => 1,
    'id_chuc_vu' => 3,
], $masterToken);
assertCheck($nvStrong['http'] === 200 && !empty($nvStrong['json']['status']), 'A4 Employee store accepts StrongPassword');
NhanVien::where('email', $nvEmail)->forceDelete();

$pubNvWeak = httpCall('POST', "{$baseUrl}/admin/nhan-vien/dang-ky", [
    'ho_va_ten' => 'Nguyen Dang Ky',
    'email' => $nvEmail,
    'so_dien_thoai' => '0981234568',
    'password' => '123456',
    're_password' => '123456',
]);
assertCheck($pubNvWeak['http'] === 422, 'A4 Public NV register rejects weak password (HTTP 422)');

// ------------------------------------------------------------------
// MỤC 4: UC36 AiBaristaService tinh_trang = 1
// ------------------------------------------------------------------
echo "\n--- MỤC 4: UC36 AiBaristaService tinh_trang = 1 ---\n";

$recipe = CongThucMon::first();
$defaultPhanCongId = PhanCongCaLam::first()?->id ?? 1;
if ($recipe) {
    $prod = SanPham::find($recipe->id_san_pham);
    $beforeRes = httpCall('GET', "{$baseUrl}/ai/copilot/inventory-forecast", null, $masterToken);
    assertCheck($beforeRes['http'] === 200 && !empty($beforeRes['json']['status']), 'GET /ai/copilot/inventory-forecast baseline OK');

    $findIng = function (array $list, int $idNl): ?array {
        foreach ($list as $item) {
            if ((int) ($item['id_nguyen_lieu'] ?? 0) === $idNl) {
                return $item;
            }
        }
        return null;
    };
    $beforeIng = $findIng($beforeRes['json']['data']['details'] ?? [], (int) $recipe->id_nguyen_lieu);
    $beforeUsage = (float) ($beforeIng['du_bao_tieu_thu_3ngay'] ?? 0);

    $cancelOrder = HoaDon::create([
        'ma_hoa_don' => 'HD-TESTC-' . time(),
        'id_ban' => 1,
        'id_khach_hang' => 1,
        'id_phan_cong_ca_lam' => $defaultPhanCongId,
        'tong_tien' => 10000,
        'tinh_trang' => HoaDon::TRANG_THAI_DA_HUY,
    ]);
    ChiTietHoaDon::create([
        'id_hoa_don' => $cancelOrder->id,
        'id_san_pham' => $recipe->id_san_pham,
        'ten_san_pham' => $prod?->ten_san_pham ?? 'Test',
        'so_luong' => 10000,
        'don_gia' => 1,
        'thanh_tien' => 10000,
        'tinh_trang' => 0,
    ]);
    $afterCancelRes = httpCall('GET', "{$baseUrl}/ai/copilot/inventory-forecast", null, $masterToken);
    $afterCancelIng = $findIng($afterCancelRes['json']['data']['details'] ?? [], (int) $recipe->id_nguyen_lieu);
    $afterCancelUsage = (float) ($afterCancelIng['du_bao_tieu_thu_3ngay'] ?? 0);
    assertCheck(abs($afterCancelUsage - $beforeUsage) < 0.0001, "UC36 ignores cancelled order (tinh_trang=2): before={$beforeUsage}, afterCancel={$afterCancelUsage}");

    $paidOrder = HoaDon::create([
        'ma_hoa_don' => 'HD-TESTP-' . time(),
        'id_ban' => 1,
        'id_khach_hang' => 1,
        'id_phan_cong_ca_lam' => $defaultPhanCongId,
        'tong_tien' => 10000,
        'tinh_trang' => HoaDon::TRANG_THAI_DA_THANH_TOAN,
    ]);
    ChiTietHoaDon::create([
        'id_hoa_don' => $paidOrder->id,
        'id_san_pham' => $recipe->id_san_pham,
        'ten_san_pham' => $prod?->ten_san_pham ?? 'Test',
        'so_luong' => 10000,
        'don_gia' => 1,
        'thanh_tien' => 10000,
        'tinh_trang' => 1,
    ]);
    $afterPaidRes = httpCall('GET', "{$baseUrl}/ai/copilot/inventory-forecast", null, $masterToken);
    $afterPaidIng = $findIng($afterPaidRes['json']['data']['details'] ?? [], (int) $recipe->id_nguyen_lieu);
    $afterPaidUsage = (float) ($afterPaidIng['du_bao_tieu_thu_3ngay'] ?? 0);
    assertCheck($afterPaidUsage > $beforeUsage, "UC36 includes paid order (tinh_trang=1): before={$beforeUsage}, afterPaid={$afterPaidUsage}");

    ChiTietHoaDon::whereIn('id_hoa_don', [$cancelOrder->id, $paidOrder->id])->delete();
    HoaDon::whereIn('id', [$cancelOrder->id, $paidOrder->id])->forceDelete();
} else {
    assertCheck(false, 'CongThucMon recipe exists for UC36 test');
}

// ------------------------------------------------------------------
// MỤC 5 + A2: UC16 VietQR Reconciliation (chống cộng trùng + trả thiếu + trả đủ qua 2 GD)
// ------------------------------------------------------------------
echo "\n--- MỤC 5 + A2: UC16 VietQR Reconciliation ---\n";

$emptyBan = Ban::where('tinh_trang', 1)->whereNotIn('id', HoaDon::where('tinh_trang', 0)->pluck('id_ban')->toArray())->first()
    ?? Ban::whereNotIn('id', HoaDon::where('tinh_trang', 0)->pluck('id_ban')->toArray())->first();
$spTest = SanPham::where('tinh_trang', 1)->first();
    if ($emptyBan && $spTest) {
        $origBanStatus = $emptyBan->tinh_trang;
        $cleanupBanId = $emptyBan->id;
        $cleanupBanOrigStatus = $origBanStatus;
    $qrCreate = httpCall('POST', "{$baseUrl}/orders/qr-create", [
        'qr_token' => $emptyBan->qr_token,
        'phuong_thuc' => 'VIETQR',
        'items' => [
            ['id_san_pham' => $spTest->id, 'so_luong' => 1],
        ],
    ]);
        $orderId = $qrCreate['json']['order_id'] ?? null;
        $cleanupOrderId = $orderId;
        $maHd = $qrCreate['json']['ma_hoa_don'] ?? null;
    $tongTien = (float) ($qrCreate['json']['tong_tien'] ?? 0);
    assertCheck(($qrCreate['http'] === 200 || $qrCreate['http'] === 201) && $orderId && $maHd, 'UC16 POST /orders/qr-create creates pending VietQR order');

    if ($orderId) {
        $pendingBefore = httpCall('GET', "{$baseUrl}/pos/orders/pending", null, $thuNganToken);
        $foundBefore = null;
        foreach ($pendingBefore['json']['data'] ?? [] as $ord) {
            if ((int) $ord['id'] === (int) $orderId) {
                $foundBefore = $ord;
                break;
            }
        }
        assertCheck($foundBefore && $foundBefore['is_vietqr_paid'] === false, 'UC16 /pos/orders/pending shows is_vietqr_paid=false before transfer');

        // 1. Trả thiếu tiền -> không chuyển tinh_trang và KHÔNG xuống bếp
        $bankCode = str_replace('-', '', $maHd);
        $partialAmount = max(1, (int) floor($tongTien / 2));
        $refPartial = 'TESTREF_PARTIAL_' . time();
        $cleanupRefs[] = $refPartial;
        $r1 = GiaoDichController::reconcileTransaction([
            'refNo' => $refPartial,
            'creditAmount' => $partialAmount,
            'description' => "SEVQR {$bankCode} THANH TOAN",
        ]);
        $orderAfterPartial = HoaDon::find($orderId);
        $itemsAfterPartial = ChiTietHoaDon::where('id_hoa_don', $orderId)->pluck('tinh_trang')->toArray();
        assertCheck(
            $r1['created'] && !$r1['matched_paid']
            && (int) ($r1['giao_dich']->id_hoa_don ?? 0) === (int) $orderId
            && (int) ($orderAfterPartial->tinh_trang ?? -1) === 0
            && !in_array(1, $itemsAfterPartial, true),
            'A2 partial transfer keeps HoaDon tinh_trang=0 and items NOT sent to KDS (tinh_trang=0)'
        );

        // 2. Xử lý lại CÙNG 1 refNo -> phải không cộng trùng
        $r1Dup = GiaoDichController::reconcileTransaction([
            'refNo' => $refPartial,
            'creditAmount' => $partialAmount,
            'description' => "SEVQR {$bankCode} THANH TOAN",
        ]);
        $refCount = GiaoDich::where('refNo', $refPartial)->count();
        $sumAfterDup = (float) GiaoDich::where('id_hoa_don', $orderId)->sum('creditAmount');
        assertCheck(
            $r1Dup['created'] === false && $refCount === 1 && abs($sumAfterDup - $partialAmount) < 0.01,
            "A2 duplicate refNo is blocked cleanly (count={$refCount}, sum={$sumAfterDup})"
        );

        // 2b. Giao dịch thiếu/rỗng refNo -> bỏ qua không insert
        $rEmpty = GiaoDichController::reconcileTransaction([
            'refNo' => '',
            'creditAmount' => 50000,
            'description' => "MBBANK {$maHd}",
        ]);
        assertCheck(
            $rEmpty['created'] === false && $rEmpty['giao_dich'] === null,
            'A2 empty refNo is ignored without inserting'
        );

        // 3. Trả phần còn thiếu bằng giao dịch THỨ 2 -> tổng >= tong_tien -> chuyển tinh_trang=1 & xuống bếp
        $remainingAmount = (int) ceil($tongTien - $partialAmount);
        $refSecond = 'TESTREF_SECOND_' . time();
        $cleanupRefs[] = $refSecond;
        $r2 = GiaoDichController::reconcileTransaction([
            'refNo' => $refSecond,
            'creditAmount' => $remainingAmount,
            'description' => "MBBANK {$maHd} OK",
        ]);
        $reloadedOrder = HoaDon::find($orderId);
        $itemsAfterFull = ChiTietHoaDon::where('id_hoa_don', $orderId)->pluck('tinh_trang')->toArray();
        assertCheck(
            $r2['created'] && $r2['matched_paid']
            && (int) ($r2['giao_dich']->id_hoa_don ?? 0) === (int) $orderId
            && (int) ($reloadedOrder->tinh_trang ?? -1) === 1
            && (int) ($reloadedOrder->phuong_thuc_thanh_toan ?? -1) === 2
            && !in_array(0, $itemsAfterFull, true),
            'A2 second transaction completes payment -> HoaDon tinh_trang=1 and KDS items=1'
        );

        $reloadedOrder->update(['tinh_trang' => 0]);
        $pendingMatched = httpCall('GET', "{$baseUrl}/pos/orders/pending", null, $thuNganToken);
        $foundMatched = null;
        foreach ($pendingMatched['json']['data'] ?? [] as $ord) {
            if ((int) $ord['id'] === (int) $orderId) {
                $foundMatched = $ord;
                break;
            }
        }
        assertCheck($foundMatched && $foundMatched['is_vietqr_paid'] === true, 'UC16 /pos/orders/pending computes is_vietqr_paid=true from giao_diches.id_hoa_don');

        GiaoDich::whereIn('refNo', [$refPartial, $refSecond])->delete();
        ChiTietHoaDon::where('id_hoa_don', $orderId)->delete();
        HoaDon::where('id', $orderId)->forceDelete();
        Ban::where('id', $emptyBan->id)->update(['tinh_trang' => $origBanStatus]);
    }
} else {
    assertCheck(false, 'Empty Ban and SanPham available for UC16 test');
}
} finally {
    if ($origThuNganPwHash) {
        NhanVien::where('email', 'thungan@gmail.com')->update([
            'password'          => $origThuNganPwHash,
            'so_lan_sai'        => 0,
            'bi_khoa_dang_nhap' => 0,
            'khoa_den_luc'      => null,
        ]);
    }
    if ($origBan1Status !== null) {
        Ban::where('id', 1)->update(['tinh_trang' => $origBan1Status]);
    }
    if ($cleanupCustEmail) {
        KhachHang::where('email', $cleanupCustEmail)->delete();
    }
    if ($cleanupNvEmail) {
        NhanVien::where('email', $cleanupNvEmail)->forceDelete();
    }
    if (!empty($cleanupRefs)) {
        GiaoDich::whereIn('refNo', $cleanupRefs)->delete();
    }
    if ($cleanupOrderId) {
        ChiTietHoaDon::where('id_hoa_don', $cleanupOrderId)->delete();
        HoaDon::where('id', $cleanupOrderId)->forceDelete();
    }
    if ($cleanupBanId !== null && $cleanupBanOrigStatus !== null) {
        Ban::where('id', $cleanupBanId)->update(['tinh_trang' => $cleanupBanOrigStatus]);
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

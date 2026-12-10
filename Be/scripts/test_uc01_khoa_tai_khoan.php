<?php

/**
 * Script kiểm thử UC01: Khóa đăng nhập sau 5 lần sai (Nhân viên non-master, Master 15p, Khách hàng 15p) & Mở khóa 137.
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc01_khoa_tai_khoan.php
 *
 * Tài khoản yêu cầu:
 *   - thungan@gmail.com     / 123456 (Thu ngân, không có quyền 137)
 *   - hung.nguyen@gmail.com / 123456 (Admin thường, có quyền 137)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ChucVu;
use App\Models\KhachHang;
use App\Models\NhanVien;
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

echo "=== KIỂM THỬ UC01 KHÓA ĐĂNG NHẬP SAU 5 LẦN SAI ===\n";

$login = function (string $email, string $pw) use ($baseUrl) {
    [$c, $d] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $email, 'password' => $pw]);
    return ($c === 200 && !empty($d['token'])) ? $d['token'] : null;
};

$tokenThuNgan = $login('thungan@gmail.com', '123456');
$tokenAdmin   = $login('hung.nguyen@gmail.com', '123456');

$truongCaRole = ChucVu::where('slug_chuc_vu', 'truong-ca')->first();
$truongCaUser = $truongCaRole ? NhanVien::where('id_chuc_vu', $truongCaRole->id)->where('tinh_trang', 1)->first() : null;
$tokenTruongCa = $truongCaUser ? $login($truongCaUser->email, '123456') : null;
$thuNganRoleId = ChucVu::where('slug_chuc_vu', 'thu-ngan')->value('id') ?? 6;

check(!empty($tokenThuNgan) && !empty($tokenAdmin), 'Login Thu ngan & Admin OK');

$createdNvIds = [];
$createdKhIds = [];

try {
    $ts = time();

    // 1. Tạo NV non-master test (tinh_trang=1)
    $nvPass = 'StrongPass1';
    $nvStaff = NhanVien::create([
        'ho_va_ten'     => 'UC01 Staff Test',
        'email'         => "uc01_staff_{$ts}@coffeehub.local",
        'password'      => Hash::make($nvPass),
        'so_dien_thoai' => '0981000111',
        'tinh_trang'    => 1,
        'id_chuc_vu'    => $thuNganRoleId,
        'is_master'     => 0,
    ]);
    $createdNvIds[] = $nvStaff->id;

    // Kiểm tra đăng nhập đúng trước 4 lần sai -> reset so_lan_sai
    httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => 'WrongPass1']);
    httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => 'WrongPass2']);
    $nvStaff->refresh();
    check((int) $nvStaff->so_lan_sai === 2, '1a. Sai 2 lần -> so_lan_sai = 2');

    [$cResetOk, $dResetOk] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => $nvPass]);
    $nvStaff->refresh();
    check($cResetOk === 200 && !empty($dResetOk['token']) && (int) $nvStaff->so_lan_sai === 0, '1b. Đăng nhập đúng reset bộ đếm về 0');
    $existingNvToken = $dResetOk['token'];

    // Thông báo lỗi không lộ email tồn tại hay không
    [, $dBadReal] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => 'WrongPass1']);
    [, $dBadFake] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => "no_such_{$ts}@coffeehub.local", 'password' => 'WrongPass1']);
    check(($dBadReal['message'] ?? '') === ($dBadFake['message'] ?? 'X'), '1c. Sai mật khẩu email thật và email không tồn tại trả thông báo giống nhau');

    // Thêm 4 lần sai nữa -> tổng 5 lần -> khóa cứng bi_khoa_dang_nhap=1 & xóa token
    for ($i = 2; $i <= 5; $i++) {
        [$cTry, $dTry] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => 'WrongPass9']);
    }
    $nvStaff->refresh();
    check($nvStaff->bi_khoa_dang_nhap === true && str_contains($dTry['message'] ?? '', 'liên hệ quản lý'), '1d. Lần sai thứ 5 khóa bi_khoa_dang_nhap=1 và báo liên hệ quản lý');

    // Lần 6 dùng MẬT KHẨU ĐÚNG vẫn bị chặn 403
    [$c6Right, $d6Right] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => $nvPass]);
    check($c6Right === 403 && empty($d6Right['token']), '1e. Lần thứ 6 dùng đúng mật khẩu vẫn bị chặn (403)');

    // Token đang giữ cũng bị từ chối (vì đã xóa token khi khóa)
    [$cOldTok, $dOldTok] = httpReq('GET', $baseUrl . '/admin/ban/get-data', null, $existingNvToken);
    check(
        $cOldTok === 403 || (($dOldTok['status'] ?? 1) === 0 && !isset($dOldTok['data'])),
        '1f. Token cũ của NV bị khóa bị middleware từ chối (đã thu hồi token)',
        json_encode($dOldTok)
    );

    // 2. Mở khóa: Thu ngân bị chặn, Trưởng ca / Admin mở khóa thành công
    [$cUnlockDeny, $dUnlockDeny] = httpReq('POST', $baseUrl . '/admin/nhan-vien/mo-khoa', ['id' => $nvStaff->id], $tokenThuNgan);
    check(
        in_array($cUnlockDeny, [401, 403], true) || (($dUnlockDeny['status'] ?? 1) === 0 && str_contains($dUnlockDeny['message'] ?? '', 'quyền')),
        '2a. Thu ngân gọi mở khóa bị chặn bởi middleware 137'
    );

    $managerToken = $tokenTruongCa ?: $tokenAdmin;
    $managerLabel = $tokenTruongCa ? 'Trưởng ca' : 'Admin';
    [$cUnlockOk, $dUnlockOk] = httpReq('POST', $baseUrl . '/admin/nhan-vien/mo-khoa', ['id' => $nvStaff->id], $managerToken);
    $nvStaff->refresh();
    check($cUnlockOk === 200 && ($dUnlockOk['status'] ?? 0) === 1 && $nvStaff->bi_khoa_dang_nhap === false, "2b. {$managerLabel} mở khóa đăng nhập thành công");

    [$cAfterUnlock, $dAfterUnlock] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvStaff->email, 'password' => $nvPass]);
    check($cAfterUnlock === 200 && !empty($dAfterUnlock['token']), '2c. Sau khi mở khóa nhân viên đăng nhập lại được');

    // 3. Nhân viên nghỉ việc (tinh_trang=0) bị khóa đăng nhập -> mở khóa xong VẪN KHÔNG đăng nhập được!
    $nvOff = NhanVien::create([
        'ho_va_ten'          => 'UC01 Nghi Viec',
        'email'              => "uc01_off_{$ts}@coffeehub.local",
        'password'           => Hash::make($nvPass),
        'so_dien_thoai'      => '0981000222',
        'tinh_trang'         => 0,
        'bi_khoa_dang_nhap'  => true,
        'so_lan_sai'         => 5,
        'id_chuc_vu'         => $thuNganRoleId,
        'is_master'          => 0,
    ]);
    $createdNvIds[] = $nvOff->id;
    [$cUnlockOff, ] = httpReq('POST', $baseUrl . '/admin/nhan-vien/mo-khoa', ['id' => $nvOff->id], $managerToken);
    $nvOff->refresh();
    check($cUnlockOff === 200 && (int) $nvOff->tinh_trang === 0 && $nvOff->bi_khoa_dang_nhap === false, '3a. Mở khóa giữ nguyên tinh_trang=0 (không bật lại tài khoản nghỉ việc)');

    [$cLoginOff, $dLoginOff] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvOff->email, 'password' => $nvPass]);
    check($cLoginOff === 403 && empty($dLoginOff['token']), '3b. Nhân viên tinh_trang=0 mở khóa xong vẫn không đăng nhập được');

    // 4. Master Admin (is_master=1) sai 5 lần -> chỉ khóa tạm 15 phút (khoa_den_luc), KHÔNG bi_khoa_dang_nhap=1
    $nvMaster = NhanVien::create([
        'ho_va_ten'     => 'UC01 Master Temp',
        'email'         => "uc01_master_{$ts}@coffeehub.local",
        'password'      => Hash::make($nvPass),
        'so_dien_thoai' => '0981000333',
        'tinh_trang'    => 1,
        'id_chuc_vu'    => 1,
    ]);
    $nvMaster->is_master = 1;
    $nvMaster->save();
    $createdNvIds[] = $nvMaster->id;

    for ($i = 1; $i <= 5; $i++) {
        [$cM, $dM] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvMaster->email, 'password' => 'WrongMaster1']);
    }
    $nvMaster->refresh();
    check(
        $nvMaster->bi_khoa_dang_nhap === false && $nvMaster->khoa_den_luc !== null && str_contains($dM['message'] ?? '', '15 phút'),
        '4a. Master sai 5 lần khóa tạm 15 phút bằng khoa_den_luc (bi_khoa_dang_nhap=false)'
    );

    [$cM6, $dM6] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvMaster->email, 'password' => $nvPass]);
    check($cM6 === 403 && str_contains($dM6['message'] ?? '', 'phút'), '4b. Lần 6 của Master trong thời gian khóa bị chặn và báo còn bao nhiêu phút');

    // Mô phỏng hết hạn 15 phút -> tự mở khóa
    $nvMaster->update(['khoa_den_luc' => now()->subMinute()]);
    [$cMExpired, $dMExpired] = httpReq('POST', $baseUrl . '/admin/nhan-vien/login', ['email' => $nvMaster->email, 'password' => $nvPass]);
    check($cMExpired === 200 && !empty($dMExpired['token']), '4c. Master hết hạn 15 phút tự mở khóa đăng nhập lại OK');

    // 5. Khách hàng sai 5 lần -> khóa tạm 15 phút, tự hết hạn
    $khPass = 'KhachPass1';
    $kh = KhachHang::create([
        'ho_va_ten'     => 'UC01 Khach Test',
        'so_dien_thoai' => '0982' . substr((string) $ts, -6),
        'email'         => "uc01_kh_{$ts}@coffeehub.local",
        'password'      => Hash::make($khPass),
        'tinh_trang'    => 1,
    ]);
    $createdKhIds[] = $kh->id;

    for ($i = 1; $i <= 5; $i++) {
        [$cK, $dK] = httpReq('POST', $baseUrl . '/khach-hang/dang-nhap', ['so_dien_thoai' => $kh->so_dien_thoai, 'password' => 'WrongKh1']);
    }
    $kh->refresh();
    check($kh->khoa_den_luc !== null && str_contains($dK['message'] ?? '', '15 phút'), '5a. Khách hàng sai 5 lần khóa tạm 15 phút');

    [$cK6, $dK6] = httpReq('POST', $baseUrl . '/khach-hang/dang-nhap', ['so_dien_thoai' => $kh->so_dien_thoai, 'password' => $khPass]);
    check($cK6 === 403 && str_contains($dK6['message'] ?? '', 'phút'), '5b. Lần 6 đúng mật khẩu của khách vẫn bị chặn & báo còn bao lâu');

    $kh->update(['khoa_den_luc' => now()->subMinute()]);
    [$cKExpired, $dKExpired] = httpReq('POST', $baseUrl . '/khach-hang/dang-nhap', ['so_dien_thoai' => $kh->so_dien_thoai, 'password' => $khPass]);
    check($cKExpired === 200 && !empty($dKExpired['token']), '5c. Khách hàng hết hạn 15 phút tự mở khóa đăng nhập lại OK');
} finally {
    foreach ($createdNvIds as $id) {
        $nv = NhanVien::withTrashed()->find($id);
        if ($nv) {
            $nv->tokens()->delete();
            $nv->forceDelete();
        }
    }
    foreach ($createdKhIds as $id) {
        $kh = KhachHang::withTrashed()->find($id);
        if ($kh) {
            $kh->tokens()->delete();
            $kh->forceDelete();
        }
    }
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}

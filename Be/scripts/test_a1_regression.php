<?php

/**
 * Script kiểm thử hồi quy HTTP thật qua checkLoginMiddleWare (A1).
 * Bao phủ 10 nhóm route cũ: bàn, khu vực, món, danh mục, voucher, hóa đơn, nhân viên, chức vụ/phân quyền, thống kê, nhập kho,
 * cộng thêm kiểm tra tài khoản is_master = 1 vào mọi route và variadic checkLogin nhiều mã.
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_a1_regression.php
 *
 * Tài khoản yêu cầu:
 *   - cuong.ho@gmail.com / 123456 (is_master = 1)
 *   - hung.nguyen@gmail.com / 123456 (Admin thường, is_master = 0)
 *   - thungan@gmail.com / 123456 (Thu ngân, is_master = 0)
 *   - thukho@gmail.com / 123456 (Thủ kho, is_master = 0)
 *   - baove@gmail.com / 123456 (Bảo vệ, is_master = 0)
 *   - Thêm 1 tài khoản Trưởng ca (id_chuc_vu = 2, is_master = 0) tạm thời trong lúc test rồi dọn sạch ở cuối.
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ChucVu;
use App\Models\NhanVien;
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
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'http' => $status,
        'raw'  => $raw,
        'json' => $raw ? json_decode($raw, true) : null,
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

function loginToken(string $baseUrl, string $email, string $password = '123456'): ?string
{
    $res = httpCall('POST', "{$baseUrl}/admin/nhan-vien/login", [
        'email'    => $email,
        'password' => $password,
    ]);
    return (!empty($res['json']['status']) && !empty($res['json']['token'])) ? $res['json']['token'] : null;
}

function isDenied(array $res): bool
{
    $msg = mb_strtolower($res['json']['message'] ?? '');
    return empty($res['json']['status']) && (str_contains($msg, 'quyền') || str_contains($msg, 'đăng nhập'));
}

echo "=== KIỂM THỬ HỒI QUY MIDDLEWARE VARIADIC (A1) ===\n";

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

// Tạo tạm 1 tài khoản Trưởng ca (non-master) nếu DB chưa có sẵn để test đủ các nhóm quyền cũ (nhân viên, thống kê)
$truongCaRoleId = ChucVu::where('slug_chuc_vu', 'truong-ca')->value('id') ?? 2;
$tempTcEmail = 'temp_truongca_a1@coffeehub.local';
NhanVien::where('email', $tempTcEmail)->forceDelete();
$tempTc = null;
try {
    $tempTc = NhanVien::create([
        'ho_va_ten'     => 'Trưởng Ca Test A1',
        'email'         => $tempTcEmail,
        'password'      => Hash::make('123456'),
        'so_dien_thoai' => '0989998877',
        'tinh_trang'    => 1,
        'id_chuc_vu'    => $truongCaRoleId,
        'is_master'     => 0,
    ]);

$tokens = [
    'master'    => loginToken($baseUrl, 'cuong.ho@gmail.com'),
    'admin'     => loginToken($baseUrl, 'hung.nguyen@gmail.com'),
    'truong_ca' => loginToken($baseUrl, $tempTcEmail),
    'thu_ngan'  => loginToken($baseUrl, 'thungan@gmail.com'),
    'thu_kho'   => loginToken($baseUrl, 'thukho@gmail.com'),
    'bao_ve'    => loginToken($baseUrl, 'baove@gmail.com'),
];

foreach ($tokens as $role => $tok) {
    assertCheck(!empty($tok), "Login token ready for role={$role}");
}

// Danh sách 10 nhóm route cũ: [tên nhóm, method, path, body, role được phép, role bị chặn]
$groups = [
    ['1. Bàn (71)',              'GET',  '/admin/ban/get-data',                           null,             'thu_ngan',  'thu_kho'],
    ['2. Khu vực bàn (67)',      'GET',  '/admin/khu-vuc-ban/get-data',                   null,             'thu_ngan',  'thu_kho'],
    ['3. Món / Sản phẩm (58)',   'GET',  '/admin/san-pham/get-data',                      null,             'thu_ngan',  'bao_ve'],
    ['4. Danh mục (53)',         'GET',  '/admin/danh-muc/get-data',                      null,             'thu_ngan',  'thu_kho'],
    ['5. Voucher (81)',          'GET',  '/admin/voucher/get-data',                       null,             'thu_ngan',  'thu_kho'],
    ['6. Hóa đơn (85)',          'GET',  '/admin/hoa-don/get-data',                       null,             'thu_ngan',  'thu_kho'],
    ['7. Nhân viên (15)',        'GET',  '/admin/nhan-vien/get-data',                     null,             'truong_ca', 'thu_ngan'],
    ['8a. Chức vụ (7)',          'GET',  '/admin/chuc-vu/get-data',                       null,             'admin',     'thu_ngan'],
    ['8b. Phân quyền (5)',       'POST', '/admin/chi-tiet-phan-quyen/danh-sach-da-cap',   ['id_quyen' => 6],'admin',     'thu_ngan'],
    ['9a. Thống kê KPI (127)',   'GET',  '/admin/thong-ke/kpi-dashboard',                 null,             'truong_ca', 'bao_ve'],
    ['9b. Thống kê 7 ngày (104)','GET',  '/admin/thong-ke/doanh-thu-7-ngay',              null,             'truong_ca', 'bao_ve'],
    ['10. Nhập kho (46)',        'GET',  '/admin/phieu-nhap-kho/get-data',                null,             'thu_kho',   'thu_ngan'],
];

echo "\n--- Kiểm thử 10 nhóm route cũ (có quyền / không quyền / is_master=1) ---\n";
foreach ($groups as [$label, $method, $path, $body, $allowRole, $denyRole]) {
    // 1. Authorized non-master token -> HTTP 200 (not denied by checkLogin)
    $resAllow = httpCall($method, $baseUrl . $path, $body, $tokens[$allowRole]);
    assertCheck(
        $resAllow['http'] === 200 && !isDenied($resAllow),
        "{$label}: {$allowRole} (non-master) allowed -> HTTP {$resAllow['http']}",
        json_encode($resAllow['json'])
    );

    // 2. Unauthorized non-master token -> blocked by checkLogin
    $resDeny = httpCall($method, $baseUrl . $path, $body, $tokens[$denyRole]);
    assertCheck(
        isDenied($resDeny),
        "{$label}: {$denyRole} DENIED",
        json_encode($resDeny['json'])
    );

    // 3. Master Admin (is_master=1) -> always HTTP 200
    $resMaster = httpCall($method, $baseUrl . $path, $body, $tokens['master']);
    assertCheck(
        $resMaster['http'] === 200 && !isDenied($resMaster),
        "{$label}: master (is_master=1) allowed -> HTTP {$resMaster['http']}",
        json_encode($resMaster['json'])
    );
}

// Kiểm tra thêm route multi-ID checkLogin với Bảo vệ (chỉ có 126, không có 41; không có 129, 130) + Master vào cả UC35/Phiên ca/Xuất kho
echo "\n--- Kiểm tra multi-ID variadic & master trên Đợt 1 ---\n";

$bvLichTuan = httpCall('POST', "{$baseUrl}/admin/phan-cong-ca-lam/lich-tuan", ['tu_ngay' => '2026-12-07', 'den_ngay' => '2026-12-13'], $tokens['bao_ve']);
assertCheck($bvLichTuan['http'] === 200 && !isDenied($bvLichTuan), 'Variadic checkLogin:41,126 allows bao_ve (only holds 126)');

$bvPhienCa = httpCall('GET', "{$baseUrl}/admin/phien-ca/ca-hien-tai", null, $tokens['bao_ve']);
assertCheck(isDenied($bvPhienCa), 'Variadic checkLogin:129,130 denies bao_ve (holds neither)');

foreach ([
    ['GET', '/admin/ca-lam-viec/get-data'],
    ['GET', '/admin/phien-ca/ca-hien-tai'],
    ['GET', '/admin/phieu-xuat-kho/get-data'],
] as [$m, $p]) {
    $rm = httpCall($m, $baseUrl . $p, null, $tokens['master']);
    assertCheck($rm['http'] === 200 && !isDenied($rm), "Master (is_master=1) allowed {$m} {$p}");
}

} finally {
    // Dọn tài khoản tạm
    if ($tempTc) {
        $tempTc->tokens()->delete();
        $tempTc->forceDelete();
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

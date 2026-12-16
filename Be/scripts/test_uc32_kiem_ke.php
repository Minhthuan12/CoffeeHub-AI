<?php

/**
 * Script kiểm thử UC32 Kiểm kê kho qua HTTP thật + Sanctum middleware & phân quyền đúng vai trò.
 *
 * Cách chạy:
 *   1. Bật Laravel server ở cổng 8000: php artisan serve --host=127.0.0.1 --port=8000
 *   2. Chạy script:                    php scripts/test_uc32_kiem_ke.php
 *
 * Tài khoản yêu cầu:
 *   - thukho@gmail.com / 123456 (Thủ kho, is_master = 0, quyền 132,133,135)
 *   - thungan@gmail.com / 123456 (Thu ngân, is_master = 0, không có 132..135)
 *   - hung.nguyen@gmail.com / 123456 (Admin thường, is_master = 0, quyền 132..135)
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ChiTietKiemKe;
use App\Models\KiemKe;
use App\Models\LichSuTonKho;
use App\Models\NguyenLieu;
use App\Models\NhaCungCap;
use App\Models\NhanVien;
use Illuminate\Support\Facades\DB;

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

echo "=== KIỂM THỬ UC32 KIỂM KÊ KHO QUA HTTP MIDDLEWARE ===\n";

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

// Snapshot original NguyenLieu stock BEFORE tests so we restore identically at cleanup
$originalStocks = NguyenLieu::pluck('so_luong_ton', 'id')->toArray();
$createdPhieuIds = [];
$tempNlZeroId = null;

// Clean any leftover open kiem_ke before test
$existingOpen = KiemKe::whereIn('tinh_trang', [0, 1])->pluck('id')->toArray();
try {
    if (!empty($existingOpen)) {
        KiemKe::whereIn('id', $existingOpen)->update(['tinh_trang' => 3]);
    }

$tkAcc = NhanVien::where('email', 'thukho@gmail.com')->first();
$tnAcc = NhanVien::where('email', 'thungan@gmail.com')->first();
$qlAcc = NhanVien::where('email', 'hung.nguyen@gmail.com')->first();

assertCheck($tkAcc && (int) $tkAcc->is_master === 0, 'thukho@gmail.com is non-master');
assertCheck($tnAcc && (int) $tnAcc->is_master === 0, 'thungan@gmail.com is non-master');
assertCheck($qlAcc && (int) $qlAcc->is_master === 0, 'hung.nguyen@gmail.com (QL) is non-master');

$tkToken = loginToken($baseUrl, 'thukho@gmail.com');
$tnToken = loginToken($baseUrl, 'thungan@gmail.com');
$qlToken = loginToken($baseUrl, 'hung.nguyen@gmail.com');

assertCheck(!empty($tkToken) && !empty($tnToken) && !empty($qlToken), 'All 3 non-master tokens acquired');

// ------------------------------------------------------------------
// 2. Thu ngân bị chặn mọi route UC32
// ------------------------------------------------------------------
echo "\n--- Ca 2: Thu ngân bị chặn mọi endpoint UC32 ---\n";
foreach ([
    ['GET',  '/admin/kiem-ke-kho/get-data',   null],
    ['POST', '/admin/kiem-ke-kho/store',      ['tieu_de' => 'TN Hack']],
    ['POST', '/admin/kiem-ke-kho/duyet-phieu',['id' => 1]],
] as [$m, $p, $b]) {
    $r = httpCall($m, $baseUrl . $p, $b, $tnToken);
    assertCheck(empty($r['json']['status']) && str_contains($r['json']['message'] ?? '', 'quyền'), "Thu ngan DENIED {$m} {$p}");
}

// ------------------------------------------------------------------
// 1 & 3. Thủ kho tạo, chặn phiếu #2, chặn thiếu dòng, chặn >5% thiếu giải trình, gửi duyệt, bị chặn duyệt; QL từ chối -> gửi lại -> duyệt
// ------------------------------------------------------------------
echo "\n--- Ca 1 & 3: Thủ kho tạo/gửi duyệt & Quản lý từ chối/duyệt ---\n";

$create1 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/store", [
    'tieu_de' => 'Kiểm kê Test Ca 1',
    'ghi_chu' => 'Test UC32',
], $tkToken);
$p1Id = $create1['json']['data']['id'] ?? null;
assertCheck($create1['http'] === 200 && !empty($create1['json']['status']) && $p1Id, '1a. Thu kho tạo phiếu Nháp thành công', json_encode($create1['json']));
if ($p1Id) {
    $createdPhieuIds[] = $p1Id;
}

$create2Fail = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/store", ['tieu_de' => 'Phiếu trùng'], $tkToken);
assertCheck($create2Fail['http'] === 422 && empty($create2Fail['json']['status']), '1b. Không cho tạo phiếu thứ 2 khi đang có phiếu Nháp (422)', json_encode($create2Fail['json']));

$sendMissing = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", ['id' => $p1Id], $tkToken);
assertCheck($sendMissing['http'] === 422 && !empty($sendMissing['json']['missing']), '1c. Gửi duyệt khi còn dòng NULL bị chặn 422 kèm tên nguyên liệu', json_encode($sendMissing['json']));

$ct1Res = httpCall('GET', "{$baseUrl}/admin/kiem-ke-kho/chi-tiet/{$p1Id}", null, $tkToken);
$rows1 = $ct1Res['json']['chi_tiets'] ?? [];
assertCheck(!empty($rows1), '1c-pre. Lấy danh sách dòng kiểm kê thành công');

// Find first ingredient with ton_he_thong > 0 for >5% loss test
$lossTargetIdx = null;
foreach ($rows1 as $idx => $row) {
    if ((float) $row['ton_he_thong'] >= 1) {
        $lossTargetIdx = $idx;
        break;
    }
}

$itemsNoExplain = [];
foreach ($rows1 as $idx => $row) {
    $act = (float) $row['ton_he_thong'];
    if ($idx === $lossTargetIdx) {
        $act = round($act * 0.8, 3); // 20% hao hụt (> 5%)
    }
    $itemsNoExplain[] = [
        'id'          => $row['id'],
        'ton_thuc_te' => $act,
        'giai_trinh'  => '',
    ];
}

$sendNoExplain = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", [
    'id'    => $p1Id,
    'items' => $itemsNoExplain,
], $tkToken);
assertCheck($sendNoExplain['http'] === 422 && !empty($sendNoExplain['json']['need_explanation']), '1d. Hao hụt > 5% thiếu giải trình bị chặn 422 kèm tên NL', json_encode($sendNoExplain['json']));

// Add explanation for that line and submit
$itemsWithExplain = $itemsNoExplain;
if ($lossTargetIdx !== null) {
    $itemsWithExplain[$lossTargetIdx]['giai_trinh'] = 'Đổ vỡ trong lúc pha chế thử nghiệm';
}
$sendOk = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", [
    'id'    => $p1Id,
    'items' => $itemsWithExplain,
], $tkToken);
assertCheck($sendOk['http'] === 200 && !empty($sendOk['json']['status']), '1e. Thủ kho gửi duyệt thành công khi đủ số liệu & giải trình', json_encode($sendOk['json']));

$tkApproveDeny = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/duyet-phieu", ['id' => $p1Id], $tkToken);
assertCheck(empty($tkApproveDeny['json']['status']) && str_contains($tkApproveDeny['json']['message'] ?? '', 'quyền'), '1f. Thủ kho tự gọi duyet-phieu bị middleware checkLogin:134 chặn');

// Ca 3: Quản lý từ chối -> về Nháp -> Thủ kho gửi lại -> Quản lý duyệt OK
$rejectNoReason = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/tu-choi", ['id' => $p1Id, 'ly_do_tu_choi' => ''], $qlToken);
assertCheck($rejectNoReason['http'] === 422, '3a. Từ chối thiếu lý do bị chặn 422');

$rejectOk = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/tu-choi", [
    'id'            => $p1Id,
    'ly_do_tu_choi' => 'Vui lòng cân lại cà phê hạt cho chính xác',
], $qlToken);
$afterReject = KiemKe::find($p1Id);
assertCheck($rejectOk['http'] === 200 && !empty($rejectOk['json']['status']) && $afterReject->tinh_trang === 0, '3b. Quản lý từ chối -> phiếu về trạng thái Nháp (0)');

$resubmit = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", ['id' => $p1Id], $tkToken);
assertCheck($resubmit['http'] === 200 && !empty($resubmit['json']['status']), '3c. Thủ kho gửi duyệt lại sau khi bị từ chối thành công');

$qlApprove1 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/duyet-phieu", ['id' => $p1Id], $qlToken);
assertCheck($qlApprove1['http'] === 200 && !empty($qlApprove1['json']['status']) && KiemKe::find($p1Id)->tinh_trang === 2, '3d. Quản lý duyệt phiếu thành công (tinh_trang = 2)', json_encode($qlApprove1['json']));

// Restore stocks before Ca 4
foreach ($originalStocks as $nlId => $qty) {
    NguyenLieu::where('id', $nlId)->update(['so_luong_ton' => $qty]);
}

// ------------------------------------------------------------------
// 4, 5, 7: Công thức (a) + kẹp về 0 + ton_he_thong = 0 + lich_su_ton_khos
// ------------------------------------------------------------------
echo "\n--- Ca 4, 5, 7: Công thức (a), kẹp về 0, ton_he_thong = 0 & lich_su_ton_khos ---\n";

$nccId = NhaCungCap::first()?->id ?? 1;
$nlZero = NguyenLieu::create([
    'ten_nguyen_lieu' => 'NL Test Zero Ton',
    'don_vi_tinh'     => 'kg',
    'so_luong_ton'    => 0,
    'muc_canh_bao'    => 1,
    'gia_nhap'        => 10000,
    'tinh_trang'      => 1,
    'id_nha_cung_cap' => $nccId,
]);
$tempNlZeroId = $nlZero->id;

// Ensure 2 active materials have high enough stock for Ca 4
$nlA = NguyenLieu::where('tinh_trang', 1)->where('id', '!=', $tempNlZeroId)->where('so_luong_ton', '>=', 10)->first();
$nlB = NguyenLieu::where('tinh_trang', 1)->where('id', '!=', $tempNlZeroId)->where('id', '!=', $nlA?->id)->where('so_luong_ton', '>=', 5)->first();
$nlC = NguyenLieu::where('tinh_trang', 1)->whereNotIn('id', array_filter([$tempNlZeroId, $nlA?->id, $nlB?->id]))->first();

$create4 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/store", ['tieu_de' => 'Kiểm kê Công Thức (a)'], $tkToken);
$p4Id = $create4['json']['data']['id'] ?? null;
if ($p4Id) {
    $createdPhieuIds[] = $p4Id;
}
assertCheck(!empty($p4Id), '4-pre. Tạo phiếu kiểm kê kiểm công thức (a)');

$ct4Res = httpCall('GET', "{$baseUrl}/admin/kiem-ke-kho/chi-tiet/{$p4Id}", null, $tkToken);
$rows4 = $ct4Res['json']['chi_tiets'] ?? [];

$snapshotA = (float) $nlA->so_luong_ton;
$snapshotB = (float) $nlB->so_luong_ton;

// Simulate POS/BOM stock sale BEFORE approval:
// NL A drops by 2.000 (so live = snapshotA - 2.000)
// NL B drops down to 0.500 so adding delta = -2.000 goes negative -> clamped to 0!
$liveA = round($snapshotA - 2.0, 3);
$liveB = 0.5;
NguyenLieu::where('id', $nlA->id)->update(['so_luong_ton' => $liveA]);
NguyenLieu::where('id', $nlB->id)->update(['so_luong_ton' => $liveB]);

// Check chi-tiet returns live ton_hien_tai & khac_snapshot flag
$ct4CheckLive = httpCall('GET', "{$baseUrl}/admin/kiem-ke-kho/chi-tiet/{$p4Id}", null, $qlToken);
$flagA = false;
foreach ($ct4CheckLive['json']['chi_tiets'] ?? [] as $r) {
    if ((int) $r['id_nguyen_lieu'] === (int) $nlA->id && !empty($r['khac_snapshot'])) {
        $flagA = true;
        break;
    }
}
assertCheck($flagA, '4a. Màn chi tiết phát hiện tồn hiện tại khác snapshot (khac_snapshot = true)');

$items4 = [];
foreach ($rows4 as $r) {
    $idNl = (int) $r['id_nguyen_lieu'];
    $sys = (float) $r['ton_he_thong'];
    $act = $sys; // default delta = 0 (NL C stays unchanged -> should NOT write lich_su_ton_khos!)
    $exp = '';
    if ($idNl === (int) $nlA->id) {
        $act = round($sys - 1.5, 3); // delta = -1.5
        $exp = 'Hao hụt thử công thức (a)';
    } elseif ($idNl === (int) $nlB->id) {
        $act = round($sys - 2.0, 3); // delta = -2.0; liveB = 0.5 => clamped to 0!
        $exp = 'Test kẹp về 0 khi tồn thực tế âm sau bán';
    } elseif ($idNl === (int) $tempNlZeroId) {
        $act = 0; // ton_he_thong = 0, ton_thuc_te = 0 -> no div by zero!
    }
    $items4[] = [
        'id'          => $r['id'],
        'ton_thuc_te' => $act,
        'giai_trinh'  => $exp,
    ];
}

$send4 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", ['id' => $p4Id, 'items' => $items4], $tkToken);
assertCheck($send4['http'] === 200 && !empty($send4['json']['status']), '5. ton_he_thong=0 không lỗi chia 0 & gửi duyệt thành công', json_encode($send4['json']));

$approve4 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/duyet-phieu", ['id' => $p4Id], $qlToken);
assertCheck($approve4['http'] === 200 && !empty($approve4['json']['status']), '4b. Duyệt phiếu công thức (a) thành công', json_encode($approve4['json']));

$finalA = (float) NguyenLieu::find($nlA->id)->so_luong_ton;
$expectedA = round($liveA - 1.5, 3); // snapshotA - 2.0 - 1.5 (NOT snapshotA - 1.5)
assertCheck(abs($finalA - $expectedA) < 0.001, "4c. NL A tồn cuối = liveA ({$liveA}) + delta (-1.5) = {$expectedA}, actual={$finalA}");

$finalB = (float) NguyenLieu::find($nlB->id)->so_luong_ton;
assertCheck(abs($finalB - 0.0) < 0.001, "4d. NL B (live=0.5, delta=-2.0) bị kẹp về 0.000, actual={$finalB}");

// Ca 7: Kiểm tra lich_su_ton_khos qua API
$lsRes = httpCall('GET', "{$baseUrl}/admin/kiem-ke-kho/lich-su-ton", null, $tkToken);
assertCheck($lsRes['http'] === 200 && !empty($lsRes['json']['status']), '7a. GET /admin/kiem-ke-kho/lich-su-ton OK với token Thu kho (135)');

$lsA = LichSuTonKho::where('id_tham_chieu', $p4Id)->where('id_nguyen_lieu', $nlA->id)->first();
$lsB = LichSuTonKho::where('id_tham_chieu', $p4Id)->where('id_nguyen_lieu', $nlB->id)->first();
$lsC = $nlC ? LichSuTonKho::where('id_tham_chieu', $p4Id)->where('id_nguyen_lieu', $nlC->id)->first() : null;

assertCheck(
    $lsA && abs((float) $lsA->ton_truoc - $liveA) < 0.001 && abs((float) $lsA->ton_sau - $expectedA) < 0.001 && abs((float) $lsA->so_luong_thay_doi - (-1.5)) < 0.001,
    '7b. lich_su_ton_khos của NL A đúng ton_truoc, so_luong_thay_doi, ton_sau'
);
assertCheck(
    $lsB && abs((float) $lsB->ton_truoc - 0.5) < 0.001 && abs((float) $lsB->ton_sau - 0.0) < 0.001 && abs((float) $lsB->so_luong_thay_doi - (-0.5)) < 0.001 && str_contains($lsB->ghi_chu ?? '', 'kẹp về 0'),
    '7c. lich_su_ton_khos của NL B ghi đúng kẹp về 0 (-0.5) & có ghi chú rõ ràng'
);
assertCheck($lsC === null, '7d. NL C có delta = 0 KHÔNG ghi vào lich_su_ton_khos');

// ------------------------------------------------------------------
// 6. Người tạo có quyền 134 nhưng is_master = 0 tự duyệt phiếu mình -> bị chặn
// ------------------------------------------------------------------
echo "\n--- Ca 6: Chống tự duyệt với user có 134 nhưng is_master = 0 ---\n";

$create6 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/store", ['tieu_de' => 'Test Tự Duyệt'], $qlToken);
$p6Id = $create6['json']['data']['id'] ?? null;
if ($p6Id) {
    $createdPhieuIds[] = $p6Id;
    $ct6 = httpCall('GET', "{$baseUrl}/admin/kiem-ke-kho/chi-tiet/{$p6Id}", null, $qlToken)['json']['chi_tiets'] ?? [];
    $items6 = array_map(fn ($r) => ['id' => $r['id'], 'ton_thuc_te' => $r['ton_he_thong'], 'giai_trinh' => ''], $ct6);
    httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", ['id' => $p6Id, 'items' => $items6], $qlToken);

    $selfApprove = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/duyet-phieu", ['id' => $p6Id], $qlToken);
    assertCheck($selfApprove['http'] === 403 && empty($selfApprove['json']['status']), '6. Người tạo có quyền 134 (is_master=0) tự duyệt phiếu mình bị chặn 403', json_encode($selfApprove['json']));

    // Cancel P6 so next test can create fresh draft
    $qlCancel6 = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/huy-phieu", ['id' => $p6Id], $qlToken);
    assertCheck($qlCancel6['http'] === 200 && KiemKe::find($p6Id)->tinh_trang === 3, '8c-pre. Quản lý (134) hủy phiếu Chờ duyệt thành công -> tinh_trang = 3');
}

// ------------------------------------------------------------------
// 8. Hủy phiếu: Thủ kho hủy Nháp OK; Thủ kho hủy Chờ duyệt bị chặn
// ------------------------------------------------------------------
echo "\n--- Ca 8: Kiểm tra phân quyền hủy phiếu ---\n";

$create8a = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/store", ['tieu_de' => 'Test Hủy Nháp'], $tkToken);
$p8aId = $create8a['json']['data']['id'] ?? null;
if ($p8aId) {
    $createdPhieuIds[] = $p8aId;
    $tkCancelDraft = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/huy-phieu", ['id' => $p8aId], $tkToken);
    assertCheck($tkCancelDraft['http'] === 200 && KiemKe::find($p8aId)->tinh_trang === 3, '8a. Thủ kho hủy phiếu Nháp (0) của mình thành công -> tinh_trang = 3');
}

$create8b = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/store", ['tieu_de' => 'Test Hủy Chờ Duyệt'], $tkToken);
$p8bId = $create8b['json']['data']['id'] ?? null;
if ($p8bId) {
    $createdPhieuIds[] = $p8bId;
    $ct8b = httpCall('GET', "{$baseUrl}/admin/kiem-ke-kho/chi-tiet/{$p8bId}", null, $tkToken)['json']['chi_tiets'] ?? [];
    $items8b = array_map(fn ($r) => ['id' => $r['id'], 'ton_thuc_te' => $r['ton_he_thong'], 'giai_trinh' => ''], $ct8b);
    httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/gui-duyet", ['id' => $p8bId, 'items' => $items8b], $tkToken);

    $tkCancelPending = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/huy-phieu", ['id' => $p8bId], $tkToken);
    assertCheck($tkCancelPending['http'] === 403 && empty($tkCancelPending['json']['status']), '8b. Thủ kho (chỉ có 133) hủy phiếu Chờ duyệt (1) bị chặn 403', json_encode($tkCancelPending['json']));

    // Cancel P8b via QL (134), then verify cancelling already-cancelled fails 422
    $qlCancel8b = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/huy-phieu", ['id' => $p8bId], $qlToken);
    assertCheck($qlCancel8b['http'] === 200 && KiemKe::find($p8bId)->tinh_trang === 3, '8c. Quản lý hủy phiếu Chờ duyệt (1) -> tinh_trang = 3');

    $cancelAgain = httpCall('POST', "{$baseUrl}/admin/kiem-ke-kho/huy-phieu", ['id' => $p8bId], $qlToken);
    assertCheck($cancelAgain['http'] === 422 && empty($cancelAgain['json']['status']), '8d. Không thể hủy phiếu Đã hủy (3)');
}

} finally {
    // ------------------------------------------------------------------
    // DỌN DẸP DỮ LIỆU TEST & KHÔI PHỤC TỒN KHO
    // ------------------------------------------------------------------
    echo "\n--- Dọn dẹp sau test ---\n";
    if (!empty($createdPhieuIds)) {
        LichSuTonKho::where('loai_phieu', 'KIEM_KE')->whereIn('id_tham_chieu', $createdPhieuIds)->delete();
        ChiTietKiemKe::whereIn('id_kiem_ke', $createdPhieuIds)->delete();
        KiemKe::whereIn('id', $createdPhieuIds)->delete();
    }
    if ($tempNlZeroId) {
        NguyenLieu::withTrashed()->where('id', $tempNlZeroId)->forceDelete();
    }
    foreach ($originalStocks as $nlId => $qty) {
        NguyenLieu::where('id', $nlId)->update(['so_luong_ton' => $qty]);
    }
    echo "Đã khôi phục tồn kho ban đầu cho " . count($originalStocks) . " nguyên liệu và xóa " . count($createdPhieuIds) . " phiếu test (+ lịch sử & NL test zero).\n";
}

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo " - {$f}\n";
    }
    exit(1);
}
exit(0);

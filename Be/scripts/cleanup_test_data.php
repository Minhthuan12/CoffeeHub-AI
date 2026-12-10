<?php
/**
 * CANH BAO / WARNING:
 * Script don du lieu test cho DB be_k26.
 * KHONG CHAY TREN MOI TRUONG PRODUCTION NEU CHUA BACKUP BANG mysqldump!
 * Backup truoc khi chay: E:\SE447G\backup\be_k26_truoc_don_20261210.sql
 *
 * Cach chay:
 *   cd C:\xampp\htdocs\AICoffeeHub\Be
 *   php scripts/cleanup_test_data.php
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function collectStats(): array
{
    $occupiedTables = DB::table('bans')
        ->leftJoin('hoa_dons', function ($join) {
            $join->on('bans.id', '=', 'hoa_dons.id_ban')
                ->where('hoa_dons.tinh_trang', 0);
        })
        ->whereNotNull('hoa_dons.id')
        ->pluck('bans.id')
        ->unique()
        ->values()
        ->all();

    return [
        'hoa_dons_total'         => DB::table('hoa_dons')->count(),
        'hoa_dons_test_ge_215'   => DB::table('hoa_dons')->where('id', '>=', 215)->count(),
        'hoa_dons_soft_deleted'  => DB::table('hoa_dons')->whereNotNull('deleted_at')->count(),
        'hoa_dons_seed_with_ca'  => DB::table('hoa_dons')->where('id', '<=', 214)->whereNotNull('id_phien_ca')->count(),
        'chi_tiet_total'         => DB::table('chi_tiet_hoa_dons')->count(),
        'chi_tiet_test_ge_215'   => DB::table('chi_tiet_hoa_dons')->where('id_hoa_don', '>=', 215)->count(),
        'giao_diches_total'      => DB::table('giao_diches')->count(),
        'giao_diches_test_ge_215'=> DB::table('giao_diches')->where('id_hoa_don', '>=', 215)->count(),
        'phien_cas_total'        => DB::table('phien_cas')->count(),
        'phien_cas_1_to_6'       => DB::table('phien_cas')->whereBetween('id', [1, 6])->count(),
        'occupied_table_ids'     => $occupiedTables,
        'vouchers_count'         => DB::table('vouchers')->count(),
        'nguyen_lieu_stock_sum'  => (string) DB::table('nguyen_lieus')->sum('so_luong_ton'),
    ];
}

$before = collectStats();
echo "=== TRUOC KHI DON ===\n";
foreach ($before as $k => $v) {
    echo sprintf("  %-26s: %s\n", $k, is_array($v) ? json_encode($v) : $v);
}

$voucherUsageColumns = array_values(array_filter(
    ['so_luot_da_dung', 'da_su_dung', 'used_count', 'so_luot_su_dung'],
    fn ($col) => Schema::hasColumn('vouchers', $col)
));
echo "  voucher_usage_columns     : " . (empty($voucherUsageColumns) ? 'KHONG CO' : implode(',', $voucherUsageColumns)) . "\n";

DB::transaction(function () use ($voucherUsageColumns) {
    // 1. Xoa chi tiet hoa don & giao dich cua hoa don test id >= 215
    DB::table('chi_tiet_hoa_dons')->where('id_hoa_don', '>=', 215)->delete();
    DB::table('giao_diches')->where('id_hoa_don', '>=', 215)->delete();

    // 2. Xoa toan bo hoa don id >= 215 (gom ca soft-deleted vi query truc tiep DB::table)
    DB::table('hoa_dons')->where('id', '>=', 215)->delete();

    // 3. Go lien ket phien_ca tren hoa don seed (id <= 214) neu co, roi xoa phien_cas id 1..6
    DB::table('hoa_dons')->where('id', '<=', 214)->whereNotNull('id_phien_ca')->update(['id_phien_ca' => null]);
    DB::table('phien_cas')->whereBetween('id', [1, 6])->delete();

    // 4. Neu bang vouchers co cot dem luot da dung thi reset ve 0 (giu nguyen han su dung hien tai)
    if (!empty($voucherUsageColumns)) {
        $updates = [];
        foreach ($voucherUsageColumns as $col) {
            $updates[$col] = 0;
        }
        DB::table('vouchers')->update($updates);
    }

    // 5. Khong dung vao nguyen_lieus.so_luong_ton va khong sua han voucher
});

$after = collectStats();
echo "\n=== SAU KHI DON ===\n";
foreach ($after as $k => $v) {
    echo sprintf("  %-26s: %s\n", $k, is_array($v) ? json_encode($v) : $v);
}

if ($before['nguyen_lieu_stock_sum'] !== $after['nguyen_lieu_stock_sum']) {
    fwrite(STDERR, "ERROR: nguyen_lieus.so_luong_ton sum changed unexpectedly!\n");
    exit(1);
}

echo "\nDon du lieu test hoan tat trong 1 transaction.\n";

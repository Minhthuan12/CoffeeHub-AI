<?php

namespace App\Console\Commands;

use Database\Seeders\PhanQuyenSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncPermissionsCommand extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Đồng bộ bổ sung chi_tiet_phan_quyens theo PhanQuyenSeeder (idempotent, không xóa quyền cấp tay)';

    public function handle(): int
    {
        $bySlug = PhanQuyenSeeder::rolePermissionsBySlug();
        $roles  = DB::table('chuc_vus')->orderBy('id')->get();
        $now    = now();

        $beforeCounts = [];
        foreach ($roles as $role) {
            $beforeCounts[$role->id] = DB::table('chi_tiet_phan_quyens')
                ->where('id_quyen', $role->id)
                ->count();
        }

        $inserted = 0;
        DB::transaction(function () use ($roles, $bySlug, $now, &$inserted) {
            foreach ($roles as $role) {
                $targetIds = $bySlug[$role->slug_chuc_vu] ?? [];
                if (empty($targetIds)) {
                    continue;
                }
                $existingIds = DB::table('chi_tiet_phan_quyens')
                    ->where('id_quyen', $role->id)
                    ->pluck('id_chuc_nang')
                    ->all();

                $missing = array_diff(array_unique($targetIds), $existingIds);
                foreach ($missing as $cnId) {
                    DB::table('chi_tiet_phan_quyens')->insert([
                        'id_quyen'     => $role->id,
                        'id_chuc_nang' => $cnId,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                    $inserted++;
                }
            }
        });

        $this->info("Đồng bộ xong (chỉ thêm mã thiếu, giữ nguyên quyền đã cấp tay). Đã thêm {$inserted} bản ghi.");
        foreach ($roles as $role) {
            $after = DB::table('chi_tiet_phan_quyens')->where('id_quyen', $role->id)->count();
            $before = $beforeCounts[$role->id];
            $this->line(sprintf(
                "  #%d %-10s (%s): %d -> %d (+%d)",
                $role->id,
                $role->slug_chuc_vu,
                $role->ten_chuc_vu,
                $before,
                $after,
                $after - $before
            ));
        }

        return self::SUCCESS;
    }
}

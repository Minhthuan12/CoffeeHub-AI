<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 141],
            ['ten_chuc_nang' => 'Chat AI Copilot quản lý', 'created_at' => $now, 'updated_at' => $now]
        );

        foreach (['admin', 'truong-ca', 'ke-toan'] as $slug) {
            $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $slug)->value('id');
            if ($roleId) {
                DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                    ['id_quyen' => $roleId, 'id_chuc_nang' => 141],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('chi_tiet_phan_quyens')->where('id_chuc_nang', 141)->delete();
        DB::table('chuc_nangs')->where('id', 141)->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 131],
            ['ten_chuc_nang' => 'Quản lý Xuất Kho Thủ Công (Hao hụt/Hư hỏng)', 'created_at' => now(), 'updated_at' => now()]
        );

        $chucVus = DB::table('chuc_vus')->pluck('id');
        foreach ($chucVus as $idQuyen) {
            DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                [
                    'id_quyen'     => $idQuyen,
                    'id_chuc_nang' => 131,
                ],
                [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('chi_tiet_phan_quyens')->where('id_chuc_nang', 131)->delete();
        DB::table('chuc_nangs')->where('id', 131)->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dọn dòng chức vụ trùng slug_chuc_vu (chỉ xóa bản sao dư nếu không có nhân viên gắn vào)
        $dupSlugs = DB::table('chuc_vus')
            ->select('slug_chuc_vu', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('slug_chuc_vu')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($dupSlugs as $dup) {
            $extras = DB::table('chuc_vus')
                ->where('slug_chuc_vu', $dup->slug_chuc_vu)
                ->where('id', '!=', $dup->keep_id)
                ->get();

            foreach ($extras as $extra) {
                $nvCount = DB::table('nhan_viens')->where('id_chuc_vu', $extra->id)->count();
                if ($nvCount === 0) {
                    DB::table('chi_tiet_phan_quyens')->where('id_quyen', $extra->id)->delete();
                    DB::table('chuc_vus')->where('id', $extra->id)->delete();
                } else {
                    throw new \RuntimeException("Không thể xóa chuc_vus id={$extra->id} ({$extra->slug_chuc_vu}) vì đang có {$nvCount} nhân viên!");
                }
            }
        }

        Schema::table('chuc_vus', function (Blueprint $table) {
            $table->unique('slug_chuc_vu', 'uq_chuc_vus_slug');
        });
    }

    public function down(): void
    {
        Schema::table('chuc_vus', function (Blueprint $table) {
            $table->dropUnique('uq_chuc_vus_slug');
        });
    }
};

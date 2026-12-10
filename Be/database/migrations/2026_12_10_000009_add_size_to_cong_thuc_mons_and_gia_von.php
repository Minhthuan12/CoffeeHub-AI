<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cong_thuc_mons', function (Blueprint $table) {
            $table->string('size', 10)->default('ALL')->after('id_nguyen_lieu');
        });

        // Dữ liệu cũ mặc định là 'ALL'. Nếu tồn tại cặp trùng (ví dụ dữ liệu test cũ), giữ bản ghi id nhỏ nhất.
        DB::table('cong_thuc_mons')->update(['size' => 'ALL']);
        $duplicates = DB::table('cong_thuc_mons')
            ->select('id_san_pham', 'id_nguyen_lieu', 'size', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('id_san_pham', 'id_nguyen_lieu', 'size')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicates as $dup) {
            DB::table('cong_thuc_mons')
                ->where('id_san_pham', $dup->id_san_pham)
                ->where('id_nguyen_lieu', $dup->id_nguyen_lieu)
                ->where('size', $dup->size)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }

        Schema::table('cong_thuc_mons', function (Blueprint $table) {
            $table->unique(['id_san_pham', 'id_nguyen_lieu', 'size'], 'uq_ctm_sp_nl_size');
        });

        Schema::table('chi_tiet_hoa_dons', function (Blueprint $table) {
            $table->decimal('gia_von', 15, 2)->nullable()->after('don_gia');
        });

        $now = now();
        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 140],
            ['ten_chuc_nang' => 'Xem giá vốn (COGS) & báo cáo lãi gộp', 'created_at' => $now, 'updated_at' => $now]
        );

        foreach (['admin', 'truong-ca', 'ke-toan'] as $slug) {
            $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $slug)->value('id');
            if ($roleId) {
                DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                    ['id_quyen' => $roleId, 'id_chuc_nang' => 140],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('chi_tiet_phan_quyens')->where('id_chuc_nang', 140)->delete();
        DB::table('chuc_nangs')->where('id', 140)->delete();

        Schema::table('chi_tiet_hoa_dons', function (Blueprint $table) {
            $table->dropColumn('gia_von');
        });

        Schema::table('cong_thuc_mons', function (Blueprint $table) {
            $table->dropUnique('uq_ctm_sp_nl_size');
            $table->dropColumn('size');
        });
    }
};

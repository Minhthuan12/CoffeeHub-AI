<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nhan_viens', function (Blueprint $table) {
            $table->unsignedTinyInteger('so_lan_sai')->default(0)->after('tinh_trang');
            $table->boolean('bi_khoa_dang_nhap')->default(false)->after('so_lan_sai');
            $table->timestamp('khoa_den_luc')->nullable()->after('bi_khoa_dang_nhap');
        });

        Schema::table('khach_hangs', function (Blueprint $table) {
            $table->unsignedTinyInteger('so_lan_sai')->default(0)->after('tinh_trang');
            $table->timestamp('khoa_den_luc')->nullable()->after('so_lan_sai');
        });

        $now = now();
        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 137],
            ['ten_chuc_nang' => 'Mở khóa đăng nhập nhân viên', 'created_at' => $now, 'updated_at' => $now]
        );

        foreach (['admin', 'truong-ca'] as $slug) {
            $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $slug)->value('id');
            if ($roleId) {
                DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                    ['id_quyen' => $roleId, 'id_chuc_nang' => 137],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('chi_tiet_phan_quyens')->where('id_chuc_nang', 137)->delete();
        DB::table('chuc_nangs')->where('id', 137)->delete();

        Schema::table('nhan_viens', function (Blueprint $table) {
            $table->dropColumn(['so_lan_sai', 'bi_khoa_dang_nhap', 'khoa_den_luc']);
        });

        Schema::table('khach_hangs', function (Blueprint $table) {
            $table->dropColumn(['so_lan_sai', 'khoa_den_luc']);
        });
    }
};

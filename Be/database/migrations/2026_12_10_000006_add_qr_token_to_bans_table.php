<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bans', function (Blueprint $table) {
            $table->string('qr_token', 64)->nullable()->unique()->after('id_khu_vuc_ban');
            $table->timestamp('qr_token_created_at')->nullable()->after('qr_token');
        });

        $now = now();
        $banIds = DB::table('bans')->pluck('id');
        foreach ($banIds as $id) {
            DB::table('bans')
                ->where('id', $id)
                ->update([
                    'qr_token'            => bin2hex(random_bytes(16)),
                    'qr_token_created_at' => $now,
                ]);
        }

        Schema::table('bans', function (Blueprint $table) {
            $table->string('qr_token', 64)->nullable(false)->change();
        });

        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 136],
            ['ten_chuc_nang' => 'Tạo lại & In mã QR bàn', 'created_at' => $now, 'updated_at' => $now]
        );

        foreach (['admin', 'truong-ca'] as $slug) {
            $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $slug)->value('id');
            if ($roleId) {
                DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                    ['id_quyen' => $roleId, 'id_chuc_nang' => 136],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('chi_tiet_phan_quyens')->where('id_chuc_nang', 136)->delete();
        DB::table('chuc_nangs')->where('id', 136)->delete();

        Schema::table('bans', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn(['qr_token', 'qr_token_created_at']);
        });
    }
};

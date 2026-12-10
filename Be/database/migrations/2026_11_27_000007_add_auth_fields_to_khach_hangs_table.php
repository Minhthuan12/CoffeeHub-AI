<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Cho phép email nullable để khách hàng đăng ký bằng số điện thoại + mật khẩu
        try {
            DB::statement("ALTER TABLE `khach_hangs` MODIFY `email` VARCHAR(255) NULL");
        } catch (\Throwable $th) {
            // bỏ qua nếu đã là nullable
        }

        // 2. Thêm password, diem_tich_luy, remember_token vào khach_hangs
        Schema::table('khach_hangs', function (Blueprint $table) {
            if (!Schema::hasColumn('khach_hangs', 'password')) {
                $table->string('password')->nullable()->after('ho_va_ten')->comment('Mật khẩu đăng nhập tài khoản thành viên');
            }
            if (!Schema::hasColumn('khach_hangs', 'diem_tich_luy')) {
                $table->integer('diem_tich_luy')->default(0)->after('tinh_trang')->comment('Điểm tích lũy thành viên');
            }
            if (!Schema::hasColumn('khach_hangs', 'remember_token')) {
                $table->rememberToken();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('khach_hangs', function (Blueprint $table) {
            if (Schema::hasColumn('khach_hangs', 'password')) {
                $table->dropColumn('password');
            }
            if (Schema::hasColumn('khach_hangs', 'diem_tich_luy')) {
                $table->dropColumn('diem_tich_luy');
            }
            if (Schema::hasColumn('khach_hangs', 'remember_token')) {
                $table->dropColumn('remember_token');
            }
        });
    }
};

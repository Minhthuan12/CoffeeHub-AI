<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Bảng phiếu kiểm kê kho (không dùng softDeletes, hủy dùng tinh_trang = 3)
        Schema::create('kiem_kes', function (Blueprint $table) {
            $table->id();
            $table->string('ma_phieu', 50)->unique();
            $table->string('tieu_de', 255);
            $table->tinyInteger('tinh_trang')->default(0)->comment('0: Nháp, 1: Chờ duyệt, 2: Đã điều chỉnh, 3: Đã hủy');
            $table->unsignedBigInteger('nguoi_tao_id')->nullable();
            $table->unsignedBigInteger('nguoi_duyet_id')->nullable();
            $table->text('ghi_chu')->nullable();
            $table->text('ly_do_tu_choi')->nullable();
            $table->timestamp('thoi_diem_tao_snapshot')->nullable();
            $table->timestamp('thoi_diem_gui_duyet')->nullable();
            $table->timestamp('thoi_diem_duyet')->nullable();
            $table->timestamps();

            $table->index('tinh_trang', 'idx_kiem_kes_tinh_trang');
            $table->foreign('nguoi_tao_id')->references('id')->on('nhan_viens')->nullOnDelete();
            $table->foreign('nguoi_duyet_id')->references('id')->on('nhan_viens')->nullOnDelete();
        });

        // 2. Bảng chi tiết kiểm kê kho
        Schema::create('chi_tiet_kiem_kes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_kiem_ke');
            $table->unsignedBigInteger('id_nguyen_lieu');
            $table->string('don_vi_tinh', 50);
            $table->decimal('don_gia', 15, 2)->default(0);
            $table->decimal('ton_he_thong', 12, 3);
            $table->decimal('ton_thuc_te', 12, 3)->nullable();
            $table->decimal('chenh_lech', 12, 3)->nullable();
            $table->decimal('gia_tri_chenh_lech', 15, 2)->nullable();
            $table->decimal('ty_le_hao_hut', 8, 2)->nullable();
            $table->text('giai_trinh')->nullable();
            $table->timestamps();

            $table->unique(['id_kiem_ke', 'id_nguyen_lieu'], 'uq_ctkk_kiem_ke_nl');
            $table->foreign('id_kiem_ke')->references('id')->on('kiem_kes')->cascadeOnDelete();
            $table->foreign('id_nguyen_lieu')->references('id')->on('nguyen_lieus')->restrictOnDelete();
        });

        // 3. Bảng lịch sử biến động tồn kho (dùng chung cho KIEM_KE và mở rộng về sau)
        Schema::create('lich_su_ton_khos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_nguyen_lieu');
            $table->string('loai_phieu', 30)->comment('KIEM_KE, NHAP_KHO, XUAT_KHO, BAN_HANG_BOM');
            $table->unsignedBigInteger('id_tham_chieu');
            $table->string('ma_tham_chieu', 50)->nullable();
            $table->decimal('ton_truoc', 12, 3);
            $table->decimal('so_luong_thay_doi', 12, 3);
            $table->decimal('ton_sau', 12, 3);
            $table->unsignedBigInteger('nguoi_thuc_hien_id')->nullable();
            $table->string('ghi_chu', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['id_nguyen_lieu', 'created_at'], 'idx_lstk_nl_created');
            $table->index(['loai_phieu', 'id_tham_chieu'], 'idx_lstk_loai_ref');
            $table->foreign('id_nguyen_lieu')->references('id')->on('nguyen_lieus')->restrictOnDelete();
            $table->foreign('nguoi_thuc_hien_id')->references('id')->on('nhan_viens')->nullOnDelete();
        });

        // 4. Seed mã chức năng UC32 (132..135) & phân quyền động theo slug_chuc_vu
        $chucNangs = [
            ['id' => 132, 'ten_chuc_nang' => 'Xem danh sách & chi tiết kiểm kê kho'],
            ['id' => 133, 'ten_chuc_nang' => 'Tạo, cập nhật & gửi duyệt phiếu kiểm kê kho'],
            ['id' => 134, 'ten_chuc_nang' => 'Duyệt, từ chối & điều chỉnh tồn kho kiểm kê'],
            ['id' => 135, 'ten_chuc_nang' => 'Xem lịch sử biến động tồn kho'],
        ];

        foreach ($chucNangs as $cn) {
            DB::table('chuc_nangs')->updateOrInsert(
                ['id' => $cn['id']],
                ['ten_chuc_nang' => $cn['ten_chuc_nang'], 'created_at' => now(), 'updated_at' => now()]
            );
        }

        if (DB::table('chuc_vus')->count() > 0) {
            $grantBySlug = function (string $slug, array $cnIds) {
                $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $slug)->value('id');
                if (!$roleId) {
                    return;
                }
                foreach ($cnIds as $cnId) {
                    DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                        ['id_quyen' => $roleId, 'id_chuc_nang' => $cnId],
                        ['created_at' => now(), 'updated_at' => now()]
                    );
                }
            };

            $grantBySlug('thu-kho', [132, 133, 135]);
            $grantBySlug('admin', [132, 133, 134, 135]);
            $grantBySlug('truong-ca', [132, 133, 134, 135]);
            $grantBySlug('ke-toan', [132, 135]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lich_su_ton_khos');
        Schema::dropIfExists('chi_tiet_kiem_kes');
        Schema::dropIfExists('kiem_kes');

        DB::table('chi_tiet_phan_quyens')->whereIn('id_chuc_nang', [132, 133, 134, 135])->delete();
        DB::table('chuc_nangs')->whereIn('id', [132, 133, 134, 135])->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yeu_cau_huy_mons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_hoa_don');
            $table->unsignedBigInteger('id_chi_tiet_hoa_don');
            $table->unsignedInteger('so_luong_huy');
            $table->decimal('don_gia', 15, 2);
            $table->decimal('thanh_tien_huy', 15, 2);
            $table->text('ly_do');
            $table->tinyInteger('trang_thai')->default(0)->comment('0: Cho duyet, 1: Da duyet, 2: Tu choi');
            $table->unsignedBigInteger('nguoi_yeu_cau_id');
            $table->unsignedBigInteger('nguoi_duyet_id')->nullable();
            $table->text('ly_do_tu_choi')->nullable();
            $table->decimal('tong_tien_truoc', 15, 2);
            $table->decimal('tong_tien_sau', 15, 2)->nullable();
            $table->tinyInteger('hinh_thuc_hoan')->nullable()->comment('0: Khong can hoan (chua thanh toan), 1: Tien mat, 2: Chuyen khoan');
            $table->decimal('so_tien_hoan', 15, 2)->default(0);
            $table->unsignedBigInteger('id_phien_ca')->nullable();
            $table->timestamp('duyet_luc')->nullable();
            $table->timestamps();

            $table->foreign('id_hoa_don')->references('id')->on('hoa_dons')->onDelete('cascade');
            $table->foreign('id_chi_tiet_hoa_don')->references('id')->on('chi_tiet_hoa_dons')->onDelete('cascade');
            $table->foreign('nguoi_yeu_cau_id')->references('id')->on('nhan_viens');
            $table->foreign('nguoi_duyet_id')->references('id')->on('nhan_viens');
            $table->foreign('id_phien_ca')->references('id')->on('phien_cas')->nullOnDelete();
            $table->index(['id_chi_tiet_hoa_don', 'trang_thai'], 'idx_ychm_cthd_trangthai');
            $table->index(['id_phien_ca', 'trang_thai', 'hinh_thuc_hoan'], 'idx_ychm_phienca_hoan');
        });

        $now = now();
        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 138],
            ['ten_chuc_nang' => 'Yêu cầu hủy món sau khi gửi bếp', 'created_at' => $now, 'updated_at' => $now]
        );
        DB::table('chuc_nangs')->updateOrInsert(
            ['id' => 139],
            ['ten_chuc_nang' => 'Duyệt / Từ chối yêu cầu hủy món', 'created_at' => $now, 'updated_at' => $now]
        );

        $grant = function (string $slug, array $cnIds) use ($now) {
            $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $slug)->value('id');
            if (!$roleId) {
                return;
            }
            foreach ($cnIds as $cnId) {
                DB::table('chi_tiet_phan_quyens')->updateOrInsert(
                    ['id_quyen' => $roleId, 'id_chuc_nang' => $cnId],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        };

        $grant('thu-ngan', [138]);
        $grant('phuc-vu', [138]);
        $grant('truong-ca', [138, 139]);
        $grant('admin', [138, 139]);
    }

    public function down(): void
    {
        DB::table('chi_tiet_phan_quyens')->whereIn('id_chuc_nang', [138, 139])->delete();
        DB::table('chuc_nangs')->whereIn('id', [138, 139])->delete();
        Schema::dropIfExists('yeu_cau_huy_mons');
    }
};

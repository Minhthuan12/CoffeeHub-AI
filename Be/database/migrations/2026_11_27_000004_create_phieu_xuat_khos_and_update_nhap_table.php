<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Cập nhật bảng phieu_nhap_khos bổ sung id_nha_cung_cap và ma_phieu_nhap
        Schema::table('phieu_nhap_khos', function (Blueprint $table) {
            if (!Schema::hasColumn('phieu_nhap_khos', 'id_nha_cung_cap')) {
                $table->unsignedBigInteger('id_nha_cung_cap')->nullable()->after('id_nhan_vien')->comment('Nhà cung cấp nguyên vật liệu');
            }
            if (!Schema::hasColumn('phieu_nhap_khos', 'ma_phieu_nhap')) {
                $table->string('ma_phieu_nhap', 50)->nullable()->after('id')->comment('Mã phiếu nhập PN-YYYYMMDD-XXXX');
            }
        });

        // 2. Tạo bảng phieu_xuat_khos (Phiếu xuất kho thủ công: hao hụt, hư hỏng, chuyển kho)
        if (!Schema::hasTable('phieu_xuat_khos')) {
            Schema::create('phieu_xuat_khos', function (Blueprint $table) {
                $table->id();
                $table->string('ma_phieu_xuat', 50)->unique()->comment('Mã phiếu xuất PX-YYYYMMDD-XXXX');
                $table->unsignedBigInteger('id_nhan_vien')->comment('Người lập phiếu xuất');
                $table->string('ly_do_xuat', 255)->comment('Lý do xuất: Hư hỏng/hết hạn, Hao hụt/đổ vỡ, Chuyển quầy pha chế, Khác');
                $table->text('ghi_chu')->nullable()->comment('Ghi chú chi tiết');
                $table->decimal('tong_tien_uoc_tinh', 15, 2)->default(0)->comment('Tổng giá trị nguyên liệu xuất');
                $table->tinyInteger('tinh_trang')->default(0)->comment('0: Nháp, 1: Đã chốt xuất (đã trừ kho)');
                $table->softDeletes();
                $table->timestamps();
            });
        }

        // 3. Tạo bảng chi_tiet_phieu_xuat_khos
        if (!Schema::hasTable('chi_tiet_phieu_xuat_khos')) {
            Schema::create('chi_tiet_phieu_xuat_khos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_phieu_xuat');
                $table->unsignedBigInteger('id_nguyen_lieu');
                $table->decimal('so_luong', 15, 2)->comment('Số lượng xuất');
                $table->decimal('don_gia', 15, 2)->default(0)->comment('Đơn giá ước tính');
                $table->decimal('thanh_tien', 15, 2)->default(0)->comment('Thành tiền = so_luong * don_gia');
                $table->softDeletes();
                $table->timestamps();

                $table->index(['id_phieu_xuat', 'id_nguyen_lieu']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chi_tiet_phieu_xuat_khos');
        Schema::dropIfExists('phieu_xuat_khos');

        Schema::table('phieu_nhap_khos', function (Blueprint $table) {
            if (Schema::hasColumn('phieu_nhap_khos', 'id_nha_cung_cap')) {
                $table->dropColumn('id_nha_cung_cap');
            }
            if (Schema::hasColumn('phieu_nhap_khos', 'ma_phieu_nhap')) {
                $table->dropColumn('ma_phieu_nhap');
            }
        });
    }
};

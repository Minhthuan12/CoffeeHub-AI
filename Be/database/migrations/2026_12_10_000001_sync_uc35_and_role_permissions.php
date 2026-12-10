<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Đảm bảo các chức năng UC35 (35..45, 126) và UC30/31 (129..131) tồn tại trong chuc_nangs
        $chucNangs = [
            ['id' => 35,  'ten_chuc_nang' => 'Xem danh sách ca làm việc'],
            ['id' => 36,  'ten_chuc_nang' => 'Xem danh sách ca làm việc đang hoạt động'],
            ['id' => 37,  'ten_chuc_nang' => 'Thêm mới ca làm việc'],
            ['id' => 38,  'ten_chuc_nang' => 'Xóa ca làm việc'],
            ['id' => 39,  'ten_chuc_nang' => 'Cập nhật ca làm việc'],
            ['id' => 40,  'ten_chuc_nang' => 'Đổi trạng thái ca làm việc'],
            ['id' => 41,  'ten_chuc_nang' => 'Xem danh sách phân công ca làm'],
            ['id' => 42,  'ten_chuc_nang' => 'Thêm phân công ca làm'],
            ['id' => 43,  'ten_chuc_nang' => 'Xóa phân công ca làm'],
            ['id' => 44,  'ten_chuc_nang' => 'Cập nhật phân công ca làm'],
            ['id' => 45,  'ten_chuc_nang' => 'Đổi trạng thái phân công ca làm'],
            ['id' => 126, 'ten_chuc_nang' => 'Đăng ký ca làm cá nhân'],
            ['id' => 129, 'ten_chuc_nang' => 'Quản lý Giao Ca (Mở/Chốt ca, Z-Report)'],
            ['id' => 130, 'ten_chuc_nang' => 'Xem Lịch Sử Phiên Ca & Báo Cáo'],
            ['id' => 131, 'ten_chuc_nang' => 'Quản lý Xuất Kho Thủ Công (Hao hụt/Hư hỏng)'],
        ];

        foreach ($chucNangs as $cn) {
            DB::table('chuc_nangs')->updateOrInsert(
                ['id' => $cn['id']],
                ['ten_chuc_nang' => $cn['ten_chuc_nang'], 'updated_at' => now()]
            );
        }

        // Chỉ đồng bộ quyền trên DB đã có sẵn danh mục chức vụ (tránh chèn trước khi Seeder chạy trên DB trống)
        if (DB::table('chuc_vus')->count() === 0) {
            return;
        }

        // 2. Đảm bảo chức vụ Thủ kho tồn tại và lấy ID động theo slug 'thu-kho'
        $thuKhoId = DB::table('chuc_vus')->where('slug_chuc_vu', 'thu-kho')->value('id');
        if (!$thuKhoId) {
            $thuKhoId = DB::table('chuc_vus')->insertGetId([
                'ten_chuc_vu'  => 'Thủ kho',
                'slug_chuc_vu' => 'thu-kho',
                'tinh_trang'   => 1,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        // 3. Thu gọn 129, 130, 131 bị seed dư cho mọi vai trò trước đây, rồi cấp đúng theo slug chức vụ
        DB::table('chi_tiet_phan_quyens')->whereIn('id_chuc_nang', [129, 130, 131])->delete();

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

        $grantBySlug('admin', array_merge(range(35, 45), [123, 124, 125, 126, 129, 130, 131]));
        $grantBySlug('truong-ca', array_merge(range(35, 45), [126, 129, 130, 131]));
        $grantBySlug('ke-toan', [129, 130, 131]);
        $grantBySlug('thu-ngan', [35, 36, 126, 129, 130]);
        $grantBySlug('thu-kho', array_merge(range(23, 36), range(46, 52), [123, 124, 125, 126, 131]));
    }

    public function down(): void
    {
        // Giữ nguyên dữ liệu chức vụ để tránh mất liên kết khóa ngoại của nhân viên
    }
};

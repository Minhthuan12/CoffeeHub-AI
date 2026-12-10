<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PhanQuyenSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('chi_tiet_phan_quyens')->delete();

        DB::table('chi_tiet_phan_quyens')->insert([
            // ==================== 2. TRƯỞNG CA ====================
            ['id_quyen' => 2, 'id_chuc_nang' => 1],
            ['id_quyen' => 2, 'id_chuc_nang' => 7],
            ['id_quyen' => 2, 'id_chuc_nang' => 8],
            ['id_quyen' => 2, 'id_chuc_nang' => 15],
            ['id_quyen' => 2, 'id_chuc_nang' => 16],
            // Nhà cung cấp
            ['id_quyen' => 2, 'id_chuc_nang' => 23],
            ['id_quyen' => 2, 'id_chuc_nang' => 24],
            ['id_quyen' => 2, 'id_chuc_nang' => 25],
            ['id_quyen' => 2, 'id_chuc_nang' => 26],
            ['id_quyen' => 2, 'id_chuc_nang' => 27],
            ['id_quyen' => 2, 'id_chuc_nang' => 28],
            // Nguyên liệu
            ['id_quyen' => 2, 'id_chuc_nang' => 29],
            ['id_quyen' => 2, 'id_chuc_nang' => 30],
            ['id_quyen' => 2, 'id_chuc_nang' => 31],
            ['id_quyen' => 2, 'id_chuc_nang' => 32],
            ['id_quyen' => 2, 'id_chuc_nang' => 33],
            ['id_quyen' => 2, 'id_chuc_nang' => 34],
            // Ca làm việc
            ['id_quyen' => 2, 'id_chuc_nang' => 35],
            ['id_quyen' => 2, 'id_chuc_nang' => 36],
            ['id_quyen' => 2, 'id_chuc_nang' => 37],
            ['id_quyen' => 2, 'id_chuc_nang' => 38],
            ['id_quyen' => 2, 'id_chuc_nang' => 39],
            ['id_quyen' => 2, 'id_chuc_nang' => 40],
            // Phân công ca làm
            ['id_quyen' => 2, 'id_chuc_nang' => 41],
            ['id_quyen' => 2, 'id_chuc_nang' => 42],
            ['id_quyen' => 2, 'id_chuc_nang' => 43],
            ['id_quyen' => 2, 'id_chuc_nang' => 44],
            ['id_quyen' => 2, 'id_chuc_nang' => 45],
            // Phiếu nhập kho
            ['id_quyen' => 2, 'id_chuc_nang' => 46],
            ['id_quyen' => 2, 'id_chuc_nang' => 47],
            ['id_quyen' => 2, 'id_chuc_nang' => 48],
            ['id_quyen' => 2, 'id_chuc_nang' => 49],
            ['id_quyen' => 2, 'id_chuc_nang' => 50],
            ['id_quyen' => 2, 'id_chuc_nang' => 51],
            ['id_quyen' => 2, 'id_chuc_nang' => 52],
            // Danh mục
            ['id_quyen' => 2, 'id_chuc_nang' => 53],
            ['id_quyen' => 2, 'id_chuc_nang' => 54],
            ['id_quyen' => 2, 'id_chuc_nang' => 55],
            ['id_quyen' => 2, 'id_chuc_nang' => 56],
            ['id_quyen' => 2, 'id_chuc_nang' => 57],
            // Sản phẩm
            ['id_quyen' => 2, 'id_chuc_nang' => 58],
            ['id_quyen' => 2, 'id_chuc_nang' => 128],
            ['id_quyen' => 2, 'id_chuc_nang' => 59],
            ['id_quyen' => 2, 'id_chuc_nang' => 60],
            ['id_quyen' => 2, 'id_chuc_nang' => 61],
            ['id_quyen' => 2, 'id_chuc_nang' => 62],
            // Công thức món
            ['id_quyen' => 2, 'id_chuc_nang' => 63],
            ['id_quyen' => 2, 'id_chuc_nang' => 64],
            ['id_quyen' => 2, 'id_chuc_nang' => 65],
            ['id_quyen' => 2, 'id_chuc_nang' => 66],
            // Khu vực bàn
            ['id_quyen' => 2, 'id_chuc_nang' => 67],
            ['id_quyen' => 2, 'id_chuc_nang' => 68],
            ['id_quyen' => 2, 'id_chuc_nang' => 69],
            ['id_quyen' => 2, 'id_chuc_nang' => 70],
            // Bàn
            ['id_quyen' => 2, 'id_chuc_nang' => 71],
            ['id_quyen' => 2, 'id_chuc_nang' => 72],
            ['id_quyen' => 2, 'id_chuc_nang' => 73],
            ['id_quyen' => 2, 'id_chuc_nang' => 74],
            ['id_quyen' => 2, 'id_chuc_nang' => 75],
            // Khách hàng
            ['id_quyen' => 2, 'id_chuc_nang' => 76],
            ['id_quyen' => 2, 'id_chuc_nang' => 77],
            ['id_quyen' => 2, 'id_chuc_nang' => 78],
            ['id_quyen' => 2, 'id_chuc_nang' => 79],
            ['id_quyen' => 2, 'id_chuc_nang' => 80],
            ['id_quyen' => 2, 'id_chuc_nang' => 120],
            // Voucher
            ['id_quyen' => 2, 'id_chuc_nang' => 81],
            ['id_quyen' => 2, 'id_chuc_nang' => 82],
            ['id_quyen' => 2, 'id_chuc_nang' => 83],
            ['id_quyen' => 2, 'id_chuc_nang' => 84],
            ['id_quyen' => 2, 'id_chuc_nang' => 116],
            ['id_quyen' => 2, 'id_chuc_nang' => 117],
            // Hóa đơn
            ['id_quyen' => 2, 'id_chuc_nang' => 85],
            ['id_quyen' => 2, 'id_chuc_nang' => 86],
            ['id_quyen' => 2, 'id_chuc_nang' => 87],
            ['id_quyen' => 2, 'id_chuc_nang' => 88],
            ['id_quyen' => 2, 'id_chuc_nang' => 89],
            ['id_quyen' => 2, 'id_chuc_nang' => 90],
            ['id_quyen' => 2, 'id_chuc_nang' => 91],
            ['id_quyen' => 2, 'id_chuc_nang' => 92],
            ['id_quyen' => 2, 'id_chuc_nang' => 109],
            ['id_quyen' => 2, 'id_chuc_nang' => 110],
            ['id_quyen' => 2, 'id_chuc_nang' => 111],
            ['id_quyen' => 2, 'id_chuc_nang' => 112],
            ['id_quyen' => 2, 'id_chuc_nang' => 113],
            ['id_quyen' => 2, 'id_chuc_nang' => 114],
            ['id_quyen' => 2, 'id_chuc_nang' => 115],
            ['id_quyen' => 2, 'id_chuc_nang' => 118],
            ['id_quyen' => 2, 'id_chuc_nang' => 119],
            ['id_quyen' => 2, 'id_chuc_nang' => 121],
            ['id_quyen' => 2, 'id_chuc_nang' => 122],
            // Phương thức thanh toán & Thanh toán
            ['id_quyen' => 2, 'id_chuc_nang' => 93],
            ['id_quyen' => 2, 'id_chuc_nang' => 96],
            ['id_quyen' => 2, 'id_chuc_nang' => 97],
            ['id_quyen' => 2, 'id_chuc_nang' => 98],
            // Thống kê
            ['id_quyen' => 2, 'id_chuc_nang' => 99],
            ['id_quyen' => 2, 'id_chuc_nang' => 100],
            ['id_quyen' => 2, 'id_chuc_nang' => 101],
            ['id_quyen' => 2, 'id_chuc_nang' => 102],
            ['id_quyen' => 2, 'id_chuc_nang' => 103],
            ['id_quyen' => 2, 'id_chuc_nang' => 104],
            ['id_quyen' => 2, 'id_chuc_nang' => 105],
            ['id_quyen' => 2, 'id_chuc_nang' => 106],
            ['id_quyen' => 2, 'id_chuc_nang' => 107],
            ['id_quyen' => 2, 'id_chuc_nang' => 108],
            ['id_quyen' => 2, 'id_chuc_nang' => 127],
            // Trang cá nhân & Đăng ký ca
            ['id_quyen' => 2, 'id_chuc_nang' => 123],
            ['id_quyen' => 2, 'id_chuc_nang' => 124],
            ['id_quyen' => 2, 'id_chuc_nang' => 125],
            ['id_quyen' => 2, 'id_chuc_nang' => 126],

            // ==================== 3. PHA CHẾ ====================
            ['id_quyen' => 3, 'id_chuc_nang' => 29],
            ['id_quyen' => 3, 'id_chuc_nang' => 30],
            ['id_quyen' => 3, 'id_chuc_nang' => 35],
            ['id_quyen' => 3, 'id_chuc_nang' => 36],
            ['id_quyen' => 3, 'id_chuc_nang' => 46],
            ['id_quyen' => 3, 'id_chuc_nang' => 47],
            ['id_quyen' => 3, 'id_chuc_nang' => 53],
            ['id_quyen' => 3, 'id_chuc_nang' => 58],
            ['id_quyen' => 3, 'id_chuc_nang' => 128],
            ['id_quyen' => 3, 'id_chuc_nang' => 63],
            ['id_quyen' => 3, 'id_chuc_nang' => 85],
            ['id_quyen' => 3, 'id_chuc_nang' => 86],
            ['id_quyen' => 3, 'id_chuc_nang' => 109],
            ['id_quyen' => 3, 'id_chuc_nang' => 110],
            ['id_quyen' => 3, 'id_chuc_nang' => 114],
            ['id_quyen' => 3, 'id_chuc_nang' => 115],
            ['id_quyen' => 3, 'id_chuc_nang' => 118],
            ['id_quyen' => 3, 'id_chuc_nang' => 123],
            ['id_quyen' => 3, 'id_chuc_nang' => 124],
            ['id_quyen' => 3, 'id_chuc_nang' => 125],
            ['id_quyen' => 3, 'id_chuc_nang' => 126],

            // ==================== 4. BẾP ====================
            ['id_quyen' => 4, 'id_chuc_nang' => 29],
            ['id_quyen' => 4, 'id_chuc_nang' => 30],
            ['id_quyen' => 4, 'id_chuc_nang' => 35],
            ['id_quyen' => 4, 'id_chuc_nang' => 36],
            ['id_quyen' => 4, 'id_chuc_nang' => 46],
            ['id_quyen' => 4, 'id_chuc_nang' => 47],
            ['id_quyen' => 4, 'id_chuc_nang' => 53],
            ['id_quyen' => 4, 'id_chuc_nang' => 58],
            ['id_quyen' => 4, 'id_chuc_nang' => 128],
            ['id_quyen' => 4, 'id_chuc_nang' => 63],
            ['id_quyen' => 4, 'id_chuc_nang' => 85],
            ['id_quyen' => 4, 'id_chuc_nang' => 86],
            ['id_quyen' => 4, 'id_chuc_nang' => 109],
            ['id_quyen' => 4, 'id_chuc_nang' => 110],
            ['id_quyen' => 4, 'id_chuc_nang' => 114],
            ['id_quyen' => 4, 'id_chuc_nang' => 115],
            ['id_quyen' => 4, 'id_chuc_nang' => 118],
            ['id_quyen' => 4, 'id_chuc_nang' => 123],
            ['id_quyen' => 4, 'id_chuc_nang' => 124],
            ['id_quyen' => 4, 'id_chuc_nang' => 125],
            ['id_quyen' => 4, 'id_chuc_nang' => 126],

            // ==================== 5. PHỤC VỤ ====================
            ['id_quyen' => 5, 'id_chuc_nang' => 35],
            ['id_quyen' => 5, 'id_chuc_nang' => 36],
            ['id_quyen' => 5, 'id_chuc_nang' => 53],
            ['id_quyen' => 5, 'id_chuc_nang' => 58],
            ['id_quyen' => 5, 'id_chuc_nang' => 128],
            ['id_quyen' => 5, 'id_chuc_nang' => 67],
            ['id_quyen' => 5, 'id_chuc_nang' => 71],
            ['id_quyen' => 5, 'id_chuc_nang' => 76],
            ['id_quyen' => 5, 'id_chuc_nang' => 120],
            ['id_quyen' => 5, 'id_chuc_nang' => 81],
            ['id_quyen' => 5, 'id_chuc_nang' => 85],
            ['id_quyen' => 5, 'id_chuc_nang' => 86],
            ['id_quyen' => 5, 'id_chuc_nang' => 91],
            ['id_quyen' => 5, 'id_chuc_nang' => 119],
            ['id_quyen' => 5, 'id_chuc_nang' => 109],
            ['id_quyen' => 5, 'id_chuc_nang' => 110],
            ['id_quyen' => 5, 'id_chuc_nang' => 111],
            ['id_quyen' => 5, 'id_chuc_nang' => 112],
            ['id_quyen' => 5, 'id_chuc_nang' => 113],
            ['id_quyen' => 5, 'id_chuc_nang' => 118],
            ['id_quyen' => 5, 'id_chuc_nang' => 123],
            ['id_quyen' => 5, 'id_chuc_nang' => 124],
            ['id_quyen' => 5, 'id_chuc_nang' => 125],
            ['id_quyen' => 5, 'id_chuc_nang' => 126],

            // ==================== 6. THU NGÂN ====================
            ['id_quyen' => 6, 'id_chuc_nang' => 35],
            ['id_quyen' => 6, 'id_chuc_nang' => 36],
            ['id_quyen' => 6, 'id_chuc_nang' => 53],
            ['id_quyen' => 6, 'id_chuc_nang' => 58],
            ['id_quyen' => 6, 'id_chuc_nang' => 128],
            ['id_quyen' => 6, 'id_chuc_nang' => 67],
            ['id_quyen' => 6, 'id_chuc_nang' => 71],
            ['id_quyen' => 6, 'id_chuc_nang' => 75],
            ['id_quyen' => 6, 'id_chuc_nang' => 76],
            ['id_quyen' => 6, 'id_chuc_nang' => 77],
            ['id_quyen' => 6, 'id_chuc_nang' => 78],
            ['id_quyen' => 6, 'id_chuc_nang' => 79],
            ['id_quyen' => 6, 'id_chuc_nang' => 80],
            ['id_quyen' => 6, 'id_chuc_nang' => 120],
            ['id_quyen' => 6, 'id_chuc_nang' => 81],
            ['id_quyen' => 6, 'id_chuc_nang' => 85],
            ['id_quyen' => 6, 'id_chuc_nang' => 86],
            ['id_quyen' => 6, 'id_chuc_nang' => 87],
            ['id_quyen' => 6, 'id_chuc_nang' => 88],
            ['id_quyen' => 6, 'id_chuc_nang' => 89],
            ['id_quyen' => 6, 'id_chuc_nang' => 90],
            ['id_quyen' => 6, 'id_chuc_nang' => 91],
            ['id_quyen' => 6, 'id_chuc_nang' => 92],
            ['id_quyen' => 6, 'id_chuc_nang' => 93],
            ['id_quyen' => 6, 'id_chuc_nang' => 96],
            ['id_quyen' => 6, 'id_chuc_nang' => 97],
            ['id_quyen' => 6, 'id_chuc_nang' => 98],
            ['id_quyen' => 6, 'id_chuc_nang' => 109],
            ['id_quyen' => 6, 'id_chuc_nang' => 110],
            ['id_quyen' => 6, 'id_chuc_nang' => 111],
            ['id_quyen' => 6, 'id_chuc_nang' => 112],
            ['id_quyen' => 6, 'id_chuc_nang' => 113],
            ['id_quyen' => 6, 'id_chuc_nang' => 116],
            ['id_quyen' => 6, 'id_chuc_nang' => 117],
            ['id_quyen' => 6, 'id_chuc_nang' => 118],
            ['id_quyen' => 6, 'id_chuc_nang' => 119],
            ['id_quyen' => 6, 'id_chuc_nang' => 121],
            ['id_quyen' => 6, 'id_chuc_nang' => 122],
            ['id_quyen' => 6, 'id_chuc_nang' => 123],
            ['id_quyen' => 6, 'id_chuc_nang' => 124],
            ['id_quyen' => 6, 'id_chuc_nang' => 125],
            ['id_quyen' => 6, 'id_chuc_nang' => 126],
            ['id_quyen' => 6, 'id_chuc_nang' => 129],
            ['id_quyen' => 6, 'id_chuc_nang' => 130],

            // ==================== 7. BẢO VỆ ====================
            ['id_quyen' => 7, 'id_chuc_nang' => 35],
            ['id_quyen' => 7, 'id_chuc_nang' => 36],
            ['id_quyen' => 7, 'id_chuc_nang' => 123],
            ['id_quyen' => 7, 'id_chuc_nang' => 124],
            ['id_quyen' => 7, 'id_chuc_nang' => 125],
            ['id_quyen' => 7, 'id_chuc_nang' => 126],

            // ==================== 8. TẠP VỤ ====================
            ['id_quyen' => 8, 'id_chuc_nang' => 35],
            ['id_quyen' => 8, 'id_chuc_nang' => 36],
            ['id_quyen' => 8, 'id_chuc_nang' => 123],
            ['id_quyen' => 8, 'id_chuc_nang' => 124],
            ['id_quyen' => 8, 'id_chuc_nang' => 125],
            ['id_quyen' => 8, 'id_chuc_nang' => 126],

            // ==================== 9. KẾ TOÁN ====================
            ['id_quyen' => 9, 'id_chuc_nang' => 23],
            ['id_quyen' => 9, 'id_chuc_nang' => 24],
            ['id_quyen' => 9, 'id_chuc_nang' => 29],
            ['id_quyen' => 9, 'id_chuc_nang' => 30],
            ['id_quyen' => 9, 'id_chuc_nang' => 35],
            ['id_quyen' => 9, 'id_chuc_nang' => 36],
            ['id_quyen' => 9, 'id_chuc_nang' => 46],
            ['id_quyen' => 9, 'id_chuc_nang' => 47],
            ['id_quyen' => 9, 'id_chuc_nang' => 48],
            ['id_quyen' => 9, 'id_chuc_nang' => 49],
            ['id_quyen' => 9, 'id_chuc_nang' => 50],
            ['id_quyen' => 9, 'id_chuc_nang' => 51],
            ['id_quyen' => 9, 'id_chuc_nang' => 52],
            ['id_quyen' => 9, 'id_chuc_nang' => 53],
            ['id_quyen' => 9, 'id_chuc_nang' => 58],
            ['id_quyen' => 9, 'id_chuc_nang' => 128],
            ['id_quyen' => 9, 'id_chuc_nang' => 76],
            ['id_quyen' => 9, 'id_chuc_nang' => 81],
            ['id_quyen' => 9, 'id_chuc_nang' => 85],
            ['id_quyen' => 9, 'id_chuc_nang' => 86],
            ['id_quyen' => 9, 'id_chuc_nang' => 93],
            ['id_quyen' => 9, 'id_chuc_nang' => 96],
            ['id_quyen' => 9, 'id_chuc_nang' => 97],
            ['id_quyen' => 9, 'id_chuc_nang' => 98],
            ['id_quyen' => 9, 'id_chuc_nang' => 99],
            ['id_quyen' => 9, 'id_chuc_nang' => 100],
            ['id_quyen' => 9, 'id_chuc_nang' => 101],
            ['id_quyen' => 9, 'id_chuc_nang' => 102],
            ['id_quyen' => 9, 'id_chuc_nang' => 103],
            ['id_quyen' => 9, 'id_chuc_nang' => 104],
            ['id_quyen' => 9, 'id_chuc_nang' => 105],
            ['id_quyen' => 9, 'id_chuc_nang' => 106],
            ['id_quyen' => 9, 'id_chuc_nang' => 107],
            ['id_quyen' => 9, 'id_chuc_nang' => 108],
            ['id_quyen' => 9, 'id_chuc_nang' => 109],
            ['id_quyen' => 9, 'id_chuc_nang' => 110],
            ['id_quyen' => 9, 'id_chuc_nang' => 116],
            ['id_quyen' => 9, 'id_chuc_nang' => 117],
            ['id_quyen' => 9, 'id_chuc_nang' => 118],
            ['id_quyen' => 9, 'id_chuc_nang' => 123],
            ['id_quyen' => 9, 'id_chuc_nang' => 124],
            ['id_quyen' => 9, 'id_chuc_nang' => 125],
            ['id_quyen' => 9, 'id_chuc_nang' => 126],
            ['id_quyen' => 9, 'id_chuc_nang' => 127],
            ['id_quyen' => 9, 'id_chuc_nang' => 129],
            ['id_quyen' => 9, 'id_chuc_nang' => 130],
            ['id_quyen' => 9, 'id_chuc_nang' => 131],
        ]);

        // Gán động quyền cho Admin thường, Trưởng ca (129..131) và Thủ kho (tra theo slug_chuc_vu)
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

        $allCnIds = DB::table('chuc_nangs')->pluck('id')->all();
        $grantBySlug('admin', $allCnIds);
        $grantBySlug('truong-ca', [129, 130, 131, 132, 133, 134, 135, 136, 137, 138, 139, 140, 141]);
        $grantBySlug('thu-ngan', [138]);
        $grantBySlug('phuc-vu', [138]);
        $grantBySlug('ke-toan', [132, 135, 140, 141]);
        $grantBySlug('thu-kho', array_merge(range(23, 36), range(46, 52), [123, 124, 125, 126, 131, 132, 133, 135]));
    }
}

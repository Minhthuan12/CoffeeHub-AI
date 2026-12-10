<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PhanQuyenSeeder extends Seeder
{
    /**
     * Trả về ma trận slug_chuc_vu => danh sách id_chuc_nang chuẩn theo thiết kế hiện hành.
     */
    public static function rolePermissionsBySlug(): array
    {
        $allCnIds = DB::table('chuc_nangs')->pluck('id')->all();

        $kitchenBase = [29, 30, 35, 36, 46, 47, 53, 58, 128, 63, 85, 86, 109, 110, 114, 115, 118, 123, 124, 125, 126];
        $guardBase   = [35, 36, 123, 124, 125, 126];

        $truongCaIds = array_merge(
            [1, 7, 8, 15, 16],
            range(23, 34),
            range(35, 45),
            range(46, 52),
            range(53, 66),
            [128],
            range(67, 84),
            [116, 117, 120],
            range(85, 93),
            range(96, 122),
            [123, 124, 125, 126, 127],
            range(129, 141)
        );
        // Truong ca không có: 18,20,21,22,94,95 (và 94,95 không tồn tại; đảm bảo giao đúng với ChucNang)
        $truongCaIds = array_values(array_intersect(array_unique($truongCaIds), $allCnIds));

        $phucVuIds = [35, 36, 53, 58, 128, 67, 71, 76, 120, 81, 85, 86, 91, 109, 110, 111, 112, 113, 118, 119, 123, 124, 125, 126, 138];
        $thuNganIds = [
            35, 36, 53, 58, 128, 67, 71, 75,
            76, 77, 78, 79, 80, 120,
            81, 85, 86, 87, 88, 89, 90, 91, 92, 93, 96, 97, 98,
            109, 110, 111, 112, 113, 116, 117, 118, 119, 121, 122,
            123, 124, 125, 126, 129, 130, 138,
        ];
        $keToanIds = [
            23, 24, 29, 30, 35, 36,
            46, 47, 48, 49, 50, 51, 52,
            53, 58, 128, 76, 81, 85, 86,
            93, 96, 97, 98,
            99, 100, 101, 102, 103, 104, 105, 106, 107, 108,
            109, 110, 116, 117, 118,
            123, 124, 125, 126, 127, 129, 130, 131, 132, 135, 140, 141,
        ];
        $thuKhoIds = array_merge(range(23, 36), range(46, 52), [123, 124, 125, 126, 131, 132, 133, 135]);

        return [
            'admin'     => $allCnIds,
            'truong-ca' => $truongCaIds,
            'pha-che'   => $kitchenBase,
            'bep'       => $kitchenBase,
            'phuc-vu'   => $phucVuIds,
            'thu-ngan'  => $thuNganIds,
            'bao-ve'    => $guardBase,
            'tap-vu'    => $guardBase,
            'ke-toan'   => $keToanIds,
            'thu-kho'   => $thuKhoIds,
        ];
    }

    public function run(): void
    {
        DB::table('chi_tiet_phan_quyens')->delete();

        $now = now();
        $bySlug = self::rolePermissionsBySlug();
        $roles = DB::table('chuc_vus')->get()->groupBy('slug_chuc_vu');

        foreach ($bySlug as $slug => $cnIds) {
            foreach ($roles->get($slug, collect()) as $role) {
                $rows = [];
                foreach (array_unique($cnIds) as $cnId) {
                    $rows[] = [
                        'id_quyen'      => $role->id,
                        'id_chuc_nang'  => $cnId,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                }
                if (!empty($rows)) {
                    DB::table('chi_tiet_phan_quyens')->insert($rows);
                }
            }
        }
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChiTietKiemKe extends Model
{
    protected $table = 'chi_tiet_kiem_kes';

    protected $fillable = [
        'id_kiem_ke',
        'id_nguyen_lieu',
        'don_vi_tinh',
        'don_gia',
        'ton_he_thong',
        'ton_thuc_te',
        'chenh_lech',
        'gia_tri_chenh_lech',
        'ty_le_hao_hut',
        'giai_trinh',
    ];

    protected $casts = [
        'id_kiem_ke'         => 'integer',
        'id_nguyen_lieu'     => 'integer',
        'don_gia'            => 'float',
        'ton_he_thong'       => 'float',
        'ton_thuc_te'        => 'float',
        'chenh_lech'         => 'float',
        'gia_tri_chenh_lech' => 'float',
        'ty_le_hao_hut'      => 'float',
    ];
}

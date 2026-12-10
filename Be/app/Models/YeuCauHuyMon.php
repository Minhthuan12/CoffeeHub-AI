<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YeuCauHuyMon extends Model
{
    public const TRANG_THAI_CHO_DUYET = 0;
    public const TRANG_THAI_DA_DUYET  = 1;
    public const TRANG_THAI_TU_CHOI   = 2;

    public const HOAN_KHONG_CAN    = 0;
    public const HOAN_TIEN_MAT     = 1;
    public const HOAN_CHUYEN_KHOAN = 2;

    protected $table = 'yeu_cau_huy_mons';

    protected $fillable = [
        'id_hoa_don',
        'id_chi_tiet_hoa_don',
        'so_luong_huy',
        'don_gia',
        'thanh_tien_huy',
        'ly_do',
        'trang_thai',
        'nguoi_yeu_cau_id',
        'nguoi_duyet_id',
        'ly_do_tu_choi',
        'tong_tien_truoc',
        'tong_tien_sau',
        'hinh_thuc_hoan',
        'so_tien_hoan',
        'id_phien_ca',
        'duyet_luc',
    ];

    protected $casts = [
        'so_luong_huy'    => 'integer',
        'don_gia'         => 'float',
        'thanh_tien_huy'  => 'float',
        'trang_thai'      => 'integer',
        'tong_tien_truoc' => 'float',
        'tong_tien_sau'   => 'float',
        'hinh_thuc_hoan'  => 'integer',
        'so_tien_hoan'    => 'float',
        'duyet_luc'       => 'datetime',
    ];
}

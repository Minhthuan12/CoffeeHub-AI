<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChiTietHoaDon extends Model
{
    public const TRANG_THAI_CHUA_GUI      = 0;
    public const TRANG_THAI_DANG_PHA_CHE  = 1;
    public const TRANG_THAI_DA_XONG       = 2;
    public const TRANG_THAI_DA_HUY        = 3;

    protected $table = 'chi_tiet_hoa_dons';

    protected $fillable = [
        'id_chi_tiet_cha',
        'so_luong',
        'don_gia',
        'gia_von',
        'ghi_chu',
        'tuy_chon',
        'tinh_trang',
        'id_hoa_don',
        'id_san_pham',
    ];

    protected $casts = [
        'tuy_chon' => 'array',
    ];
}

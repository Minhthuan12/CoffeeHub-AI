<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KiemKe extends Model
{
    public const TRANG_THAI_NHAP = 0;
    public const TRANG_THAI_CHO_DUYET = 1;
    public const TRANG_THAI_DA_DUYET = 2;
    public const TRANG_THAI_DA_HUY = 3;

    protected $table = 'kiem_kes';

    protected $fillable = [
        'ma_phieu',
        'tieu_de',
        'tinh_trang',
        'nguoi_tao_id',
        'nguoi_duyet_id',
        'ghi_chu',
        'ly_do_tu_choi',
        'thoi_diem_tao_snapshot',
        'thoi_diem_gui_duyet',
        'thoi_diem_duyet',
    ];

    protected $casts = [
        'tinh_trang'             => 'integer',
        'nguoi_tao_id'           => 'integer',
        'nguoi_duyet_id'         => 'integer',
        'thoi_diem_tao_snapshot' => 'datetime',
        'thoi_diem_gui_duyet'    => 'datetime',
        'thoi_diem_duyet'        => 'datetime',
    ];
}

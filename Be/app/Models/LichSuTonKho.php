<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LichSuTonKho extends Model
{
    public $timestamps = false;

    public const LOAI_KIEM_KE = 'KIEM_KE';

    protected $table = 'lich_su_ton_khos';

    protected $fillable = [
        'id_nguyen_lieu',
        'loai_phieu',
        'id_tham_chieu',
        'ma_tham_chieu',
        'ton_truoc',
        'so_luong_thay_doi',
        'ton_sau',
        'nguoi_thuc_hien_id',
        'ghi_chu',
        'created_at',
    ];

    protected $casts = [
        'id_nguyen_lieu'     => 'integer',
        'id_tham_chieu'      => 'integer',
        'ton_truoc'          => 'float',
        'so_luong_thay_doi'  => 'float',
        'ton_sau'            => 'float',
        'nguoi_thuc_hien_id' => 'integer',
        'created_at'         => 'datetime',
    ];
}

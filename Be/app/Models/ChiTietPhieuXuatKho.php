<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChiTietPhieuXuatKho extends Model
{
    use SoftDeletes;

    protected $table = 'chi_tiet_phieu_xuat_khos';

    protected $fillable = [
        'id_phieu_xuat',
        'id_nguyen_lieu',
        'so_luong',
        'don_gia',
        'thanh_tien',
    ];

    public function phieuXuat()
    {
        return $this->belongsTo(PhieuXuatKho::class, 'id_phieu_xuat');
    }

    public function nguyenLieu()
    {
        return $this->belongsTo(NguyenLieu::class, 'id_nguyen_lieu');
    }
}

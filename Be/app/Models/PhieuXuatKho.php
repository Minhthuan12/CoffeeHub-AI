<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PhieuXuatKho extends Model
{
    use SoftDeletes;

    public const TINH_TRANG_NHAP = 0;
    public const TINH_TRANG_DA_XUAT = 1;

    protected $table = 'phieu_xuat_khos';

    protected $fillable = [
        'ma_phieu_xuat',
        'id_nhan_vien',
        'ly_do_xuat',
        'ghi_chu',
        'tong_tien_uoc_tinh',
        'tinh_trang',
    ];

    public function nhanVien()
    {
        return $this->belongsTo(NhanVien::class, 'id_nhan_vien');
    }

    public function chiTiet()
    {
        return $this->hasMany(ChiTietPhieuXuatKho::class, 'id_phieu_xuat');
    }
}

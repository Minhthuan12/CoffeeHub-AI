<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PhieuNhapKho extends Model
{
    use SoftDeletes;

    protected $table = 'phieu_nhap_khos';

    protected $fillable = [
        'ma_phieu_nhap',
        'tong_tien',
        'ghi_chu',
        'id_nhan_vien',
        'id_nha_cung_cap',
        'tinh_trang',
    ];

    public function nhanVien()
    {
        return $this->belongsTo(NhanVien::class, 'id_nhan_vien');
    }

    public function nhaCungCap()
    {
        return $this->belongsTo(NhaCungCap::class, 'id_nha_cung_cap');
    }

    public function chiTiet()
    {
        return $this->hasMany(ChiTietPhieuNhap::class, 'id_phieu_nhap');
    }
}

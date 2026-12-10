<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\SoftDeletes;

class KhachHang extends Authenticatable
{
    use Notifiable, SoftDeletes, HasApiTokens, HasFactory;

    public const TRANG_THAI_TAM_TAT = 0;
    public const TRANG_THAI_HOAT_DONG = 1;

    protected $table = 'khach_hangs';

    protected $fillable = [
        'email',
        'ho_va_ten',
        'password',
        'so_dien_thoai',
        'tinh_trang',
        'so_lan_sai',
        'khoa_den_luc',
        'diem_tich_luy',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password'     => 'hashed',
            'khoa_den_luc' => 'datetime',
        ];
    }

    /**
     * Quan hệ danh sách hóa đơn của khách hàng
     */
    public function hoaDons()
    {
        return $this->hasMany(HoaDon::class, 'id_khach_hang');
    }
}

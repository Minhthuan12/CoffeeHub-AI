<?php

namespace Database\Seeders;

use App\Models\ChiTietHoaDon;
use App\Models\ChiTietKiemKe;
use App\Models\ChiTietPhieuNhap;
use App\Models\HoaDon;
use App\Models\KhachHang;
use App\Models\KiemKe;
use App\Models\LichSuTonKho;
use App\Models\NguyenLieu;
use App\Models\NhanVien;
use App\Models\PhienCa;
use App\Models\PhieuNhapKho;
use App\Models\SanPham;
use App\Models\YeuCauHuyMon;
use App\Services\BomDeductionService;
use App\Services\ProductAvailabilityService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'DemoCoffee@2026';

    public function run(): void
    {
        mt_srand(20261210);
        $now = Carbon::now();

        // 1. Tạo tài khoản demo đầy đủ 10 chức vụ (mật khẩu chuẩn mạnh, is_master = 0)
        $roleSpecs = [
            ['slug' => 'admin',     'email' => 'admin.demo@demo.coffeehub.local',     'ten' => 'Demo Quản Trị Viên', 'sdt' => '0989000001'],
            ['slug' => 'truong-ca', 'email' => 'truongca.demo@demo.coffeehub.local',  'ten' => 'Demo Trưởng Ca',     'sdt' => '0989000002'],
            ['slug' => 'thu-ngan',  'email' => 'thungan.demo@demo.coffeehub.local',   'ten' => 'Demo Thu Ngân',      'sdt' => '0989000003'],
            ['slug' => 'pha-che',   'email' => 'phache.demo@demo.coffeehub.local',    'ten' => 'Demo Pha Chế',       'sdt' => '0989000004'],
            ['slug' => 'bep',       'email' => 'bep.demo@demo.coffeehub.local',       'ten' => 'Demo Bếp Bánh',      'sdt' => '0989000005'],
            ['slug' => 'phuc-vu',   'email' => 'phucvu.demo@demo.coffeehub.local',    'ten' => 'Demo Phục Vụ',       'sdt' => '0989000006'],
            ['slug' => 'ke-toan',   'email' => 'ketoan.demo@demo.coffeehub.local',    'ten' => 'Demo Kế Toán',       'sdt' => '0989000007'],
            ['slug' => 'thu-kho',   'email' => 'thukho.demo@demo.coffeehub.local',    'ten' => 'Demo Thủ Kho',       'sdt' => '0989000008'],
            ['slug' => 'bao-ve',    'email' => 'baove.demo@demo.coffeehub.local',     'ten' => 'Demo Bảo Vệ',        'sdt' => '0989000009'],
            ['slug' => 'tap-vu',    'email' => 'tapvu.demo@demo.coffeehub.local',     'ten' => 'Demo Tạp Vụ',        'sdt' => '0989000010'],
        ];

        $demoStaff = [];
        $pwHash = Hash::make(self::DEMO_PASSWORD);
        foreach ($roleSpecs as $spec) {
            $roleId = DB::table('chuc_vus')->where('slug_chuc_vu', $spec['slug'])->value('id');
            if (!$roleId) {
                continue;
            }
            $nv = NhanVien::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'ho_va_ten'         => $spec['ten'],
                    'password'          => $pwHash,
                    'so_dien_thoai'     => $spec['sdt'],
                    'tinh_trang'        => 1,
                    'so_lan_sai'        => 0,
                    'bi_khoa_dang_nhap' => false,
                    'khoa_den_luc'      => null,
                    'id_chuc_vu'        => $roleId,
                    'is_master'         => 0,
                ]
            );
            $demoStaff[$spec['slug']] = $nv;
        }

        // 2. Khách hàng thành viên demo (UC05, UC19)
        $kh1 = KhachHang::updateOrCreate(
            ['so_dien_thoai' => '0989100001'],
            [
                'ho_va_ten'     => 'Nguyễn Minh Anh (Demo)',
                'email'         => 'khach1@demo.coffeehub.local',
                'password'      => $pwHash,
                'diem_tich_luy' => 45,
                'tinh_trang'    => 1,
                'so_lan_sai'    => 0,
                'khoa_den_luc'  => null,
            ]
        );
        $kh2 = KhachHang::updateOrCreate(
            ['so_dien_thoai' => '0989100002'],
            [
                'ho_va_ten'     => 'Trần Quốc Bảo (Demo)',
                'email'         => 'khach2@demo.coffeehub.local',
                'password'      => $pwHash,
                'diem_tich_luy' => 22,
                'tinh_trang'    => 1,
                'so_lan_sai'    => 0,
                'khoa_den_luc'  => null,
            ]
        );

        // 3. Gán giá nhập hợp lý cho nguyên liệu (chỉ bổ sung nếu đang 0 hoặc thấp) để estimateCogs tính lãi gộp thực tế
        $defaultGiaNhap = [
            1 => 12000, 2 => 15000, 3 => 8000, 4 => 10000, 5 => 6000, 6 => 4000, 7 => 12000, 8 => 1500,
            9 => 9000, 10 => 14000, 11 => 14000, 12 => 16000, 13 => 12000, 14 => 9000, 15 => 25000,
            16 => 11000, 17 => 10000, 18 => 12000, 19 => 15000, 20 => 8000, 21 => 16000, 22 => 7000,
            23 => 12000, 24 => 12000, 25 => 10000, 26 => 14000, 27 => 11000, 28 => 7000, 29 => 12000,
            30 => 15000, 31 => 10000,
        ];
        foreach (NguyenLieu::all() as $nl) {
            if ((float) $nl->gia_nhap <= 0) {
                $nl->update(['gia_nhap' => $defaultGiaNhap[$nl->id] ?? 10000]);
            }
        }

        // 4. Đóng tất cả phiên ca cũ đang mở (nếu có), bảo đảm không bao giờ để ca mở sau khi seed
        PhienCa::where('trang_thai', PhienCa::TRANG_THAI_DANG_MO)->update([
            'trang_thai'        => PhienCa::TRANG_THAI_DA_CHOT,
            'thoi_gian_dong_ca' => $now->copy()->subDays(1),
        ]);

        // 5. Tạo 14 ngày phiên ca ĐÃ CHỐT + hóa đơn đã thanh toán rải theo khung giờ cao điểm
        $thuNganId  = $demoStaff['thu-ngan']->id ?? 4;
        $truongCaId = $demoStaff['truong-ca']->id ?? 2;
        $thuKhoId   = $demoStaff['thu-kho']->id ?? 1;

        $sizesCfg    = config('tuychon.sizes', []);
        $daCfg       = config('tuychon.da', []);
        $duongCfg    = config('tuychon.duong', []);
        $toppingsCfg = config('tuychon.toppings', []);

        $sizeCodes   = ['S', 'M', 'L'];
        $daCodes     = ['100%', '70%', '50%'];
        $duongCodes  = ['100%', '70%', '50%'];
        $toppingKeys = ['tran_chau_trang', 'tran_chau_den', 'thach_ca_phe', 'kem_cheese'];

        // Món chính hay bán (tránh SP 33 vì SP 33 sẽ được đặt ở trạng thái hết nguyên liệu cuối seeder)
        $products = SanPham::where('tinh_trang', 1)
            ->where('id', '!=', 33)
            ->orderBy('id')
            ->limit(15)
            ->get();
        $banIds = DB::table('bans')->pluck('id')->all() ?: [1];
        $vouchers = DB::table('vouchers')->get()->keyBy('ma_voucher');

        $peakHours = [8, 9, 10, 13, 14, 15, 19, 20];
        $shiftsByDay = [];
        $samplePaidHdForHuy = null;
        $sampleCtForHuy     = null;
        $totalOrdersCreated = 0;

        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            $day = $now->copy()->subDays($daysAgo);
            $moCaAt = $day->copy()->setTime(7, 0, 0);
            $dongCaAt = $daysAgo === 0
                ? $now->copy()->subMinutes(45)
                : $day->copy()->setTime(22, 0, 0);
            if ($dongCaAt->lte($moCaAt)) {
                $moCaAt = $dongCaAt->copy()->subHours(3);
            }

            $maCa = 'PC-' . $day->format('Ymd') . '-90' . str_pad((string) (14 - $daysAgo), 2, '0', STR_PAD_LEFT);
            $shift = PhienCa::create([
                'ma_phien_ca'           => $maCa,
                'id_nhan_vien'          => $thuNganId,
                'id_ca_lam_viec'        => 1,
                'thoi_gian_mo_ca'       => $moCaAt,
                'thoi_gian_dong_ca'     => $dongCaAt,
                'tien_dau_ca'           => 500000,
                'tong_thu_tien_mat'     => 0,
                'tong_thu_chuyen_khoan' => 0,
                'tong_doanh_thu'        => 0,
                'tien_mat_he_thong'     => 500000,
                'tien_mat_thuc_te'      => 500000,
                'tien_chenh_lech'       => 0,
                'so_luong_don_hang'     => 0,
                'so_luong_don_huy'      => 0,
                'ghi_chu'               => '[DEMO] Phiên ca lịch sử đã chốt',
                'trang_thai'            => PhienCa::TRANG_THAI_DA_CHOT,
                'created_at'            => $moCaAt,
                'updated_at'            => $dongCaAt,
            ]);
            $shiftsByDay[$daysAgo] = $shift;

            $ordersToday = $daysAgo === 0 ? 4 : mt_rand(4, 6);
            $cashSum     = 0.0;
            $qrSum       = 0.0;

            for ($k = 0; $k < $ordersToday; $k++) {
                $hr = $peakHours[mt_rand(0, count($peakHours) - 1)];
                $orderAt = $daysAgo === 0
                    ? $now->copy()->subMinutes(mt_rand(60, 240))
                    : $day->copy()->setTime($hr, mt_rand(0, 59), mt_rand(0, 59));

                $isCash = (mt_rand(1, 100) <= 55);
                $khachId = 1;
                if (mt_rand(1, 100) <= 35) {
                    $khachId = (mt_rand(0, 1) === 0) ? $kh1->id : $kh2->id;
                }

                $lineCount = mt_rand(2, 4);
                $chosenItems = [];
                $tienTruocGiam = 0;

                for ($l = 0; $l < $lineCount; $l++) {
                    $sp = $products[mt_rand(0, $products->count() - 1)];
                    $sizeCode = $sizeCodes[mt_rand(0, 2)];
                    $daCode   = $daCodes[mt_rand(0, 2)];
                    $duongCode= $duongCodes[mt_rand(0, 2)];

                    $sizeSnap = $sizesCfg[$sizeCode] ?? ['ma' => 'S', 'ten' => 'Size Nhỏ (S)', 'gia' => 0];
                    $daSnap   = $daCfg[$daCode] ?? ['ma' => '100%', 'ten' => '100% Đá', 'gia' => 0];
                    $duongSnap= $duongCfg[$duongCode] ?? ['ma' => '100%', 'ten' => '100% Đường', 'gia' => 0];

                    $tops = [];
                    $topFee = 0;
                    if (mt_rand(1, 100) <= 45) {
                        $tKey = $toppingKeys[mt_rand(0, count($toppingKeys) - 1)];
                        if (isset($toppingsCfg[$tKey])) {
                            $tops[] = $toppingsCfg[$tKey];
                            $topFee += (int) ($toppingsCfg[$tKey]['gia'] ?? 0);
                        }
                    }

                    $soLuong = mt_rand(1, 2);
                    $donGia = (int) $sp->gia_ban + (int) ($sizeSnap['gia'] ?? 0) + $topFee;
                    $unitCogs = BomDeductionService::estimateCogs((int) $sp->id, $sizeCode);
                    $lineCogs = round($unitCogs * $soLuong, 2);

                    $chosenItems[] = [
                        'id_san_pham' => $sp->id,
                        'so_luong'    => $soLuong,
                        'don_gia'     => $donGia,
                        'gia_von'     => $lineCogs,
                        'tuy_chon'    => [
                            'size'     => ['ma' => $sizeSnap['ma'], 'ten' => $sizeSnap['ten'], 'gia' => $sizeSnap['gia']],
                            'da'       => ['ma' => $daSnap['ma'], 'ten' => $daSnap['ten']],
                            'duong'    => ['ma' => $duongSnap['ma'], 'ten' => $duongSnap['ten']],
                            'toppings' => $tops,
                            'phu_thu'  => (int) ($sizeSnap['gia'] ?? 0) + $topFee,
                        ],
                    ];
                    $tienTruocGiam += ($donGia * $soLuong);
                }

                // Áp dụng voucher cho một số đơn đủ điều kiện
                $idVoucher = null;
                $soTienGiam = 0;
                if (mt_rand(1, 100) <= 30) {
                    $vCode = mt_rand(0, 1) === 0 ? 'ROCKER10' : 'CAFEK26';
                    $v = $vouchers->get($vCode);
                    if ($v && $tienTruocGiam >= (int) $v->don_hang_toi_thieu) {
                        $idVoucher = $v->id;
                        if ((int) $v->loai_giam === 1) {
                            $soTienGiam = (int) floor($tienTruocGiam * $v->so_giam_gia / 100);
                            if ($v->so_tien_toi_da) {
                                $soTienGiam = min($soTienGiam, (int) $v->so_tien_toi_da);
                            }
                        } else {
                            $soTienGiam = min((int) $v->so_giam_gia, $tienTruocGiam);
                        }
                    }
                }
                $tongTien = max(0, $tienTruocGiam - $soTienGiam);

                // Tạo hóa đơn đúng chuẩn HD-(1000 + id), không tạo HD-DEMO-
                $hd = HoaDon::create([
                    'ma_hoa_don'             => 'HD-TMP-' . $daysAgo . '-' . $k . '-' . mt_rand(100, 999),
                    'tien_truoc_giam'        => $tienTruocGiam,
                    'so_tien_giam'           => $soTienGiam,
                    'tong_tien'              => $tongTien,
                    'id_voucher'             => $idVoucher,
                    'phuong_thuc_thanh_toan' => $isCash ? 1 : 2,
                    'yeu_cau_tien_mat'       => 0,
                    'tinh_trang'             => HoaDon::TRANG_THAI_DA_THANH_TOAN,
                    'id_ban'                 => $banIds[mt_rand(0, count($banIds) - 1)],
                    'id_khach_hang'          => $khachId,
                    'id_phan_cong_ca_lam'    => 1,
                    'id_phien_ca'            => $shift->id,
                    'created_at'             => $orderAt,
                    'updated_at'             => $orderAt,
                ]);
                $hd->update(['ma_hoa_don' => 'HD-' . (1000 + $hd->id)]);
                $totalOrdersCreated++;

                foreach ($chosenItems as $itemData) {
                    $ct = ChiTietHoaDon::create([
                        'id_hoa_don'  => $hd->id,
                        'id_san_pham' => $itemData['id_san_pham'],
                        'so_luong'    => $itemData['so_luong'],
                        'don_gia'     => $itemData['don_gia'],
                        'gia_von'     => $itemData['gia_von'],
                        'tuy_chon'    => $itemData['tuy_chon'],
                        'ghi_chu'     => '[DEMO]',
                        'tinh_trang'  => ChiTietHoaDon::TRANG_THAI_DA_XONG,
                        'created_at'  => $orderAt,
                        'updated_at'  => $orderAt,
                    ]);

                    if ($daysAgo === 1 && $isCash && !$samplePaidHdForHuy) {
                        $samplePaidHdForHuy = $hd;
                        $sampleCtForHuy     = $ct;
                    }
                }

                if ($isCash) {
                    $cashSum += $tongTien;
                } else {
                    $qrSum += $tongTien;
                }
            }

            $shift->update([
                'tong_thu_tien_mat'     => $cashSum,
                'tong_thu_chuyen_khoan' => $qrSum,
                'tong_doanh_thu'        => $cashSum + $qrSum,
                'tien_mat_he_thong'     => 500000 + $cashSum,
                'tien_mat_thuc_te'      => 500000 + $cashSum,
                'tien_chenh_lech'       => 0,
                'so_luong_don_hang'     => $ordersToday,
            ]);
        }

        // 6. 2 phiếu nhập kho đã chốt (tinh_trang = 1)
        for ($idx = 1; $idx <= 2; $idx++) {
            $pnAt = $now->copy()->subDays(7 - $idx * 2);
            $pn = PhieuNhapKho::create([
                'ma_phieu_nhap'   => 'PN-DEMO-' . $pnAt->format('Ymd') . '-0' . $idx,
                'id_nhan_vien'    => $thuKhoId,
                'id_nha_cung_cap' => 1,
                'tong_tien'       => 600000,
                'ghi_chu'         => "[DEMO] Phiếu nhập bổ sung kho đợt {$idx}",
                'tinh_trang'      => 1,
                'created_at'      => $pnAt,
                'updated_at'      => $pnAt,
            ]);
            ChiTietPhieuNhap::create([
                'id_phieu_nhap'  => $pn->id,
                'id_nguyen_lieu' => $idx,
                'so_luong'       => 15,
                'don_gia'        => 40000,
                'thanh_tien'     => 600000,
                'created_at'     => $pnAt,
                'updated_at'     => $pnAt,
            ]);
        }

        // 7. 1 phiếu kiểm kê đã duyệt có hao hụt + lịch sử tồn kho
        $kkAt = $now->copy()->subDays(2);
        $kk = KiemKe::create([
            'ma_phieu'               => 'KK-' . $kkAt->format('Ymd') . '-901',
            'tieu_de'                => '[DEMO] Kiểm kê định kỳ nguyên liệu pha chế',
            'tinh_trang'             => KiemKe::TRANG_THAI_DA_DUYET,
            'nguoi_tao_id'           => $thuKhoId,
            'nguoi_duyet_id'         => $truongCaId,
            'ghi_chu'                => '[DEMO] Hao hụt thực tế do chiết rót & bay hơi',
            'thoi_diem_tao_snapshot' => $kkAt->copy()->subMinutes(40),
            'thoi_diem_gui_duyet'    => $kkAt->copy()->subMinutes(20),
            'thoi_diem_duyet'        => $kkAt,
        ]);
        ChiTietKiemKe::create([
            'id_kiem_ke'        => $kk->id,
            'id_nguyen_lieu'    => 1,
            'don_vi_tinh'       => 'kg',
            'don_gia'           => 12000,
            'ton_he_thong'      => 50.0,
            'ton_thuc_te'       => 46.5,
            'chenh_lech'        => -3.5,
            'gia_tri_chenh_lech'=> -42000,
            'ty_le_hao_hut'     => 7.00,
            'giai_trinh'        => '[DEMO] Hao hụt bã cà phê & cân lại cuối tuần',
        ]);
        LichSuTonKho::create([
            'id_nguyen_lieu'     => 1,
            'loai_phieu'         => LichSuTonKho::LOAI_KIEM_KE,
            'id_tham_chieu'      => $kk->id,
            'ma_tham_chieu'      => $kk->ma_phieu,
            'ton_truoc'          => 50.0,
            'so_luong_thay_doi'  => -3.5,
            'ton_sau'            => 46.5,
            'nguoi_thuc_hien_id' => $truongCaId,
            'ghi_chu'            => "[DEMO] Duyệt kiểm kê {$kk->ma_phieu}",
            'created_at'         => $kkAt,
        ]);

        // 8. 1 yêu cầu hủy món đã duyệt (hoàn tiền mặt trên hóa đơn demo hôm qua)
        if ($samplePaidHdForHuy && $sampleCtForHuy) {
            $ycAt = $now->copy()->subDay()->setTime(16, 20, 0);
            $soTienHoan = (float) $sampleCtForHuy->don_gia;
            $truoc = (float) $samplePaidHdForHuy->tong_tien;
            $sau = max(0, $truoc - $soTienHoan);

            $sampleCtForHuy->update([
                'tinh_trang' => ChiTietHoaDon::TRANG_THAI_DA_HUY,
            ]);
            $samplePaidHdForHuy->update([
                'tong_tien' => $sau,
            ]);

            YeuCauHuyMon::create([
                'id_hoa_don'          => $samplePaidHdForHuy->id,
                'id_chi_tiet_hoa_don' => $sampleCtForHuy->id,
                'so_luong_huy'        => $sampleCtForHuy->so_luong,
                'don_gia'             => $sampleCtForHuy->don_gia,
                'thanh_tien_huy'      => $soTienHoan,
                'ly_do'               => '[DEMO] Khách đổi ý ngay sau khi gửi bếp',
                'trang_thai'          => YeuCauHuyMon::TRANG_THAI_DA_DUYET,
                'nguoi_yeu_cau_id'    => $thuNganId,
                'nguoi_duyet_id'      => $truongCaId,
                'tong_tien_truoc'     => $truoc,
                'tong_tien_sau'       => $sau,
                'hinh_thuc_hoan'      => YeuCauHuyMon::HOAN_TIEN_MAT,
                'so_tien_hoan'        => $soTienHoan,
                'id_phien_ca'         => $shiftsByDay[1]->id,
                'duyet_luc'           => $ycAt,
            ]);
        }

        // 9. Chuẩn hóa tồn kho sau cùng: trên ngưỡng cảnh báo, CHỈ 1 NL sắp hết (id 24) & 1 NL = 0 (id 31 -> tắt món phụ SP 33)
        foreach (NguyenLieu::all() as $nl) {
            $healthy = max((float) $nl->muc_canh_bao * 3.0, 25.0);
            $nl->update(['so_luong_ton' => $healthy]);
        }
        NguyenLieu::where('id', 24)->update(['so_luong_ton' => 2.5]); // muc_canh_bao = 4.0 -> Cảnh báo sắp hết
        NguyenLieu::where('id', 31)->update(['so_luong_ton' => 0]);   // Tỏi Lý Sơn = 0 -> Tự tắt món phụ SP 33

        $syncRes = ProductAvailabilityService::syncByIngredientIds(NguyenLieu::pluck('id')->all());

        if ($this->command) {
            $this->command->info("DemoSeeder hoàn tất: {$totalOrdersCreated} hóa đơn (14 ngày), 14 phiên ca đã chốt, 2 phiếu nhập, 1 kiểm kê, 1 hủy món.");
            $this->command->info('Món tự tắt do hết NL=0: ' . (empty($syncRes['disabled']) ? 'Không có' : implode(', ', $syncRes['disabled'])));
        }
    }
}

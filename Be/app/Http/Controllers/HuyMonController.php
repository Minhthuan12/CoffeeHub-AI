<?php

namespace App\Http\Controllers;

use App\Models\ChiTietHoaDon;
use App\Models\ChiTietPhanQuyen;
use App\Models\HoaDon;
use App\Models\PhienCa;
use App\Models\Voucher;
use App\Models\YeuCauHuyMon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * UC29: Hủy món sau khi đã gửi bếp (có duyệt quản lý & nhật ký hoàn tiền).
 *
 * Hạn chế thiết kế: Nghiệp vụ UC29 đợt này CHỈ hỗ trợ HỦY MÓN, không hỗ trợ đổi món trực tiếp.
 * Khi khách muốn đổi món = hủy món cũ (theo luồng UC29) rồi thêm món mới theo luồng đặt món thường.
 */
class HuyMonController extends Controller
{
    private function userHasPermission($user, int $chucNangId): bool
    {
        if (!$user) {
            return false;
        }
        if ((int) ($user->is_master ?? 0) === 1) {
            return true;
        }
        return ChiTietPhanQuyen::where('id_quyen', $user->id_chuc_vu)
            ->where('id_chuc_nang', $chucNangId)
            ->exists();
    }

    /**
     * Danh sách yêu cầu / lịch sử hủy món + trạng thái quyền duyệt.
     */
    public function getData(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        $query = YeuCauHuyMon::join('hoa_dons', 'yeu_cau_huy_mons.id_hoa_don', '=', 'hoa_dons.id')
            ->leftJoin('bans', 'hoa_dons.id_ban', '=', 'bans.id')
            ->join('chi_tiet_hoa_dons', 'yeu_cau_huy_mons.id_chi_tiet_hoa_don', '=', 'chi_tiet_hoa_dons.id')
            ->join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
            ->leftJoin('nhan_viens as nv_yc', 'yeu_cau_huy_mons.nguoi_yeu_cau_id', '=', 'nv_yc.id')
            ->leftJoin('nhan_viens as nv_duyet', 'yeu_cau_huy_mons.nguoi_duyet_id', '=', 'nv_duyet.id')
            ->leftJoin('phien_cas', 'yeu_cau_huy_mons.id_phien_ca', '=', 'phien_cas.id')
            ->select(
                'yeu_cau_huy_mons.*',
                'hoa_dons.ma_hoa_don',
                'hoa_dons.tinh_trang as hoa_don_tinh_trang',
                'hoa_dons.phuong_thuc_thanh_toan as hoa_don_phuong_thuc',
                'bans.ten_ban',
                'san_phams.ten_san_pham',
                'chi_tiet_hoa_dons.so_luong as so_luong_hien_tai',
                'chi_tiet_hoa_dons.tinh_trang as chi_tiet_tinh_trang',
                'nv_yc.ho_va_ten as ten_nguoi_yeu_cau',
                'nv_duyet.ho_va_ten as ten_nguoi_duyet',
                'phien_cas.ma_phien_ca'
            )
            ->orderBy('yeu_cau_huy_mons.id', 'desc');

        if ($request->filled('trang_thai')) {
            $query->where('yeu_cau_huy_mons.trang_thai', (int) $request->trang_thai);
        }
        if ($request->filled('tu_ngay')) {
            $query->whereDate('yeu_cau_huy_mons.created_at', '>=', $request->tu_ngay);
        }
        if ($request->filled('den_ngay')) {
            $query->whereDate('yeu_cau_huy_mons.created_at', '<=', $request->den_ngay);
        }

        $data = $query->get();
        $pendingCount = YeuCauHuyMon::where('trang_thai', YeuCauHuyMon::TRANG_THAI_CHO_DUYET)->count();

        return response()->json([
            'status'        => 1,
            'data'          => $data,
            'pending_count' => $pendingCount,
            'can_approve'   => $this->userHasPermission($user, 139),
        ]);
    }

    /**
     * Tạo yêu cầu hủy món (quyền 138). Nếu người tạo đồng thời có quyền 139 thì tự động duyệt ngay (ghi đủ log).
     */
    public function yeuCau(Request $request)
    {
        $request->validate([
            'id_chi_tiet_hoa_don' => 'required|integer|exists:chi_tiet_hoa_dons,id',
            'so_luong_huy'        => 'required|integer|min:1',
            'ly_do'               => 'required|string|min:2|max:1000',
            'hinh_thuc_hoan'      => 'nullable|integer|in:0,1,2',
        ], [
            'ly_do.required'        => 'Vui lòng nhập lý do hủy món.',
            'so_luong_huy.min'      => 'Số lượng hủy tối thiểu là 1.',
        ]);

        $user = Auth::guard('sanctum')->user();
        $canApprove = $this->userHasPermission($user, 139);
        $soLuongHuy = (int) $request->so_luong_huy;
        $lyDo = trim((string) $request->ly_do);
        $requestedRefundMode = $request->filled('hinh_thuc_hoan') ? (int) $request->hinh_thuc_hoan : null;

        $res = DB::transaction(function () use ($request, $user, $canApprove, $soLuongHuy, $lyDo, $requestedRefundMode) {
            $ct = ChiTietHoaDon::where('id', $request->id_chi_tiet_hoa_don)->lockForUpdate()->first();
            if (!$ct) {
                return ['error' => true, 'code' => 404, 'message' => 'Không tìm thấy dòng món!'];
            }

            $hoaDon = HoaDon::where('id', $ct->id_hoa_don)->lockForUpdate()->first();
            if (!$hoaDon) {
                return ['error' => true, 'code' => 404, 'message' => 'Không tìm thấy hóa đơn!'];
            }

            if ((int) $ct->tinh_trang === ChiTietHoaDon::TRANG_THAI_DA_XONG) {
                return ['error' => true, 'code' => 422, 'message' => 'Món này bếp đã hoàn thành, không thể hủy!'];
            }
            if ((int) $ct->tinh_trang === ChiTietHoaDon::TRANG_THAI_DA_HUY) {
                return ['error' => true, 'code' => 422, 'message' => 'Dòng món này đã được hủy trước đó!'];
            }

            if ($soLuongHuy > (int) $ct->so_luong) {
                return ['error' => true, 'code' => 422, 'message' => "Số lượng hủy ({$soLuongHuy}) vượt quá số lượng hiện tại ({$ct->so_luong})!"];
            }

            $existsPending = YeuCauHuyMon::where('id_chi_tiet_hoa_don', $ct->id)
                ->where('trang_thai', YeuCauHuyMon::TRANG_THAI_CHO_DUYET)
                ->exists();
            if ($existsPending) {
                return ['error' => true, 'code' => 422, 'message' => 'Dòng món này đang có một yêu cầu hủy chờ duyệt!'];
            }

            $donGia = (float) $ct->don_gia;
            $thanhTienHuy = round($donGia * $soLuongHuy, 2);

            $yc = YeuCauHuyMon::create([
                'id_hoa_don'          => $hoaDon->id,
                'id_chi_tiet_hoa_don' => $ct->id,
                'so_luong_huy'        => $soLuongHuy,
                'don_gia'             => $donGia,
                'thanh_tien_huy'      => $thanhTienHuy,
                'ly_do'               => $lyDo,
                'trang_thai'          => YeuCauHuyMon::TRANG_THAI_CHO_DUYET,
                'nguoi_yeu_cau_id'    => $user->id,
                'tong_tien_truoc'     => (float) $hoaDon->tong_tien,
                'so_tien_hoan'        => 0,
            ]);

            $isPaid = (int) $hoaDon->tinh_trang === HoaDon::TRANG_THAI_DA_THANH_TOAN;
            if ($canApprove && (!$isPaid || in_array($requestedRefundMode, [1, 2], true))) {
                $refundMode = $isPaid ? $requestedRefundMode : YeuCauHuyMon::HOAN_KHONG_CAN;
                return $this->approveLocked($yc, $ct, $hoaDon, $user, $refundMode, true);
            }

            return [
                'error'         => false,
                'auto_approved' => false,
                'data'          => $yc,
                'message'       => 'Đã gửi yêu cầu hủy món! Đang chờ quản lý duyệt.',
            ];
        });

        if (!empty($res['error'])) {
            return response()->json(['status' => 0, 'message' => $res['message']], $res['code']);
        }

        return response()->json([
            'status'        => 1,
            'auto_approved' => (bool) ($res['auto_approved'] ?? false),
            'message'       => $res['message'],
            'data'          => $res['data'],
        ]);
    }

    /**
     * Quản lý duyệt yêu cầu hủy món (quyền 139).
     */
    public function duyet(Request $request)
    {
        $request->validate([
            'id'             => 'required|integer|exists:yeu_cau_huy_mons,id',
            'hinh_thuc_hoan' => 'nullable|integer|in:0,1,2',
        ]);

        $user = Auth::guard('sanctum')->user();
        $requestedRefundMode = $request->filled('hinh_thuc_hoan') ? (int) $request->hinh_thuc_hoan : null;

        $res = DB::transaction(function () use ($request, $user, $requestedRefundMode) {
            $yc = YeuCauHuyMon::where('id', $request->id)->lockForUpdate()->first();
            if (!$yc) {
                return ['error' => true, 'code' => 404, 'message' => 'Không tìm thấy yêu cầu hủy món!'];
            }
            if ((int) $yc->trang_thai !== YeuCauHuyMon::TRANG_THAI_CHO_DUYET) {
                return ['error' => true, 'code' => 422, 'message' => 'Yêu cầu này đã được xử lý trước đó!'];
            }

            $ct = ChiTietHoaDon::where('id', $yc->id_chi_tiet_hoa_don)->lockForUpdate()->first();
            $hoaDon = HoaDon::where('id', $yc->id_hoa_don)->lockForUpdate()->first();
            if (!$ct || !$hoaDon) {
                return ['error' => true, 'code' => 404, 'message' => 'Không tìm thấy dòng món hoặc hóa đơn!'];
            }

            // Kiểm tra lại tình trạng bếp tại thời điểm duyệt
            if ((int) $ct->tinh_trang === ChiTietHoaDon::TRANG_THAI_DA_XONG) {
                $yc->update([
                    'trang_thai'     => YeuCauHuyMon::TRANG_THAI_TU_CHOI,
                    'nguoi_duyet_id' => $user->id,
                    'ly_do_tu_choi'  => 'Bếp đã hoàn thành món',
                    'duyet_luc'      => now(),
                ]);
                return [
                    'error'         => true,
                    'code'          => 422,
                    'auto_rejected' => true,
                    'data'          => $yc,
                    'message'       => 'Bếp đã hoàn thành món! Yêu cầu hủy tự động bị từ chối.',
                ];
            }

            if ((int) $ct->tinh_trang === ChiTietHoaDon::TRANG_THAI_DA_HUY || (int) $yc->so_luong_huy > (int) $ct->so_luong) {
                return ['error' => true, 'code' => 422, 'message' => 'Số lượng món hiện tại không đủ để duyệt hủy!'];
            }

            return $this->approveLocked($yc, $ct, $hoaDon, $user, $requestedRefundMode, false);
        });

        if (!empty($res['error'])) {
            return response()->json([
                'status'        => 0,
                'auto_rejected' => (bool) ($res['auto_rejected'] ?? false),
                'data'          => $res['data'] ?? null,
                'message'       => $res['message'],
            ], $res['code']);
        }

        return response()->json([
            'status'  => 1,
            'message' => $res['message'],
            'data'    => $res['data'],
        ]);
    }

    /**
     * Quản lý từ chối yêu cầu hủy món (quyền 139).
     */
    public function tuChoi(Request $request)
    {
        $request->validate([
            'id'           => 'required|integer|exists:yeu_cau_huy_mons,id',
            'ly_do_tu_choi'=> 'required|string|min:2|max:1000',
        ], [
            'ly_do_tu_choi.required' => 'Vui lòng nhập lý do từ chối.',
        ]);

        $user = Auth::guard('sanctum')->user();

        $res = DB::transaction(function () use ($request, $user) {
            $yc = YeuCauHuyMon::where('id', $request->id)->lockForUpdate()->first();
            if (!$yc) {
                return ['error' => true, 'code' => 404, 'message' => 'Không tìm thấy yêu cầu hủy món!'];
            }
            if ((int) $yc->trang_thai !== YeuCauHuyMon::TRANG_THAI_CHO_DUYET) {
                return ['error' => true, 'code' => 422, 'message' => 'Yêu cầu này đã được xử lý trước đó!'];
            }

            $yc->update([
                'trang_thai'     => YeuCauHuyMon::TRANG_THAI_TU_CHOI,
                'nguoi_duyet_id' => $user->id,
                'ly_do_tu_choi'  => trim((string) $request->ly_do_tu_choi),
                'duyet_luc'      => now(),
            ]);

            return ['error' => false, 'data' => $yc];
        });

        if (!empty($res['error'])) {
            return response()->json(['status' => 0, 'message' => $res['message']], $res['code']);
        }

        return response()->json([
            'status'  => 1,
            'message' => 'Đã từ chối yêu cầu hủy món!',
            'data'    => $res['data'],
        ]);
    }

    private function approveLocked(
        YeuCauHuyMon $yc,
        ChiTietHoaDon $ct,
        HoaDon $hoaDon,
        $approver,
        ?int $requestedRefundMode,
        bool $isAutoApproved
    ): array {
        $isPaid = (int) $hoaDon->tinh_trang === HoaDon::TRANG_THAI_DA_THANH_TOAN;
        if ($isPaid) {
            if (!in_array($requestedRefundMode, [YeuCauHuyMon::HOAN_TIEN_MAT, YeuCauHuyMon::HOAN_CHUYEN_KHOAN], true)) {
                return [
                    'error'   => true,
                    'code'    => 422,
                    'message' => 'Hóa đơn đã thanh toán, vui lòng chọn hình thức hoàn tiền (Tiền mặt hoặc Chuyển khoản)!',
                ];
            }
            $hinhThucHoan = $requestedRefundMode;
        } else {
            $hinhThucHoan = YeuCauHuyMon::HOAN_KHONG_CAN;
        }

        $remaining = (int) $ct->so_luong - (int) $yc->so_luong_huy;
        if ($remaining > 0) {
            $ct->so_luong = $remaining;
        } else {
            $ct->tinh_trang = ChiTietHoaDon::TRANG_THAI_DA_HUY;
        }
        $ct->save();

        // Tính lại tổng hóa đơn từ các dòng CHƯA HỦY
        $tongTruocGiam = (float) ChiTietHoaDon::where('id_hoa_don', $hoaDon->id)
            ->where('tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
            ->selectRaw('COALESCE(SUM(so_luong * don_gia), 0) as tong')
            ->value('tong');

        // Kiểm tra lại điều kiện tối thiểu & mức giảm của voucher đang áp dụng
        $idVoucher = $hoaDon->id_voucher;
        $soTienGiam = 0.0;
        if ($idVoucher) {
            $voucher = Voucher::withTrashed()->find($idVoucher);
            if (!$voucher || $tongTruocGiam <= 0 || ($voucher->don_hang_toi_thieu && $tongTruocGiam < $voucher->don_hang_toi_thieu)) {
                $idVoucher = null;
                $soTienGiam = 0.0;
            } else {
                if ((int) $voucher->loai_giam === 1) {
                    $soTienGiam = $tongTruocGiam * $voucher->so_giam_gia / 100;
                    if ($voucher->so_tien_toi_da && $soTienGiam > $voucher->so_tien_toi_da) {
                        $soTienGiam = (float) $voucher->so_tien_toi_da;
                    }
                } else {
                    $soTienGiam = (float) $voucher->so_giam_gia;
                }
                $soTienGiam = min($soTienGiam, $tongTruocGiam);
            }
        }

        $tongTienTruoc = (float) $hoaDon->tong_tien;
        $tongTienSau = max(0, round($tongTruocGiam - $soTienGiam, 2));

        $hoaDon->update([
            'tien_truoc_giam' => $tongTruocGiam,
            'id_voucher'      => $idVoucher,
            'so_tien_giam'    => $soTienGiam,
            'tong_tien'       => $tongTienSau,
        ]);

        $soTienHoan = $isPaid ? max(0, round($tongTienTruoc - $tongTienSau, 2)) : 0.0;

        // Phiên ca đang mở của người duyệt (hoặc ca đang mở hiện hành nếu quản lý không mở ca riêng)
        $idPhienCa = PhienCa::where('id_nhan_vien', $approver->id)
            ->where('trang_thai', PhienCa::TRANG_THAI_DANG_MO)
            ->latest()
            ->value('id')
            ?? PhienCa::where('trang_thai', PhienCa::TRANG_THAI_DANG_MO)->latest()->value('id');

        $yc->update([
            'trang_thai'      => YeuCauHuyMon::TRANG_THAI_DA_DUYET,
            'nguoi_duyet_id'  => $approver->id,
            'tong_tien_truoc' => $tongTienTruoc,
            'tong_tien_sau'   => $tongTienSau,
            'hinh_thuc_hoan'  => $hinhThucHoan,
            'so_tien_hoan'    => $soTienHoan,
            'id_phien_ca'     => $idPhienCa,
            'duyet_luc'       => now(),
        ]);

        return [
            'error'         => false,
            'auto_approved' => $isAutoApproved,
            'data'          => $yc->fresh(),
            'message'       => $isAutoApproved
                ? 'Đã tạo yêu cầu và duyệt hủy món ngay!'
                : 'Đã duyệt yêu cầu hủy món thành công!',
        ];
    }
}

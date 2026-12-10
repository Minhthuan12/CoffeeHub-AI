<?php

namespace App\Http\Controllers;

use App\Http\Requests\ThemMoiPhanCongCaLamRequest;
use App\Http\Requests\UpdatePhanCongCaLamRequest;
use App\Models\CaLamViec;
use App\Models\NhanVien;
use App\Models\PhanCongCaLam;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PhanCongCaLamController extends Controller
{
    public function getData(Request $request)
    {
        $query = PhanCongCaLam::join('nhan_viens', 'phan_cong_ca_lams.id_nhan_vien', '=', 'nhan_viens.id')
            ->join('ca_lam_viecs', 'phan_cong_ca_lams.id_ca_lam_viec', '=', 'ca_lam_viecs.id')
            ->select(
                'phan_cong_ca_lams.*',
                'phan_cong_ca_lams.ngay_lam_viec as ngay_lam',
                'nhan_viens.ho_va_ten',
                'ca_lam_viecs.ten_ca',
                'ca_lam_viecs.gio_bat_dau',
                'ca_lam_viecs.gio_ket_thuc'
            )
            ->orderByDesc('phan_cong_ca_lams.ngay_lam_viec')
            ->orderBy('ca_lam_viecs.gio_bat_dau');

        if ($request->filled('ngay_lam_viec')) {
            $query->whereDate('phan_cong_ca_lams.ngay_lam_viec', $request->ngay_lam_viec);
        }

        return response()->json([
            'status' => 1,
            'data'   => $query->get(),
        ]);
    }

    public function store(ThemMoiPhanCongCaLamRequest $request)
    {
        $ngayLam = $request->ngay_lam_viec ?? $request->ngay_lam ?? Carbon::today()->format('Y-m-d');

        if ($conflict = $this->findConflictingShift($request->id_nhan_vien, $ngayLam, $request->id_ca_lam_viec)) {
            return response()->json([
                'status'  => 0,
                'message' => $conflict,
            ]);
        }

        PhanCongCaLam::create([
            'ghi_chu'        => $request->ghi_chu,
            'tinh_trang'     => $request->tinh_trang,
            'id_nhan_vien'   => $request->id_nhan_vien,
            'id_ca_lam_viec' => $request->id_ca_lam_viec,
            'ngay_lam_viec'  => $ngayLam,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã thêm phân công ca làm thành công!',
        ]);
    }

    public function update(UpdatePhanCongCaLamRequest $request)
    {
        $item = PhanCongCaLam::find($request->id);
        if (!$item) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không tìm thấy phân công ca làm!',
            ]);
        }

        $ngayLam = $request->ngay_lam_viec ?? $request->ngay_lam ?? $item->ngay_lam_viec;

        if ($conflict = $this->findConflictingShift($request->id_nhan_vien, $ngayLam, $request->id_ca_lam_viec, $item->id)) {
            return response()->json([
                'status'  => 0,
                'message' => $conflict,
            ]);
        }

        $item->update([
            'ghi_chu'        => $request->ghi_chu,
            'tinh_trang'     => $request->tinh_trang,
            'id_nhan_vien'   => $request->id_nhan_vien,
            'id_ca_lam_viec' => $request->id_ca_lam_viec,
            'ngay_lam_viec'  => $ngayLam,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Cập nhật phân công ca làm thành công!',
        ]);
    }

    public function destroy(Request $request)
    {
        $item = PhanCongCaLam::find($request->id);
        if ($item) {
            $item->delete();
            return response()->json([
                'status'  => 1,
                'message' => 'Xóa phân công ca làm thành công!',
            ]);
        }

        return response()->json([
            'status'  => 0,
            'message' => 'Không tìm thấy dữ liệu!',
        ]);
    }

    public function changeStatus(Request $request)
    {
        $item = PhanCongCaLam::find($request->id);
        if ($item) {
            $item->tinh_trang = $item->tinh_trang == PhanCongCaLam::TRANG_THAI_HOAT_DONG
                ? PhanCongCaLam::TRANG_THAI_TAM_TAT
                : PhanCongCaLam::TRANG_THAI_HOAT_DONG;
            $item->save();

            return response()->json([
                'status'  => 1,
                'message' => 'Đã thay đổi trạng thái phân công ca làm!',
            ]);
        }

        return response()->json([
            'status'  => 0,
            'message' => 'Không tìm thấy dữ liệu!',
        ]);
    }

    /**
     * Lấy lịch làm việc theo tuần cho cả cá nhân & công ty (FE PhanCongCaLam)
     */
    public function lichTuan(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        $tuNgay = $request->input('tu_ngay') ?: Carbon::now()->startOfWeek()->format('Y-m-d');
        $denNgay = $request->input('den_ngay') ?: Carbon::now()->endOfWeek()->format('Y-m-d');

        $records = PhanCongCaLam::join('nhan_viens', 'phan_cong_ca_lams.id_nhan_vien', '=', 'nhan_viens.id')
            ->join('ca_lam_viecs', 'phan_cong_ca_lams.id_ca_lam_viec', '=', 'ca_lam_viecs.id')
            ->where('phan_cong_ca_lams.tinh_trang', PhanCongCaLam::TRANG_THAI_HOAT_DONG)
            ->whereDate('phan_cong_ca_lams.ngay_lam_viec', '>=', $tuNgay)
            ->whereDate('phan_cong_ca_lams.ngay_lam_viec', '<=', $denNgay)
            ->select(
                'phan_cong_ca_lams.id',
                'phan_cong_ca_lams.id_nhan_vien',
                'phan_cong_ca_lams.id_ca_lam_viec',
                'phan_cong_ca_lams.ngay_lam_viec as ngay_lam',
                'phan_cong_ca_lams.ghi_chu',
                'phan_cong_ca_lams.tinh_trang',
                'nhan_viens.ho_va_ten',
                'ca_lam_viecs.ten_ca'
            )
            ->get();

        $lichCaNhan = $user
            ? $records->where('id_nhan_vien', $user->id)->values()
            : collect([]);

        return response()->json([
            'status'       => 1,
            'lich_ca_nhan' => $lichCaNhan,
            'lich_cong_ty' => $records,
        ]);
    }

    /**
     * Nhân viên tự đăng ký / hủy đăng ký ca làm cá nhân
     */
    public function dangKyCaNhan(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        if (!$user) {
            return response()->json([
                'status'  => 0,
                'message' => 'Bạn chưa đăng nhập!',
            ], 401);
        }

        $request->validate([
            'ngay_lam'       => 'required|date',
            'id_ca_lam_viec' => 'required|integer|exists:ca_lam_viecs,id',
            'dang_ky'        => 'required|boolean',
        ]);

        $ngayLam = $request->ngay_lam;
        $idCa = (int)$request->id_ca_lam_viec;

        if ($request->boolean('dang_ky')) {
            $existing = PhanCongCaLam::where('id_nhan_vien', $user->id)
                ->where('id_ca_lam_viec', $idCa)
                ->whereDate('ngay_lam_viec', $ngayLam)
                ->first();

            if ($existing) {
                $existing->update(['tinh_trang' => PhanCongCaLam::TRANG_THAI_HOAT_DONG]);
                return response()->json([
                    'status'  => 1,
                    'message' => 'Đã đăng ký ca làm thành công!',
                ]);
            }

            if ($conflict = $this->findConflictingShift($user->id, $ngayLam, $idCa)) {
                return response()->json([
                    'status'  => 0,
                    'message' => $conflict,
                ]);
            }

            PhanCongCaLam::create([
                'id_nhan_vien'   => $user->id,
                'id_ca_lam_viec' => $idCa,
                'ngay_lam_viec'  => $ngayLam,
                'ghi_chu'        => 'Nhân viên tự đăng ký',
                'tinh_trang'     => PhanCongCaLam::TRANG_THAI_HOAT_DONG,
            ]);

            return response()->json([
                'status'  => 1,
                'message' => 'Đã đăng ký ca làm thành công!',
            ]);
        }

        PhanCongCaLam::where('id_nhan_vien', $user->id)
            ->where('id_ca_lam_viec', $idCa)
            ->whereDate('ngay_lam_viec', $ngayLam)
            ->delete();

        return response()->json([
            'status'  => 1,
            'message' => 'Đã hủy đăng ký ca làm!',
        ]);
    }

    /**
     * Quản lý phân công danh sách nhân viên cho một ca làm trong ngày
     */
    public function phanCongCongTy(Request $request)
    {
        $request->validate([
            'ngay_lam'          => 'required|date',
            'id_ca_lam_viec'    => 'required|integer|exists:ca_lam_viecs,id',
            'id_nhan_vien_list' => 'present|array',
        ]);

        $ngayLam = $request->ngay_lam;
        $idCa = (int)$request->id_ca_lam_viec;
        $nvIds = array_values(array_unique(array_map('intval', $request->id_nhan_vien_list ?? [])));

        // Kiểm tra xung đột lịch trùng giờ trước khi lưu
        foreach ($nvIds as $nvId) {
            if ($conflict = $this->findConflictingShift($nvId, $ngayLam, $idCa)) {
                return response()->json([
                    'status'  => 0,
                    'message' => $conflict,
                ]);
            }
        }

        DB::transaction(function () use ($ngayLam, $idCa, $nvIds) {
            // Xóa các nhân viên không còn trong danh sách được chọn cho ca này
            PhanCongCaLam::whereDate('ngay_lam_viec', $ngayLam)
                ->where('id_ca_lam_viec', $idCa)
                ->when(!empty($nvIds), fn($q) => $q->whereNotIn('id_nhan_vien', $nvIds))
                ->delete();

            if (empty($nvIds)) {
                PhanCongCaLam::whereDate('ngay_lam_viec', $ngayLam)
                    ->where('id_ca_lam_viec', $idCa)
                    ->delete();
                return;
            }

            foreach ($nvIds as $nvId) {
                $existing = PhanCongCaLam::withTrashed()
                    ->whereDate('ngay_lam_viec', $ngayLam)
                    ->where('id_ca_lam_viec', $idCa)
                    ->where('id_nhan_vien', $nvId)
                    ->first();

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update(['tinh_trang' => PhanCongCaLam::TRANG_THAI_HOAT_DONG]);
                } else {
                    PhanCongCaLam::create([
                        'id_nhan_vien'   => $nvId,
                        'id_ca_lam_viec' => $idCa,
                        'ngay_lam_viec'  => $ngayLam,
                        'ghi_chu'        => 'Quản lý phân công',
                        'tinh_trang'     => PhanCongCaLam::TRANG_THAI_HOAT_DONG,
                    ]);
                }
            }
        });

        return response()->json([
            'status'  => 1,
            'message' => 'Cập nhật phân công ca làm thành công!',
        ]);
    }

    /**
     * Kiểm tra nhân viên có bị xếp 2 ca chồng chéo giờ trong cùng ngày hay không
     */
    private function findConflictingShift(int $idNhanVien, string $ngayLam, int $idCaMoi, ?int $ignoreId = null): ?string
    {
        $caMoi = CaLamViec::find($idCaMoi);
        if (!$caMoi) {
            return 'Ca làm việc không tồn tại!';
        }

        $assignments = PhanCongCaLam::join('ca_lam_viecs', 'phan_cong_ca_lams.id_ca_lam_viec', '=', 'ca_lam_viecs.id')
            ->where('phan_cong_ca_lams.id_nhan_vien', $idNhanVien)
            ->whereDate('phan_cong_ca_lams.ngay_lam_viec', $ngayLam)
            ->where('phan_cong_ca_lams.tinh_trang', PhanCongCaLam::TRANG_THAI_HOAT_DONG)
            ->where('phan_cong_ca_lams.id_ca_lam_viec', '!=', $idCaMoi)
            ->when($ignoreId, fn($q) => $q->where('phan_cong_ca_lams.id', '!=', $ignoreId))
            ->select('ca_lam_viecs.ten_ca', 'ca_lam_viecs.gio_bat_dau', 'ca_lam_viecs.gio_ket_thuc')
            ->get();

        $startNew = strtotime($caMoi->gio_bat_dau);
        $endNew = strtotime($caMoi->gio_ket_thuc);

        foreach ($assignments as $as) {
            $startOld = strtotime($as->gio_bat_dau);
            $endOld = strtotime($as->gio_ket_thuc);
            if ($startNew < $endOld && $endNew > $startOld) {
                $nv = NhanVien::find($idNhanVien);
                $tenNv = $nv ? $nv->ho_va_ten : "Nhân viên #{$idNhanVien}";
                return "Xung đột lịch: {$tenNv} đã được xếp {$as->ten_ca} ({$as->gio_bat_dau} - {$as->gio_ket_thuc}) trùng giờ trong ngày {$ngayLam}!";
            }
        }

        return null;
    }
}

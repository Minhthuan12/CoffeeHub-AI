<?php

namespace App\Http\Controllers;

use App\Models\ChiTietKiemKe;
use App\Models\ChiTietPhanQuyen;
use App\Models\KiemKe;
use App\Models\LichSuTonKho;
use App\Models\NguyenLieu;
use App\Services\ProductAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class KiemKeKhoController extends Controller
{
    /**
     * Lấy danh sách phiếu kiểm kê kèm tổng giá trị hao hụt / dư và quyền hiện tại của user.
     */
    public function getData(Request $request)
    {
        $query = KiemKe::leftJoin('nhan_viens as nv_tao', 'kiem_kes.nguoi_tao_id', '=', 'nv_tao.id')
            ->leftJoin('nhan_viens as nv_duyet', 'kiem_kes.nguoi_duyet_id', '=', 'nv_duyet.id')
            ->select(
                'kiem_kes.*',
                'nv_tao.ho_va_ten as ten_nguoi_tao',
                'nv_duyet.ho_va_ten as ten_nguoi_duyet'
            )
            ->orderBy('kiem_kes.id', 'desc');

        if ($request->filled('tinh_trang')) {
            $query->where('kiem_kes.tinh_trang', (int) $request->tinh_trang);
        }

        if ($request->filled('tu_ngay')) {
            $query->whereDate('kiem_kes.created_at', '>=', $request->tu_ngay);
        }

        if ($request->filled('den_ngay')) {
            $query->whereDate('kiem_kes.created_at', '<=', $request->den_ngay);
        }

        $list = $query->get();

        // Tính tổng hợp giá trị hao hụt / dư và số dòng chi tiết cho mỗi phiếu
        $summaries = ChiTietKiemKe::whereIn('id_kiem_ke', $list->pluck('id'))
            ->select(
                'id_kiem_ke',
                DB::raw('COUNT(*) as tong_so_dong'),
                DB::raw('SUM(CASE WHEN ton_thuc_te IS NULL THEN 1 ELSE 0 END) as so_dong_chua_nhap'),
                DB::raw('SUM(CASE WHEN ty_le_hao_hut > 5 THEN 1 ELSE 0 END) as so_dong_vuot_nguong'),
                DB::raw('COALESCE(SUM(CASE WHEN gia_tri_chenh_lech < 0 THEN ABS(gia_tri_chenh_lech) ELSE 0 END), 0) as tong_gia_tri_hao_hut'),
                DB::raw('COALESCE(SUM(CASE WHEN gia_tri_chenh_lech > 0 THEN gia_tri_chenh_lech ELSE 0 END), 0) as tong_gia_tri_du'),
                DB::raw('COALESCE(SUM(gia_tri_chenh_lech), 0) as tong_gia_tri_chenh_lech')
            )
            ->groupBy('id_kiem_ke')
            ->get()
            ->keyBy('id_kiem_ke');

        foreach ($list as $kk) {
            $sum = $summaries->get($kk->id);
            $kk->tong_so_dong           = $sum ? (int) $sum->tong_so_dong : 0;
            $kk->so_dong_chua_nhap      = $sum ? (int) $sum->so_dong_chua_nhap : 0;
            $kk->so_dong_vuot_nguong    = $sum ? (int) $sum->so_dong_vuot_nguong : 0;
            $kk->tong_gia_tri_hao_hut   = $sum ? (float) $sum->tong_gia_tri_hao_hut : 0.0;
            $kk->tong_gia_tri_du        = $sum ? (float) $sum->tong_gia_tri_du : 0.0;
            $kk->tong_gia_tri_chenh_lech = $sum ? (float) $sum->tong_gia_tri_chenh_lech : 0.0;
        }

        return response()->json([
            'status'      => 1,
            'data'        => $list,
            'permissions' => $this->resolveCurrentPermissions(),
        ]);
    }

    /**
     * Lấy chi tiết 1 phiếu kiểm kê kèm tồn hiện tại (so_luong_ton mới nhất) để đối chiếu trước khi duyệt.
     */
    public function chiTiet($id)
    {
        $kiemKe = KiemKe::leftJoin('nhan_viens as nv_tao', 'kiem_kes.nguoi_tao_id', '=', 'nv_tao.id')
            ->leftJoin('nhan_viens as nv_duyet', 'kiem_kes.nguoi_duyet_id', '=', 'nv_duyet.id')
            ->select(
                'kiem_kes.*',
                'nv_tao.ho_va_ten as ten_nguoi_tao',
                'nv_duyet.ho_va_ten as ten_nguoi_duyet'
            )
            ->where('kiem_kes.id', $id)
            ->first();

        if (!$kiemKe) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu kiểm kê không tồn tại!',
            ], 404);
        }

        $chiTiets = ChiTietKiemKe::join('nguyen_lieus', 'chi_tiet_kiem_kes.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->where('chi_tiet_kiem_kes.id_kiem_ke', $kiemKe->id)
            ->select(
                'chi_tiet_kiem_kes.*',
                'nguyen_lieus.ten_nguyen_lieu',
                'nguyen_lieus.so_luong_ton as ton_hien_tai'
            )
            ->orderBy('nguyen_lieus.ten_nguyen_lieu', 'asc')
            ->get();

        $tongHaoHut = 0.0;
        $tongDu = 0.0;
        $tongChenhLech = 0.0;
        foreach ($chiTiets as $ct) {
            $ct->ton_hien_tai = (float) $ct->ton_hien_tai;
            $ct->khac_snapshot = abs($ct->ton_hien_tai - (float) $ct->ton_he_thong) > 0.0001;
            if ($ct->gia_tri_chenh_lech !== null) {
                $val = (float) $ct->gia_tri_chenh_lech;
                $tongChenhLech += $val;
                if ($val < 0) {
                    $tongHaoHut += abs($val);
                } elseif ($val > 0) {
                    $tongDu += $val;
                }
            }
        }

        $kiemKe->tong_gia_tri_hao_hut    = round($tongHaoHut, 2);
        $kiemKe->tong_gia_tri_du         = round($tongDu, 2);
        $kiemKe->tong_gia_tri_chenh_lech = round($tongChenhLech, 2);

        return response()->json([
            'status'      => 1,
            'phieu'       => $kiemKe,
            'chi_tiets'   => $chiTiets,
            'permissions' => $this->resolveCurrentPermissions(),
        ]);
    }

    /**
     * Tạo phiếu kiểm kê mới:
     * - Chỉ cho phép tối đa 1 phiếu đang ở trạng thái 0 (Nháp) hoặc 1 (Chờ duyệt), khóa đồng thời qua MySQL GET_LOCK + lockForUpdate.
     * - Snapshot toàn bộ nguyên liệu đang hoạt động (tinh_trang = 1, chưa soft delete).
     */
    public function store(Request $request)
    {
        $request->validate([
            'tieu_de' => 'nullable|string|max:255',
            'ghi_chu' => 'nullable|string|max:1000',
        ]);

        $user = Auth::guard('sanctum')->user();
        $lockAcquired = false;

        try {
            $lockRow = DB::selectOne("SELECT GET_LOCK('uc32_kiem_ke_open_lock', 5) AS lck");
            $lockAcquired = ((int) ($lockRow->lck ?? 0)) === 1;
            if (!$lockAcquired) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Hệ thống đang bận xử lý tạo phiếu kiểm kê, vui lòng thử lại sau giây lát!',
                ], 423);
            }

            $result = DB::transaction(function () use ($request, $user) {
                $openExists = KiemKe::whereIn('tinh_trang', [
                    KiemKe::TRANG_THAI_NHAP,
                    KiemKe::TRANG_THAI_CHO_DUYET,
                ])->lockForUpdate()->first();

                if ($openExists) {
                    return [
                        'error'   => true,
                        'code'    => 422,
                        'message' => "Đang có phiếu kiểm kê #{$openExists->ma_phieu} chưa hoàn tất (Nháp/Chờ duyệt). Vui lòng hoàn tất hoặc hủy phiếu cũ trước khi tạo phiếu mới!",
                    ];
                }

                // Điều kiện nguyên liệu "đang hoạt động": nguyen_lieus.tinh_trang = 1 (và deleted_at IS NULL)
                $materials = NguyenLieu::where('tinh_trang', NguyenLieu::TRANG_THAI_HOAT_DONG)
                    ->orderBy('id', 'asc')
                    ->get();

                if ($materials->isEmpty()) {
                    return [
                        'error'   => true,
                        'code'    => 422,
                        'message' => 'Không có nguyên liệu nào đang hoạt động (tinh_trang = 1) để kiểm kê!',
                    ];
                }

                $now = Carbon::now();
                $tieuDe = trim((string) ($request->tieu_de ?? ''));
                if ($tieuDe === '') {
                    $tieuDe = 'Kiểm kê kho ngày ' . $now->format('d/m/Y H:i');
                }

                $kiemKe = KiemKe::create([
                    'ma_phieu'               => 'KK-' . $now->format('YmdHis') . '-' . rand(100, 999),
                    'tieu_de'                => $tieuDe,
                    'tinh_trang'             => KiemKe::TRANG_THAI_NHAP,
                    'nguoi_tao_id'           => $user?->id,
                    'ghi_chu'                => $request->ghi_chu,
                    'thoi_diem_tao_snapshot' => $now,
                ]);

                $kiemKe->update([
                    'ma_phieu' => 'KK-' . $now->format('Ymd') . '-' . str_pad((string) $kiemKe->id, 4, '0', STR_PAD_LEFT),
                ]);

                $rows = [];
                foreach ($materials as $nl) {
                    $rows[] = [
                        'id_kiem_ke'         => $kiemKe->id,
                        'id_nguyen_lieu'     => $nl->id,
                        'don_vi_tinh'        => $nl->don_vi_tinh,
                        'don_gia'            => round((float) $nl->gia_nhap, 2),
                        'ton_he_thong'       => round((float) $nl->so_luong_ton, 3),
                        'ton_thuc_te'        => null,
                        'chenh_lech'         => null,
                        'gia_tri_chenh_lech' => null,
                        'ty_le_hao_hut'      => null,
                        'giai_trinh'         => null,
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];
                }
                ChiTietKiemKe::insert($rows);

                return [
                    'error'   => false,
                    'kiem_ke' => $kiemKe,
                ];
            });

            if (!empty($result['error'])) {
                return response()->json([
                    'status'  => 0,
                    'message' => $result['message'],
                ], $result['code']);
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Đã tạo phiếu kiểm kê và chụp tồn kho thành công!',
                'data'    => $result['kiem_ke'],
            ]);
        } finally {
            if ($lockAcquired) {
                DB::selectOne("SELECT RELEASE_LOCK('uc32_kiem_ke_open_lock')");
            }
        }
    }

    /**
     * Lưu số lượng kiểm đếm thực tế & giải trình trên phiếu Nháp (tinh_trang = 0).
     */
    public function capNhatChiTiet(Request $request)
    {
        $request->validate([
            'id'                   => 'required|integer|exists:kiem_kes,id',
            'ghi_chu'              => 'nullable|string|max:1000',
            'tieu_de'              => 'nullable|string|max:255',
            'items'                => 'required|array',
            'items.*.id'           => 'required|integer|exists:chi_tiet_kiem_kes,id',
            'items.*.ton_thuc_te'  => 'nullable|numeric|min:0',
            'items.*.giai_trinh'   => 'nullable|string|max:1000',
        ]);

        $kiemKe = KiemKe::find($request->id);
        if (!$kiemKe || $kiemKe->tinh_trang !== KiemKe::TRANG_THAI_NHAP) {
            return response()->json([
                'status'  => 0,
                'message' => 'Chỉ có thể cập nhật số liệu khi phiếu đang ở trạng thái Nháp!',
            ], 422);
        }

        $this->syncItems($kiemKe, $request->items, $request->tieu_de, $request->ghi_chu);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã lưu nháp số liệu kiểm kê!',
        ]);
    }

    /**
     * Gửi duyệt phiếu (0 -> 1):
     * - Mọi dòng phải có ton_thuc_te >= 0 (422 kèm tên nguyên liệu nếu thiếu).
     * - Dòng nào hao hụt > 5% bắt buộc có giải trình (422 kèm tên nguyên liệu).
     */
    public function guiDuyet(Request $request)
    {
        $request->validate([
            'id'                  => 'required|integer|exists:kiem_kes,id',
            'tieu_de'             => 'nullable|string|max:255',
            'ghi_chu'             => 'nullable|string|max:1000',
            'items'               => 'nullable|array',
            'items.*.id'          => 'required_with:items|integer|exists:chi_tiet_kiem_kes,id',
            'items.*.ton_thuc_te' => 'nullable|numeric|min:0',
            'items.*.giai_trinh'  => 'nullable|string|max:1000',
        ]);

        $kiemKe = KiemKe::find($request->id);
        if (!$kiemKe || $kiemKe->tinh_trang !== KiemKe::TRANG_THAI_NHAP) {
            return response()->json([
                'status'  => 0,
                'message' => 'Chỉ có thể gửi duyệt phiếu đang ở trạng thái Nháp!',
            ], 422);
        }

        if ($request->has('items')) {
            $this->syncItems($kiemKe, $request->items, $request->tieu_de, $request->ghi_chu);
        }

        if ($errResponse = $this->validateCompletenessAndExplanation($kiemKe->id)) {
            return $errResponse;
        }

        $kiemKe->update([
            'tinh_trang'          => KiemKe::TRANG_THAI_CHO_DUYET,
            'thoi_diem_gui_duyet' => now(),
            'ly_do_tu_choi'       => null,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã gửi phiếu kiểm kê chờ quản lý duyệt!',
        ]);
    }

    /**
     * Từ chối phiếu (1 -> 0): bắt buộc ly_do_tu_choi để thủ kho sửa và gửi lại.
     */
    public function tuChoi(Request $request)
    {
        $request->validate([
            'id'            => 'required|integer|exists:kiem_kes,id',
            'ly_do_tu_choi' => 'required|string|min:3|max:500',
        ], [
            'ly_do_tu_choi.required' => 'Vui lòng nhập lý do từ chối phiếu kiểm kê.',
            'ly_do_tu_choi.min'      => 'Lý do từ chối tối thiểu 3 ký tự.',
        ]);

        $kiemKe = KiemKe::find($request->id);
        if (!$kiemKe || $kiemKe->tinh_trang !== KiemKe::TRANG_THAI_CHO_DUYET) {
            return response()->json([
                'status'  => 0,
                'message' => 'Chỉ có thể từ chối phiếu đang ở trạng thái Chờ duyệt!',
            ], 422);
        }

        $kiemKe->update([
            'tinh_trang'    => KiemKe::TRANG_THAI_NHAP,
            'ly_do_tu_choi' => trim($request->ly_do_tu_choi),
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã từ chối phiếu và trả về trạng thái Nháp để kiểm đếm lại.',
        ]);
    }

    /**
     * Duyệt phiếu & Điều chỉnh tồn kho trong DB::transaction:
     * - Người tạo không được tự duyệt phiếu của mình (trừ is_master = 1).
     * - Kiểm tra lại giải trình hao hụt > 5% (422 kèm tên nguyên liệu).
     * - Công thức: ton_truoc = so_luong_ton hiện tại; delta = ton_thuc_te - ton_he_thong; ton_sau = max(0, ton_truoc + delta).
     * - Ghi lich_su_ton_khos (bỏ qua nếu delta == 0; ghi chú rõ nếu bị kẹp về 0).
     */
    public function duyetPhieu(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:kiem_kes,id',
        ]);

        $user = Auth::guard('sanctum')->user();

        $kiemKeCheck = KiemKe::find($request->id);
        if (!$kiemKeCheck) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu kiểm kê không tồn tại!',
            ], 404);
        }

        // Quy tắc (g): người tạo không được tự duyệt phiếu của mình, trừ is_master = 1
        if ((int) $kiemKeCheck->nguoi_tao_id === (int) $user->id && (int) $user->is_master !== 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Người tạo phiếu không được tự duyệt phiếu kiểm kê của chính mình!',
            ], 403);
        }

        if ($kiemKeCheck->tinh_trang !== KiemKe::TRANG_THAI_CHO_DUYET) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu kiểm kê không ở trạng thái Chờ duyệt!',
            ], 422);
        }

        if ($errResponse = $this->validateCompletenessAndExplanation($kiemKeCheck->id)) {
            return $errResponse;
        }

        $res = DB::transaction(function () use ($request, $user) {
            $kiemKe = KiemKe::where('id', $request->id)->lockForUpdate()->first();
            if (!$kiemKe || $kiemKe->tinh_trang !== KiemKe::TRANG_THAI_CHO_DUYET) {
                return ['error' => true, 'code' => 422, 'message' => 'Phiếu kiểm kê không ở trạng thái Chờ duyệt!'];
            }

            $chiTiets = ChiTietKiemKe::where('id_kiem_ke', $kiemKe->id)
                ->orderBy('id', 'asc')
                ->get();

            $now = Carbon::now();
            $adjustedCount = 0;

            foreach ($chiTiets as $ct) {
                $delta = round((float) $ct->ton_thuc_te - (float) $ct->ton_he_thong, 3);
                if (abs($delta) < 0.0001) {
                    // Không phát sinh chênh lệch -> không ghi lịch sử
                    continue;
                }

                $nl = NguyenLieu::where('id', $ct->id_nguyen_lieu)->lockForUpdate()->first();
                if (!$nl) {
                    continue;
                }

                $tonTruoc = round((float) $nl->so_luong_ton, 3);
                $rawAfter = round($tonTruoc + $delta, 3);
                $wasClamped = $rawAfter < 0;
                $tonSau = $wasClamped ? 0.0 : $rawAfter;
                $soLuongThayDoi = round($tonSau - $tonTruoc, 3);

                $nl->so_luong_ton = $tonSau;
                $nl->save();

                $note = "Điều chỉnh theo phiếu kiểm kê {$kiemKe->ma_phieu}";
                if ($wasClamped) {
                    $note .= " (đã kẹp về 0 do tồn trước {$tonTruoc} + chênh lệch {$delta} = {$rawAfter} < 0)";
                } elseif (!empty(trim((string) $ct->giai_trinh))) {
                    $note .= ' — ' . trim((string) $ct->giai_trinh);
                }

                LichSuTonKho::create([
                    'id_nguyen_lieu'     => $nl->id,
                    'loai_phieu'         => LichSuTonKho::LOAI_KIEM_KE,
                    'id_tham_chieu'      => $kiemKe->id,
                    'ma_tham_chieu'      => $kiemKe->ma_phieu,
                    'ton_truoc'          => $tonTruoc,
                    'so_luong_thay_doi'  => $soLuongThayDoi,
                    'ton_sau'            => $tonSau,
                    'nguoi_thuc_hien_id' => $user->id,
                    'ghi_chu'            => mb_substr($note, 0, 500),
                    'created_at'         => $now,
                ]);

                $adjustedCount++;
                $touchedIds[] = $nl->id;
            }

            $kiemKe->update([
                'tinh_trang'     => KiemKe::TRANG_THAI_DA_DUYET,
                'nguoi_duyet_id' => $user->id,
                'thoi_diem_duyet'=> $now,
            ]);

            if (!empty($touchedIds ?? [])) {
                ProductAvailabilityService::syncByIngredientIds($touchedIds);
            }

            return ['error' => false, 'adjusted_count' => $adjustedCount];
        });

        if (!empty($res['error'])) {
            return response()->json(['status' => 0, 'message' => $res['message']], $res['code']);
        }

        return response()->json([
            'status'         => 1,
            'message'        => "Duyệt phiếu kiểm kê thành công! Đã điều chỉnh tồn kho và ghi lịch sử {$res['adjusted_count']} nguyên liệu có chênh lệch.",
            'adjusted_count' => $res['adjusted_count'],
        ]);
    }

    /**
     * Hủy phiếu kiểm kê (tinh_trang = 3):
     * - Nháp (0): người tạo có quyền 133 HOẶC người có quyền 134.
     * - Chờ duyệt (1): CHỈ người có quyền 134.
     * - Đã duyệt (2) hoặc Đã hủy (3): không hủy được.
     */
    public function huyPhieu(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:kiem_kes,id',
        ]);

        $user = Auth::guard('sanctum')->user();
        $kiemKe = KiemKe::find($request->id);
        if (!$kiemKe) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu kiểm kê không tồn tại!',
            ], 404);
        }

        if (in_array($kiemKe->tinh_trang, [KiemKe::TRANG_THAI_DA_DUYET, KiemKe::TRANG_THAI_DA_HUY], true)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không thể hủy phiếu đã duyệt hoặc đã hủy trước đó!',
            ], 422);
        }

        $perms = $this->resolveCurrentPermissions($user);
        $has133 = in_array(133, $perms, true);
        $has134 = in_array(134, $perms, true);

        if ($kiemKe->tinh_trang === KiemKe::TRANG_THAI_NHAP) {
            $isCreatorWith133 = $has133 && ((int) $kiemKe->nguoi_tao_id === (int) $user->id);
            if (!$isCreatorWith133 && !$has134) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Chỉ người tạo phiếu (quyền 133) hoặc quản lý (quyền 134) mới được hủy phiếu nháp!',
                ], 403);
            }
        } elseif ($kiemKe->tinh_trang === KiemKe::TRANG_THAI_CHO_DUYET) {
            if (!$has134) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Chỉ quản lý có quyền duyệt (134) mới được hủy phiếu đang chờ duyệt!',
                ], 403);
            }
        }

        $kiemKe->update([
            'tinh_trang' => KiemKe::TRANG_THAI_DA_HUY,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã hủy phiếu kiểm kê #' . $kiemKe->ma_phieu . '!',
        ]);
    }

    /**
     * Xem lịch sử biến động tồn kho (lich_su_ton_khos).
     */
    public function lichSuTon(Request $request)
    {
        $query = LichSuTonKho::join('nguyen_lieus', 'lich_su_ton_khos.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->leftJoin('nhan_viens', 'lich_su_ton_khos.nguoi_thuc_hien_id', '=', 'nhan_viens.id')
            ->select(
                'lich_su_ton_khos.*',
                'nguyen_lieus.ten_nguyen_lieu',
                'nguyen_lieus.don_vi_tinh',
                'nhan_viens.ho_va_ten as ten_nguoi_thuc_hien'
            )
            ->orderBy('lich_su_ton_khos.id', 'desc');

        if ($request->filled('id_nguyen_lieu')) {
            $query->where('lich_su_ton_khos.id_nguyen_lieu', (int) $request->id_nguyen_lieu);
        }

        if ($request->filled('loai_phieu')) {
            $query->where('lich_su_ton_khos.loai_phieu', $request->loai_phieu);
        }

        if ($request->filled('tu_ngay')) {
            $query->whereDate('lich_su_ton_khos.created_at', '>=', $request->tu_ngay);
        }

        if ($request->filled('den_ngay')) {
            $query->whereDate('lich_su_ton_khos.created_at', '<=', $request->den_ngay);
        }

        return response()->json([
            'status' => 1,
            'data'   => $query->limit(300)->get(),
        ]);
    }

    private function syncItems(KiemKe $kiemKe, array $items, ?string $tieuDe = null, ?string $ghiChu = null): void
    {
        DB::transaction(function () use ($kiemKe, $items, $tieuDe, $ghiChu) {
            if ($tieuDe !== null && trim($tieuDe) !== '') {
                $kiemKe->tieu_de = trim($tieuDe);
            }
            if ($ghiChu !== null) {
                $kiemKe->ghi_chu = $ghiChu;
            }
            $kiemKe->save();

            $existingMap = ChiTietKiemKe::where('id_kiem_ke', $kiemKe->id)->get()->keyBy('id');

            foreach ($items as $row) {
                $ct = $existingMap->get((int) ($row['id'] ?? 0));
                if (!$ct) {
                    continue;
                }

                $rawTon = $row['ton_thuc_te'] ?? null;
                $giaiTrinh = isset($row['giai_trinh']) ? trim((string) $row['giai_trinh']) : $ct->giai_trinh;

                if ($rawTon === null || $rawTon === '') {
                    $ct->update([
                        'ton_thuc_te'        => null,
                        'chenh_lech'         => null,
                        'gia_tri_chenh_lech' => null,
                        'ty_le_hao_hut'      => null,
                        'giai_trinh'         => $giaiTrinh,
                    ]);
                    continue;
                }

                $tonThucTe = round((float) $rawTon, 3);
                $tonHeThong = round((float) $ct->ton_he_thong, 3);
                $chenhLech = round($tonThucTe - $tonHeThong, 3);
                $giaTriChenhLech = round($chenhLech * (float) $ct->don_gia, 2);

                $tyLeHaoHut = 0.0;
                if ($tonHeThong > 0 && $tonThucTe < $tonHeThong) {
                    $tyLeHaoHut = round((($tonHeThong - $tonThucTe) / $tonHeThong) * 100, 2);
                }

                $ct->update([
                    'ton_thuc_te'        => $tonThucTe,
                    'chenh_lech'         => $chenhLech,
                    'gia_tri_chenh_lech' => $giaTriChenhLech,
                    'ty_le_hao_hut'      => $tyLeHaoHut,
                    'giai_trinh'         => $giaiTrinh,
                ]);
            }
        });
    }

    private function validateCompletenessAndExplanation(int $idKiemKe)
    {
        $rows = ChiTietKiemKe::join('nguyen_lieus', 'chi_tiet_kiem_kes.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->where('chi_tiet_kiem_kes.id_kiem_ke', $idKiemKe)
            ->select('chi_tiet_kiem_kes.*', 'nguyen_lieus.ten_nguyen_lieu')
            ->get();

        $missingNames = [];
        $needExplanationNames = [];

        foreach ($rows as $row) {
            if ($row->ton_thuc_te === null || (float) $row->ton_thuc_te < 0) {
                $missingNames[] = $row->ten_nguyen_lieu;
                continue;
            }
            if ((float) $row->ty_le_hao_hut > 5.0 && trim((string) $row->giai_trinh) === '') {
                $needExplanationNames[] = $row->ten_nguyen_lieu . ' (' . number_format((float) $row->ty_le_hao_hut, 2) . '%)';
            }
        }

        if (!empty($missingNames)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Còn nguyên liệu chưa nhập tồn thực tế: ' . implode(', ', $missingNames),
                'missing' => $missingNames,
            ], 422);
        }

        if (!empty($needExplanationNames)) {
            return response()->json([
                'status'           => 0,
                'message'          => 'Hao hụt vượt 5% bắt buộc nhập giải trình cho: ' . implode(', ', $needExplanationNames),
                'need_explanation' => $needExplanationNames,
            ], 422);
        }

        return null;
    }

    private function resolveCurrentPermissions($user = null): array
    {
        $user = $user ?: Auth::guard('sanctum')->user();
        if (!$user) {
            return [];
        }
        if ((int) $user->is_master === 1) {
            return [132, 133, 134, 135];
        }
        return ChiTietPhanQuyen::where('id_quyen', $user->id_chuc_vu)
            ->whereIn('id_chuc_nang', [132, 133, 134, 135])
            ->pluck('id_chuc_nang')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}

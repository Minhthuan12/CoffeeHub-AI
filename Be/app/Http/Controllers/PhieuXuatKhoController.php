<?php

namespace App\Http\Controllers;

use App\Models\PhieuXuatKho;
use App\Models\ChiTietPhieuXuatKho;
use App\Models\NguyenLieu;
use App\Services\ProductAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PhieuXuatKhoController extends Controller
{
    /**
     * Lấy danh sách phiếu xuất kho, hỗ trợ lọc theo ngày, lý do, trạng thái.
     */
    public function getData(Request $request)
    {
        $query = PhieuXuatKho::leftJoin('nhan_viens', 'phieu_xuat_khos.id_nhan_vien', '=', 'nhan_viens.id')
            ->select(
                'phieu_xuat_khos.*',
                'nhan_viens.ho_va_ten'
            )
            ->orderBy('phieu_xuat_khos.id', 'desc');

        if ($request->filled('ly_do_xuat')) {
            $query->where('phieu_xuat_khos.ly_do_xuat', 'like', '%' . $request->ly_do_xuat . '%');
        }

        if ($request->filled('tinh_trang')) {
            $query->where('phieu_xuat_khos.tinh_trang', $request->tinh_trang);
        }

        if ($request->filled('tu_ngay')) {
            $query->whereDate('phieu_xuat_khos.created_at', '>=', $request->tu_ngay);
        }

        if ($request->filled('den_ngay')) {
            $query->whereDate('phieu_xuat_khos.created_at', '<=', $request->den_ngay);
        }

        $data = $query->get();

        return response()->json([
            'status' => 1,
            'data'   => $data,
        ]);
    }

    /**
     * Lấy chi tiết một phiếu xuất kho
     */
    public function getTheoPhieuXuat($id)
    {
        $phieuXuat = PhieuXuatKho::leftJoin('nhan_viens', 'phieu_xuat_khos.id_nhan_vien', '=', 'nhan_viens.id')
            ->select('phieu_xuat_khos.*', 'nhan_viens.ho_va_ten')
            ->where('phieu_xuat_khos.id', $id)
            ->first();

        if (!$phieuXuat) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu xuất kho không tồn tại!',
            ], 404);
        }

        $chiTiet = ChiTietPhieuXuatKho::join('nguyen_lieus', 'chi_tiet_phieu_xuat_khos.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->select(
                'chi_tiet_phieu_xuat_khos.*',
                'nguyen_lieus.ten_nguyen_lieu',
                'nguyen_lieus.don_vi_tinh',
                'nguyen_lieus.so_luong_ton'
            )
            ->where('chi_tiet_phieu_xuat_khos.id_phieu_xuat', $id)
            ->get();

        return response()->json([
            'status'     => 1,
            'phieu_xuat' => $phieuXuat,
            'chi_tiet'   => $chiTiet,
        ]);
    }

    /**
     * Tạo phiếu xuất kho thủ công mới
     */
    public function store(Request $request)
    {
        $request->validate([
            'ly_do_xuat' => 'required|string|max:255',
            'ghi_chu'    => 'nullable|string',
        ]);

        $user = Auth::guard('sanctum')->user();
        $id_nhan_vien = $user ? $user->id : 1;

        $todayStr = Carbon::today()->format('Ymd');
        $countXuat = PhieuXuatKho::whereDate('created_at', Carbon::today())->count();
        $maPhieu = 'PX-' . $todayStr . '-' . str_pad($countXuat + 1, 4, '0', STR_PAD_LEFT);

        $phieu = PhieuXuatKho::create([
            'ma_phieu_xuat'      => $maPhieu,
            'id_nhan_vien'       => $id_nhan_vien,
            'ly_do_xuat'         => $request->ly_do_xuat,
            'ghi_chu'            => $request->ghi_chu,
            'tong_tien_uoc_tinh' => 0,
            'tinh_trang'         => 0, // Nháp
        ]);

        if ($request->has('chi_tiet') && is_array($request->chi_tiet) && count($request->chi_tiet) > 0) {
            $tongTien = 0;
            foreach ($request->chi_tiet as $item) {
                if (!empty($item['id_nguyen_lieu']) && !empty($item['so_luong'])) {
                    $soLuong = floatval($item['so_luong']);
                    $donGia = floatval($item['don_gia'] ?? 0);
                    $thanhTien = $soLuong * $donGia;
                    $tongTien += $thanhTien;

                    ChiTietPhieuXuatKho::create([
                        'id_phieu_xuat'  => $phieu->id,
                        'id_nguyen_lieu' => $item['id_nguyen_lieu'],
                        'so_luong'       => $soLuong,
                        'don_gia'        => $donGia,
                        'thanh_tien'     => $thanhTien,
                    ]);
                }
            }
            $phieu->update(['tong_tien_uoc_tinh' => $tongTien]);
        }

        return response()->json([
            'status'     => 1,
            'message'    => 'Đã tạo phiếu xuất kho thành công!',
            'id_phieu'   => $phieu->id,
            'phieu_xuat' => $phieu,
            'data'       => $phieu,
        ]);
    }

    /**
     * Xác nhận chốt phiếu xuất kho -> Trừ tồn kho nguyên liệu
     */
    public function chotPhieu(Request $request)
    {
        $phieuXuat = PhieuXuatKho::find($request->id);
        if (!$phieuXuat) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu xuất kho không tồn tại!'
            ]);
        }

        if ($phieuXuat->tinh_trang == 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu xuất kho này đã được chốt trước đó!'
            ]);
        }

        $chiTiets = ChiTietPhieuXuatKho::where('id_phieu_xuat', $phieuXuat->id)->get();
        if ($chiTiets->isEmpty()) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu xuất kho chưa có dòng nguyên liệu nào!'
            ]);
        }

        // Kiểm tra tồn kho trước khi trừ
        foreach ($chiTiets as $ct) {
            $nl = NguyenLieu::find($ct->id_nguyen_lieu);
            if (!$nl) {
                return response()->json([
                    'status'  => 0,
                    'message' => "Nguyên liệu ID {$ct->id_nguyen_lieu} không tồn tại!"
                ]);
            }
            if ($nl->so_luong_ton < $ct->so_luong) {
                return response()->json([
                    'status'  => 0,
                    'message' => "Không thể xuất kho! Nguyên liệu '{$nl->ten_nguyen_lieu}' chỉ còn {$nl->so_luong_ton} {$nl->don_vi_tinh} trong kho (yêu cầu xuất: {$ct->so_luong})."
                ]);
            }
        }

        // Tiến hành trừ kho
        foreach ($chiTiets as $ct) {
            NguyenLieu::where('id', $ct->id_nguyen_lieu)
                ->decrement('so_luong_ton', $ct->so_luong);
        }

        $phieuXuat->tinh_trang = 1;
        $phieuXuat->save();

        ProductAvailabilityService::syncByIngredientIds($chiTiets->pluck('id_nguyen_lieu')->all());

        return response()->json([
            'status'  => 1,
            'message' => 'Đã chốt phiếu xuất kho thành công! Số lượng nguyên liệu đã được trừ khỏi kho.'
        ]);
    }

    /**
     * Hủy chốt phiếu xuất -> Hoàn lại tồn kho
     */
    public function huyChotPhieu(Request $request)
    {
        $phieuXuat = PhieuXuatKho::find($request->id);
        if (!$phieuXuat || $phieuXuat->tinh_trang == 0) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu xuất kho đang là bản nháp, chưa chốt!'
            ]);
        }

        $chiTiets = ChiTietPhieuXuatKho::where('id_phieu_xuat', $phieuXuat->id)->get();
        foreach ($chiTiets as $ct) {
            NguyenLieu::where('id', $ct->id_nguyen_lieu)
                ->increment('so_luong_ton', $ct->so_luong);
        }

        $phieuXuat->tinh_trang = 0;
        $phieuXuat->save();

        ProductAvailabilityService::syncByIngredientIds($chiTiets->pluck('id_nguyen_lieu')->all());

        return response()->json([
            'status'  => 1,
            'message' => 'Đã hủy chốt phiếu xuất! Số lượng nguyên liệu đã được cộng hoàn lại vào kho.'
        ]);
    }

    /**
     * Xóa phiếu xuất kho
     */
    public function destroy(Request $request)
    {
        $item = PhieuXuatKho::find($request->id);
        if (!$item) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không tìm thấy phiếu xuất kho cần xóa!'
            ]);
        }

        $touchedIds = [];
        if ($item->tinh_trang == 1) {
            // Nếu đã chốt, hoàn lại tồn kho trước khi xóa
            $chiTiets = ChiTietPhieuXuatKho::where('id_phieu_xuat', $item->id)->get();
            foreach ($chiTiets as $ct) {
                NguyenLieu::where('id', $ct->id_nguyen_lieu)
                    ->increment('so_luong_ton', $ct->so_luong);
                $touchedIds[] = $ct->id_nguyen_lieu;
            }
        }

        ChiTietPhieuXuatKho::where('id_phieu_xuat', $item->id)->delete();
        $item->delete();

        if (!empty($touchedIds)) {
            ProductAvailabilityService::syncByIngredientIds($touchedIds);
        }

        return response()->json([
            'status'  => 1,
            'message' => 'Đã xóa phiếu xuất kho thành công!'
        ]);
    }

    /**
     * Thêm dòng chi tiết vào phiếu xuất nháp
     */
    public function themChiTiet(Request $request)
    {
        $phieu = PhieuXuatKho::find($request->id_phieu_xuat);
        if (!$phieu || $phieu->tinh_trang == 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu xuất kho không tồn tại hoặc đã được chốt!'
            ]);
        }

        $soLuong = floatval($request->so_luong);
        $donGia = floatval($request->don_gia ?? 0);
        $thanhTien = $soLuong * $donGia;

        ChiTietPhieuXuatKho::create([
            'id_phieu_xuat'  => $phieu->id,
            'id_nguyen_lieu' => $request->id_nguyen_lieu,
            'so_luong'       => $soLuong,
            'don_gia'        => $donGia,
            'thanh_tien'     => $thanhTien,
        ]);

        $tongTien = ChiTietPhieuXuatKho::where('id_phieu_xuat', $phieu->id)->sum('thanh_tien');
        $phieu->update(['tong_tien_uoc_tinh' => $tongTien]);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã thêm nguyên liệu vào phiếu xuất!'
        ]);
    }

    /**
     * Xóa dòng chi tiết khỏi phiếu xuất nháp
     */
    public function xoaChiTiet(Request $request)
    {
        $ct = ChiTietPhieuXuatKho::find($request->id);
        if (!$ct) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không tìm thấy dòng nguyên liệu!'
            ]);
        }

        $phieu = PhieuXuatKho::find($ct->id_phieu_xuat);
        if ($phieu && $phieu->tinh_trang == 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không thể xóa chi tiết của phiếu xuất đã chốt!'
            ]);
        }

        $idPhieu = $ct->id_phieu_xuat;
        $ct->delete();

        $tongTien = ChiTietPhieuXuatKho::where('id_phieu_xuat', $idPhieu)->sum('thanh_tien');
        if ($phieu) {
            $phieu->update(['tong_tien_uoc_tinh' => $tongTien]);
        }

        return response()->json([
            'status'  => 1,
            'message' => 'Đã xóa dòng nguyên liệu!'
        ]);
    }
}

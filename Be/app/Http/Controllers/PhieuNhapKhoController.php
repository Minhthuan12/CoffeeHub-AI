<?php

namespace App\Http\Controllers;

use App\Models\PhieuNhapKho;
use App\Models\ChiTietPhieuNhap;
use App\Models\NguyenLieu;
use App\Models\NhaCungCap;
use App\Http\Requests\ThemMoiPhieuNhapKhoRequest;
use App\Http\Requests\UpdatePhieuNhapKhoRequest;
use App\Services\ProductAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PhieuNhapKhoController extends Controller
{
    public function getData(Request $request)
    {
        $query = PhieuNhapKho::leftJoin('nhan_viens', 'phieu_nhap_khos.id_nhan_vien', '=', 'nhan_viens.id')
            ->leftJoin('nha_cung_caps', 'phieu_nhap_khos.id_nha_cung_cap', '=', 'nha_cung_caps.id')
            ->select(
                'phieu_nhap_khos.*',
                'nhan_viens.ho_va_ten',
                'nha_cung_caps.ten_nha_cung_cap'
            )
            ->orderBy('phieu_nhap_khos.id', 'desc');

        if ($request->filled('id_nha_cung_cap')) {
            $query->where('phieu_nhap_khos.id_nha_cung_cap', $request->id_nha_cung_cap);
        }

        if ($request->filled('tinh_trang')) {
            $query->where('phieu_nhap_khos.tinh_trang', $request->tinh_trang);
        }

        if ($request->filled('tu_ngay')) {
            $query->whereDate('phieu_nhap_khos.created_at', '>=', $request->tu_ngay);
        }

        if ($request->filled('den_ngay')) {
            $query->whereDate('phieu_nhap_khos.created_at', '<=', $request->den_ngay);
        }

        $data = $query->get();

        return response()->json([
            'status' => 1,
            'data'   => $data,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        $id_nhan_vien = $user ? $user->id : 1;

        $todayStr = Carbon::today()->format('Ymd');
        $countNhap = PhieuNhapKho::whereDate('created_at', Carbon::today())->count();
        $maPhieu = 'PN-' . $todayStr . '-' . str_pad($countNhap + 1, 4, '0', STR_PAD_LEFT);

        $phieu = PhieuNhapKho::create([
            'ma_phieu_nhap'   => $maPhieu,
            'tong_tien'       => 0,
            'ghi_chu'         => $request->ghi_chu,
            'id_nhan_vien'    => $id_nhan_vien,
            'id_nha_cung_cap' => $request->id_nha_cung_cap,
            'tinh_trang'      => 0,
        ]);

        // Nếu người dùng gửi kèm danh sách dòng nguyên liệu
        if ($request->has('chi_tiet') && is_array($request->chi_tiet) && count($request->chi_tiet) > 0) {
            $tongTien = 0;
            foreach ($request->chi_tiet as $item) {
                if (!empty($item['id_nguyen_lieu']) && !empty($item['so_luong'])) {
                    $soLuong = floatval($item['so_luong']);
                    $donGia = floatval($item['don_gia'] ?? 0);
                    $thanhTien = $soLuong * $donGia;
                    $tongTien += $thanhTien;

                    ChiTietPhieuNhap::create([
                        'id_phieu_nhap'  => $phieu->id,
                        'id_nguyen_lieu' => $item['id_nguyen_lieu'],
                        'so_luong'       => $soLuong,
                        'don_gia'        => $donGia,
                        'thanh_tien'     => $thanhTien,
                    ]);
                }
            }
            $phieu->update(['tong_tien' => $tongTien]);
        }

        return response()->json([
            'status'     => 1,
            'message'    => 'Đã tạo phiếu nhập kho thành công!',
            'id_phieu'   => $phieu->id,
            'phieu_nhap' => $phieu,
            'data'       => $phieu,
        ]);
    }

    public function chotPhieu(Request $request)
    {
        $phieuNhap = PhieuNhapKho::find($request->id);
        if (!$phieuNhap) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu nhập kho không tồn tại!'
            ]);
        }

        if ($phieuNhap->tinh_trang == 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu nhập kho này đã được chốt trước đó!'
            ]);
        }

        // Lấy chi tiết phiếu nhập
        $chiTiets = ChiTietPhieuNhap::where('id_phieu_nhap', $phieuNhap->id)->get();
        if ($chiTiets->isEmpty()) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu nhập chưa có mặt hàng nào để chốt nhập kho!'
            ]);
        }

        // Cộng tồn kho cho từng nguyên liệu
        foreach ($chiTiets as $ct) {
            NguyenLieu::where('id', $ct->id_nguyen_lieu)
                ->increment('so_luong_ton', $ct->so_luong);

            // Cập nhật lại giá nhập mới nhất của nguyên liệu
            if ($ct->don_gia > 0) {
                NguyenLieu::where('id', $ct->id_nguyen_lieu)->update(['gia_nhap' => $ct->don_gia]);
            }
        }

        $phieuNhap->tinh_trang = 1;
        $phieuNhap->save();

        ProductAvailabilityService::syncByIngredientIds($chiTiets->pluck('id_nguyen_lieu')->all());

        return response()->json([
            'status'  => 1,
            'message' => 'Đã chốt phiếu nhập kho thành công! Số lượng nguyên liệu đã được cộng vào kho.'
        ]);
    }

    public function huyChotPhieu(Request $request)
    {
        $phieuNhap = PhieuNhapKho::find($request->id);

        if (!$phieuNhap || $phieuNhap->tinh_trang == 0) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phiếu nhập kho đang là phiếu nháp, chưa chốt!'
            ]);
        }

        // Trừ lại số lượng tồn kho (Hủy chốt)
        $chiTiets = ChiTietPhieuNhap::where('id_phieu_nhap', $phieuNhap->id)->get();
        foreach ($chiTiets as $ct) {
            NguyenLieu::where('id', $ct->id_nguyen_lieu)
                ->decrement('so_luong_ton', $ct->so_luong);
        }

        $phieuNhap->tinh_trang = 0; // Chuyển lại về Phiếu Nháp
        $phieuNhap->save();

        ProductAvailabilityService::syncByIngredientIds($chiTiets->pluck('id_nguyen_lieu')->all());

        return response()->json([
            'status'  => 1,
            'message' => 'Đã hủy chốt phiếu nhập kho! Đã trừ lại số lượng tồn kho.'
        ]);
    }

    public function destroy(Request $request)
    {
        $item = PhieuNhapKho::find($request->id);
        if ($item) {
            $touchedIds = [];
            if ($item->tinh_trang == 1) {
                // Nếu phiếu đã chốt, tự động trừ lại tồn kho trước khi xóa
                $chiTiets = ChiTietPhieuNhap::where('id_phieu_nhap', $item->id)->get();
                foreach ($chiTiets as $ct) {
                    NguyenLieu::where('id', $ct->id_nguyen_lieu)
                        ->decrement('so_luong_ton', $ct->so_luong);
                    $touchedIds[] = $ct->id_nguyen_lieu;
                }
            }
            ChiTietPhieuNhap::where('id_phieu_nhap', $item->id)->delete();
            $item->delete();
            if (!empty($touchedIds)) {
                ProductAvailabilityService::syncByIngredientIds($touchedIds);
            }
            return response()->json([
                'status'  => 1,
                'message' => 'Xóa phiếu nhập kho thành công!'
            ]);
        }
        return response()->json([
            'status'  => 0,
            'message' => 'Không tìm thấy dữ liệu!'
        ]);
    }

    public function update(UpdatePhieuNhapKhoRequest $request)
    {
        $phieuNhap = PhieuNhapKho::find($request->id);
        if ($phieuNhap && $phieuNhap->tinh_trang == 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không thể chỉnh sửa phiếu nhập kho đã được chốt!'
            ]);
        }

        $phieuNhap->update([
            'ghi_chu'         => $request->ghi_chu,
            'id_nha_cung_cap' => $request->id_nha_cung_cap,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Cập nhật phiếu nhập kho thành công!'
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\ThemMoiCaLamViecRequest;
use App\Http\Requests\UpdateCaLamViecRequest;
use App\Models\CaLamViec;
use Illuminate\Http\Request;

class CaLamViecController extends Controller
{
    public function getData()
    {
        $data = CaLamViec::orderBy('gio_bat_dau', 'asc')->get();

        return response()->json([
            'status' => 1,
            'data'   => $data,
        ]);
    }

    public function getDataActive()
    {
        $data = CaLamViec::where('tinh_trang', CaLamViec::TRANG_THAI_HOAT_DONG)
            ->orderBy('gio_bat_dau', 'asc')
            ->get();

        return response()->json([
            'status' => 1,
            'data'   => $data,
        ]);
    }

    public function store(ThemMoiCaLamViecRequest $request)
    {
        if (strtotime($request->gio_ket_thuc) <= strtotime($request->gio_bat_dau)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Giờ kết thúc ca phải sau giờ bắt đầu ca!',
            ]);
        }

        $ca = CaLamViec::create([
            'ten_ca'       => trim($request->ten_ca),
            'gio_bat_dau'  => $request->gio_bat_dau,
            'gio_ket_thuc' => $request->gio_ket_thuc,
            'tinh_trang'   => $request->tinh_trang,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Đã tạo mới ca làm việc thành công!',
            'data'    => $ca,
        ]);
    }

    public function update(UpdateCaLamViecRequest $request)
    {
        if (strtotime($request->gio_ket_thuc) <= strtotime($request->gio_bat_dau)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Giờ kết thúc ca phải sau giờ bắt đầu ca!',
            ]);
        }

        $ca = CaLamViec::find($request->id);
        if (!$ca) {
            return response()->json([
                'status'  => 0,
                'message' => 'Ca làm việc không tồn tại!',
            ]);
        }

        $ca->update([
            'ten_ca'       => trim($request->ten_ca),
            'gio_bat_dau'  => $request->gio_bat_dau,
            'gio_ket_thuc' => $request->gio_ket_thuc,
            'tinh_trang'   => $request->tinh_trang,
        ]);

        return response()->json([
            'status'  => 1,
            'message' => 'Cập nhật ca làm việc thành công!',
        ]);
    }

    public function destroy(Request $request)
    {
        $item = CaLamViec::find($request->id);
        if ($item) {
            $item->delete();
            return response()->json([
                'status'  => 1,
                'message' => 'Xóa ca làm việc thành công!',
            ]);
        }

        return response()->json([
            'status'  => 0,
            'message' => 'Không tìm thấy dữ liệu!',
        ]);
    }

    public function changeStatus(Request $request)
    {
        $ca = CaLamViec::find($request->id);
        if ($ca) {
            $ca->tinh_trang = $ca->tinh_trang == CaLamViec::TRANG_THAI_HOAT_DONG
                ? CaLamViec::TRANG_THAI_TAM_TAT
                : CaLamViec::TRANG_THAI_HOAT_DONG;
            $ca->save();

            return response()->json([
                'status'  => 1,
                'message' => 'Đã thay đổi trạng thái ca làm việc thành công!',
            ]);
        }

        return response()->json([
            'status'  => 0,
            'message' => 'Không tìm thấy dữ liệu!',
        ]);
    }
}

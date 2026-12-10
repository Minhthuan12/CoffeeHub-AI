<?php

namespace App\Http\Controllers;

use App\Http\Requests\ThemMoiCongThucMonRequest;
use App\Http\Requests\UpdateCongThucMonRequest;
use App\Models\CongThucMon;
use App\Services\ProductAvailabilityService;
use Illuminate\Http\Request;

class CongThucMonController extends Controller
{
    public function getData()
    {
        $data = CongThucMon::join('san_phams', 'cong_thuc_mons.id_san_pham', '=', 'san_phams.id')
            ->join('nguyen_lieus', 'cong_thuc_mons.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->select(
                'cong_thuc_mons.id',
                'cong_thuc_mons.so_luong',
                'cong_thuc_mons.don_vi',
                'cong_thuc_mons.size',
                'cong_thuc_mons.id_san_pham',
                'cong_thuc_mons.id_nguyen_lieu',
                'cong_thuc_mons.deleted_at',
                'san_phams.ten_san_pham',
                'nguyen_lieus.ten_nguyen_lieu'
            )
            ->orderBy('cong_thuc_mons.id_san_pham')
            ->orderBy('cong_thuc_mons.size')
            ->get();

        return response()->json([
            'data' => $data,
        ]);
    }

    public function store(ThemMoiCongThucMonRequest $request)
    {
        $size = strtoupper(trim((string) ($request->input('size') ?: 'ALL')));

        $existing = CongThucMon::withTrashed()
            ->where('id_san_pham', $request->id_san_pham)
            ->where('id_nguyen_lieu', $request->id_nguyen_lieu)
            ->where('size', $size)
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
                $existing->update([
                    'so_luong' => $request->so_luong,
                    'don_vi'   => $request->don_vi,
                ]);
                ProductAvailabilityService::syncByIngredientIds([(int) $request->id_nguyen_lieu]);
                return response()->json([
                    'message' => 'Đã khôi phục và cập nhật công thức món thành công!',
                    'status'  => 1,
                    'data'    => $existing,
                ]);
            }

            return response()->json([
                'status'  => 0,
                'message' => "Nguyên liệu này đã có trong công thức của sản phẩm ở size {$size}!",
            ], 422);
        }

        $ct = CongThucMon::create([
            'so_luong'       => $request->so_luong,
            'don_vi'         => $request->don_vi,
            'id_san_pham'    => $request->id_san_pham,
            'id_nguyen_lieu' => $request->id_nguyen_lieu,
            'size'           => $size,
        ]);

        ProductAvailabilityService::syncByIngredientIds([(int) $request->id_nguyen_lieu]);

        return response()->json([
            'message' => 'Đã tạo mới công thức món thành công!',
            'status'  => 1,
            'data'    => $ct,
        ]);
    }

    public function destroy(Request $request)
    {
        $item = CongThucMon::find($request->id);
        if ($item) {
            $nlId = (int) $item->id_nguyen_lieu;
            $item->delete();
            ProductAvailabilityService::syncByIngredientIds([$nlId]);
            return response()->json([
                'status'  => 1,
                'message' => 'Xóa thành công!',
            ]);
        }
        return response()->json([
            'status'  => 0,
            'message' => 'Không tìm thấy dữ liệu!',
        ]);
    }

    public function update(UpdateCongThucMonRequest $request)
    {
        $size = strtoupper(trim((string) ($request->input('size') ?: 'ALL')));

        $dup = CongThucMon::withTrashed()
            ->where('id_san_pham', $request->id_san_pham)
            ->where('id_nguyen_lieu', $request->id_nguyen_lieu)
            ->where('size', $size)
            ->where('id', '!=', $request->id)
            ->first();

        if ($dup) {
            return response()->json([
                'status'  => 0,
                'message' => "Đã tồn tại dòng công thức cho nguyên liệu này ở size {$size}!",
            ], 422);
        }

        CongThucMon::where('id', $request->id)->update([
            'so_luong'       => $request->so_luong,
            'don_vi'         => $request->don_vi,
            'id_san_pham'    => $request->id_san_pham,
            'id_nguyen_lieu' => $request->id_nguyen_lieu,
            'size'           => $size,
        ]);

        ProductAvailabilityService::syncByIngredientIds([(int) $request->id_nguyen_lieu]);

        return response()->json([
            'status'  => 1,
            'message' => 'Cập nhật công thức món thành công!',
        ]);
    }
}

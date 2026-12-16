<?php

namespace App\Http\Controllers;

use App\Models\Ban;
use App\Http\Requests\ThemMoiBanRequest;
use App\Http\Requests\UpdateBanRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BanController extends Controller
{
    public function getData()
    {
        $data = Ban::query()
            ->join('khu_vuc_bans', 'bans.id_khu_vuc_ban', '=', 'khu_vuc_bans.id')
            ->select(
                'bans.id',
                'bans.ten_ban',
                'bans.tinh_trang',
                'bans.id_khu_vuc_ban',
                'bans.qr_token',
                'bans.qr_token_created_at',
                'khu_vuc_bans.ten_khu_vuc'
            )->get();

        return response()->json([
            'data' => $data
        ]);
    }

    public function store(ThemMoiBanRequest $request)
    {
        Ban::create([
            'ten_ban' => $request->ten_ban,
            'tinh_trang' => $request->tinh_trang,
            'id_khu_vuc_ban' => $request->id_khu_vuc_ban,
            'qr_token' => bin2hex(random_bytes(16)),
            'qr_token_created_at' => now(),
        ]);

        return response()->json([
            'message' => 'Đã tạo mới bàn thành công!',
            'status' => 1
        ]);
    }

    public function destroy(Request $request)
    {
        $item = Ban::find($request->id);
        if ($item) {
            $item->delete();
            return response()->json([
                'status' => 1,
                'message' => 'Xóa thành công!'
            ]);
        }
        return response()->json([
            'status' => 0,
            'message' => 'Không tìm thấy dữ liệu!'
        ]);
    }

    public function update(UpdateBanRequest $request)
    {
        Ban::where('id', $request->id)->update([
            'ten_ban' => $request->ten_ban,
            'tinh_trang' => $request->tinh_trang,
            'id_khu_vuc_ban' => $request->id_khu_vuc_ban,
        ]);

        return response()->json([
            'status' => 1,
            'message' => 'Cập nhật bàn thành công!'
        ]);
    }

    public function changeStatus(Request $request)
    {
        $ban = Ban::find($request->id);
        if ($ban) {
            $ban->tinh_trang = $ban->tinh_trang == 1 ? 0 : 1;
            $ban->save();
            return response()->json([
                'status' => 1,
                'message' => 'Đã thay đổi trạng thái bàn thành công!'
            ]);
        }
        return response()->json([
            'status' => 0,
            'message' => 'Không tìm thấy dữ liệu!'
        ]);
    }

    public function getBanTrangThai()
    {
        $data = Ban::leftJoin("hoa_dons", function ($join) {
            $join->on("bans.id", "hoa_dons.id_ban")
                ->where("hoa_dons.tinh_trang", 0);
        })
            ->where(function ($q) {
                $q->where("bans.tinh_trang", 1)
                    ->orWhereNotNull("hoa_dons.id");
            })
            ->select(
                "bans.id",
                "bans.ten_ban",
                "bans.tinh_trang",
                DB::raw("IF(hoa_dons.id is NULL, 0, hoa_dons.id) as tinh_trang_ban")
            )
            ->groupBy("bans.id", "bans.ten_ban", "bans.tinh_trang", "tinh_trang_ban")
            ->orderBy("bans.id")
            ->get();

        return response()->json([
            'data' => $data
        ]);
    }

    /**
     * Public: Tra cứu thông tin bàn bằng qr_token (UC06) - không lộ danh sách bàn để giả mạo
     */
    public function getByToken(string $token)
    {
        $ban = Ban::query()
            ->join('khu_vuc_bans', 'bans.id_khu_vuc_ban', '=', 'khu_vuc_bans.id')
            ->where('bans.qr_token', trim($token))
            ->select(
                'bans.id',
                'bans.ten_ban',
                'bans.tinh_trang',
                'bans.qr_token',
                'bans.qr_token_created_at',
                'khu_vuc_bans.ten_khu_vuc'
            )
            ->first();

        if (!$ban) {
            return response()->json([
                'status'  => 0,
                'message' => 'Mã QR bàn không hợp lệ hoặc đã bị thu hồi. Vui lòng quét lại mã QR mới tại bàn!',
            ], 403);
        }

        if ((int) $ban->tinh_trang !== 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Bàn này hiện đang tạm tắt phục vụ. Vui lòng chọn bàn khác hoặc liên hệ nhân viên!',
            ], 403);
        }

        return response()->json([
            'status' => 1,
            'data'   => $ban,
        ]);
    }

    /**
     * Admin / Trưởng ca: Tạo lại qr_token mới cho 1 hoặc nhiều bàn (vô hiệu hóa mã QR cũ)
     */
    public function taoLaiQr(Request $request)
    {
        $ids = [];
        if ($request->filled('ids') && is_array($request->ids)) {
            $ids = array_map('intval', $request->ids);
        } elseif ($request->filled('id')) {
            $ids = [(int) $request->id];
        }

        if (empty($ids)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Vui lòng chọn ít nhất một bàn để tạo lại mã QR!',
            ], 422);
        }

        $bans = Ban::whereIn('id', $ids)->get();
        if ($bans->isEmpty()) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không tìm thấy bàn cần tạo lại QR!',
            ], 404);
        }

        $now = now();
        foreach ($bans as $ban) {
            $ban->qr_token = bin2hex(random_bytes(16));
            $ban->qr_token_created_at = $now;
            $ban->save();
        }

        return response()->json([
            'status'  => 1,
            'message' => count($bans) > 1
                ? 'Đã tạo lại mã QR cho ' . count($bans) . ' bàn!'
                : "Đã tạo lại mã QR cho {$bans->first()->ten_ban}! Mã QR cũ đã bị vô hiệu hóa.",
            'data'    => count($bans) === 1 ? $bans->first() : $bans,
        ]);
    }
}

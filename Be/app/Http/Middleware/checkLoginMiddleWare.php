<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use App\Models\ChiTietPhanQuyen;

class checkLoginMiddleWare
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$id_chuc_nangs): Response
    {
        $user = Auth::guard("sanctum")->user();
        if ($user) {
            // Chặn tuyệt đối tài khoản khách hàng không được truy cập API quản trị admin
            if (!($user instanceof \App\Models\NhanVien)) {
                return response()->json([
                    'status' => 0,
                    'message' => 'Tài khoản khách hàng không có quyền truy cập khu vực quản trị!',
                ], 403);
            }

            // UC01: Khóa tài khoản tinh_trang = 0 hoặc bị khóa đăng nhập -> vô hiệu hóa cả token đang giữ
            if ((int) $user->tinh_trang !== \App\Models\NhanVien::TRANG_THAI_HOAT_DONG) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Tài khoản đã bị khóa',
                ], 403);
            }
            if ($user->bi_khoa_dang_nhap || ($user->khoa_den_luc && now()->lt($user->khoa_den_luc))) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Tài khoản đang bị khóa đăng nhập!',
                ], 403);
            }

            $id_quyen = $user->id_chuc_vu;
            $allowedIds = [];
            foreach ($id_chuc_nangs as $arg) {
                foreach (explode(',', (string)$arg) as $part) {
                    $trimmed = trim($part);
                    if ($trimmed !== '') {
                        $allowedIds[] = $trimmed;
                    }
                }
            }
            $allowedIds = array_values(array_unique($allowedIds));

            $check_quyen = null;
            if (!empty($allowedIds)) {
                $check_quyen = ChiTietPhanQuyen::where('id_quyen', $id_quyen)
                                               ->whereIn('id_chuc_nang', $allowedIds)
                                               ->first();
            }

            if (!$check_quyen && $user->is_master != 1) {
                return response()->json([
                    'message' => 'Bạn không có quyền thực hiện chức năng này',
                    'status' => 0,
                ]);
            }
            return $next($request);
        } else {
            return response()->json([
                "status" => 0,
                "messages" => "Bạn chưa đăng nhập"
            ], 200);
        }
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use App\Models\KhachHang;

class CheckLoginKhachHangMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('sanctum')->user();

        if (!$user || !($user instanceof KhachHang)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Vui lòng đăng nhập tài khoản thành viên để tiếp tục!',
            ], 401);
        }

        if ($user->tinh_trang == KhachHang::TRANG_THAI_TAM_TAT) {
            return response()->json([
                'status'  => 0,
                'message' => 'Tài khoản thành viên của bạn hiện đang bị khóa tạm thời!',
            ], 403);
        }

        return $next($request);
    }
}

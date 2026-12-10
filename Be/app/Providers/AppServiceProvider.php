<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Giới hạn tối đa 10 lượt hỏi AI Copilot / phút mỗi nhân viên
        RateLimiter::for('ai-copilot', function (Request $request) {
            $key = Auth::guard('sanctum')->id() ?: $request->ip();

            return Limit::perMinute(10)
                ->by('ai-copilot:' . $key)
                ->response(function () {
                    return response()->json([
                        'status'  => 0,
                        'message' => 'Bạn đã gửi quá 10 yêu cầu/phút tới AI Copilot. Vui lòng thử lại sau 1 phút!',
                    ], 429);
                });
        });

        // Giới hạn tần suất đối soát giao dịch VietQR từ POS Màn hình 2 (R2)
        RateLimiter::for('vietqr-sync', function (Request $request) {
            $key = Auth::guard('sanctum')->id() ?: $request->ip();

            return Limit::perMinute(10)
                ->by('vietqr-sync:' . $key)
                ->response(function () {
                    return response()->json([
                        'status'  => 0,
                        'message' => 'Đối soát giao dịch quá nhanh, vui lòng đợi vài giây.',
                    ], 429);
                });
        });
    }
}

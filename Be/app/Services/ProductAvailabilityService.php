<?php

namespace App\Services;

use App\Models\CongThucMon;
use App\Models\SanPham;

class ProductAvailabilityService
{
    /**
     * Đồng bộ trạng thái bật/tắt của các món liên quan tới danh sách nguyên liệu vừa biến động tồn kho.
     * - Món chưa có công thức: không tự tắt.
     * - Món có ít nhất 1 nguyên liệu công thức <= 0: chuyển tinh_trang = 0, tu_dong_tam_tat = 1 (nếu đang bật).
     *   Nếu món vốn bị quản lý tắt tay (tinh_trang = 0, tu_dong_tam_tat = 0) thì giữ nguyên tu_dong_tam_tat = 0.
     * - Khi toàn bộ nguyên liệu công thức > 0: chỉ tự bật lại món có tu_dong_tam_tat = 1.
     */
    public static function syncByIngredientIds(array $ingredientIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ingredientIds))));
        if (empty($ids)) {
            return ['disabled' => [], 'enabled' => []];
        }

        $productIds = CongThucMon::whereIn('id_nguyen_lieu', $ids)
            ->distinct()
            ->pluck('id_san_pham')
            ->all();

        if (empty($productIds)) {
            return ['disabled' => [], 'enabled' => []];
        }

        $disabled = [];
        $enabled = [];

        $products = SanPham::whereIn('id', $productIds)->get();
        foreach ($products as $sp) {
            $recipes = CongThucMon::join('nguyen_lieus', 'cong_thuc_mons.id_nguyen_lieu', '=', 'nguyen_lieus.id')
                ->whereNull('nguyen_lieus.deleted_at')
                ->where('cong_thuc_mons.id_san_pham', $sp->id)
                ->select('nguyen_lieus.so_luong_ton')
                ->get();

            if ($recipes->isEmpty()) {
                continue;
            }

            $hasOutOfStock = $recipes->contains(fn ($r) => (float) $r->so_luong_ton <= 0);

            if ($hasOutOfStock) {
                if ((int) $sp->tinh_trang === SanPham::TRANG_THAI_HOAT_DONG) {
                    $sp->tinh_trang = SanPham::TRANG_THAI_TAM_TAT;
                    $sp->tu_dong_tam_tat = 1;
                    $sp->save();
                    $disabled[] = $sp->ten_san_pham;
                }
            } else {
                if ((int) $sp->tinh_trang === SanPham::TRANG_THAI_TAM_TAT && (int) $sp->tu_dong_tam_tat === 1) {
                    $sp->tinh_trang = SanPham::TRANG_THAI_HOAT_DONG;
                    $sp->tu_dong_tam_tat = 0;
                    $sp->save();
                    $enabled[] = $sp->ten_san_pham;
                }
            }
        }

        return [
            'disabled' => $disabled,
            'enabled'  => $enabled,
        ];
    }
}

<?php

namespace App\Services;

use App\Models\ChiTietHoaDon;
use App\Models\CongThucMon;
use App\Models\NguyenLieu;

class BomDeductionService
{
    /**
     * Trừ tồn kho nguyên liệu theo định lượng BOM cho 1 dòng chi tiết hóa đơn đã hoàn tất pha chế,
     * đồng thời đồng bộ tự tắt món nếu có nguyên liệu về 0.
     */
    public static function deductForOrderItem(ChiTietHoaDon $item): array
    {
        $deductions = [];
        $touchedIngredientIds = [];

        $recipes = CongThucMon::where('id_san_pham', $item->id_san_pham)->get();
        foreach ($recipes as $rcp) {
            $nl = NguyenLieu::find($rcp->id_nguyen_lieu);
            if ($nl) {
                $usedAmount = (float) $rcp->so_luong * (int) $item->so_luong;
                $nl->so_luong_ton = max(0, (float) $nl->so_luong_ton - $usedAmount);
                $nl->save();

                $touchedIngredientIds[] = $nl->id;
                $deductions[] = [
                    'ten_nguyen_lieu' => $nl->ten_nguyen_lieu,
                    'so_luong_tru'    => $usedAmount,
                    'ton_hien_tai'    => $nl->so_luong_ton,
                    'don_vi'          => $rcp->don_vi ?: $nl->don_vi_tinh,
                    'canh_bao'        => $nl->so_luong_ton <= $nl->muc_canh_bao,
                ];
            }
        }

        ProductAvailabilityService::syncByIngredientIds($touchedIngredientIds);

        return $deductions;
    }
}

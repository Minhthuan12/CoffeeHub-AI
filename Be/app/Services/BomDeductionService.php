<?php

namespace App\Services;

use App\Models\ChiTietHoaDon;
use App\Models\CongThucMon;
use App\Models\NguyenLieu;

class BomDeductionService
{
    /**
     * Xác định mã size mặc định (size có gia = 0 trong config/tuychon.php, mặc định 'S').
     */
    public static function getDefaultSizeCode(): string
    {
        $sizes = config('tuychon.sizes', []);
        foreach ($sizes as $code => $cfg) {
            if ((int) ($cfg['gia'] ?? 0) === 0) {
                return strtoupper((string) $code);
            }
        }
        return 'S';
    }

    /**
     * Đọc size từ snapshot tuy_chon.size.ma; nếu thiếu thì coi là size mặc định.
     */
    public static function resolveSizeCode($tuyChon): string
    {
        if (is_string($tuyChon)) {
            $tuyChon = json_decode($tuyChon, true) ?: [];
        }
        $sizes = config('tuychon.sizes', []);
        $rawMa = is_array($tuyChon) ? ($tuyChon['size']['ma'] ?? ($tuyChon['size'] ?? null)) : null;
        if (is_string($rawMa)) {
            $code = strtoupper(trim($rawMa));
            if (isset($sizes[$code])) {
                return $code;
            }
        }
        return self::getDefaultSizeCode();
    }

    public static function getSizeFactor(string $sizeCode): float
    {
        $code = strtoupper(trim($sizeCode));
        return (float) config("tuychon.sizes.{$code}.he_so_dinh_luong", 1.0);
    }

    /**
     * Hàm dùng chung tra công thức theo (id_san_pham, size):
     * - Nếu món có dòng riêng cho size đó -> chỉ dùng các dòng đó (hệ số 1.0, không trộn ALL).
     * - Nếu không có -> dùng các dòng 'ALL' × he_so_dinh_luong của size.
     */
    public static function resolveRecipeForProductAndSize(int $productId, ?string $sizeCode = null): array
    {
        $size = strtoupper(trim((string) ($sizeCode ?: self::getDefaultSizeCode())));
        $sizesCfg = config('tuychon.sizes', []);
        if (!isset($sizesCfg[$size])) {
            $size = self::getDefaultSizeCode();
        }

        $baseQuery = fn (string $targetSize) => CongThucMon::join('nguyen_lieus', 'cong_thuc_mons.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->whereNull('nguyen_lieus.deleted_at')
            ->where('cong_thuc_mons.id_san_pham', $productId)
            ->where('cong_thuc_mons.size', $targetSize)
            ->select(
                'cong_thuc_mons.id',
                'cong_thuc_mons.id_nguyen_lieu',
                'cong_thuc_mons.so_luong as so_luong_goc',
                'cong_thuc_mons.don_vi',
                'cong_thuc_mons.size',
                'nguyen_lieus.ten_nguyen_lieu',
                'nguyen_lieus.don_vi_tinh as nl_don_vi',
                'nguyen_lieus.so_luong_ton',
                'nguyen_lieus.muc_canh_bao',
                'nguyen_lieus.gia_nhap'
            )
            ->get();

        $specific = $baseQuery($size);
        $usingCustomSize = $specific->isNotEmpty();
        $rows = $usingCustomSize ? $specific : $baseQuery('ALL');
        $heSo = $usingCustomSize ? 1.0 : self::getSizeFactor($size);

        $items = [];
        foreach ($rows as $r) {
            $dinhLuong = round((float) $r->so_luong_goc * $heSo, 4);
            $items[] = [
                'id'               => $r->id,
                'id_nguyen_lieu'   => (int) $r->id_nguyen_lieu,
                'ten_nguyen_lieu'  => $r->ten_nguyen_lieu,
                'so_luong_goc'     => (float) $r->so_luong_goc,
                'so_luong'         => $dinhLuong,
                'don_vi'           => $r->don_vi ?: $r->nl_don_vi,
                'so_luong_ton'     => (float) $r->so_luong_ton,
                'muc_canh_bao'     => (float) $r->muc_canh_bao,
                'gia_nhap'         => (float) ($r->gia_nhap ?? 0),
                'source_size'      => $r->size,
            ];
        }

        return [
            'size'               => $size,
            'using_custom_size'  => $usingCustomSize,
            'he_so'              => $heSo,
            'items'              => $items,
        ];
    }

    /**
     * Tính COGS ước tính cho 1 ly theo món + size từ nguyen_lieus.gia_nhap hiện tại.
     */
    public static function estimateCogs(int $productId, ?string $sizeCode = null): float
    {
        $resolved = self::resolveRecipeForProductAndSize($productId, $sizeCode);
        if (empty($resolved['items'])) {
            return 0.0;
        }
        $total = 0.0;
        foreach ($resolved['items'] as $rcp) {
            $total += $rcp['so_luong'] * $rcp['gia_nhap'];
        }
        return round($total, 2);
    }

    /**
     * Trừ tồn kho nguyên liệu theo định lượng BOM (theo size), ghi snapshot chi_tiet_hoa_dons.gia_von
     * và đồng bộ UC33 tự tắt món nếu có nguyên liệu về 0.
     */
    public static function deductForOrderItem(ChiTietHoaDon $item): array
    {
        $deductions = [];
        $touchedIngredientIds = [];

        $size = self::resolveSizeCode($item->tuy_chon);
        $resolved = self::resolveRecipeForProductAndSize((int) $item->id_san_pham, $size);

        $lineCogs = 0.0;
        $hasRecipe = !empty($resolved['items']);

        foreach ($resolved['items'] as $rcp) {
            $nl = NguyenLieu::find($rcp['id_nguyen_lieu']);
            if ($nl) {
                $usedAmount = round((float) $rcp['so_luong'] * (int) $item->so_luong, 4);
                $giaNhap = (float) ($nl->gia_nhap ?? 0);
                $lineCogs += $usedAmount * $giaNhap;

                $nl->so_luong_ton = max(0, round((float) $nl->so_luong_ton - $usedAmount, 4));
                $nl->save();

                $touchedIngredientIds[] = $nl->id;
                $deductions[] = [
                    'ten_nguyen_lieu' => $nl->ten_nguyen_lieu,
                    'size'            => $size,
                    'so_luong_tru'    => $usedAmount,
                    'ton_hien_tai'    => $nl->so_luong_ton,
                    'don_vi'          => $rcp['don_vi'] ?: $nl->don_vi_tinh,
                    'canh_bao'        => $nl->so_luong_ton <= $nl->muc_canh_bao,
                ];
            }
        }

        if ($hasRecipe) {
            $item->gia_von = round($lineCogs, 2);
            $item->save();
        }

        ProductAvailabilityService::syncByIngredientIds($touchedIngredientIds);

        return $deductions;
    }
}

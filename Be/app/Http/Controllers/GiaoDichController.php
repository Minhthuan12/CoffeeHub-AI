<?php

namespace App\Http\Controllers;

use App\Models\GiaoDich;
use App\Models\HoaDon;
use App\Models\KhachHang;
use App\Models\ChiTietHoaDon;
use App\Jobs\sendMailJob;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GiaoDichController extends Controller
{
    public function getData()
    {
        $mbAccount = config('vietqr.account_no', env('MB_BANK_ACCOUNT', '06468111'));
        $payload = [
            'USERNAME'  => env('MB_BANK_USERNAME', $mbAccount),
            'PASSWORD'  => env('MB_BANK_PASSWORD', 'Vominhthuan1107@@@'),
            'DAY_BEGIN' => Carbon::now()->format('d/m/Y'),
            'DAY_END'   => Carbon::now()->format('d/m/Y'),
            'NUMBER_MB' => $mbAccount,
        ];

        $response = Http::post('https://api-mb.midstack.io.vn/api/transactions', $payload);
        if (!$response->successful() || empty($response['success'])) {
            return response()->json([
                'status'  => false,
                'message' => 'Không thể đồng bộ giao dịch ngân hàng.',
            ], 502);
        }

        $data = $response['data']['transactionHistoryList'] ?? [];
        $synced = 0;
        $matched = 0;

        foreach ($data as $value) {
            $result = self::reconcileTransaction($value);
            if ($result['created']) {
                $synced++;
            }
            if ($result['matched_paid']) {
                $matched++;
            }
        }

        return response()->json([
            'status'  => true,
            'synced'  => $synced,
            'matched' => $matched,
        ]);
    }

    /**
     * Đối soát 1 giao dịch ngân hàng theo mã hóa đơn trong nội dung chuyển khoản
     * và thống nhất lưu khóa ngoại id_hoa_don vào bảng giao_diches (UC16).
     * Bọc trong DB::transaction + lockForUpdate để chặn cộng trùng khi nhận cùng refNo.
     */
    public static function reconcileTransaction(array $value): array
    {
        $refNo = trim((string) ($value['refNo'] ?? ''));
        if ($refNo === '') {
            Log::warning('GiaoDichController::reconcileTransaction bỏ qua giao dịch vì thiếu refNo', [
                'creditAmount' => $value['creditAmount'] ?? null,
                'description'  => $value['description'] ?? null,
            ]);
            return ['created' => false, 'matched_paid' => false, 'giao_dich' => null];
        }

        return DB::transaction(function () use ($value, $refNo) {
            $existing = GiaoDich::where('refNo', $refNo)->lockForUpdate()->first();
            if ($existing) {
                return ['created' => false, 'matched_paid' => false, 'giao_dich' => $existing];
            }

            $description = (string) ($value['description'] ?? '');
            $creditAmount = (int) ($value['creditAmount'] ?? 0);

            $hoaDon = null;
            if (preg_match('/HD-?(\d+)/i', $description, $matches)) {
                $digits = $matches[1];
                $hoaDon = HoaDon::whereIn('ma_hoa_don', ['HD-' . $digits, 'HD' . $digits])
                    ->lockForUpdate()
                    ->first();
            }

            $giaoDich = GiaoDich::create([
                'creditAmount' => $creditAmount,
                'description'  => $description,
                'refNo'        => $refNo,
                'id_hoa_don'   => $hoaDon?->id,
            ]);

            $matchedPaid = false;
            if ($hoaDon) {
                $totalTransferred = (float) GiaoDich::where('id_hoa_don', $hoaDon->id)->sum('creditAmount');
                if ($hoaDon->tinh_trang == HoaDon::TRANG_THAI_CHUA_THANH_TOAN && $totalTransferred >= (float) $hoaDon->tong_tien) {
                    $hoaDon->tinh_trang = HoaDon::TRANG_THAI_DA_THANH_TOAN;
                    $hoaDon->phuong_thuc_thanh_toan = 2; // VietQR / Chuyển khoản
                    $hoaDon->yeu_cau_tien_mat = 0;
                    $hoaDon->save();

                    // Pay-First VietQR: Chuyển các món chưa duyệt (0) sang quầy Barista pha chế (1)
                    ChiTietHoaDon::where('id_hoa_don', $hoaDon->id)
                        ->where('tinh_trang', 0)
                        ->update(['tinh_trang' => 1]);

                    $matchedPaid = true;

                    // Gửi email hóa đơn cho khách hàng sau khi xác nhận chuyển khoản
                    $khachHang = KhachHang::find($hoaDon->id_khach_hang);
                    if ($khachHang && $khachHang->email) {
                        $chiTiet = ChiTietHoaDon::where('id_hoa_don', $hoaDon->id)
                            ->join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
                            ->where('chi_tiet_hoa_dons.tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
                            ->select('chi_tiet_hoa_dons.so_luong', 'chi_tiet_hoa_dons.don_gia', 'san_phams.ten_san_pham')
                            ->get()
                            ->toArray();

                        dispatch(new sendMailJob(
                            $khachHang->email,
                            'Xác nhận thanh toán thành công - ' . $hoaDon->ma_hoa_don,
                            'view_mail_hoa_don_thanh_toan',
                            [
                                'ho_va_ten'              => $khachHang->ho_va_ten,
                                'ma_hoa_don'             => $hoaDon->ma_hoa_don,
                                'tong_tien'              => $hoaDon->tong_tien,
                                'tien_truoc_giam'        => $hoaDon->tien_truoc_giam,
                                'so_tien_giam'           => $hoaDon->so_tien_giam,
                                'phuong_thuc_thanh_toan' => 2,
                                'ngay_thanh_toan'        => now()->format('d/m/Y H:i'),
                                'chi_tiet'               => $chiTiet,
                            ]
                        ));
                    }
                }
            }

            return [
                'created'      => true,
                'matched_paid' => $matchedPaid,
                'giao_dich'    => $giaoDich,
            ];
        });
    }
}

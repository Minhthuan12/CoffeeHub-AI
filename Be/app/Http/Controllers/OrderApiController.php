<?php

namespace App\Http\Controllers;

use App\Models\HoaDon;
use App\Models\ChiTietHoaDon;
use App\Models\Ban;
use App\Models\SanPham;
use App\Models\KhachHang;
use App\Models\Voucher;
use App\Models\PhienCa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class OrderApiController extends Controller
{
    /**
     * Khách quét mã QR tại bàn và tạo đơn hàng (Pay-First - UC09, UC15, UC16, UC17, UC18)
     */
    public function createQrOrder(Request $request)
    {
        $qrToken = trim((string) ($request->input('qr_token') ?? $request->input('t') ?? ''));
        if ($qrToken === '') {
            return response()->json([
                'status'  => 0,
                'message' => 'Vui lòng quét mã QR hợp lệ tại bàn! Đường dẫn cũ theo số bàn (?ban=) không còn được hỗ trợ.',
            ], 403);
        }

        $banCheck = Ban::where('qr_token', $qrToken)->first();
        if (!$banCheck) {
            return response()->json([
                'status'  => 0,
                'message' => 'Mã QR bàn không hợp lệ hoặc đã hết hiệu lực. Vui lòng quét lại mã QR mới tại bàn!',
            ], 403);
        }

        if ((int) $banCheck->tinh_trang !== 1) {
            return response()->json([
                'status'  => 0,
                'message' => 'Bàn này hiện đang tạm tắt phục vụ. Vui lòng chọn bàn khác hoặc liên hệ nhân viên!',
            ], 403);
        }

        // Chống giả mạo: nếu client gửi kèm id_ban khác với bàn của qr_token -> chặn 403
        if ($request->filled('id_ban') && (int) $request->input('id_ban') !== (int) $banCheck->id) {
            return response()->json([
                'status'  => 0,
                'message' => 'Thông tin bàn không khớp với mã QR đã quét!',
            ], 403);
        }

        $id_ban = $banCheck->id;

        $items = $request->input('items') ?? $request->json('items') ?? [];
        if (is_string($items)) {
            $items = json_decode($items, true) ?? [];
        }
        if (empty($items)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Giỏ hàng của bạn đang trống!'
            ], 400);
        }

        // Kiểm tra trước các món phải đang hoạt động (tinh_trang = 1)
        foreach ($items as $item) {
            $spCheck = SanPham::find($item['id_san_pham'] ?? $item['id'] ?? null);
            if ($spCheck && (int) $spCheck->tinh_trang !== SanPham::TRANG_THAI_HOAT_DONG) {
                return response()->json([
                    'status'  => 0,
                    'message' => "Món '{$spCheck->ten_san_pham}' hiện đã hết nguyên liệu hoặc đang tạm tắt!"
                ], 422);
            }
        }

        // Lấy cấu hình giá Size và Topping từ server config/tuychon.php (KHÔNG tin giá client gửi lên)
        $sizeCfg    = config('tuychon.sizes', []);
        $daCfg      = config('tuychon.da', []);
        $duongCfg   = config('tuychon.duong', []);
        $toppingCfg = config('tuychon.toppings', []);

        // Khách hàng mặc định hoặc tạo mới nếu có số điện thoại
        $id_khach_hang = 1; // Khách Vãng Lai
        $customerPhone = $request->input('customer_phone') ?? $request->customer_phone;
        $customerName  = $request->input('customer_name') ?? $request->customer_name;
        $customerEmail = $request->input('customer_email') ?? $request->customer_email;

        // Ưu tiên 1: Khách hàng thành viên đã đăng nhập qua Sanctum
        $userKhach = Auth::guard('sanctum')->user();
        if ($userKhach && ($userKhach instanceof KhachHang)) {
            $id_khach_hang = $userKhach->id;
            $customerName  = $userKhach->ho_va_ten;
            $customerPhone = $userKhach->so_dien_thoai;
        } elseif ($customerPhone) {
            // Ưu tiên 2: Khách vãng lai nhập số điện thoại
            $khach = KhachHang::where('so_dien_thoai', $customerPhone)->first();
            if (!$khach) {
                $cleanPhone = preg_replace('/[^0-9]/', '', $customerPhone);
                $email = $customerEmail ?: ('khach_' . $cleanPhone . '@coffeehub.local');
                $khach = KhachHang::create([
                    'ho_va_ten'     => $customerName ?: ('Khách QR Bàn ' . $banCheck->ten_ban),
                    'so_dien_thoai' => $customerPhone,
                    'email'         => $email,
                    'tinh_trang'    => 1,
                ]);
            }
            $id_khach_hang = $khach->id;
        }

        // Xác định phương thức thanh toán: 1: Tiền mặt, 2: VietQR động
        $hasPaymentParam = $request->exists('phuong_thuc') || $request->exists('payment_method');
        $rawPayment      = $hasPaymentParam
            ? ($request->input('phuong_thuc') ?? $request->input('payment_method'))
            : 'VIETQR';
        $phuongThucStr = strtoupper(trim((string) $rawPayment));

        $cashValues   = ['TIEN_MAT', 'CASH', '1'];
        $vietQrValues = ['VIETQR', 'CHUYEN_KHOAN', '2'];

        if (!in_array($phuongThucStr, array_merge($cashValues, $vietQrValues), true)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Phương thức thanh toán không hợp lệ! Chỉ chấp nhận Tiền mặt (TIEN_MAT) hoặc VietQR (VIETQR).',
            ], 422);
        }

        $isCash        = in_array($phuongThucStr, $cashValues, true);
        $phuongThuc    = $isCash ? 1 : 2;
        $yeuCauTienMat = $isCash ? 1 : 0;

        DB::beginTransaction();
        try {
            // Kiểm tra hoặc tạo hóa đơn mới cho bàn
            $hoaDon = HoaDon::where('id_ban', $id_ban)
                ->where('tinh_trang', 0)
                ->first();

            if (!$hoaDon) {
                $hoaDon = HoaDon::create([
                    'ma_hoa_don'             => 'HD-' . strtoupper(Str::random(6)),
                    'tong_tien'              => 0,
                    'tien_truoc_giam'        => 0,
                    'so_tien_giam'           => 0,
                    'phuong_thuc_thanh_toan' => $phuongThuc,
                    'yeu_cau_tien_mat'       => $yeuCauTienMat,
                    'tinh_trang'             => 0, // 0: Chờ xác nhận Pay-First
                    'id_ban'                 => $id_ban,
                    'id_khach_hang'          => $id_khach_hang,
                    'id_phan_cong_ca_lam'    => 1,
                    'id_voucher'             => null,
                ]);
                $hoaDon->update([
                    'ma_hoa_don' => 'HD-' . (1000 + $hoaDon->id)
                ]);
            } else {
                $updateData = [
                    'phuong_thuc_thanh_toan' => $phuongThuc,
                    'yeu_cau_tien_mat'       => $yeuCauTienMat,
                ];
                if ($id_khach_hang != 1) {
                    $updateData['id_khach_hang'] = $id_khach_hang;
                }
                $hoaDon->update($updateData);
            }

            // Thêm các món vào chi tiết hóa đơn kèm tính toán giá từ Backend
            foreach ($items as $item) {
                $sp = SanPham::find($item['id_san_pham'] ?? $item['id']);
                if (!$sp) continue;

                $so_luong = max(1, (int)($item['so_luong'] ?? $item['quantity'] ?? 1));
                $basePrice = (int)$sp->gia_ban;

                // Xử lý tùy chọn (tuy_chon)
                $rawOption = $item['tuy_chon'] ?? $item['options'] ?? null;
                if (is_string($rawOption)) {
                    $rawOption = json_decode($rawOption, true) ?: [];
                }

                $sizeSnapshot = null;
                $daSnapshot = null;
                $duongSnapshot = null;
                $toppingSnapshots = [];
                $phuThuSize = 0;
                $phuThuToppings = 0;

                if (!empty($rawOption)) {
                    // 1. Size
                    $szKey = is_array($rawOption['size'] ?? null)
                        ? ($rawOption['size']['ma'] ?? 'S')
                        : ($rawOption['size'] ?? 'S');
                    $szKey = strtoupper($szKey);
                    if (isset($sizeCfg[$szKey])) {
                        $phuThuSize = (int)$sizeCfg[$szKey]['gia'];
                        $sizeSnapshot = [
                            'ma'  => $szKey,
                            'ten' => $sizeCfg[$szKey]['ten'],
                            'gia' => $phuThuSize,
                        ];
                    } else {
                        $sizeSnapshot = ['ma' => 'S', 'ten' => 'Size Nhỏ (S)', 'gia' => 0];
                    }

                    // 2. Đá
                    $daKey = is_array($rawOption['da'] ?? null)
                        ? ($rawOption['da']['ma'] ?? '100%')
                        : ($rawOption['da'] ?? '100%');
                    if (isset($daCfg[$daKey])) {
                        $daSnapshot = [
                            'ma'  => $daKey,
                            'ten' => $daCfg[$daKey]['ten'],
                            'gia' => 0,
                        ];
                    } else {
                        $daSnapshot = ['ma' => '100%', 'ten' => '100% Đá (Bình thường)', 'gia' => 0];
                    }

                    // 3. Đường
                    $duongKey = is_array($rawOption['duong'] ?? null)
                        ? ($rawOption['duong']['ma'] ?? '100%')
                        : ($rawOption['duong'] ?? '100%');
                    if (isset($duongCfg[$duongKey])) {
                        $duongSnapshot = [
                            'ma'  => $duongKey,
                            'ten' => $duongCfg[$duongKey]['ten'],
                            'gia' => 0,
                        ];
                    } else {
                        $duongSnapshot = ['ma' => '100%', 'ten' => '100% Đường (Chuẩn)', 'gia' => 0];
                    }

                    // 4. Toppings
                    $reqToppings = $rawOption['toppings'] ?? [];
                    if (is_array($reqToppings)) {
                        foreach ($reqToppings as $top) {
                            $topId = is_array($top) ? ($top['id'] ?? '') : $top;
                            if (isset($toppingCfg[$topId])) {
                                $topPrice = (int)$toppingCfg[$topId]['gia'];
                                $phuThuToppings += $topPrice;
                                $toppingSnapshots[] = [
                                    'id'  => $topId,
                                    'ten' => $toppingCfg[$topId]['ten'],
                                    'gia' => $topPrice,
                                ];
                            }
                        }
                    }
                } else {
                    $sizeSnapshot  = ['ma' => 'S', 'ten' => 'Size Nhỏ (S)', 'gia' => 0];
                    $daSnapshot    = ['ma' => '100%', 'ten' => '100% Đá (Bình thường)', 'gia' => 0];
                    $duongSnapshot = ['ma' => '100%', 'ten' => '100% Đường (Chuẩn)', 'gia' => 0];
                }

                // Đơn giá tính lại từ server
                $donGiaTinhLai = $basePrice + $phuThuSize + $phuThuToppings;

                $tuyChonSnapshot = [
                    'size'     => $sizeSnapshot,
                    'da'       => $daSnapshot,
                    'duong'    => $duongSnapshot,
                    'toppings' => $toppingSnapshots,
                    'phu_thu'  => $phuThuSize + $phuThuToppings,
                ];

                // Ghi chú thân thiện người đọc
                $textParts = [];
                if ($sizeSnapshot['ma'] !== 'S') $textParts[] = 'Size ' . $sizeSnapshot['ma'];
                if ($daSnapshot['ma'] !== '100%') $textParts[] = $daSnapshot['ten'];
                if ($duongSnapshot['ma'] !== '100%') $textParts[] = $duongSnapshot['ten'];
                if (!empty($toppingSnapshots)) {
                    $textParts[] = '+ ' . implode(', ', array_column($toppingSnapshots, 'ten'));
                }
                $extraText = implode(' • ', $textParts);
                $userGhiChu = trim($item['ghi_chu'] ?? $item['note'] ?? '');
                $ghiChuLuu = $userGhiChu ?: null;

                ChiTietHoaDon::create([
                    'id_chi_tiet_cha' => null,
                    'so_luong'        => $so_luong,
                    'don_gia'         => $donGiaTinhLai,
                    'ghi_chu'         => $ghiChuLuu,
                    'tuy_chon'        => $tuyChonSnapshot,
                    'tinh_trang'      => 0, // 0: Chờ duyệt Pay-First
                    'id_hoa_don'      => $hoaDon->id,
                    'id_san_pham'     => $sp->id,
                ]);
            }

            // Tính tổng tiền toàn hóa đơn (bỏ qua dòng đã hủy)
            $tong_tien_truoc_giam = ChiTietHoaDon::where('id_hoa_don', $hoaDon->id)
                ->where('tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
                ->select(DB::raw('SUM(so_luong * don_gia) as tong'))
                ->value('tong') ?? 0;

            // Xử lý mã giảm giá Voucher nếu khách gửi kèm (UC18)
            $soTienGiam = 0;
            $idVoucher = null;
            $maVoucher = trim($request->input('ma_voucher') ?? $request->input('voucher_code') ?? '');
            if ($maVoucher) {
                $voucher = Voucher::where('ma_voucher', $maVoucher)->first();
                $now = now();
                if ($voucher && ($now >= $voucher->thoi_gian_bat_dau && $now <= $voucher->thoi_gian_ket_thuc)) {
                    if (!$voucher->don_hang_toi_thieu || $tong_tien_truoc_giam >= $voucher->don_hang_toi_thieu) {
                        if ($voucher->loai_giam == 1) {
                            $soTienGiam = $tong_tien_truoc_giam * $voucher->so_giam_gia / 100;
                            if ($voucher->so_tien_toi_da && $soTienGiam > $voucher->so_tien_toi_da) {
                                $soTienGiam = $voucher->so_tien_toi_da;
                            }
                        } else {
                            $soTienGiam = $voucher->so_giam_gia;
                        }
                        $soTienGiam = min($soTienGiam, $tong_tien_truoc_giam);
                        $idVoucher = $voucher->id;
                    }
                }
            }

            $tongTienSauGiam = max(0, $tong_tien_truoc_giam - $soTienGiam);

            $hoaDon->update([
                'id_voucher'      => $idVoucher,
                'so_tien_giam'    => $soTienGiam,
                'tien_truoc_giam' => $tong_tien_truoc_giam,
                'tong_tien'       => $tongTienSauGiam
            ]);

            DB::commit();

            // Sinh URL VietQR động từ 1 nguồn config/vietqr.php
            $qr_code_url = self::buildVietQrUrl($hoaDon->tong_tien, $hoaDon->ma_hoa_don);

            $msg = $isCash
                ? 'Yêu cầu gọi món và thu tiền mặt tại bàn đã được ghi nhận! Thu ngân sẽ tới bàn phục vụ bạn ngay.'
                : 'Tạo đơn gọi món QR thành công! Vui lòng quét mã VietQR để thanh toán Pay-First.';

            return response()->json([
                'status'          => 1,
                'message'         => $msg,
                'order_id'        => $hoaDon->id,
                'ma_hoa_don'      => $hoaDon->ma_hoa_don,
                'tien_truoc_giam' => $hoaDon->tien_truoc_giam,
                'so_tien_giam'    => $hoaDon->so_tien_giam,
                'tong_tien'       => $hoaDon->tong_tien,
                'phuong_thuc'     => $isCash ? 'TIEN_MAT' : 'VIETQR',
                'vietqr_url'      => $qr_code_url,
                'id_ban'          => $id_ban,
                'ten_ban'         => $banCheck->ten_ban,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 0,
                'message' => 'Lỗi tạo đơn: ' . $e->getMessage()
            ], 500);
        }
    }

    public function getVietQrConfig()
    {
        return response()->json([
            'status' => 1,
            'data'   => [
                'bank_id'      => config('vietqr.bank_id', 'MB'),
                'account_no'   => config('vietqr.account_no', ''),
                'account_name' => config('vietqr.account_name', ''),
                'template'     => config('vietqr.template', 'compact2'),
            ],
        ]);
    }

    public static function buildVietQrUrl($amount, string $addInfo, ?string $template = null): string
    {
        $bankId      = config('vietqr.bank_id', 'MB');
        $accountNo   = config('vietqr.account_no', '');
        $accountName = config('vietqr.account_name', '');
        $tpl         = $template ?: config('vietqr.template', 'compact2');

        return sprintf(
            'https://img.vietqr.io/image/%s-%s-%s.png?amount=%d&addInfo=%s&accountName=%s',
            rawurlencode($bankId),
            rawurlencode($accountNo),
            rawurlencode($tpl),
            (int) round((float) $amount),
            urlencode($addInfo),
            urlencode($accountName)
        );
    }

    /**
     * Khách hàng kiểm tra trạng thái đơn hàng của mình (UC19) — bắt buộc kèm qr_token của đúng bàn
     */
    public function getOrderStatus(Request $request, $id)
    {
        $qrToken = trim((string) (
            $request->query('t')
            ?? $request->query('qr_token')
            ?? $request->input('qr_token')
            ?? $request->header('X-QR-Token', '')
        ));

        $banCheck = $qrToken !== '' ? Ban::where('qr_token', $qrToken)->first() : null;
        if (!$banCheck) {
            return response()->json([
                'status'  => 0,
                'message' => 'Thiếu hoặc sai mã QR bàn để kiểm tra trạng thái đơn hàng!',
            ], 403);
        }

        $hoaDon = HoaDon::join('bans', 'hoa_dons.id_ban', '=', 'bans.id')
            ->select('hoa_dons.*', 'bans.ten_ban')
            ->where('hoa_dons.id', $id)
            ->first();

        if (!$hoaDon || (int) $hoaDon->id_ban !== (int) $banCheck->id) {
            return response()->json([
                'status'  => 0,
                'message' => 'Không có quyền xem trạng thái đơn hàng này hoặc đơn không tồn tại!'
            ], 403);
        }

        $items = ChiTietHoaDon::join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
            ->select(
                'chi_tiet_hoa_dons.id',
                'san_phams.ten_san_pham',
                'chi_tiet_hoa_dons.so_luong',
                'chi_tiet_hoa_dons.don_gia',
                'chi_tiet_hoa_dons.ghi_chu',
                'chi_tiet_hoa_dons.tuy_chon',
                'chi_tiet_hoa_dons.tinh_trang' // 0: Chờ duyệt, 1: Đang làm, 2: Xong
            )
            ->where('chi_tiet_hoa_dons.id_hoa_don', $id)
            ->get();

        // Xác định bước tiến trình (Timeline step)
        // 1: Tiếp nhận / Chờ duyệt thanh toán
        // 2: Thu ngân đã duyệt / Đang pha chế KDS
        // 3: Pha chế xong / Sẵn sàng phục vụ
        $activeItems = $items->where('tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY);
        $allDone = $activeItems->count() > 0 && $activeItems->every(fn($item) => (int)$item->tinh_trang === 2);
        $anyMaking = $activeItems->some(fn($item) => (int)$item->tinh_trang === 1);

        $step = 1;
        if ((int)$hoaDon->tinh_trang === 1) {
            $step = $allDone ? 3 : 2;
        }

        $hoaDon->vietqr_url = self::buildVietQrUrl($hoaDon->tong_tien, (string) $hoaDon->ma_hoa_don);

        return response()->json([
            'status'     => 1,
            'order'      => $hoaDon,
            'items'      => $items,
            'step'       => $step,
            'is_paid'    => (int)$hoaDon->tinh_trang === 1
        ]);
    }

    /**
     * Quầy POS thu ngân: Lấy danh sách các đơn hàng QR đang chờ duyệt thanh toán (Pay-First - UC26)
     */
    public function getPendingQrOrders()
    {
        $orders = HoaDon::join('bans', 'hoa_dons.id_ban', '=', 'bans.id')
            ->leftJoin('khach_hangs', 'hoa_dons.id_khach_hang', '=', 'khach_hangs.id')
            ->where('hoa_dons.tinh_trang', 0)
            ->select(
                'hoa_dons.id',
                'hoa_dons.id_ban',
                'hoa_dons.ma_hoa_don',
                'hoa_dons.tong_tien',
                'hoa_dons.so_tien_giam',
                'hoa_dons.tien_truoc_giam',
                'hoa_dons.phuong_thuc_thanh_toan',
                'hoa_dons.yeu_cau_tien_mat',
                'hoa_dons.created_at',
                'bans.ten_ban',
                'khach_hangs.ho_va_ten as ten_khach_hang'
            )
            ->orderByDesc('hoa_dons.id')
            ->get();

        foreach ($orders as $order) {
            $order->items = ChiTietHoaDon::join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
                ->where('chi_tiet_hoa_dons.id_hoa_don', $order->id)
                ->where('chi_tiet_hoa_dons.tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
                ->select(
                    'san_phams.ten_san_pham',
                    'chi_tiet_hoa_dons.so_luong',
                    'chi_tiet_hoa_dons.don_gia',
                    'chi_tiet_hoa_dons.ghi_chu',
                    'chi_tiet_hoa_dons.tuy_chon',
                    'chi_tiet_hoa_dons.tinh_trang'
                )
                ->get();

            // Kiểm tra trạng thái khớp VietQR qua tài khoản ngân hàng (UC16) - tổng giao dịch đã đối soát theo id_hoa_don
            $paidViaVietQr = $order->tong_tien > 0
                && (float) \App\Models\GiaoDich::where('id_hoa_don', $order->id)->sum('creditAmount') >= (float) $order->tong_tien;
            $order->is_vietqr_paid = $paidViaVietQr;
        }

        return response()->json([
            'status' => 1,
            'data'   => $orders
        ]);
    }

    /**
     * Thu ngân POS duyệt thanh toán Pay-First -> chuyển đơn sang quầy KDS pha chế (UC27)
     */
    public function approveOrderPayment(Request $request, $id)
    {
        $hoaDon = HoaDon::find($id);
        if (!$hoaDon) {
            return response()->json([
                'status'  => 0,
                'message' => 'Hóa đơn không tồn tại!'
            ], 404);
        }

        $phuongThuc = $request->input('payment_method', $hoaDon->phuong_thuc_thanh_toan ?? 2);
        if ($phuongThuc === 'VIETQR' || $phuongThuc === 'CHUYEN_KHOAN') {
            $phuongThuc = 2;
        } elseif ($phuongThuc === 'TIEN_MAT' || $phuongThuc === 'CASH') {
            $phuongThuc = 1;
        }

        // Cập nhật hóa đơn
        $user = Auth::guard('sanctum')->user();
        $activeShift = $user ? PhienCa::where('id_nhan_vien', $user->id)->where('trang_thai', PhienCa::TRANG_THAI_DANG_MO)->latest()->first() : null;
        $idPhienCa = $hoaDon->id_phien_ca ?: ($activeShift ? $activeShift->id : null);

        $hoaDon->update([
            'phuong_thuc_thanh_toan' => $phuongThuc,
            'yeu_cau_tien_mat'       => 0, // Đã hoàn tất thu tiền
            'tinh_trang'             => 1, // Đã thanh toán (Pay-First)
            'id_phien_ca'            => $idPhienCa,
        ]);

        // Chuyển toàn bộ món từ 0 (chưa gửi) sang 1 (chờ pha chế trên KDS)
        ChiTietHoaDon::where('id_hoa_don', $hoaDon->id)
            ->where('tinh_trang', 0)
            ->update(['tinh_trang' => 1]);

        // Tích điểm thành viên nếu đơn thuộc về khách hàng thành viên (mỗi 10.000 đ = 1 điểm, tối thiểu 1 điểm cho mỗi đơn hoàn tất)
        if ($hoaDon->id_khach_hang && $hoaDon->id_khach_hang != 1) {
            $diemCong = max(1, intval(floor($hoaDon->tong_tien / 10000)));
            KhachHang::where('id', $hoaDon->id_khach_hang)->increment('diem_tich_luy', $diemCong);
        }

        return response()->json([
            'status'     => 1,
            'message'    => 'Duyệt thanh toán Pay-First thành công! Đơn hàng đã được chuyển ngay tới quầy pha chế KDS.',
            'order_id'   => $hoaDon->id,
            'ma_hoa_don' => $hoaDon->ma_hoa_don
        ]);
    }

    /**
     * Thu ngân từ chối đơn hàng QR kèm lý do (UC26/UC27)
     */
    public function rejectOrder(Request $request, $id)
    {
        $hoaDon = HoaDon::find($id);
        if (!$hoaDon) {
            return response()->json([
                'status'  => 0,
                'message' => 'Hóa đơn không tồn tại!'
            ], 404);
        }

        $lyDo = trim($request->input('ly_do') ?? $request->input('reason') ?? 'Thu ngân từ chối đơn phục vụ');

        $hoaDon->update([
            'ly_do_huy'  => $lyDo,
            'tinh_trang' => HoaDon::TRANG_THAI_DA_HUY,
        ]);

        ChiTietHoaDon::where('id_hoa_don', $hoaDon->id)->delete();
        $hoaDon->delete();

        return response()->json([
            'status'  => 1,
            'message' => 'Đã từ chối đơn hàng #' . $hoaDon->ma_hoa_don . ' thành công!'
        ]);
    }

    /**
     * Quầy Barista (KDS): Lấy danh sách hàng đợi pha chế thời gian thực (UC28)
     */
    public function getKdsQueue()
    {
        $items = ChiTietHoaDon::join('hoa_dons', 'chi_tiet_hoa_dons.id_hoa_don', '=', 'hoa_dons.id')
            ->join('bans', 'hoa_dons.id_ban', '=', 'bans.id')
            ->join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
            ->select(
                'chi_tiet_hoa_dons.id',
                'chi_tiet_hoa_dons.id_hoa_don',
                'chi_tiet_hoa_dons.id_san_pham',
                'chi_tiet_hoa_dons.so_luong',
                'chi_tiet_hoa_dons.ghi_chu',
                'chi_tiet_hoa_dons.tuy_chon',
                'chi_tiet_hoa_dons.tinh_trang',
                'chi_tiet_hoa_dons.created_at',
                'hoa_dons.ma_hoa_don',
                'bans.ten_ban',
                'san_phams.ten_san_pham',
                'san_phams.kich_thuoc',
                'san_phams.hinh_anh',
                DB::raw('(SELECT COUNT(*) FROM yeu_cau_huy_mons WHERE yeu_cau_huy_mons.id_chi_tiet_hoa_don = chi_tiet_hoa_dons.id AND yeu_cau_huy_mons.trang_thai = 0) > 0 as cho_huy')
            )
            ->where('chi_tiet_hoa_dons.tinh_trang', 1) // 1: Đang chờ pha chế
            ->orderBy('chi_tiet_hoa_dons.created_at', 'asc')
            ->get();

        foreach ($items as $item) {
            $size = \App\Services\BomDeductionService::resolveSizeCode($item->tuy_chon);
            $resolved = \App\Services\BomDeductionService::resolveRecipeForProductAndSize((int) $item->id_san_pham, $size);
            $item->size_code = $size;
            $item->recipes = array_map(fn ($r) => [
                'ten_nguyen_lieu' => $r['ten_nguyen_lieu'],
                'dinh_luong'      => $r['so_luong'],
                'don_vi'          => $r['don_vi'],
                'so_luong_ton'    => $r['so_luong_ton'],
            ], $resolved['items']);
        }

        return response()->json([
            'status' => 1,
            'data'   => $items
        ]);
    }

    /**
     * Barista bắt đầu pha chế món
     */
    public function startMakingOrder($id)
    {
        $item = ChiTietHoaDon::find($id);
        if (!$item) {
            return response()->json(['status' => 0, 'message' => 'Món không tồn tại!'], 404);
        }

        return response()->json([
            'status'  => 1,
            'message' => 'Đã chuyển sang trạng thái đang pha chế!'
        ]);
    }

    /**
     * Barista hoàn tất ly nước -> Tự động kích hoạt trừ kho nguyên vật liệu BOM
     */
    public function completeOrder($id)
    {
        $item = ChiTietHoaDon::find($id);
        if (!$item) {
            return response()->json(['status' => 0, 'message' => 'Món không tồn tại!'], 404);
        }

        $item->tinh_trang = 2; // Đã hoàn thành
        $item->save();

        // Tự động trừ kho theo định lượng BOM + tự tắt món hết nguyên liệu
        $deductions = \App\Services\BomDeductionService::deductForOrderItem($item);

        return response()->json([
            'status'     => 1,
            'message'    => 'Pha chế hoàn tất! Đã tự động trừ kho nguyên liệu theo định lượng BOM.',
            'deductions' => $deductions
        ]);
    }

    /**
     * Lấy danh sách định lượng công thức món (BOM) & Tính giá vốn (COGS), Tỷ suất lợi nhuận
     */
    public function getBomRecipes()
    {
        $products = SanPham::where('tinh_trang', 1)->get();
        $results = [];

        foreach ($products as $sp) {
            $defaultSize = \App\Services\BomDeductionService::getDefaultSizeCode();
            $resolved = \App\Services\BomDeductionService::resolveRecipeForProductAndSize((int) $sp->id, $sp->kich_thuoc ?: $defaultSize);
            $cogs = \App\Services\BomDeductionService::estimateCogs((int) $sp->id, $sp->kich_thuoc ?: $defaultSize);
            $margin = $sp->gia_ban > 0 ? round((($sp->gia_ban - $cogs) / $sp->gia_ban) * 100, 1) : 0;

            $results[] = [
                'id_san_pham'       => $sp->id,
                'ten_san_pham'      => $sp->ten_san_pham,
                'kich_thuoc'        => $sp->kich_thuoc,
                'gia_ban'           => $sp->gia_ban,
                'gia_von'           => $cogs,
                'ty_suat_loi_nhuan' => $margin,
                'recipes'           => $resolved['items'],
            ];
        }

        return response()->json([
            'status' => 1,
            'data'   => $results
        ]);
    }

    /**
     * Lấy danh sách tồn kho nguyên vật liệu
     */
    public function getInventoryItems()
    {
        $items = \App\Models\NguyenLieu::leftJoin('nha_cung_caps', 'nguyen_lieus.id_nha_cung_cap', '=', 'nha_cung_caps.id')
            ->select(
                'nguyen_lieus.id',
                'nguyen_lieus.ten_nguyen_lieu',
                'nguyen_lieus.don_vi_tinh',
                'nguyen_lieus.so_luong_ton',
                'nguyen_lieus.muc_canh_bao',
                'nguyen_lieus.tinh_trang',
                'nha_cung_caps.ten_nha_cung_cap as nha_cung_cap'
            )
            ->get();

        foreach ($items as $item) {
            $item->canh_bao_ton = $item->so_luong_ton <= $item->muc_canh_bao;
        }

        return response()->json([
            'status' => 1,
            'data'   => $items
        ]);
    }
}

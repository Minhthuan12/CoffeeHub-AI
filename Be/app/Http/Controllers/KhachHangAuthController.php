<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\KhachHang;
use App\Models\HoaDon;
use App\Models\ChiTietHoaDon;
use App\Rules\StrongPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class KhachHangAuthController extends Controller
{
    /**
     * UC04: Đăng ký tài khoản thành viên bằng Số điện thoại + Mật khẩu
     */
    public function dangKy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'so_dien_thoai' => [
                'required',
                'regex:/^(0[3|5|7|8|9])[0-9]{8}$/',
            ],
            'ho_va_ten'     => 'required|string|max:255',
            'password'      => StrongPassword::rules(),
            'email'         => 'nullable|email|max:255',
        ], [
            'so_dien_thoai.required' => 'Số điện thoại không được để trống.',
            'so_dien_thoai.regex'    => 'Số điện thoại không đúng định dạng (10 số, đầu 03, 05, 07, 08, 09).',
            'ho_va_ten.required'     => 'Họ và tên không được để trống.',
            'password.required'      => 'Mật khẩu không được để trống.',
            'password.min'           => StrongPassword::MESSAGE,
            'email.email'            => 'Email không đúng định dạng.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 0,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors()
            ], 422);
        }

        $phone = trim($request->so_dien_thoai);
        $khachHang = KhachHang::where('so_dien_thoai', $phone)->first();

        if ($khachHang) {
            // Nếu đã có mật khẩu tức là đã đăng ký thành viên trước đó
            if (!empty($khachHang->password)) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Số điện thoại này đã được đăng ký tài khoản thành viên. Vui lòng đăng nhập!',
                ], 400);
            }

            // Trường hợp khách hàng đã tồn tại từ hóa đơn vãng lai trước đó, giờ tạo mật khẩu để trở thành thành viên
            $khachHang->ho_va_ten = $request->ho_va_ten;
            if (!empty($request->email)) {
                $khachHang->email = $request->email;
            }
            $khachHang->password = Hash::make($request->password);
            $khachHang->tinh_trang = 1;
            $khachHang->save();
        } else {
            // Kiểm tra email nếu được nhập
            if (!empty($request->email)) {
                $checkEmail = KhachHang::where('email', $request->email)->first();
                if ($checkEmail) {
                    return response()->json([
                        'status'  => 0,
                        'message' => 'Email này đã được sử dụng bởi một tài khoản khác!',
                    ], 400);
                }
            }

            $khachHang = KhachHang::create([
                'so_dien_thoai' => $phone,
                'ho_va_ten'     => $request->ho_va_ten,
                'email'         => $request->email ?? null,
                'password'      => Hash::make($request->password),
                'diem_tich_luy' => 0,
                'tinh_trang'    => 1,
            ]);
        }

        // Tạo token Sanctum riêng cho khách hàng
        $token = $khachHang->createToken('token_khach_hang', ['customer'])->plainTextToken;

        return response()->json([
            'status'  => 1,
            'message' => 'Đăng ký tài khoản thành viên thành công! Chào mừng bạn đến với CoffeeHub.',
            'token'   => $token,
            'user'    => [
                'id'            => $khachHang->id,
                'ho_va_ten'     => $khachHang->ho_va_ten,
                'so_dien_thoai' => $khachHang->so_dien_thoai,
                'email'         => $khachHang->email,
                'diem_tich_luy' => $khachHang->diem_tich_luy ?? 0,
            ],
        ]);
    }

    /**
     * UC01: Đăng nhập tài khoản khách hàng bằng Số điện thoại + Mật khẩu
     */
    public function dangNhap(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'so_dien_thoai' => 'required',
            'password'      => 'required',
        ], [
            'so_dien_thoai.required' => 'Vui lòng nhập số điện thoại.',
            'password.required'      => 'Vui lòng nhập mật khẩu.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 0,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $phone = trim($request->so_dien_thoai);
        $khachHang = KhachHang::where('so_dien_thoai', $phone)->first();

        if (!$khachHang || empty($khachHang->password)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Số điện thoại hoặc mật khẩu không chính xác!',
            ], 401);
        }

        if ($khachHang->khoa_den_luc) {
            if (now()->lt($khachHang->khoa_den_luc)) {
                $mins = max(1, (int) ceil(now()->diffInSeconds($khachHang->khoa_den_luc) / 60));
                return response()->json([
                    'status'  => 0,
                    'message' => "Tài khoản tạm thời bị khóa do nhập sai nhiều lần. Vui lòng thử lại sau {$mins} phút.",
                ], 403);
            }
            $khachHang->khoa_den_luc = null;
            $khachHang->so_lan_sai = 0;
            $khachHang->save();
        }

        if (!Hash::check($request->password, $khachHang->password)) {
            $khachHang->so_lan_sai = (int) $khachHang->so_lan_sai + 1;
            if ($khachHang->so_lan_sai >= 5) {
                $khachHang->khoa_den_luc = now()->addMinutes(15);
                $khachHang->so_lan_sai = 0;
                $khachHang->tokens()->delete();
                $khachHang->save();

                return response()->json([
                    'status'  => 0,
                    'message' => 'Tài khoản tạm thời bị khóa 15 phút do nhập sai mật khẩu quá 5 lần. Vui lòng thử lại sau!',
                ], 403);
            }

            $khachHang->save();
            return response()->json([
                'status'  => 0,
                'message' => 'Số điện thoại hoặc mật khẩu không chính xác!',
            ], 401);
        }

        if ($khachHang->tinh_trang == KhachHang::TRANG_THAI_TAM_TAT) {
            return response()->json([
                'status'  => 0,
                'message' => 'Tài khoản của bạn hiện đang bị khóa tạm thời. Vui lòng liên hệ quán!',
            ], 403);
        }

        if ($khachHang->so_lan_sai > 0 || $khachHang->khoa_den_luc) {
            $khachHang->so_lan_sai = 0;
            $khachHang->khoa_den_luc = null;
            $khachHang->save();
        }

        // Tạo token Sanctum riêng cho khách hàng
        $token = $khachHang->createToken('token_khach_hang', ['customer'])->plainTextToken;

        return response()->json([
            'status'  => 1,
            'message' => 'Đăng nhập thành công! Chào mừng ' . $khachHang->ho_va_ten . ' quay trở lại.',
            'token'   => $token,
            'user'    => [
                'id'            => $khachHang->id,
                'ho_va_ten'     => $khachHang->ho_va_ten,
                'so_dien_thoai' => $khachHang->so_dien_thoai,
                'email'         => $khachHang->email,
                'diem_tich_luy' => $khachHang->diem_tich_luy ?? 0,
            ],
        ]);
    }

    /**
     * Kiểm tra trạng thái đăng nhập của khách hàng
     */
    public function checkLogin(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        if ($user && ($user instanceof KhachHang)) {
            return response()->json([
                'status' => 1,
                'user'   => [
                    'id'            => $user->id,
                    'ho_va_ten'     => $user->ho_va_ten,
                    'so_dien_thoai' => $user->so_dien_thoai,
                    'email'         => $user->email,
                    'diem_tich_luy' => $user->diem_tich_luy ?? 0,
                ],
            ]);
        }

        return response()->json([
            'status' => 0,
            'message' => 'Chưa đăng nhập'
        ]);
    }

    /**
     * UC02: Đăng xuất tài khoản khách hàng
     */
    public function dangXuat(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        if ($user && ($user instanceof KhachHang)) {
            if (method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
                $user->currentAccessToken()->delete();
            } else {
                $user->tokens()->delete();
            }
        }

        return response()->json([
            'status'  => 1,
            'message' => 'Đăng xuất tài khoản thành viên thành công!',
        ]);
    }

    /**
     * UC03: Đổi mật khẩu tài khoản khách hàng
     */
    public function doiMatKhau(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        $validator = Validator::make($request->all(), [
            'mat_khau_cu'               => 'required',
            'mat_khau_moi'              => StrongPassword::rules(),
            'mat_khau_moi_confirmation' => 'required|same:mat_khau_moi',
        ], [
            'mat_khau_cu.required'               => 'Vui lòng nhập mật khẩu hiện tại.',
            'mat_khau_moi.required'              => 'Vui lòng nhập mật khẩu mới.',
            'mat_khau_moi.min'                   => StrongPassword::MESSAGE,
            'mat_khau_moi_confirmation.required' => 'Vui lòng xác nhận mật khẩu mới.',
            'mat_khau_moi_confirmation.same'     => 'Xác nhận mật khẩu mới không trùng khớp.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 0,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        if (!Hash::check($request->mat_khau_cu, $user->password)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Mật khẩu hiện tại không chính xác!',
            ], 400);
        }

        if (Hash::check($request->mat_khau_moi, $user->password)) {
            return response()->json([
                'status'  => 0,
                'message' => 'Mật khẩu mới không được trùng với mật khẩu hiện tại!',
            ], 400);
        }

        $user->password = Hash::make($request->mat_khau_moi);
        $user->save();

        return response()->json([
            'status'  => 1,
            'message' => 'Đổi mật khẩu thành công! Bạn có thể sử dụng mật khẩu mới cho các lần đăng nhập sau.',
        ]);
    }

    /**
     * UC05: Xem hồ sơ cá nhân và thống kê thành viên
     */
    public function getProfile(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        $tongDon = HoaDon::where('id_khach_hang', $user->id)->count();
        $tongChiTieu = HoaDon::where('id_khach_hang', $user->id)
            ->where('tinh_trang', 1)
            ->sum('tong_tien');

        $donMoiNhat = HoaDon::where('id_khach_hang', $user->id)
            ->orderBy('id', 'desc')
            ->first();

        return response()->json([
            'status' => 1,
            'data'   => [
                'id'            => $user->id,
                'ho_va_ten'     => $user->ho_va_ten,
                'so_dien_thoai' => $user->so_dien_thoai,
                'email'         => $user->email,
                'diem_tich_luy' => $user->diem_tich_luy ?? 0,
                'ngay_tham_gia' => $user->created_at ? $user->created_at->format('d/m/Y') : 'Thành viên',
            ],
            'stats'  => [
                'tong_don'         => $tongDon,
                'tong_chi_tieu'    => floatval($tongChiTieu),
                'ngay_don_gan_nhat'=> $donMoiNhat ? $donMoiNhat->created_at->format('d/m/Y H:i') : null,
            ],
        ]);
    }

    /**
     * UC05: Cập nhật thông tin hồ sơ cá nhân
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        $validator = Validator::make($request->all(), [
            'ho_va_ten' => 'required|string|max:255',
            'email'     => 'nullable|email|max:255',
        ], [
            'ho_va_ten.required' => 'Họ và tên không được để trống.',
            'email.email'        => 'Email không đúng định dạng.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 0,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        if (!empty($request->email) && $request->email !== $user->email) {
            $checkEmail = KhachHang::where('email', $request->email)
                ->where('id', '!=', $user->id)
                ->first();
            if ($checkEmail) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Email này đã được sử dụng bởi một tài khoản khác!',
                ], 400);
            }
            $user->email = $request->email;
        }

        $user->ho_va_ten = $request->ho_va_ten;
        $user->save();

        return response()->json([
            'status'  => 1,
            'message' => 'Cập nhật thông tin cá nhân thành công!',
            'data'    => [
                'id'            => $user->id,
                'ho_va_ten'     => $user->ho_va_ten,
                'so_dien_thoai' => $user->so_dien_thoai,
                'email'         => $user->email,
                'diem_tich_luy' => $user->diem_tich_luy ?? 0,
            ],
        ]);
    }

    /**
     * Lịch sử đơn hàng của thành viên
     */
    public function getLichSuDon(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        $hoaDons = HoaDon::where('id_khach_hang', $user->id)
            ->leftJoin('bans', 'hoa_dons.id_ban', '=', 'bans.id')
            ->select(
                'hoa_dons.id',
                'hoa_dons.ma_hoa_don',
                'hoa_dons.tong_tien',
                'hoa_dons.tien_truoc_giam',
                'hoa_dons.so_tien_giam',
                'hoa_dons.tinh_trang',
                'hoa_dons.phuong_thuc_thanh_toan',
                'hoa_dons.yeu_cau_tien_mat',
                'hoa_dons.created_at',
                'bans.ten_ban'
            )
            ->orderBy('hoa_dons.id', 'desc')
            ->get();

        // Lấy chi tiết từng đơn hàng
        $hoaDonIds = $hoaDons->pluck('id')->toArray();
        $chiTiets = ChiTietHoaDon::join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
            ->whereIn('chi_tiet_hoa_dons.id_hoa_don', $hoaDonIds)
            ->select(
                'chi_tiet_hoa_dons.id',
                'chi_tiet_hoa_dons.id_hoa_don',
                'chi_tiet_hoa_dons.so_luong',
                'chi_tiet_hoa_dons.don_gia',
                DB::raw('(chi_tiet_hoa_dons.so_luong * chi_tiet_hoa_dons.don_gia) as thanh_tien'),
                'chi_tiet_hoa_dons.tuy_chon',
                'chi_tiet_hoa_dons.ghi_chu',
                'chi_tiet_hoa_dons.tinh_trang',
                'san_phams.ten_san_pham',
                'san_phams.hinh_anh'
            )
            ->get()
            ->groupBy('id_hoa_don');

        $result = $hoaDons->map(function ($hd) use ($chiTiets) {
            $hdArray = $hd->toArray();
            $items = $chiTiets->get($hd->id, collect());
            $hdArray['items'] = $items->map(function ($it) {
                $itArray = $it->toArray();
                if (!empty($it->tuy_chon) && is_string($it->tuy_chon)) {
                    $itArray['tuy_chon'] = json_decode($it->tuy_chon, true);
                }
                return $itArray;
            });
            return $hdArray;
        });

        return response()->json([
            'status' => 1,
            'data'   => $result,
        ]);
    }
}

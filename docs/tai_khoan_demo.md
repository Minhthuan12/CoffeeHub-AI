# TÀI KHOẢN DEMO HỆ THỐNG COFFEEHUB

Mật khẩu chung cho toàn bộ tài khoản demo được nạp bởi `DemoSeeder` (đạt quy tắc mật khẩu mạnh >= 8 ký tự gồm chữ hoa, chữ thường, số và ký tự đặc biệt): **`DemoCoffee@2026`**.

## 1. Tài khoản Nhân viên (`@demo.coffeehub.local`, `is_master = 0`)

| Email đăng nhập | Chức vụ (`slug`) | Họ tên | Dùng để demo các Use Case |
|:---|:---|:---|:---|
| `admin.demo@demo.coffeehub.local` | `admin` | Demo Quản Trị Viên | UC01–UC03, UC20–UC24, UC34–UC36, quản lý Bàn/QR (UC06), Phân quyền RBAC, Mở khóa đăng nhập |
| `truongca.demo@demo.coffeehub.local` | `truong-ca` | Demo Trưởng Ca | Duyệt/từ chối kiểm kê (UC32), duyệt/từ chối hủy món sau bếp (UC29), tạo lại QR (UC06), mở khóa nhân viên, COGS & AI Copilot (UC36) |
| `thungan.demo@demo.coffeehub.local` | `thu-ngan` | Demo Thu Ngân | Mở/Chốt ca & Z-Report (UC30), POS tại quầy (UC25), Màn hình 2 giám sát & duyệt/từ chối đơn QR/VietQR/tiền mặt (UC26, UC27, UC17), tạo yêu cầu hủy món (UC29), áp voucher POS (UC18) |
| `phache.demo@demo.coffeehub.local` | `pha-che` | Demo Pha Chế | Màn hình KDS Realtime pha chế & hoàn tất món tự trừ kho BOM theo size (UC28, UC24) |
| `bep.demo@demo.coffeehub.local` | `bep` | Demo Bếp Bánh | Màn hình KDS chế biến món bánh/đồ ăn (UC28) |
| `phucvu.demo@demo.coffeehub.local` | `phuc-vu` | Demo Phục Vụ | Xem sơ đồ bàn, thêm món tại quầy POS, gửi yêu cầu hủy món (UC25, UC29) |
| `ketoan.demo@demo.coffeehub.local` | `ke-toan` | Demo Kế Toán | Xem báo cáo doanh thu, báo cáo giá vốn & lãi gộp (UC24), xem lịch sử tồn/kiểm kê (UC32), AI Copilot quản lý (UC36), xem danh sách đơn chờ QR (không có quyền duyệt) |
| `thukho.demo@demo.coffeehub.local` | `thu-kho` | Demo Thủ Kho | Nhập/Xuất kho nguyên liệu (UC31), tạo & gửi duyệt phiếu kiểm kê kho (UC32), xem cảnh báo tồn tối thiểu & lịch sử biến động tồn (UC33) |
| `baove.demo@demo.coffeehub.local` | `bao-ve` | Demo Bảo Vệ | Đăng nhập, đổi MK (UC01–UC03), đăng ký ca làm cá nhân (UC35); minh họa kiểm tra chặn phân quyền (403/từ chối) ở POS/Kho/Kế toán |
| `tapvu.demo@demo.coffeehub.local` | `tap-vu` | Demo Tạp Vụ | Đăng nhập, trang cá nhân, đăng ký ca làm cá nhân (UC35) |

> **Lưu ý:** Tài khoản gốc trong `NhanVienSeeder` (`cuong.ho@gmail.com` với `is_master = 1`, `thungan@gmail.com`, `thukho@gmail.com`... mật khẩu `123456`) vẫn giữ nguyên cho các script kiểm thử tự động trong `Be/scripts/`.

## 2. Tài khoản Khách hàng thành viên (`KhachHang`)

| SĐT đăng nhập | Email | Điểm tích lũy | Dùng để demo các Use Case |
|:---|:---|:---:|:---|
| `0989100001` | `khach1@demo.coffeehub.local` | `45` | UC01–UC05 (hồ sơ thành viên), UC06–UC19 (quét QR tại bàn `/menu?t=...`, đặt món Pay-First VietQR/tiền mặt, áp voucher `ROCKER10`/`CAFEK26`/`BANMOI`, theo dõi đơn & xem lịch sử đơn) |
| `0989100002` | `khach2@demo.coffeehub.local` | `22` | Kiểm thử đa tài khoản thành viên, đặt đơn & tích điểm |

## 3. Cách chạy nạp lại dữ liệu demo

```bash
cd Be
php artisan demo:reset
```

- Lệnh tự kiểm tra không chạy khi `APP_ENV=production`, hỏi xác nhận, tự `mysqldump` backup ra `E:\SE447G\backup\`, sau đó chạy `migrate:fresh --seed` -> `DemoSeeder` -> `permissions:sync`.
- Thời gian chạy thực tế khoảng **3–5 giây**.

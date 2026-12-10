# DANH SÁCH CHỨC NĂNG NGOÀI 36 USE CASE

Tài liệu liệt kê các chức năng đã cài đặt thêm hoặc mở rộng vượt phạm vi mô tả cơ bản của 36 Use Case trong hệ thống **AICoffeeHub** (đối chiếu trực tiếp từ `Be/routes/api.php`, `Fe/src/router/index.js` và `Be/database/seeders/ChucNangSeeder.php`).

| STT | Tên chức năng | Actor chính | Route Frontend (`Fe`) | Nhóm route Backend (`Be/routes/api.php`) | Mã quyền (`chuc_nangs.id`) |
|:---:|:---|:---|:---|:---|:---|
| 1 | Quản lý Bàn, Tạo lại & In mã QR (`qr_token`) | Admin, Trưởng ca, Thu ngân (xem/đổi trạng thái), Phục vụ (xem) | `/admin/ban` | `/api/admin/ban/*`, `GET /api/ban/public`, `GET /api/ban/by-token/{token}` | `71, 72, 73, 74, 75, 109, 136` |
| 2 | Quản lý Khu vực bàn | Admin, Trưởng ca, Thu ngân (xem), Phục vụ (xem) | `/admin/khu-vuc-ban` | `/api/admin/khu-vuc-ban/*` | `67, 68, 69, 70` |
| 3 | Quản lý Nhà cung cấp | Admin, Trưởng ca, Thủ kho, Kế toán (xem) | `/admin/nha-cung-cap` | `/api/admin/nha-cung-cap/*` | `23, 24, 25, 26, 27, 28` |
| 4 | Quản lý Nguyên liệu (CRUD, mức cảnh báo, trạng thái) | Admin, Trưởng ca, Thủ kho, Pha chế/Bếp/Kế toán (xem) | `/admin/nguyen-lieu` | `/api/admin/nguyen-lieu/*` | `29, 30, 31, 32, 33, 34` |
| 5 | Quản lý Khách hàng thành viên & Tìm KH tại POS | Admin, Trưởng ca, Thu ngân, Phục vụ (xem/tìm), Kế toán (xem) | `/admin/khach-hang` | `/api/admin/khach-hang/*` | `76, 77, 78, 79, 80, 120` |
| 6 | Quản lý danh sách Hóa đơn & Chi tiết hóa đơn | Admin, Trưởng ca, Thu ngân, Kế toán (xem), Pha chế/Bếp/Phục vụ (xem) | `/admin/hoa-don`, `/admin/in-hoa-don/:id` | `/api/admin/hoa-don/*`, `/api/admin/chi-tiet-hoa-don/*` | `85..92, 110..113, 118, 119, 121, 122` |
| 7 | Quản lý Voucher CRUD (tạo, sửa, xóa mã giảm giá) | Admin, Trưởng ca, Phục vụ/Thu ngân/Kế toán (xem) | `/admin/voucher` | `/api/admin/voucher/*` | `81, 82, 83, 84, 116, 117` |
| 8 | Quản lý Chức vụ, Chức năng & Phân quyền RBAC | Admin (toàn quyền), Trưởng ca (xem chức vụ & chức năng) | `/admin/chuc-vu`, `/admin/chuc-nang`, `/admin/phan-quyen` | `/api/admin/chuc-vu/*`, `/api/admin/chuc-nang/*`, `/api/admin/chi-tiet-phan-quyen/*` | `1..8, 10, 12, 13, 14` |
| 9 | Quên mật khẩu & Đặt lại mật khẩu nhân viên qua mail hash | Tất cả Nhân viên / Admin | `/admin/quen-mat-khau`, `/admin/doi-mat-khau` | `POST /api/quen-mat-khau`, `POST /api/dat-mat-khau-moi` | Public (hash reset) |
| 10 | Đăng ký nhân viên & Trang cá nhân nhân viên | Tất cả Nhân viên nội bộ | `/admin/dang-ky`, `/admin/trang-ca-nhan` | `POST /api/admin/dang-ky`, `/api/admin/trang-ca-nhan/*` | Public (`dang-ky`), `123, 124, 125` |
| 11 | Mở khóa đăng nhập nhân viên sau 5 lần sai (mở rộng UC01) | Admin, Trưởng ca | `/admin/nhan-vien` | `POST /api/admin/nhan-vien/mo-khoa` | `137` |
| 12 | Hệ thống màn hình Thống kê chuyên sâu & KPI Dashboard | Admin, Trưởng ca, Kế toán | `/admin/dashboard/default`, `/admin/thong-ke/doanh-thu-theo-ban`, `/san-pham-da-ban`, `/doanh-thu-theo-danh-muc`, `/doanh-thu-theo-khu-vuc`, `/doanh-thu-theo-ngay` | `/api/admin/thong-ke/*` (trừ `bao-cao-lai-gop`) | `99..108, 127` |
| 13 | Báo cáo Giá vốn (COGS) & Lãi gộp theo khoảng ngày (mở rộng UC24) | Admin, Trưởng ca, Kế toán | `/admin/thong-ke/lai-gop`, bảng giá vốn ở `/admin/san-pham` | `GET /api/admin/thong-ke/bao-cao-lai-gop`, dữ liệu COGS tại `/api/admin/san-pham/get-data` | `140` |
| 14 | Lịch sử biến động tồn kho `lich_su_ton_khos` (mở rộng UC32) | Admin, Trưởng ca, Thủ kho, Kế toán | `/admin/kiem-ke-kho` (tab Lịch sử tồn) | `GET /api/admin/kiem-ke-kho/lich-su-ton` | `135` |
| 15 | Luồng duyệt/từ chối hủy món sau bếp & Nhật ký hoàn tiền (mở rộng UC29) | Thu ngân/Phục vụ (yêu cầu), Trưởng ca/Admin (duyệt/từ chối) | `/admin/ban-hang`, `/admin/hoa-don` (tab lịch sử hủy món) | `/api/admin/huy-mon/*` | `138, 139` |
| 16 | Chat AI Copilot hỏi đáp số liệu quản lý & Giới hạn tần suất (mở rộng UC36) | Admin, Trưởng ca, Kế toán | `/admin/ai-copilot` | `POST /api/admin/ai/copilot/chat` | `141` (`throttle:ai-copilot` 10 req/phút) |
| 17 | Thống kê tỷ lệ chuyển đổi gợi ý AI Barista (mở rộng UC08) | Admin, Trưởng ca, Kế toán | `/admin/dashboard/default` | `GET /api/ai/recommendation/analytics` | `127` (`checkLogin:127`) |
| 18 | Đồng bộ & Đối soát giao dịch ngân hàng VietQR (`giao_diches`) | Thu ngân, Kế toán, Trưởng ca, Admin | `/admin/ban-hang` (Màn hình 2 làm mới) | `GET /api/lay-giao-dich` | `96, 122` (`checkLogin:96,122`) |
| 19 | Hồ sơ & Lịch sử đơn hàng của Khách hàng thành viên | Khách hàng thành viên | `/khach-hang/ho-so`, `/khach-hang/lich-su-don`, `/khach-hang/tai-khoan` (alias `/menu`) | `GET /api/khach-hang/ho-so`, `POST /cap-nhat-ho-so`, `GET /lich-su-don` | Middleware `checkLoginKhachHang` (Sanctum KH) |

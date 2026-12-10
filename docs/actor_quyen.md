# BẢNG ACTOR VÀ PHÂN QUYỀN THỰC TẾ ĐANG SEED (`ChucVuSeeder` × `PhanQuyenSeeder`)

Tài liệu tổng hợp chính xác các chức vụ (`chuc_vus.slug_chuc_vu`) và tập mã chức năng (`chuc_nangs.id`) được seed khi chạy `php artisan db:seed` (`ChucVuSeeder` + `ChucNangSeeder` + `PhanQuyenSeeder`), kèm phần đối chiếu quyền đặc biệt (`is_master`) và route công khai / khách hàng.

## 1. Ma trận Chức vụ (`slug_chuc_vu`) × Nhóm mã quyền đang seed

| ID | Slug chức vụ | Tên chức vụ | Tổng số mã quyền | Nhóm mã quyền theo phân hệ (`chuc_nangs.id`) |
|:---:|:---|:---|:---:|:---|
| 1 | `admin` | Admin/Quản lý | **135** (toàn bộ `1..141`, trừ 6 ID không tồn tại: `9, 11, 17, 19, 94, 95`) | Toàn quyền tất cả phân hệ: RBAC (`1..8, 10, 12..14`), Nhân viên (`15..22, 137`), NCC (`23..28`), Nguyên liệu (`29..34`), Ca làm (`35..45`), Nhập/Xuất/Kiểm kê kho (`46..52, 131..135`), Danh mục/Món/BOM (`53..66, 128`), Bàn/Khu vực/QR (`67..75, 136`), Khách hàng/Voucher (`76..84, 120, 116, 117`), POS/Hóa đơn/KDS/Thanh toán/Hủy món/Ca (`85..93, 96..98, 109..115, 118, 119, 121, 122, 129, 130, 138, 139`), Cá nhân (`123..126`), Thống kê/COGS/AI Copilot (`99..108, 127, 140, 141`) |
| 2 | `truong-ca` | Trưởng ca | **122** | - RBAC/Nhân sự (chỉ xem & mở khóa): `1, 7, 8, 15, 16, 137`<br>- NCC & Nguyên liệu: `23..34`<br>- Ca làm việc & Phân công: `35..45`<br>- Kho & Kiểm kê: `46..52, 131, 132, 133, 134, 135`<br>- Danh mục, Sản phẩm, BOM: `53..66, 128`<br>- Bàn, Khu vực, QR: `67..75, 136`<br>- Khách hàng & Voucher: `76..84, 116, 117, 120`<br>- POS, Hóa đơn, KDS, Thanh toán, Hủy món, Phiên ca: `85..93, 96..98, 109..115, 118, 119, 121, 122, 129, 130, 138, 139`<br>- Thống kê, KPI, COGS & AI Copilot: `99..108, 127, 140, 141`<br>- Cá nhân & ĐK ca: `123..126` |
| 3 | `pha-che` | Pha chế | **21** | - Xem Nguyên liệu: `29, 30`<br>- Xem Ca làm việc: `35, 36`<br>- Xem Phiếu nhập kho: `46, 47`<br>- Xem Danh mục, Món, Công thức BOM: `53, 58, 128, 63`<br>- Xem Hóa đơn/Bàn & KDS pha chế: `85, 86, 109, 110, 114, 115, 118`<br>- Cá nhân & ĐK ca: `123..126` |
| 4 | `bep` | Bếp | **21** | Giống hệt `pha-che`: `29, 30, 35, 36, 46, 47, 53, 58, 63, 85, 86, 109, 110, 114, 115, 118, 123..126, 128` |
| 5 | `phuc-vu` | Phục vụ | **25** | - Xem Ca làm việc: `35, 36`<br>- Xem Danh mục & Món: `53, 58, 128`<br>- Xem Khu vực, Bàn, KH, Voucher: `67, 71, 76, 81, 120`<br>- Bán hàng POS (mở bàn, thêm/sửa món, in pha chế, xem HĐ): `85, 86, 91, 109, 110, 111, 112, 113, 118, 119`<br>- Yêu cầu hủy món: `138`<br>- Cá nhân & ĐK ca: `123..126` |
| 6 | `thu-ngan` | Thu ngân | **45** | - Xem Ca làm việc: `35, 36`<br>- Xem Danh mục & Món: `53, 58, 128`<br>- Bàn & Khu vực (kèm đổi trạng thái bàn): `67, 71, 75`<br>- Khách hàng CRUD & tìm kiếm: `76..80, 120`<br>- Voucher xem & áp dụng/hủy: `81, 116, 117`<br>- Hóa đơn, POS, Thanh toán, In bill, Yêu cầu hủy món, Giao ca: `85..93, 96..98, 109..113, 118, 119, 121, 122, 129, 130, 138`<br>- Cá nhân & ĐK ca: `123..126` |
| 7 | `bao-ve` | Bảo vệ | **6** | - Xem Ca làm việc: `35, 36`<br>- Cá nhân & ĐK ca: `123, 124, 125, 126` |
| 8 | `tap-vu` | Tạp vụ | **6** | Giống hệt `bao-ve`: `35, 36, 123, 124, 125, 126` |
| 9 | `ke-toan` | Kế toán | **51** | - Xem NCC & Nguyên liệu: `23, 24, 29, 30`<br>- Xem Ca làm việc: `35, 36`<br>- Phiếu nhập kho (toàn quyền): `46..52`<br>- Xuất kho, Kiểm kê (xem) & Lịch sử tồn: `131, 132, 135`<br>- Xem Danh mục, Món, KH, Voucher: `53, 58, 128, 76, 81`<br>- Xem Hóa đơn, Thanh toán, Voucher POS, Giao ca: `85, 86, 93, 96..98, 109, 110, 116, 117, 118, 129, 130`<br>- Thống kê, Dashboard, COGS/Lãi gộp & AI Copilot: `99..108, 127, 140, 141`<br>- Cá nhân & ĐK ca: `123..126` |
| 10 | `thu-kho` | Thủ kho | **29** | - NCC (toàn quyền): `23..28`<br>- Nguyên liệu (toàn quyền): `29..34`<br>- Xem Ca làm việc: `35, 36`<br>- Phiếu nhập kho (toàn quyền): `46..52`<br>- Xuất kho thủ công: `131`<br>- Kiểm kê kho (xem, tạo/cập nhật/gửi duyệt & hủy Nháp của mình, xem lịch sử tồn; KHÔNG có `134` duyệt/từ chối): `132, 133, 135`<br>- Cá nhân & ĐK ca: `123..126` |

## 2. Ghi chú quan trọng khi vẽ sơ đồ Use Case theo Actor

1. **Master Admin (`nhan_viens.is_master = 1`, ví dụ `cuong.ho@gmail.com`)**: `checkLoginMiddleWare` cho phép bỏ qua kiểm tra bảng `chi_tiet_phan_quyens`, tương đương toàn quyền hệ thống. Tài khoản Admin thường (`is_master = 0`, ví dụ `hung.nguyen@gmail.com`) bị kiểm tra chặt chẽ qua `chi_tiet_phan_quyens`. *(Lưu ý: trên DB live cũ trước đây, dòng `id_quyen = 1` chỉ có 36 mã do seed gốc trước khi bổ sung `PhanQuyenSeeder`; khi chạy `migrate:fresh --seed`, `admin` được cấp đủ toàn bộ 135 mã).*
2. **Actor Khách hàng (`KhachHang`) & Khách vãng lai (`Guest`)**: Không thuộc bảng `chuc_vus`/`chi_tiet_phan_quyens`. `Guest` truy cập các route QR công khai (`/menu/public`, `/ban/by-token/{t}`, `/orders/qr-create`, `/ai/chat`, `/voucher/check`, `/khach-hang/dang-ky`, `/khach-hang/dang-nhap`); `KhachHang` (đã đăng nhập) sử dụng middleware riêng `checkLoginKhachHang` cho `/khach-hang/dang-xuat`, `/doi-mat-khau`, `/ho-so`, `/cap-nhat-ho-so`, `/lich-su-don`.
3. **Các route nghiệp vụ POS QR, KDS & AI KPI đã được bảo vệ qua `checkLogin`**:
   - `/pos/orders/pending` (`checkLogin:122,97`), `/pos/orders/{id}/approve` (`checkLogin:90`), `/pos/orders/{id}/reject` (`checkLogin:90`), `/lay-giao-dich` (`checkLogin:96,122`, kèm `throttle:vietqr-sync`)
   - `/kds/queue` (`checkLogin:114`), `/kds/orders/{id}/start` (`checkLogin:114,115`), `/kds/orders/{id}/complete` (`checkLogin:115`)
   - `/inventory/recipes` (`checkLogin:63`), `/inventory/items` (`checkLogin:29`)
   - `/ai/recommendation/analytics` (`checkLogin:127`), `/ai/copilot/inventory-forecast` (`checkLogin:127,141`)
   - `/orders/{id}/status` yêu cầu đúng `qr_token` (`t`) của bàn sở hữu đơn hàng.
4. **Quyền dùng variadic OR trong `routes/api.php`**: `checkLogin:41,126` (`/phan-cong-ca-lam/lich-tuan`), `checkLogin:129,130` (`/phien-ca/ca-hien-tai`, `/z-report/{id}`), `checkLogin:133,134` (`/kiem-ke-kho/huy-phieu`), `checkLogin:138,139` (`/huy-mon/get-data`).

## 3. Bảng ánh xạ Tác nhân đặc tả (36 UC) -> Chức vụ trong code (`slug_chuc_vu`)

| Tác nhân theo đặc tả | Chức vụ thực tế trong code (`slug_chuc_vu`) | Ghi chú |
|:---|:---|:---|
| `Admin` | `admin` (`is_master = 1` và `admin` thường `is_master = 0`) | Toàn quyền cấu hình hệ thống, nhân sự, thực đơn, phân quyền |
| `Quản lý` | `truong-ca` | Cấu hình BOM (UC24), duyệt kiểm kê (UC32), duyệt hủy món (UC29), xếp ca (UC35), Copilot & COGS (UC36) |
| `Thu ngân` | `thu-ngan` (`phuc-vu` hỗ trợ một phần) | Thu ngân thực hiện POS, thu tiền/duyệt đơn QR, mở/chốt ca Z-Report, yêu cầu hủy món; `phuc-vu` hỗ trợ một phần: tạo yêu cầu hủy món (`138`), POS phục vụ bàn |
| `Barista` | `pha-che`, `bep` | KDS pha chế & hoàn tất món tự động trừ kho BOM (UC28) |
| `Thủ kho` | `thu-kho` | Nhập/xuất kho (UC31), tạo/gửi kiểm kê (UC32), xem cảnh báo tồn kho tối thiểu (UC33) |
| `Hệ thống` | Tác vụ tự động Backend (`OrderApiController`, `GiaoDichController`, `BomDeductionService`, `ProductAvailabilityService`, endpoint `/canh-bao-ton`) | Tự tính tiền & voucher trên server, đối soát VietQR, trừ kho BOM, tự tắt/bật món khi hết NL, cảnh báo tồn `<= muc_canh_bao` |
| *(Ngoài đặc tả)* | `ke-toan`, `bao-ve`, `tap-vu` | Các vai trò mở rộng phục vụ thực tế vận hành cửa hàng (ngoài đặc tả 36 UC gốc) |

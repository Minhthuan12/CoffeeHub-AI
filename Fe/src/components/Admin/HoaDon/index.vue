<template>
    <div>
        <div class="container-fluid">
            <ul class="nav nav-pills mb-3 gap-2">
                <li class="nav-item">
                    <button class="nav-link fw-semibold" :class="{ active: activeTab === 'HOA_DON' }" @click="activeTab = 'HOA_DON'">
                        <i class="fa-solid fa-file-invoice-dollar me-1"></i>Danh sách Hóa đơn
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-semibold position-relative" :class="{ active: activeTab === 'HUY_MON' }" @click="activeTab = 'HUY_MON'; loadLichSuHuyMon()">
                        <i class="fa-solid fa-ban me-1"></i>Lịch sử hủy món (UC29)
                        <span v-if="pendingCancelCount > 0" class="badge bg-danger ms-1">{{ pendingCancelCount }}</span>
                    </button>
                </li>
            </ul>

            <div v-if="activeTab === 'HOA_DON'" class="row ">
                <!-- BẢNG BÊN TRÁI (DANH SÁCH HÓA ĐƠN) -->
                <div class="col-lg-8 col-md-12">
                    <div class="card rounded-3 border-top border-0 border-3 border-info shadow-sm">
                        <div class="card-header bg-white py-2">
                            <div class="row align-items-center g-2">
                                <div class="col-auto">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Từ Ngày</span>
                                        <input type="date" class="form-control" v-model="loc_ngay.tu_ngay"
                                            style="max-width:130px;">
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Đến Ngày</span>
                                        <input type="date" class="form-control" v-model="loc_ngay.den_ngay"
                                            style="max-width:130px;">
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <button class="btn btn-primary btn-sm fw-bold px-3" @click="timKiem()">
                                        <i class="bx bx-search-alt-2"></i> Tìm Kiếm
                                    </button>
                                </div>
                                <div class="col text-end">
                                    <span class="text-danger fw-bold fs-5 text-nowrap">{{ formatPrice(tongDoanhThu) }}
                                        đ</span>
                                </div>
                            </div>
                        </div>
                        <div class="card-body ">
                            <!-- BẢNG DANH SÁCH HÓA ĐƠN -->
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover table-sm align-middle mb-0">
                                    <thead class="table-primary text-center">
                                        <tr>
                                            <th class="">#</th>
                                            <th class="">Mã HĐ</th>
                                            <th class="">Ngày Bán</th>
                                            <th class="">Bàn</th>
                                            <th class="">Ca</th>
                                            <th class="">L.T.Toán</th>
                                            <th class="">Thanh Toán</th>
                                            <th class="">T.Trước giảm</th>
                                            <th class="">Giảm</th>
                                            <th class="">T.Tiền</th>
                                            <th class="">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(value, index) in filteredHoaDon" :key="index" class=""
                                            :class="{ 'table-info': selected_id === value.id }">
                                            <th class="">{{ index + 1 }}</th>
                                            <td class=""><b>{{ value.ma_hoa_don }}</b></td>
                                            <td class="">{{ formatDate(value.created_at) }}</td>
                                            <td class=" text-primary fw-bold">{{ value.ten_ban }}</td>
                                            <td class="">{{ value.ten_ca || 'N/A' }}</td>
                                            <td class="">
                                                {{ value.phuong_thuc_thanh_toan == 1 ? 'Tiền Mặt' :
                                                    (value.phuong_thuc_thanh_toan == 2 ? 'Chuyển Khoản' : 'Chưa chọn') }}
                                            </td>
                                            <td class="text-center">
                                                <span v-if="value.tinh_trang == 1" class="badge bg-success w-100">Đã
                                                    thanh toán</span>
                                                <span v-else-if="value.tinh_trang == 2" class="badge bg-danger w-100">Đã
                                                    hủy</span>
                                                <span v-else class="badge bg-warning text-dark w-100">Chưa thanh
                                                    toán</span>
                                            </td>
                                            <td class=" text-end">{{ formatPrice(value.tien_truoc_giam) }}</td>
                                            <td class=" text-end text-danger">{{ formatPrice(value.so_tien_giam) }}
                                            </td>
                                            <td class=" text-end fw-bold text-primary">{{
                                                formatPrice(value.tong_tien) }}</td>
                                            <td class="">
                                                <div class="d-flex justify-content-center gap-1">
                                                    <button class="btn btn-info btn-sm text-white py-0 "
                                                        @click="xemChiTiet(value)" title="Xem Chi Tiết"><i
                                                            class="fa-solid fa-file-invoice-dollar"></i></button>
                                                    <router-link
                                                        :to="{ path: '/admin/in-hoa-don', query: { id: value.id } }"
                                                        class="btn btn-warning btn-sm py-0" title="In Hóa Đơn"><i
                                                            class="fa-solid fa-print text-light"></i></router-link>
                                                </div>
                                            </td>
                                        </tr>
                                        <tr v-if="filteredHoaDon.length === 0">
                                            <td colspan="11" class="text-center text-muted py-3">Không có hóa đơn nào.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BẢNG BÊN PHẢI (CHI TIẾT & BIỂU MẪU CẬP NHẬT) -->
                <div class="col-lg-4 col-md-12">
                    <div class="card rounded-3 border-top border-0 border-3 border-info shadow-sm">
                        <div class="card-header bg-white py-2">
                            <div class="row g-2 align-items-center">
                                <div class="col-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">vào</span>
                                        <input type="text" class="form-control"
                                            :value="formatDateTime(list_thong_tin_hoa_don_chi_tiet.created_at)">
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">ra</span>
                                        <input type="text" class="form-control"
                                            :value="list_thong_tin_hoa_don_chi_tiet.tinh_trang == 1 ? formatDateTime(list_thong_tin_hoa_don_chi_tiet.updated_at) : 'Chưa ra'">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-2">
                            <!-- Bảng danh sách hàng của hóa đơn -->
                            <div class="table-responsive mb-2">
                                <table class="table table-bordered table-sm mb-0">
                                    <thead class="table-secondary text-center">
                                        <tr>
                                            <th>#</th>
                                            <th>Tên Hàng</th>
                                            <th>Size</th>
                                            <th>S.Lượng</th>
                                            <th>Đ.Giá</th>
                                            <th>G.Chú</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(value, index) in list_chi_tiet" :key="index" class="align-middle" :class="{ 'table-danger text-muted': value.tinh_trang == 3 }">
                                            <td class="text-center">{{ index + 1 }}</td>
                                            <td>
                                                <b :class="{ 'text-decoration-line-through': value.tinh_trang == 3 }">{{ value.ten_san_pham }}</b>
                                                <span v-if="value.tinh_trang == 3" class="badge bg-danger ms-1">Đã hủy</span>
                                            </td>
                                            <td class="text-center">{{ value.kich_thuoc }}</td>
                                            <td class="text-center text-primary fw-bold">{{ value.so_luong }}</td>
                                            <td class="text-end">{{ formatPrice(value.don_gia) }}</td>
                                            <td><small class="text-muted">{{ value.ghi_chu }}</small></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Biểu mẫu cập nhật — 2 cột -->
                            <div class="row g-1">
                                <!-- Cột trái: thông tin -->
                                <div class="col-6">
                                    <div class="mb-1">
                                        <label class="form-label fw-bold mb-0">Mã Hóa Đơn</label>
                                        <input type="text" class="form-control form-control-sm"
                                            :value="list_thong_tin_hoa_don_chi_tiet.ma_hoa_don">
                                    </div>
                                    <div class="mb-1">
                                        <label class="form-label fw-bold mb-0">Bàn</label>
                                        <input type="text" class="form-control form-control-sm"
                                            :value="list_thong_tin_hoa_don_chi_tiet.ten_ban">
                                    </div>
                                    <div class="mb-1">
                                        <label class="form-label fw-bold mb-0">Loại Thanh Toán</label>
                                        <select class="form-select form-select-sm"
                                            :value="list_thong_tin_hoa_don_chi_tiet.phuong_thuc_thanh_toan" disabled>
                                            <option :value="null">Chưa chọn</option>
                                            <option :value="1">Tiền Mặt</option>
                                            <option :value="2">Chuyển Khoản</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Cột phải: thông tin -->
                                <div class="col-6">
                                    <div class="mb-1">
                                        <label class="form-label fw-bold mb-0">Tiền Trước Giảm</label>
                                        <input type="text" class="form-control form-control-sm text-end"
                                            :value="formatPrice(list_thong_tin_hoa_don_chi_tiet.tien_truoc_giam)">
                                    </div>
                                    <div class="mb-1">
                                        <label class="form-label fw-bold mb-0">Tiền Giảm Giá</label>
                                        <input type="text" class="form-control form-control-sm text-end"
                                            :value="formatPrice(list_thong_tin_hoa_don_chi_tiet.so_tien_giam)">
                                    </div>
                                    <div class="mb-1">
                                        <label class="form-label fw-bold mb-0">Thành Tiền</label>
                                        <input type="text"
                                            class="form-control form-control-sm text-end fw-bold text-danger"
                                            :value="formatPrice(list_thong_tin_hoa_don_chi_tiet.tong_tien)">
                                    </div>
                                </div>
                            </div>

                            <div class="row mt-3 justify-content-end">
                                <div class="col-6">
                                    <button class="btn btn-danger btn-sm fw-bold w-100" data-bs-toggle="modal"
                                        data-bs-target="#deleteModal">Xóa</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: LỊCH SỬ HỦY MÓN (UC29) -->
            <div v-if="activeTab === 'HUY_MON'" class="card rounded-3 border-top border-0 border-3 border-danger shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-2">
                    <h6 class="mb-0 fw-bold text-danger"><i class="fa-solid fa-ban me-2"></i>Lịch sử & Yêu cầu hủy món sau khi gửi bếp</h6>
                    <button class="btn btn-sm btn-outline-primary" @click="loadLichSuHuyMon()"><i class="fa-solid fa-rotate me-1"></i>Làm mới</button>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-bordered table-hover table-sm align-middle mb-0">
                        <thead class="table-light text-center">
                            <tr>
                                <th>#</th>
                                <th>Hóa đơn / Bàn</th>
                                <th>Món / SL hủy</th>
                                <th>Thành tiền hủy</th>
                                <th>Lý do</th>
                                <th>Người yêu cầu</th>
                                <th>Trạng thái</th>
                                <th>Hoàn tiền / Phiên ca</th>
                                <th v-if="canApproveCancel">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(yc, idx) in list_huy_mon" :key="yc.id">
                                <td class="text-center">{{ idx + 1 }}</td>
                                <td>
                                    <div class="fw-bold">{{ yc.ma_hoa_don }}</div>
                                    <div class="small text-muted">{{ yc.ten_ban || 'N/A' }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ yc.ten_san_pham }}</div>
                                    <div class="small text-danger fw-bold">Hủy: x{{ yc.so_luong_huy }}</div>
                                </td>
                                <td class="text-end fw-bold text-danger">{{ formatPrice(yc.thanh_tien_huy) }}đ</td>
                                <td style="max-width:220px;white-space:normal;">
                                    <div>{{ yc.ly_do }}</div>
                                    <div v-if="yc.ly_do_tu_choi" class="small text-danger mt-1">Từ chối: {{ yc.ly_do_tu_choi }}</div>
                                </td>
                                <td>
                                    <div>{{ yc.ten_nguoi_yeu_cau }}</div>
                                    <div class="small text-muted">{{ formatDateTime(yc.created_at) }}</div>
                                </td>
                                <td class="text-center">
                                    <span v-if="yc.trang_thai === 0" class="badge bg-warning text-dark">Chờ duyệt</span>
                                    <span v-else-if="yc.trang_thai === 1" class="badge bg-success">Đã duyệt</span>
                                    <span v-else class="badge bg-secondary">Từ chối</span>
                                    <div v-if="yc.ten_nguoi_duyet" class="small text-muted mt-1">{{ yc.ten_nguoi_duyet }}</div>
                                </td>
                                <td class="small">
                                    <div v-if="yc.trang_thai === 1">
                                        <span v-if="yc.hinh_thuc_hoan === 1" class="badge bg-danger-subtle text-danger">Hoàn tiền mặt: {{ formatPrice(yc.so_tien_hoan) }}đ</span>
                                        <span v-else-if="yc.hinh_thuc_hoan === 2" class="badge bg-info-subtle text-info">Hoàn CK: {{ formatPrice(yc.so_tien_hoan) }}đ</span>
                                        <span v-else class="text-muted">Chưa thanh toán (cập nhật tổng)</span>
                                        <div v-if="yc.ma_phien_ca" class="text-muted">Ca: {{ yc.ma_phien_ca }}</div>
                                    </div>
                                    <span v-else class="text-muted">-</span>
                                </td>
                                <td v-if="canApproveCancel" class="text-center text-nowrap">
                                    <div v-if="yc.trang_thai === 0" class="d-flex gap-1 justify-content-center">
                                        <button class="btn btn-success btn-sm py-0" @click="duyetHuyMon(yc)">Duyệt</button>
                                        <button class="btn btn-outline-danger btn-sm py-0" @click="tuChoiHuyMon(yc)">Từ chối</button>
                                    </div>
                                    <span v-else class="text-muted small">Đã xử lý</span>
                                </td>
                            </tr>
                            <tr v-if="list_huy_mon.length === 0">
                                <td :colspan="canApproveCancel ? 9 : 8" class="text-center text-muted py-3">Chưa có lịch sử yêu cầu hủy món nào.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="modal fade" id="deleteModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-danger">
                        <h1 class="modal-title text-white fs-5">
                            Xóa Hóa Đơn
                        </h1>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger" role="alert">
                            Bạn có chắc chắn muốn xóa hóa đơn <b class="text-danger">{{
                                list_thong_tin_hoa_don_chi_tiet.ma_hoa_don }}</b> không?
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Đóng
                        </button>
                        <button type="button" class="btn btn-danger fw-bold" @click="xoaHoaDon()"
                            data-bs-dismiss="modal">Xác Nhận Xóa</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    data() {
        return {
            activeTab: 'HOA_DON',
            list_huy_mon: [],
            pendingCancelCount: 0,
            canApproveCancel: false,
            list_hoa_don: [],
            list_chi_tiet: [],
            list_thong_tin_hoa_don_chi_tiet: {},
            selected_id: null,
            loc_ngay: {
                tu_ngay: '',
                den_ngay: ''
            }
        }
    },
    mounted() {
        this.loadDataHoaDon();
        this.loadLichSuHuyMon();
    },
    computed: {
        filteredHoaDon() {
            if (!this.loc_ngay.tu_ngay || !this.loc_ngay.den_ngay) {
                return this.list_hoa_don;
            }
            const start = new Date(this.loc_ngay.tu_ngay + 'T00:00:00');
            const end = new Date(this.loc_ngay.den_ngay + 'T23:59:59');

            return this.list_hoa_don.filter(value => {
                const itemDate = new Date(value.created_at);
                return itemDate >= start && itemDate <= end;
            });
        },
        tongDoanhThu() {
            return this.filteredHoaDon.reduce((sum, value) => {
                return value.tinh_trang == 1 ? sum + Number(value.tong_tien) : sum;
            }, 0);
        }
    },
    methods: {
        loadDataHoaDon() {
            axios
                .get('http://127.0.0.1:8000/api/admin/hoa-don/get-data', {
                    headers: {
                        'Authorization': `Bearer ${localStorage.getItem('xs')}`
                    }
                })
                .then((res) => {
                    this.list_hoa_don = res.data.data;
                })
        },
        xemChiTiet(value) {
            this.selected_id = value.id;
            axios
                .get(`http://127.0.0.1:8000/api/admin/chi-tiet-hoa-don/get-theo-hoa-don/${value.id}`, {
                    headers: {
                        'Authorization': `Bearer ${localStorage.getItem('xs')}`
                    }
                })
                .then((res) => {
                    if (res.data.status) {
                        this.list_thong_tin_hoa_don_chi_tiet = res.data.hoa_don;
                        this.list_chi_tiet = res.data.chi_tiet;
                    }
                })
                .catch((err) => {
                    console.error(err);
                });
        },
        xoaHoaDon() {
            axios
                .post('http://127.0.0.1:8000/api/admin/hoa-don/delete', this.list_thong_tin_hoa_don_chi_tiet, {
                    headers: {
                        'Authorization': `Bearer ${localStorage.getItem('xs')}`
                    }
                })
                .then((res) => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        this.list_thong_tin_hoa_don_chi_tiet = {};
                        this.list_chi_tiet = [];
                        this.selected_id = null;
                        this.loadDataHoaDon();
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch((err) => {
                    console.error(err);
                });
        },
        formatPrice(value) {
            if (value === null || value === undefined) return '0';
            return Number(value).toLocaleString('vi-VN');
        },
        formatDate(value) {
            if (!value) return '';
            const date = new Date(value);
            if (isNaN(date.getTime())) return value;
            const d = String(date.getDate()).padStart(2, '0');
            const m = String(date.getMonth() + 1).padStart(2, '0');
            const y = date.getFullYear();
            return `${d}/${m}/${y}`;
        },
        formatDateTime(value) {
            if (!value) return '';
            const date = new Date(value);
            if (isNaN(date.getTime())) return value;
            const d = String(date.getDate()).padStart(2, '0');
            const m = String(date.getMonth() + 1).padStart(2, '0');
            const y = date.getFullYear();
            const h = String(date.getHours()).padStart(2, '0');
            const min = String(date.getMinutes()).padStart(2, '0');
            const sec = String(date.getSeconds()).padStart(2, '0');
            return `${d}/${m}/${y} ${h}:${min}:${sec}`;
        },
        loadLichSuHuyMon() {
            axios.get('http://127.0.0.1:8000/api/admin/huy-mon/get-data', {
                headers: { 'Authorization': `Bearer ${localStorage.getItem('xs')}` }
            }).then(res => {
                if (res.data?.status === 1) {
                    this.list_huy_mon = res.data.data || [];
                    this.pendingCancelCount = Number(res.data.pending_count || 0);
                    this.canApproveCancel = Boolean(res.data.can_approve);
                }
            }).catch(() => {});
        },
        duyetHuyMon(yc) {
            let hinhThucHoan = 0;
            if (Number(yc.hoa_don_tinh_trang) === 1) {
                const choice = window.prompt('Hóa đơn ĐÃ THANH TOÁN. Nhập 1 để hoàn TIỀN MẶT, hoặc 2 để hoàn CHUYỂN KHOẢN:', '1');
                if (choice === null) return;
                hinhThucHoan = Number(choice) === 2 ? 2 : 1;
            }
            axios.post('http://127.0.0.1:8000/api/admin/huy-mon/duyet', { id: yc.id, hinh_thuc_hoan: hinhThucHoan }, {
                headers: { 'Authorization': `Bearer ${localStorage.getItem('xs')}` }
            }).then(res => {
                if (res.data.status == 1) {
                    this.$toast.success(res.data.message);
                } else {
                    this.$toast.error(res.data.message);
                }
                this.loadLichSuHuyMon();
                this.loadDataHoaDon();
            }).catch(err => {
                this.$toast.error(err.response?.data?.message || 'Không thể duyệt hủy món!');
                this.loadLichSuHuyMon();
            });
        },
        tuChoiHuyMon(yc) {
            const lyDo = window.prompt('Nhập lý do từ chối yêu cầu hủy món:', 'Bếp đã bắt đầu làm');
            if (!lyDo || !lyDo.trim()) return;
            axios.post('http://127.0.0.1:8000/api/admin/huy-mon/tu-choi', { id: yc.id, ly_do_tu_choi: lyDo.trim() }, {
                headers: { 'Authorization': `Bearer ${localStorage.getItem('xs')}` }
            }).then(res => {
                if (res.data.status == 1) {
                    this.$toast.success(res.data.message);
                } else {
                    this.$toast.error(res.data.message);
                }
                this.loadLichSuHuyMon();
            }).catch(err => {
                this.$toast.error(err.response?.data?.message || 'Không thể từ chối!');
            });
        },
    }
}
</script>
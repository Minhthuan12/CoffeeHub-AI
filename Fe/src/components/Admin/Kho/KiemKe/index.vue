<template>
    <div class="kiem-ke-container p-4">
        <!-- HEADER -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                    <span class="badge-icon-header rounded-3 p-2 d-inline-flex">
                        <i class="fa-solid fa-clipboard-check fs-5"></i>
                    </span>
                    Kiểm Kê Kho Định Kỳ & Điều Chỉnh Tồn (UC32)
                </h4>
                <p class="text-secondary small mb-0">
                    Chụp tồn kho nguyên liệu đang hoạt động, nhập số thực tế, giải trình hao hụt &gt; 5% và điều chỉnh tồn theo chênh lệch snapshot.
                </p>
            </div>
            <div class="d-flex gap-2">
                <button v-if="activeTab === 'PHIEU' && hasPerm(133)" @click="openTaoPhieuModal"
                    class="btn btn-primary fw-semibold shadow-sm d-flex align-items-center gap-2 px-3">
                    <i class="fa-solid fa-plus"></i>
                    <span>Tạo Phiếu Kiểm Kê</span>
                </button>
                <router-link to="/admin/nhap-xuat-kho"
                    class="btn btn-outline-secondary fw-semibold shadow-sm d-flex align-items-center gap-2 px-3">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <span>Nhập / Xuất Kho</span>
                </router-link>
            </div>
        </div>

        <!-- TAB NAVIGATION -->
        <div class="custom-segmented-control mb-4 bg-white p-1 rounded-4 shadow-sm d-inline-flex border">
            <button type="button" class="custom-tab-btn" :class="{ active: activeTab === 'PHIEU' }"
                @click="activeTab = 'PHIEU'">
                <i class="fa-solid fa-list-check me-2 text-primary"></i>1. Phiếu Kiểm Kê
                <span class="badge bg-primary-subtle text-primary ms-2">{{ listPhieu.length }}</span>
            </button>
            <button v-if="hasPerm(135)" type="button" class="custom-tab-btn"
                :class="{ active: activeTab === 'LICHSU' }" @click="activeTab = 'LICHSU'; loadLichSuTon();">
                <i class="fa-solid fa-clock-rotate-left me-2 text-success"></i>2. Lịch Sử Biến Động Tồn Kho
            </button>
        </div>

        <!-- ================================================= -->
        <!-- TAB 1: DANH SÁCH & CHI TIẾT PHIẾU KIỂM KÊ -->
        <!-- ================================================= -->
        <div v-if="activeTab === 'PHIEU'">
            <!-- BỘ LỌC -->
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-sm-4 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Từ ngày</label>
                        <input type="date" v-model="filter.tu_ngay" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-12 col-sm-4 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Đến ngày</label>
                        <input type="date" v-model="filter.den_ngay" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-12 col-sm-4 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Trạng thái</label>
                        <select v-model="filter.tinh_trang" class="form-select form-select-sm rounded-3">
                            <option value="">Tất cả trạng thái</option>
                            <option value="0">0 - Nháp (Đang đếm)</option>
                            <option value="1">1 - Chờ duyệt</option>
                            <option value="2">2 - Đã duyệt & điều chỉnh</option>
                            <option value="3">3 - Đã hủy</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <button @click="loadData" class="btn btn-sm btn-primary flex-fill fw-semibold rounded-3">
                            <i class="fa-solid fa-filter me-1"></i> Lọc
                        </button>
                        <button @click="resetFilter" class="btn btn-sm btn-light border rounded-3" title="Làm mới">
                            <i class="fa-solid fa-rotate"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- DANH SÁCH PHIẾU -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4 bg-white">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mã Phiếu</th>
                                <th>Tiêu Đề / Thời Điểm</th>
                                <th>Người Tạo / Duyệt</th>
                                <th class="text-end">Giá Trị Hao Hụt</th>
                                <th class="text-end">Giá Trị Dư</th>
                                <th class="text-center">Trạng Thái</th>
                                <th class="text-center">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="kk in listPhieu" :key="kk.id"
                                :class="{ 'table-active': selectedPhieu && selectedPhieu.id === kk.id }">
                                <td>
                                    <div class="fw-bold text-dark">{{ kk.ma_phieu }}</div>
                                    <small class="text-muted">{{ kk.tong_so_dong }} nguyên liệu</small>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ kk.tieu_de }}</div>
                                    <small class="text-muted">Snapshot: {{ formatDateTime(kk.thoi_diem_tao_snapshot) }}</small>
                                </td>
                                <td>
                                    <div class="small">Tạo: <b>{{ kk.ten_nguoi_tao || '---' }}</b></div>
                                    <div class="small text-muted" v-if="kk.ten_nguoi_duyet">
                                        Duyệt: <b>{{ kk.ten_nguoi_duyet }}</b>
                                    </div>
                                </td>
                                <td class="text-end fw-semibold text-danger">
                                    {{ kk.tong_gia_tri_hao_hut > 0 ? '-' + formatVnd(kk.tong_gia_tri_hao_hut) : '0 đ' }}
                                </td>
                                <td class="text-end fw-semibold text-success">
                                    {{ kk.tong_gia_tri_du > 0 ? '+' + formatVnd(kk.tong_gia_tri_du) : '0 đ' }}
                                </td>
                                <td class="text-center">
                                    <span class="badge rounded-pill px-3 py-2" :class="badgeClass(kk.tinh_trang)">
                                        {{ statusLabel(kk.tinh_trang) }}
                                    </span>
                                    <div v-if="kk.ly_do_tu_choi && kk.tinh_trang === 0" class="small text-danger mt-1">
                                        Bị trả về: {{ kk.ly_do_tu_choi }}
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button @click="openChiTiet(kk.id)" class="btn btn-sm btn-outline-primary rounded-3 px-3">
                                        <i class="fa-solid fa-eye me-1"></i>
                                        {{ kk.tinh_trang === 0 ? 'Nhập / Sửa' : 'Xem / Duyệt' }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="listPhieu.length === 0">
                                <td colspan="7" class="text-center py-5 text-muted">
                                    Chưa có phiếu kiểm kê kho nào.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- CHI TIẾT PHIẾU ĐANG CHỌN -->
            <div v-if="selectedPhieu" class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3 pb-3 border-bottom">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <h5 class="fw-bold mb-0">{{ selectedPhieu.ma_phieu }} — {{ selectedPhieu.tieu_de }}</h5>
                            <span class="badge rounded-pill" :class="badgeClass(selectedPhieu.tinh_trang)">
                                {{ statusLabel(selectedPhieu.tinh_trang) }}
                            </span>
                        </div>
                        <div class="small text-muted">
                            Người tạo: <b>{{ selectedPhieu.ten_nguoi_tao }}</b> |
                            Chụp tồn lúc: {{ formatDateTime(selectedPhieu.thoi_diem_tao_snapshot) }}
                            <span v-if="selectedPhieu.thoi_diem_duyet"> | Duyệt lúc: {{ formatDateTime(selectedPhieu.thoi_diem_duyet) }}</span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button v-if="canEditSelected" @click="luuNhap" :disabled="saving"
                            class="btn btn-outline-primary btn-sm fw-semibold rounded-3 px-3">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Lưu Nháp
                        </button>
                        <button v-if="canEditSelected" @click="guiDuyet" :disabled="saving"
                            class="btn btn-primary btn-sm fw-semibold rounded-3 px-3">
                            <i class="fa-solid fa-paper-plane me-1"></i> Gửi Duyệt
                        </button>
                        <button v-if="canApproveSelected" @click="duyetPhieu" :disabled="saving"
                            class="btn btn-success btn-sm fw-semibold rounded-3 px-3">
                            <i class="fa-solid fa-check-double me-1"></i> Duyệt & Điều Chỉnh Kho
                        </button>
                        <button v-if="canRejectSelected" @click="openTuChoiModal" :disabled="saving"
                            class="btn btn-warning btn-sm fw-semibold rounded-3 px-3">
                            <i class="fa-solid fa-rotate-left me-1"></i> Từ Chối (Về Nháp)
                        </button>
                        <button v-if="canCancelSelected" @click="huyPhieu" :disabled="saving"
                            class="btn btn-outline-danger btn-sm fw-semibold rounded-3 px-3">
                            <i class="fa-solid fa-ban me-1"></i> Hủy Phiếu
                        </button>
                    </div>
                </div>

                <!-- CẢNH BÁO TỪ CHỐI -->
                <div v-if="selectedPhieu.ly_do_tu_choi && selectedPhieu.tinh_trang === 0"
                    class="alert alert-warning rounded-3 py-2 px-3 small mb-3">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    <b>Lý do trả về từ quản lý:</b> {{ selectedPhieu.ly_do_tu_choi }}
                </div>

                <!-- CẢNH BÁO KHÁC SNAPSHOT -->
                <div v-if="hasSnapshotDiff && (selectedPhieu.tinh_trang === 0 || selectedPhieu.tinh_trang === 1)"
                    class="alert alert-info rounded-3 py-2 px-3 small mb-3">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Có nguyên liệu đã biến động tồn thực tế (bán hàng / nhập / xuất) sau thời điểm chụp snapshot. Khi duyệt, hệ thống sẽ cộng/trừ theo công thức:
                    <b>Tồn sau = max(0, Tồn hiện tại + (Thực tế − Snapshot))</b>.
                </div>

                <!-- 3 THẺ TỔNG HỢP GIÁ TRỊ (d) -->
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-danger-subtle border border-danger-subtle">
                            <div class="small text-danger fw-semibold">Tổng Giá Trị Hao Hụt</div>
                            <div class="fs-5 fw-bold text-danger">{{ formatVnd(tongHaoHutLive) }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle">
                            <div class="small text-success fw-semibold">Tổng Giá Trị Dư Kho</div>
                            <div class="fs-5 fw-bold text-success">{{ formatVnd(tongDuLive) }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="small text-secondary fw-semibold">Chênh Lệch Ròng</div>
                            <div class="fs-5 fw-bold" :class="tongChenhLechLive < 0 ? 'text-danger' : 'text-success'">
                                {{ (tongChenhLechLive >= 0 ? '+' : '-') + formatVnd(Math.abs(tongChenhLechLive)) }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BẢNG CHI TIẾT NGUYÊN LIỆU -->
                <div class="table-responsive">
                    <table class="table table-bordered align-middle small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center">#</th>
                                <th>Nguyên Liệu</th>
                                <th class="text-end">Đơn Giá</th>
                                <th class="text-end">Tồn Snapshot</th>
                                <th class="text-end">Tồn Hiện Tại (Live)</th>
                                <th style="width: 140px;">Tồn Thực Tế</th>
                                <th class="text-end">Chênh Lệch</th>
                                <th class="text-end">Giá Trị C/L</th>
                                <th class="text-end">% Hao Hụt</th>
                                <th style="min-width: 220px;">Giải Trình (Bắt buộc nếu &gt; 5%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(item, idx) in chiTiets" :key="item.id"
                                :class="{ 'table-danger': needsExplanationError(item) }">
                                <td class="text-center">{{ idx + 1 }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ item.ten_nguyen_lieu }}</div>
                                    <span class="text-muted">ĐVT: {{ item.don_vi_tinh }}</span>
                                </td>
                                <td class="text-end">{{ formatVnd(item.don_gia) }}</td>
                                <td class="text-end fw-semibold">{{ formatQty(item.ton_he_thong) }}</td>
                                <td class="text-end">
                                    <span class="fw-semibold">{{ formatQty(item.ton_hien_tai) }}</span>
                                    <div v-if="item.khac_snapshot && selectedPhieu.tinh_trang <= 1">
                                        <span class="badge bg-warning text-dark">Khác snapshot</span>
                                    </div>
                                </td>
                                <td>
                                    <input v-if="canEditSelected" type="number" step="0.001" min="0"
                                        v-model="item.ton_thuc_te"
                                        @input="recalcRow(item)"
                                        class="form-control form-control-sm text-end fw-bold"
                                        :class="{ 'is-invalid': item.ton_thuc_te === '' || item.ton_thuc_te === null }"
                                        placeholder="Nhập SL...">
                                    <span v-else class="fw-bold d-block text-end">
                                        {{ item.ton_thuc_te !== null ? formatQty(item.ton_thuc_te) : '---' }}
                                    </span>
                                </td>
                                <td class="text-end fw-semibold"
                                    :class="rowDelta(item) < 0 ? 'text-danger' : (rowDelta(item) > 0 ? 'text-success' : 'text-muted')">
                                    {{ item.ton_thuc_te !== null && item.ton_thuc_te !== '' ? ((rowDelta(item) > 0 ? '+' : '') + formatQty(rowDelta(item))) : '---' }}
                                </td>
                                <td class="text-end"
                                    :class="rowValueDiff(item) < 0 ? 'text-danger fw-semibold' : (rowValueDiff(item) > 0 ? 'text-success fw-semibold' : 'text-muted')">
                                    {{ item.ton_thuc_te !== null && item.ton_thuc_te !== '' ? formatVnd(rowValueDiff(item)) : '---' }}
                                </td>
                                <td class="text-end fw-bold"
                                    :class="rowLossPct(item) > 5 ? 'text-danger' : 'text-secondary'">
                                    {{ item.ton_thuc_te !== null && item.ton_thuc_te !== '' ? rowLossPct(item).toFixed(2) + '%' : '---' }}
                                </td>
                                <td>
                                    <input v-if="canEditSelected" type="text" v-model="item.giai_trinh"
                                        class="form-control form-control-sm"
                                        :class="{ 'border-danger bg-danger-subtle': needsExplanationError(item) }"
                                        :placeholder="rowLossPct(item) > 5 ? 'Bắt buộc giải trình (>5%)...' : 'Ghi chú (tùy chọn)'">
                                    <span v-else :class="{ 'text-danger fw-semibold': needsExplanationError(item) }">
                                        {{ item.giai_trinh || (rowLossPct(item) > 5 ? 'Thiếu giải trình!' : '---') }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ================================================= -->
        <!-- TAB 2: LỊCH SỬ BIẾN ĐỘNG TỒN KHO -->
        <!-- ================================================= -->
        <div v-if="activeTab === 'LICHSU'">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Thời Gian</th>
                                <th>Nguyên Liệu</th>
                                <th>Loại / Mã Phiếu</th>
                                <th class="text-end">Tồn Trước</th>
                                <th class="text-end">Thay Đổi</th>
                                <th class="text-end">Tồn Sau</th>
                                <th>Người Thực Hiện</th>
                                <th>Ghi Chú</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="ls in listLichSu" :key="ls.id">
                                <td>{{ formatDateTime(ls.created_at) }}</td>
                                <td class="fw-semibold">{{ ls.ten_nguyen_lieu }} ({{ ls.don_vi_tinh }})</td>
                                <td>
                                    <span class="badge bg-secondary-subtle text-dark me-1">{{ ls.loai_phieu }}</span>
                                    <b>{{ ls.ma_tham_chieu }}</b>
                                </td>
                                <td class="text-end">{{ formatQty(ls.ton_truoc) }}</td>
                                <td class="text-end fw-bold"
                                    :class="ls.so_luong_thay_doi < 0 ? 'text-danger' : 'text-success'">
                                    {{ (ls.so_luong_thay_doi > 0 ? '+' : '') + formatQty(ls.so_luong_thay_doi) }}
                                </td>
                                <td class="text-end fw-bold">{{ formatQty(ls.ton_sau) }}</td>
                                <td>{{ ls.ten_nguoi_thuc_hien || '---' }}</td>
                                <td>{{ ls.ghi_chu || '---' }}</td>
                            </tr>
                            <tr v-if="listLichSu.length === 0">
                                <td colspan="8" class="text-center py-5 text-muted">
                                    Chưa có lịch sử biến động tồn kho nào được ghi nhận.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- MODAL TẠO PHIẾU -->
        <div class="modal fade" id="modalTaoKiemKe" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold">Tạo Phiếu Kiểm Kê Mới</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Tiêu đề kỳ kiểm kê</label>
                            <input type="text" v-model="formTao.tieu_de" class="form-control rounded-3"
                                placeholder="VD: Kiểm kê cuối ngày 10/12">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Ghi chú</label>
                            <textarea v-model="formTao.ghi_chu" rows="2" class="form-control rounded-3"
                                placeholder="Ghi chú thêm (không bắt buộc)"></textarea>
                        </div>
                        <div class="alert alert-info small py-2 mb-0">
                            Hệ thống sẽ chụp tồn kho hiện tại của tất cả nguyên liệu đang hoạt động (`tinh_trang = 1`). Không cho tạo nếu đang có phiếu Nháp/Chờ duyệt.
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" @click="taoPhieu" :disabled="saving" class="btn btn-primary fw-semibold rounded-3">
                            Tạo Phiếu & Chụp Tồn
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL TỪ CHỐI -->
        <div class="modal fade" id="modalTuChoiKiemKe" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold text-warning">Từ Chối Phiếu Kiểm Kê</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label small fw-semibold">Lý do từ chối (bắt buộc) <span class="text-danger">*</span></label>
                        <textarea v-model="lyDoTuChoi" rows="3" class="form-control rounded-3"
                            placeholder="Nhập lý do để thủ kho kiểm đếm lại..."></textarea>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Hủy</button>
                        <button type="button" @click="tuChoiPhieu" :disabled="saving" class="btn btn-warning fw-semibold rounded-3">
                            Xác Nhận Trả Về Nháp
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

const API_BASE = 'http://127.0.0.1:8000/api/admin/kiem-ke-kho';

export default {
    name: 'KiemKeKho',
    data() {
        return {
            activeTab: 'PHIEU',
            listPhieu: [],
            listLichSu: [],
            selectedPhieu: null,
            chiTiets: [],
            permissions: [],
            currentUserId: null,
            currentIsMaster: false,
            saving: false,
            filter: {
                tu_ngay: '',
                den_ngay: '',
                tinh_trang: '',
            },
            formTao: {
                tieu_de: '',
                ghi_chu: '',
            },
            lyDoTuChoi: '',
        };
    },
    computed: {
        hasSnapshotDiff() {
            return this.chiTiets.some(it => it.khac_snapshot);
        },
        canEditSelected() {
            return this.selectedPhieu && this.selectedPhieu.tinh_trang === 0 && this.hasPerm(133);
        },
        canApproveSelected() {
            if (!this.selectedPhieu || this.selectedPhieu.tinh_trang !== 1 || !this.hasPerm(134)) {
                return false;
            }
            if (!this.currentIsMaster && this.currentUserId && this.selectedPhieu.nguoi_tao_id === this.currentUserId) {
                return false;
            }
            return true;
        },
        canRejectSelected() {
            return this.selectedPhieu && this.selectedPhieu.tinh_trang === 1 && this.hasPerm(134);
        },
        canCancelSelected() {
            if (!this.selectedPhieu || this.selectedPhieu.tinh_trang >= 2) {
                return false;
            }
            if (this.selectedPhieu.tinh_trang === 0) {
                const isCreator133 = this.hasPerm(133) && this.currentUserId && this.selectedPhieu.nguoi_tao_id === this.currentUserId;
                return isCreator133 || this.hasPerm(134);
            }
            return this.hasPerm(134);
        },
        tongHaoHutLive() {
            return this.chiTiets.reduce((sum, it) => {
                const v = this.rowValueDiff(it);
                return v < 0 ? sum + Math.abs(v) : sum;
            }, 0);
        },
        tongDuLive() {
            return this.chiTiets.reduce((sum, it) => {
                const v = this.rowValueDiff(it);
                return v > 0 ? sum + v : sum;
            }, 0);
        },
        tongChenhLechLive() {
            return this.chiTiets.reduce((sum, it) => sum + this.rowValueDiff(it), 0);
        },
    },
    mounted() {
        this.loadProfileAndData();
    },
    methods: {
        authHeaders() {
            return { headers: { Authorization: `Bearer ${localStorage.getItem('xs')}` } };
        },
        hasPerm(id) {
            return this.currentIsMaster || this.permissions.includes(id);
        },
        loadProfileAndData() {
            axios.get('http://127.0.0.1:8000/api/admin/trang-ca-nhan/thong-tin', this.authHeaders())
                .then(res => {
                    if (res.data.status && res.data.data) {
                        this.currentUserId = res.data.data.id;
                        this.currentIsMaster = Number(res.data.data.is_master) === 1;
                    }
                })
                .catch(() => {});
            this.loadData();
        },
        loadData() {
            axios.get(`${API_BASE}/get-data`, { ...this.authHeaders(), params: this.filter })
                .then(res => {
                    if (res.data.status) {
                        this.listPhieu = res.data.data || [];
                        this.permissions = res.data.permissions || [];
                    } else {
                        this.$toast.error(res.data.message || 'Không có quyền truy cập');
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Lỗi tải danh sách kiểm kê'));
        },
        resetFilter() {
            this.filter = { tu_ngay: '', den_ngay: '', tinh_trang: '' };
            this.loadData();
        },
        openChiTiet(id) {
            axios.get(`${API_BASE}/chi-tiet/${id}`, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.selectedPhieu = res.data.phieu;
                        this.chiTiets = res.data.chi_tiets || [];
                        if (res.data.permissions) {
                            this.permissions = res.data.permissions;
                        }
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Lỗi tải chi tiết'));
        },
        openTaoPhieuModal() {
            this.formTao = { tieu_de: '', ghi_chu: '' };
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTaoKiemKe')).show();
        },
        taoPhieu() {
            this.saving = true;
            axios.post(`${API_BASE}/store`, this.formTao, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTaoKiemKe')).hide();
                        this.loadData();
                        if (res.data.data?.id) {
                            this.openChiTiet(res.data.data.id);
                        }
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Không thể tạo phiếu kiểm kê'))
                .finally(() => { this.saving = false; });
        },
        buildItemsPayload() {
            return this.chiTiets.map(it => ({
                id: it.id,
                ton_thuc_te: it.ton_thuc_te === '' ? null : it.ton_thuc_te,
                giai_trinh: it.giai_trinh || '',
            }));
        },
        luuNhap() {
            this.saving = true;
            axios.post(`${API_BASE}/cap-nhat-chi-tiet`, {
                id: this.selectedPhieu.id,
                tieu_de: this.selectedPhieu.tieu_de,
                ghi_chu: this.selectedPhieu.ghi_chu,
                items: this.buildItemsPayload(),
            }, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        this.loadData();
                        this.openChiTiet(this.selectedPhieu.id);
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Lỗi lưu nháp'))
                .finally(() => { this.saving = false; });
        },
        guiDuyet() {
            this.saving = true;
            axios.post(`${API_BASE}/gui-duyet`, {
                id: this.selectedPhieu.id,
                tieu_de: this.selectedPhieu.tieu_de,
                ghi_chu: this.selectedPhieu.ghi_chu,
                items: this.buildItemsPayload(),
            }, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        this.loadData();
                        this.openChiTiet(this.selectedPhieu.id);
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Chưa đủ điều kiện gửi duyệt'))
                .finally(() => { this.saving = false; });
        },
        duyetPhieu() {
            if (!confirm('Xác nhận duyệt phiếu kiểm kê và điều chỉnh tồn kho theo công thức cộng dồn chênh lệch?')) return;
            this.saving = true;
            axios.post(`${API_BASE}/duyet-phieu`, { id: this.selectedPhieu.id }, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        this.loadData();
                        this.openChiTiet(this.selectedPhieu.id);
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Không thể duyệt phiếu'))
                .finally(() => { this.saving = false; });
        },
        openTuChoiModal() {
            this.lyDoTuChoi = '';
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTuChoiKiemKe')).show();
        },
        tuChoiPhieu() {
            this.saving = true;
            axios.post(`${API_BASE}/tu-choi`, {
                id: this.selectedPhieu.id,
                ly_do_tu_choi: this.lyDoTuChoi,
            }, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTuChoiKiemKe')).hide();
                        this.loadData();
                        this.openChiTiet(this.selectedPhieu.id);
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Không thể từ chối phiếu'))
                .finally(() => { this.saving = false; });
        },
        huyPhieu() {
            if (!confirm('Bạn chắc chắn muốn hủy phiếu kiểm kê này?')) return;
            this.saving = true;
            axios.post(`${API_BASE}/huy-phieu`, { id: this.selectedPhieu.id }, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.$toast.success(res.data.message);
                        this.loadData();
                        this.openChiTiet(this.selectedPhieu.id);
                    } else {
                        this.$toast.error(res.data.message);
                    }
                })
                .catch(err => this.$toast.error(err.response?.data?.message || 'Không thể hủy phiếu'))
                .finally(() => { this.saving = false; });
        },
        loadLichSuTon() {
            axios.get(`${API_BASE}/lich-su-ton`, this.authHeaders())
                .then(res => {
                    if (res.data.status) {
                        this.listLichSu = res.data.data || [];
                    }
                })
                .catch(() => {});
        },
        recalcRow() {},
        rowDelta(item) {
            if (item.ton_thuc_te === null || item.ton_thuc_te === '') return 0;
            return Number(item.ton_thuc_te) - Number(item.ton_he_thong);
        },
        rowValueDiff(item) {
            if (item.ton_thuc_te === null || item.ton_thuc_te === '') return 0;
            return this.rowDelta(item) * Number(item.don_gia || 0);
        },
        rowLossPct(item) {
            if (item.ton_thuc_te === null || item.ton_thuc_te === '') return 0;
            const sys = Number(item.ton_he_thong);
            const act = Number(item.ton_thuc_te);
            if (sys > 0 && act < sys) {
                return ((sys - act) / sys) * 100;
            }
            return 0;
        },
        needsExplanationError(item) {
            return this.rowLossPct(item) > 5 && (!item.giai_trinh || String(item.giai_trinh).trim() === '');
        },
        statusLabel(st) {
            return { 0: 'Nháp', 1: 'Chờ duyệt', 2: 'Đã điều chỉnh', 3: 'Đã hủy' }[st] || 'Không rõ';
        },
        badgeClass(st) {
            return {
                0: 'bg-secondary-subtle text-secondary',
                1: 'bg-warning-subtle text-warning-emphasis',
                2: 'bg-success-subtle text-success',
                3: 'bg-danger-subtle text-danger',
            }[st] || 'bg-light text-dark';
        },
        formatQty(val) {
            return Number(val || 0).toLocaleString('vi-VN', { maximumFractionDigits: 3 });
        },
        formatVnd(val) {
            return Math.round(Number(val || 0)).toLocaleString('vi-VN') + ' đ';
        },
        formatDateTime(val) {
            if (!val) return '---';
            return new Date(val).toLocaleString('vi-VN');
        },
    },
};
</script>

<style scoped>
.badge-icon-header {
    background: #ede9fe;
    color: #5b21b6;
}
.custom-tab-btn {
    border: none;
    background: transparent;
    padding: 8px 18px;
    border-radius: 12px;
    font-size: 13.5px;
    font-weight: 600;
    color: #6b7280;
    transition: all 0.2s;
}
.custom-tab-btn.active {
    background: #1f2937;
    color: #fff;
}
</style>

<template>
    <div class="nhap-xuat-kho-container p-4">
        <!-- HEADER -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                    <span class="badge-icon-header bg-amber-100 text-amber-700 rounded-3 p-2 d-inline-flex">
                        <i class="fa-solid fa-boxes-stacked fs-5"></i>
                    </span>
                    Quản Lý Nhập / Xuất Kho Nguyên Liệu (UC31)
                </h4>
                <p class="text-secondary small mb-0">
                    Quản lý phiếu nhập từ nhà cung cấp, xuất kho thủ công (hư hỏng, hao hụt, chuyển quầy) và cập nhật tồn kho tự động.
                </p>
            </div>
            <div class="d-flex gap-2">
                <button v-if="activeTab === 'NHAP'" @click="openModalTaoPhieuNhap" class="btn btn-warning fw-semibold shadow-sm text-dark d-flex align-items-center gap-2 px-3">
                    <i class="fa-solid fa-plus"></i>
                    <span>Tạo Phiếu Nhập Kho</span>
                </button>
                <button v-if="activeTab === 'XUAT'" @click="openModalTaoPhieuXuat" class="btn btn-danger fw-semibold shadow-sm text-white d-flex align-items-center gap-2 px-3">
                    <i class="fa-solid fa-minus"></i>
                    <span>Tạo Phiếu Xuất Kho</span>
                </button>
                <router-link to="/admin/nguyen-lieu" class="btn btn-outline-secondary fw-semibold shadow-sm d-flex align-items-center gap-2 px-3">
                    <i class="fa-solid fa-cubes-stacked"></i>
                    <span>Tồn Kho Hiện Tại</span>
                </router-link>
            </div>
        </div>

        <!-- TAB NAVIGATION -->
        <div class="custom-segmented-control mb-4 bg-white p-1 rounded-4 shadow-sm d-inline-flex border">
            <button
                type="button"
                class="custom-tab-btn"
                :class="{ 'active': activeTab === 'NHAP' }"
                @click="activeTab = 'NHAP'"
            >
                <i class="fa-solid fa-dolly me-2 text-success"></i>1. Phiếu Nhập Kho
                <span class="badge bg-success-subtle text-success ms-2">{{ listPhieuNhap.length }}</span>
            </button>
            <button
                type="button"
                class="custom-tab-btn"
                :class="{ 'active': activeTab === 'XUAT' }"
                @click="activeTab = 'XUAT'"
            >
                <i class="fa-solid fa-truck-ramp-box me-2 text-danger"></i>2. Phiếu Xuất Kho Thủ Công
                <span class="badge bg-danger-subtle text-danger ms-2">{{ listPhieuXuat.length }}</span>
            </button>
            <button
                type="button"
                class="custom-tab-btn"
                :class="{ 'active': activeTab === 'LICHSU' }"
                @click="activeTab = 'LICHSU'"
            >
                <i class="fa-solid fa-timeline me-2 text-primary"></i>3. Lịch Sử & Đối Soát Nhập/Xuất
            </button>
        </div>

        <!-- ======================================================== -->
        <!-- TAB 1: PHIẾU NHẬP KHO -->
        <!-- ======================================================== -->
        <div v-if="activeTab === 'NHAP'">
            <!-- FILTER TOOLBAR -->
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Từ ngày</label>
                        <input type="date" v-model="filterNhap.tu_ngay" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Đến ngày</label>
                        <input type="date" v-model="filterNhap.den_ngay" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Nhà cung cấp</label>
                        <select v-model="filterNhap.id_nha_cung_cap" class="form-select form-select-sm rounded-3">
                            <option value="">Tất cả nhà cung cấp</option>
                            <option v-for="ncc in listNhaCungCap" :key="ncc.id" :value="ncc.id">{{ ncc.ten_cong_ty }}</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small fw-semibold text-secondary mb-1">Trạng thái</label>
                        <select v-model="filterNhap.tinh_trang" class="form-select form-select-sm rounded-3">
                            <option value="">Tất cả</option>
                            <option value="0">Phiếu nháp</option>
                            <option value="1">Đã chốt (Đã cộng kho)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-1 d-flex gap-2">
                        <button @click="loadDataPhieuNhap" class="btn btn-sm btn-dark w-100 rounded-3 fw-semibold">
                            <i class="fa-solid fa-filter"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- TABLE PHIẾU NHẬP -->
            <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light table-head-custom">
                            <tr>
                                <th class="ps-3 py-3 text-secondary text-uppercase small">Mã Phiếu</th>
                                <th class="py-3 text-secondary text-uppercase small">Nhà Cung Cấp</th>
                                <th class="py-3 text-secondary text-uppercase small">Người Lập</th>
                                <th class="py-3 text-secondary text-uppercase small">Ngày Nhập</th>
                                <th class="py-3 text-secondary text-uppercase small text-end">Tổng Tiền</th>
                                <th class="py-3 text-secondary text-uppercase small">Ghi Chú</th>
                                <th class="py-3 text-secondary text-uppercase small text-center">Trạng Thái</th>
                                <th class="pe-3 py-3 text-secondary text-uppercase small text-end">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="loadingNhap">
                                <td colspan="8" class="text-center py-5 text-secondary">
                                    <div class="spinner-border text-amber-500 mb-2" role="status"></div>
                                    <div>Đang tải danh sách phiếu nhập kho...</div>
                                </td>
                            </tr>
                            <tr v-else-if="listPhieuNhap.length === 0">
                                <td colspan="8" class="text-center py-5 text-secondary">
                                    <i class="fa-solid fa-inbox fs-2 text-muted mb-2 d-block"></i>
                                    Chưa có phiếu nhập kho nào.
                                </td>
                            </tr>
                            <tr v-for="pn in listPhieuNhap" :key="pn.id">
                                <td class="ps-3">
                                    <span class="badge bg-amber-50 text-amber-800 border border-amber-200 fw-bold px-2 py-1">
                                        {{ pn.ma_phieu_nhap || ('PN-' + pn.id) }}
                                    </span>
                                </td>
                                <td class="fw-semibold text-dark">
                                    {{ pn.ten_nha_cung_cap || 'Nhập vãng lai / Chợ' }}
                                </td>
                                <td>{{ pn.ho_va_ten || '---' }}</td>
                                <td>{{ formatDateTime(pn.created_at) }}</td>
                                <td class="text-end fw-bold text-dark">{{ formatVND(pn.tong_tien) }} đ</td>
                                <td class="text-muted small" style="max-width: 200px;">{{ pn.ghi_chu || '---' }}</td>
                                <td class="text-center">
                                    <span v-if="pn.tinh_trang == 1" class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1">
                                        <i class="fa-solid fa-check me-1"></i>Đã chốt (+Kho)
                                    </span>
                                    <span v-else class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1">
                                        <i class="fa-solid fa-clock me-1"></i>Phiếu nháp
                                    </span>
                                </td>
                                <td class="pe-3 text-end">
                                    <div class="btn-group">
                                        <button @click="xemChiTietNhap(pn)" class="btn btn-sm btn-outline-primary" title="Xem Chi Tiết Món">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                        <button v-if="pn.tinh_trang == 0" @click="chotPhieuNhap(pn)" class="btn btn-sm btn-success" title="Chốt Phiếu Nhập & Cộng Tồn Kho">
                                            <i class="fa-solid fa-circle-check"></i>
                                        </button>
                                        <button v-if="pn.tinh_trang == 1" @click="huyChotPhieuNhap(pn)" class="btn btn-sm btn-outline-warning" title="Hủy Chốt (Trừ lại kho)">
                                            <i class="fa-solid fa-rotate-left"></i>
                                        </button>
                                        <button @click="xoaPhieuNhap(pn)" class="btn btn-sm btn-outline-danger" title="Xóa Phiếu">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- TAB 2: PHIẾU XUẤT KHO THỦ CÔNG -->
        <!-- ======================================================== -->
        <div v-if="activeTab === 'XUAT'">
            <!-- FILTER TOOLBAR -->
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Từ ngày</label>
                        <input type="date" v-model="filterXuat.tu_ngay" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Đến ngày</label>
                        <input type="date" v-model="filterXuat.den_ngay" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Lý do xuất</label>
                        <select v-model="filterXuat.ly_do_xuat" class="form-select form-select-sm rounded-3">
                            <option value="">Tất cả lý do</option>
                            <option value="Hư hỏng">Hư hỏng / Hết hạn sử dụng</option>
                            <option value="Hao hụt">Hao hụt / Đổ vỡ khi pha chế</option>
                            <option value="Chuyển quầy">Chuyển quầy Barista / Bếp</option>
                            <option value="Khác">Lý do khác</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small fw-semibold text-secondary mb-1">Trạng thái</label>
                        <select v-model="filterXuat.tinh_trang" class="form-select form-select-sm rounded-3">
                            <option value="">Tất cả</option>
                            <option value="0">Phiếu nháp</option>
                            <option value="1">Đã xuất (Đã trừ kho)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-1 d-flex gap-2">
                        <button @click="loadDataPhieuXuat" class="btn btn-sm btn-dark w-100 rounded-3 fw-semibold">
                            <i class="fa-solid fa-filter"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- TABLE PHIẾU XUẤT -->
            <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light table-head-custom">
                            <tr>
                                <th class="ps-3 py-3 text-secondary text-uppercase small">Mã Phiếu</th>
                                <th class="py-3 text-secondary text-uppercase small">Lý Do Xuất</th>
                                <th class="py-3 text-secondary text-uppercase small">Người Lập</th>
                                <th class="py-3 text-secondary text-uppercase small">Ngày Xuất</th>
                                <th class="py-3 text-secondary text-uppercase small text-end">Giá Trị Ước Tính</th>
                                <th class="py-3 text-secondary text-uppercase small">Ghi Chú</th>
                                <th class="py-3 text-secondary text-uppercase small text-center">Trạng Thái</th>
                                <th class="pe-3 py-3 text-secondary text-uppercase small text-end">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="loadingXuat">
                                <td colspan="8" class="text-center py-5 text-secondary">
                                    <div class="spinner-border text-danger mb-2" role="status"></div>
                                    <div>Đang tải danh sách phiếu xuất kho...</div>
                                </td>
                            </tr>
                            <tr v-else-if="listPhieuXuat.length === 0">
                                <td colspan="8" class="text-center py-5 text-secondary">
                                    <i class="fa-solid fa-inbox fs-2 text-muted mb-2 d-block"></i>
                                    Chưa có phiếu xuất kho thủ công nào.
                                </td>
                            </tr>
                            <tr v-for="px in listPhieuXuat" :key="px.id">
                                <td class="ps-3">
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-bold px-2 py-1">
                                        {{ px.ma_phieu_xuat }}
                                    </span>
                                </td>
                                <td class="fw-semibold text-dark">
                                    <i class="fa-solid fa-tag me-1 text-secondary"></i>{{ px.ly_do_xuat }}
                                </td>
                                <td>{{ px.ho_va_ten || '---' }}</td>
                                <td>{{ formatDateTime(px.created_at) }}</td>
                                <td class="text-end fw-bold text-dark">{{ formatVND(px.tong_tien_uoc_tinh) }} đ</td>
                                <td class="text-muted small" style="max-width: 200px;">{{ px.ghi_chu || '---' }}</td>
                                <td class="text-center">
                                    <span v-if="px.tinh_trang == 1" class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1">
                                        <i class="fa-solid fa-circle-minus me-1"></i>Đã xuất (-Kho)
                                    </span>
                                    <span v-else class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1">
                                        <i class="fa-solid fa-clock me-1"></i>Phiếu nháp
                                    </span>
                                </td>
                                <td class="pe-3 text-end">
                                    <div class="btn-group">
                                        <button @click="xemChiTietXuat(px)" class="btn btn-sm btn-outline-primary" title="Xem Chi Tiết Món">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                        <button v-if="px.tinh_trang == 0" @click="chotPhieuXuat(px)" class="btn btn-sm btn-danger" title="Chốt Xuất Kho & Trừ Tồn Kho">
                                            <i class="fa-solid fa-circle-check"></i>
                                        </button>
                                        <button v-if="px.tinh_trang == 1" @click="huyChotPhieuXuat(px)" class="btn btn-sm btn-outline-warning" title="Hủy Chốt (Hoàn lại kho)">
                                            <i class="fa-solid fa-rotate-left"></i>
                                        </button>
                                        <button @click="xoaPhieuXuat(px)" class="btn btn-sm btn-outline-danger" title="Xóa Phiếu">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- TAB 3: LỊCH SỬ & ĐỐI SOÁT TỔNG HỢP -->
        <!-- ======================================================== -->
        <div v-if="activeTab === 'LICHSU'">
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100">
                        <div class="text-secondary small">Tổng Giá Trị Đã Nhập Kho</div>
                        <div class="fs-4 fw-bold text-success mt-1">+{{ formatVND(tongGiaTriNhap) }} đ</div>
                        <div class="small text-muted mt-1">{{ countDaChotNhap }} phiếu nhập đã xác nhận</div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100">
                        <div class="text-secondary small">Tổng Giá Trị Xuất Kho Thủ Công</div>
                        <div class="fs-4 fw-bold text-danger mt-1">-{{ formatVND(tongGiaTriXuat) }} đ</div>
                        <div class="small text-muted mt-1">{{ countDaChotXuat }} phiếu xuất (hao hụt, hỏng, chuyển)</div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100">
                        <div class="text-secondary small">Chênh Lệch Giá Trị Luân Chuyển</div>
                        <div class="fs-4 fw-bold text-dark mt-1">{{ formatVND(tongGiaTriNhap - tongGiaTriXuat) }} đ</div>
                        <div class="small text-muted mt-1">Dòng giá trị nguyên vật liệu trong kho</div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4 bg-white text-center">
                <i class="fa-solid fa-warehouse fs-1 text-amber-500 mb-2"></i>
                <h5 class="fw-bold text-dark">Lịch Sử Luân Chuyển Kho Tự Động</h5>
                <p class="text-secondary small mb-0">
                    Mọi hoạt động Nhập kho (cộng tồn), Xuất kho thủ công (trừ tồn) và Bán hàng pha chế tại quầy theo BOM (trừ tự động) đều được ghi nhận thời gian thực và đồng bộ với bảng Tồn kho nguyên liệu.
                </p>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL: TẠO PHIẾU NHẬP KHO MỚI -->
        <!-- ======================================================== -->
        <div class="modal fade" id="modalTaoPhieuNhap" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header bg-success text-white border-0 rounded-top-4">
                        <h5 class="modal-title fw-bold">
                            <i class="fa-solid fa-plus me-2"></i>Tạo Phiếu Nhập Kho Mới (Cộng Tồn Kho)
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark small">Nhà cung cấp:</label>
                                <select v-model="formNhap.id_nha_cung_cap" class="form-select rounded-3">
                                    <option value="">-- Nhập vãng lai / Chợ đầu mối --</option>
                                    <option v-for="ncc in listNhaCungCap" :key="ncc.id" :value="ncc.id">
                                        {{ ncc.ten_cong_ty }} (SĐT: {{ ncc.so_dien_thoai || '---' }})
                                    </option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark small">Ghi chú phiếu nhập:</label>
                                <input type="text" v-model="formNhap.ghi_chu" class="form-control rounded-3" placeholder="Số hóa đơn đỏ, thông tin giao hàng...">
                            </div>
                        </div>

                        <!-- BẢNG DÒNG NGUYÊN LIỆU NHẬP -->
                        <div class="card border rounded-3 p-3 bg-light mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold text-dark small text-uppercase">Danh Sách Nguyên Liệu Nhập:</span>
                                <button type="button" @click="themDongNhap" class="btn btn-sm btn-primary rounded-pill px-3">
                                    <i class="fa-solid fa-plus me-1"></i>Thêm dòng
                                </button>
                            </div>

                            <table class="table table-bordered bg-white align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th style="width: 40%;">Nguyên Liệu</th>
                                        <th style="width: 15%;">Số Lượng</th>
                                        <th style="width: 20%;">Đơn Giá (đ)</th>
                                        <th style="width: 20%;">Thành Tiền</th>
                                        <th style="width: 5%;" class="text-center">Xóa</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="formNhap.chi_tiet.length === 0">
                                        <td colspan="5" class="text-center text-muted py-3">
                                            Chưa có dòng nào. Bấm "+ Thêm dòng" để chọn nguyên liệu.
                                        </td>
                                    </tr>
                                    <tr v-for="(item, idx) in formNhap.chi_tiet" :key="idx">
                                        <td>
                                            <select v-model="item.id_nguyen_lieu" @change="onChonNguyenLieuNhap(item)" class="form-select form-select-sm rounded-2">
                                                <option value="">-- Chọn nguyên liệu --</option>
                                                <option v-for="nl in listNguyenLieu" :key="nl.id" :value="nl.id">
                                                    {{ nl.ten_nguyen_lieu }} (Tồn: {{ nl.so_luong_ton }} {{ nl.don_vi_tinh }})
                                                </option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" v-model="item.so_luong" min="0.1" step="any" class="form-control form-control-sm rounded-2 text-center" placeholder="0">
                                        </td>
                                        <td>
                                            <input type="number" v-model="item.don_gia" min="0" step="500" class="form-control form-control-sm rounded-2 text-end" placeholder="0">
                                        </td>
                                        <td class="text-end fw-bold text-dark">
                                            {{ formatVND(item.so_luong * item.don_gia) }} đ
                                        </td>
                                        <td class="text-center">
                                            <button type="button" @click="xoaDongNhap(idx)" class="btn btn-sm btn-outline-danger border-0">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <td colspan="3" class="text-end fw-bold">TỔNG GIÁ TRỊ PHIẾU NHẬP:</td>
                                        <td class="text-end fw-bold text-success fs-6">{{ formatVND(calcTongTienNhap) }} đ</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer border-0 p-3 pt-0">
                        <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" @click="submitTaoPhieuNhap" class="btn btn-success rounded-3 fw-bold px-4" :disabled="submitting">
                            <span v-if="submitting" class="spinner-border spinner-border-sm me-1"></span>
                            <i v-else class="fa-solid fa-save me-1"></i>
                            Lưu Phiếu Nhập
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL: TẠO PHIẾU XUẤT KHO MỚI -->
        <!-- ======================================================== -->
        <div class="modal fade" id="modalTaoPhieuXuat" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header bg-danger text-white border-0 rounded-top-4">
                        <h5 class="modal-title fw-bold">
                            <i class="fa-solid fa-minus me-2"></i>Tạo Phiếu Xuất Kho Thủ Công (Trừ Tồn Kho)
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark small">Lý do xuất kho <span class="text-danger">*</span>:</label>
                                <select v-model="formXuat.ly_do_xuat" class="form-select rounded-3">
                                    <option value="Hao hụt / Đổ vỡ khi pha chế">Hao hụt / Đổ vỡ khi pha chế</option>
                                    <option value="Hư hỏng / Hết hạn sử dụng">Hư hỏng / Hết hạn sử dụng</option>
                                    <option value="Chuyển quầy Barista / Bếp phục vụ">Chuyển quầy Barista / Bếp phục vụ</option>
                                    <option value="Khác">Lý do khác (Ghi rõ chi tiết)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark small">Ghi chú chi tiết:</label>
                                <input type="text" v-model="formXuat.ghi_chu" class="form-control rounded-3" placeholder="Nguyên nhân, số bàn hoặc quầy nhận...">
                            </div>
                        </div>

                        <!-- BẢNG DÒNG NGUYÊN LIỆU XUẤT -->
                        <div class="card border rounded-3 p-3 bg-light mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold text-dark small text-uppercase">Danh Sách Nguyên Liệu Xuất:</span>
                                <button type="button" @click="themDongXuat" class="btn btn-sm btn-danger rounded-pill px-3">
                                    <i class="fa-solid fa-plus me-1"></i>Thêm dòng
                                </button>
                            </div>

                            <table class="table table-bordered bg-white align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th style="width: 40%;">Nguyên Liệu</th>
                                        <th style="width: 15%;">Số Lượng Xuất</th>
                                        <th style="width: 20%;">Đơn Giá Ước Tính (đ)</th>
                                        <th style="width: 20%;">Thành Tiền</th>
                                        <th style="width: 5%;" class="text-center">Xóa</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="formXuat.chi_tiet.length === 0">
                                        <td colspan="5" class="text-center text-muted py-3">
                                            Chưa có dòng nào. Bấm "+ Thêm dòng" để chọn nguyên liệu cần xuất.
                                        </td>
                                    </tr>
                                    <tr v-for="(item, idx) in formXuat.chi_tiet" :key="idx">
                                        <td>
                                            <select v-model="item.id_nguyen_lieu" @change="onChonNguyenLieuXuat(item)" class="form-select form-select-sm rounded-2">
                                                <option value="">-- Chọn nguyên liệu --</option>
                                                <option v-for="nl in listNguyenLieu" :key="nl.id" :value="nl.id">
                                                    {{ nl.ten_nguyen_lieu }} (Hiện còn: {{ nl.so_luong_ton }} {{ nl.don_vi_tinh }})
                                                </option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" v-model="item.so_luong" min="0.1" step="any" class="form-control form-control-sm rounded-2 text-center" placeholder="0">
                                        </td>
                                        <td>
                                            <input type="number" v-model="item.don_gia" min="0" step="500" class="form-control form-control-sm rounded-2 text-end" placeholder="0">
                                        </td>
                                        <td class="text-end fw-bold text-dark">
                                            {{ formatVND(item.so_luong * item.don_gia) }} đ
                                        </td>
                                        <td class="text-center">
                                            <button type="button" @click="xoaDongXuat(idx)" class="btn btn-sm btn-outline-danger border-0">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <td colspan="3" class="text-end fw-bold">TỔNG GIÁ TRỊ XUẤT:</td>
                                        <td class="text-end fw-bold text-danger fs-6">{{ formatVND(calcTongTienXuat) }} đ</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer border-0 p-3 pt-0">
                        <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" @click="submitTaoPhieuXuat" class="btn btn-danger rounded-3 fw-bold px-4" :disabled="submitting">
                            <span v-if="submitting" class="spinner-border spinner-border-sm me-1"></span>
                            <i v-else class="fa-solid fa-save me-1"></i>
                            Lưu Phiếu Xuất Kho
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL: XEM CHI TIẾT PHIẾU NHẬP / XUẤT -->
        <!-- ======================================================== -->
        <div class="modal fade" id="modalChiTiet" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content rounded-4 border-0 shadow" v-if="chiTietViewing">
                    <div class="modal-header bg-light border-0 rounded-top-4">
                        <h5 class="modal-title fw-bold text-dark">
                            Chi Tiết Phiếu: {{ chiTietViewing.title }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle">
                                <thead class="bg-light">
                                    <tr>
                                        <th>Nguyên Liệu</th>
                                        <th class="text-center">Số Lượng</th>
                                        <th class="text-end">Đơn Giá</th>
                                        <th class="text-end">Thành Tiền</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(ct, idx) in chiTietViewing.items" :key="idx">
                                        <td class="fw-semibold">{{ ct.ten_nguyen_lieu }}</td>
                                        <td class="text-center fw-bold">{{ ct.so_luong }} {{ ct.don_vi_tinh || '' }}</td>
                                        <td class="text-end">{{ formatVND(ct.don_gia) }} đ</td>
                                        <td class="text-end fw-bold">{{ formatVND(ct.thanh_tien) }} đ</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    name: 'NhapXuatKhoView',
    data() {
        return {
            activeTab: 'NHAP',
            loadingNhap: true,
            loadingXuat: true,
            submitting: false,
            listPhieuNhap: [],
            listPhieuXuat: [],
            listNhaCungCap: [],
            listNguyenLieu: [],
            filterNhap: { tu_ngay: '', den_ngay: '', id_nha_cung_cap: '', tinh_trang: '' },
            filterXuat: { tu_ngay: '', den_ngay: '', ly_do_xuat: '', tinh_trang: '' },
            formNhap: {
                id_nha_cung_cap: '',
                ghi_chu: '',
                chi_tiet: [],
            },
            formXuat: {
                ly_do_xuat: 'Hao hụt / Đổ vỡ khi pha chế',
                ghi_chu: '',
                chi_tiet: [],
            },
            chiTietViewing: null,
        };
    },
    computed: {
        calcTongTienNhap() {
            return this.formNhap.chi_tiet.reduce((sum, item) => sum + (Number(item.so_luong || 0) * Number(item.don_gia || 0)), 0);
        },
        calcTongTienXuat() {
            return this.formXuat.chi_tiet.reduce((sum, item) => sum + (Number(item.so_luong || 0) * Number(item.don_gia || 0)), 0);
        },
        tongGiaTriNhap() {
            return this.listPhieuNhap.filter(x => x.tinh_trang == 1).reduce((sum, item) => sum + Number(item.tong_tien || 0), 0);
        },
        tongGiaTriXuat() {
            return this.listPhieuXuat.filter(x => x.tinh_trang == 1).reduce((sum, item) => sum + Number(item.tong_tien_uoc_tinh || 0), 0);
        },
        countDaChotNhap() {
            return this.listPhieuNhap.filter(x => x.tinh_trang == 1).length;
        },
        countDaChotXuat() {
            return this.listPhieuXuat.filter(x => x.tinh_trang == 1).length;
        }
    },
    mounted() {
        this.loadNhaCungCap();
        this.loadNguyenLieu();
        this.loadDataPhieuNhap();
        this.loadDataPhieuXuat();
    },
    methods: {
        loadNhaCungCap() {
            const token = localStorage.getItem('xs');
            axios.get('http://127.0.0.1:8000/api/admin/nha-cung-cap/get-data', {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data && res.data.data) {
                    this.listNhaCungCap = res.data.data;
                }
            })
            .catch(err => console.error(err));
        },
        loadNguyenLieu() {
            const token = localStorage.getItem('xs');
            axios.get('http://127.0.0.1:8000/api/admin/nguyen-lieu/get-data', {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data && res.data.data) {
                    this.listNguyenLieu = res.data.data;
                }
            })
            .catch(err => console.error(err));
        },
        loadDataPhieuNhap() {
            this.loadingNhap = true;
            const token = localStorage.getItem('xs');
            axios.get('http://127.0.0.1:8000/api/admin/phieu-nhap-kho/get-data', {
                headers: { Authorization: `Bearer ${token}` },
                params: this.filterNhap
            })
            .then(res => {
                this.listPhieuNhap = res.data.data || [];
            })
            .catch(err => console.error(err))
            .finally(() => { this.loadingNhap = false; });
        },
        loadDataPhieuXuat() {
            this.loadingXuat = true;
            const token = localStorage.getItem('xs');
            axios.get('http://127.0.0.1:8000/api/admin/phieu-xuat-kho/get-data', {
                headers: { Authorization: `Bearer ${token}` },
                params: this.filterXuat
            })
            .then(res => {
                this.listPhieuXuat = res.data.data || [];
            })
            .catch(err => console.error(err))
            .finally(() => { this.loadingXuat = false; });
        },
        openModalTaoPhieuNhap() {
            this.formNhap = {
                id_nha_cung_cap: '',
                ghi_chu: '',
                chi_tiet: [{ id_nguyen_lieu: '', so_luong: 1, don_gia: 0 }]
            };
            const modalEl = document.getElementById('modalTaoPhieuNhap');
            if (modalEl && window.bootstrap) new window.bootstrap.Modal(modalEl).show();
        },
        themDongNhap() {
            this.formNhap.chi_tiet.push({ id_nguyen_lieu: '', so_luong: 1, don_gia: 0 });
        },
        xoaDongNhap(idx) {
            this.formNhap.chi_tiet.splice(idx, 1);
        },
        onChonNguyenLieuNhap(item) {
            const nl = this.listNguyenLieu.find(x => x.id == item.id_nguyen_lieu);
            if (nl && nl.gia_nhap) {
                item.don_gia = nl.gia_nhap;
            }
        },
        submitTaoPhieuNhap() {
            if (this.formNhap.chi_tiet.length === 0 || !this.formNhap.chi_tiet.some(x => x.id_nguyen_lieu)) {
                this.$toast?.error('Vui lòng thêm ít nhất 1 dòng nguyên liệu!');
                return;
            }
            this.submitting = true;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-nhap-kho/store', this.formNhap, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message || 'Tạo phiếu nhập thành công!');
                    const modalEl = document.getElementById('modalTaoPhieuNhap');
                    const modal = window.bootstrap?.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    this.loadDataPhieuNhap();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => {
                this.$toast?.error(err.response?.data?.message || 'Lỗi khi tạo phiếu nhập');
            })
            .finally(() => { this.submitting = false; });
        },
        chotPhieuNhap(pn) {
            if (!confirm(`Xác nhận chốt phiếu nhập #${pn.ma_phieu_nhap || pn.id}? Tồn kho sẽ được cộng ngay lập tức.`)) return;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-nhap-kho/chot-phieu', { id: pn.id }, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message);
                    this.loadDataPhieuNhap();
                    this.loadNguyenLieu();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi chốt phiếu nhập'));
        },
        huyChotPhieuNhap(pn) {
            if (!confirm(`Hủy chốt phiếu nhập #${pn.ma_phieu_nhap || pn.id}? Tồn kho sẽ bị trừ lại.`)) return;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-nhap-kho/huy-chot-phieu', { id: pn.id }, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message);
                    this.loadDataPhieuNhap();
                    this.loadNguyenLieu();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi hủy chốt phiếu nhập'));
        },
        xoaPhieuNhap(pn) {
            if (!confirm(`Xác nhận xóa phiếu nhập #${pn.ma_phieu_nhap || pn.id}?`)) return;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-nhap-kho/delete', { id: pn.id }, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message);
                    this.loadDataPhieuNhap();
                    this.loadNguyenLieu();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi xóa phiếu nhập'));
        },
        xemChiTietNhap(pn) {
            const token = localStorage.getItem('xs');
            axios.get(`http://127.0.0.1:8000/api/admin/chi-tiet-phieu-nhap/get-theo-phieu-nhap/${pn.id}`, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.chiTietViewing = {
                        title: pn.ma_phieu_nhap || ('PN-' + pn.id),
                        items: res.data.chi_tiet || []
                    };
                    const modalEl = document.getElementById('modalChiTiet');
                    if (modalEl && window.bootstrap) new window.bootstrap.Modal(modalEl).show();
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi tải chi tiết'));
        },

        // --- XUẤT KHO ---
        openModalTaoPhieuXuat() {
            this.formXuat = {
                ly_do_xuat: 'Hao hụt / Đổ vỡ khi pha chế',
                ghi_chu: '',
                chi_tiet: [{ id_nguyen_lieu: '', so_luong: 1, don_gia: 0 }]
            };
            const modalEl = document.getElementById('modalTaoPhieuXuat');
            if (modalEl && window.bootstrap) new window.bootstrap.Modal(modalEl).show();
        },
        themDongXuat() {
            this.formXuat.chi_tiet.push({ id_nguyen_lieu: '', so_luong: 1, don_gia: 0 });
        },
        xoaDongXuat(idx) {
            this.formXuat.chi_tiet.splice(idx, 1);
        },
        onChonNguyenLieuXuat(item) {
            const nl = this.listNguyenLieu.find(x => x.id == item.id_nguyen_lieu);
            if (nl && nl.gia_nhap) {
                item.don_gia = nl.gia_nhap;
            }
        },
        submitTaoPhieuXuat() {
            if (this.formXuat.chi_tiet.length === 0 || !this.formXuat.chi_tiet.some(x => x.id_nguyen_lieu)) {
                this.$toast?.error('Vui lòng thêm ít nhất 1 dòng nguyên liệu!');
                return;
            }
            this.submitting = true;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-xuat-kho/store', this.formXuat, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message || 'Tạo phiếu xuất thành công!');
                    const modalEl = document.getElementById('modalTaoPhieuXuat');
                    const modal = window.bootstrap?.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    this.loadDataPhieuXuat();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => {
                this.$toast?.error(err.response?.data?.message || 'Lỗi khi tạo phiếu xuất');
            })
            .finally(() => { this.submitting = false; });
        },
        chotPhieuXuat(px) {
            if (!confirm(`Xác nhận chốt phiếu xuất #${px.ma_phieu_xuat}? Tồn kho sẽ bị trừ ngay lập tức.`)) return;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-xuat-kho/chot-phieu', { id: px.id }, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message);
                    this.loadDataPhieuXuat();
                    this.loadNguyenLieu();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => {
                this.$toast?.error(err.response?.data?.message || 'Lỗi khi chốt phiếu xuất kho');
            });
        },
        huyChotPhieuXuat(px) {
            if (!confirm(`Hủy chốt phiếu xuất #${px.ma_phieu_xuat}? Tồn kho sẽ được hoàn lại.`)) return;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-xuat-kho/huy-chot-phieu', { id: px.id }, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message);
                    this.loadDataPhieuXuat();
                    this.loadNguyenLieu();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi hoàn lại kho'));
        },
        xoaPhieuXuat(px) {
            if (!confirm(`Xác nhận xóa phiếu xuất #${px.ma_phieu_xuat}?`)) return;
            const token = localStorage.getItem('xs');
            axios.post('http://127.0.0.1:8000/api/admin/phieu-xuat-kho/delete', { id: px.id }, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.$toast?.success(res.data.message);
                    this.loadDataPhieuXuat();
                    this.loadNguyenLieu();
                } else {
                    this.$toast?.error(res.data.message);
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi xóa phiếu xuất'));
        },
        xemChiTietXuat(px) {
            const token = localStorage.getItem('xs');
            axios.get(`http://127.0.0.1:8000/api/admin/phieu-xuat-kho/get-theo-phieu-xuat/${px.id}`, {
                headers: { Authorization: `Bearer ${token}` }
            })
            .then(res => {
                if (res.data.status) {
                    this.chiTietViewing = {
                        title: px.ma_phieu_xuat,
                        items: res.data.chi_tiet || []
                    };
                    const modalEl = document.getElementById('modalChiTiet');
                    if (modalEl && window.bootstrap) new window.bootstrap.Modal(modalEl).show();
                }
            })
            .catch(err => this.$toast?.error('Lỗi khi tải chi tiết'));
        },

        formatVND(num) {
            if (num === null || num === undefined) return '0';
            return Number(num).toLocaleString('vi-VN');
        },
        formatDateTime(dt) {
            if (!dt) return '---';
            const d = new Date(dt);
            return d.toLocaleString('vi-VN', {
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit'
            });
        }
    }
};
</script>

<style scoped>
.nhap-xuat-kho-container {
    background-color: #f8fafc;
    min-height: calc(100vh - 70px);
}
.custom-segmented-control {
    border-radius: 14px;
    background: #ffffff;
}
.custom-tab-btn {
    border: none;
    background: transparent;
    padding: 8px 18px;
    font-size: 13.5px;
    font-weight: 600;
    color: #64748b;
    border-radius: 10px;
    transition: all 0.2s ease;
    cursor: pointer;
}
.custom-tab-btn.active {
    background: #0f172a;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
}
.table-head-custom th {
    font-size: 11.5px;
    letter-spacing: 0.5px;
}
</style>

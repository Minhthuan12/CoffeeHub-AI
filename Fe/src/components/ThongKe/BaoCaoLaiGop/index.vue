<template>
  <div class="container-fluid">
    <div class="card border-0 border-top border-3 border-success shadow-sm mb-3">
      <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-bold text-success">
          <i class="fa-solid fa-sack-dollar me-2"></i>Báo Cáo Giá Vốn (COGS) &amp; Lãi Gộp (UC24)
        </h5>
        <div class="d-flex gap-2 align-items-center flex-wrap">
          <div class="input-group input-group-sm" style="width:auto;">
            <span class="input-group-text">Từ ngày</span>
            <input v-model="filter.tu_ngay" type="date" class="form-control" />
          </div>
          <div class="input-group input-group-sm" style="width:auto;">
            <span class="input-group-text">Đến ngày</span>
            <input v-model="filter.den_ngay" type="date" class="form-control" />
          </div>
          <button @click="loadData()" class="btn btn-success btn-sm fw-bold">
            <i class="fa-solid fa-filter me-1"></i>Thống kê
          </button>
        </div>
      </div>

      <div class="card-body">
        <div v-if="errorMsg" class="alert alert-danger">{{ errorMsg }}</div>

        <div v-if="summary" class="row g-3 mb-3">
          <div class="col-md-3 col-6">
            <div class="p-3 rounded-3 border bg-light">
              <div class="small text-muted">Doanh thu đã tính giá vốn</div>
              <div class="fs-5 fw-bold text-primary">{{ formatVND(summary.doanh_thu_co_gia_von) }}đ</div>
            </div>
          </div>
          <div class="col-md-3 col-6">
            <div class="p-3 rounded-3 border bg-light">
              <div class="small text-muted">Tổng giá vốn (COGS)</div>
              <div class="fs-5 fw-bold text-danger">
                {{ summary.tong_gia_von !== null ? formatVND(summary.tong_gia_von) + 'đ' : 'Chưa có giá vốn' }}
              </div>
            </div>
          </div>
          <div class="col-md-3 col-6">
            <div class="p-3 rounded-3 border bg-light">
              <div class="small text-muted">Lãi gộp (Doanh thu - COGS)</div>
              <div class="fs-5 fw-bold text-success">
                {{ summary.lai_gop !== null ? formatVND(summary.lai_gop) + 'đ' : 'Chưa có giá vốn' }}
                <small v-if="summary.bien_lai_gop !== null" class="text-muted">({{ summary.bien_lai_gop }}%)</small>
              </div>
            </div>
          </div>
          <div class="col-md-3 col-6">
            <div class="p-3 rounded-3 border bg-light">
              <div class="small text-muted">Dòng chưa có giá vốn (dữ liệu cũ)</div>
              <div class="fs-5 fw-bold text-warning">{{ summary.so_dong_chua_co_gia_von }} dòng</div>
              <div class="small text-muted">{{ formatVND(summary.doanh_thu_chua_co_gia_von) }}đ</div>
            </div>
          </div>
        </div>

        <div v-if="summary && summary.so_dong_chua_co_gia_von > 0" class="alert alert-warning small py-2 mb-3">
          <i class="fa-solid fa-triangle-exclamation me-1"></i>
          {{ summary.ghi_chu }}. Các dòng này được tách riêng, không tự suy diễn chi phí.
        </div>

        <div class="row g-3">
          <div class="col-lg-5">
            <h6 class="fw-bold mb-2">Theo ngày</h6>
            <div class="table-responsive">
              <table class="table table-bordered table-sm align-middle">
                <thead class="table-light text-center">
                  <tr>
                    <th>Ngày</th>
                    <th>Doanh thu</th>
                    <th>Giá vốn</th>
                    <th>Lãi gộp</th>
                    <th>Ghi chú</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="d in byDay" :key="d.ngay">
                    <td class="text-center">{{ d.ngay }}</td>
                    <td class="text-end">{{ formatVND(d.doanh_thu) }}đ</td>
                    <td class="text-end text-danger">{{ d.tong_gia_von !== null ? formatVND(d.tong_gia_von) + 'đ' : 'Chưa có giá vốn' }}</td>
                    <td class="text-end fw-bold text-success">{{ d.lai_gop !== null ? formatVND(d.lai_gop) + 'đ' : '-' }}</td>
                    <td class="small text-muted">{{ d.ghi_chu }}</td>
                  </tr>
                  <tr v-if="byDay.length === 0">
                    <td colspan="5" class="text-center text-muted py-3">Chưa có dữ liệu trong khoảng ngày này.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="col-lg-7">
            <h6 class="fw-bold mb-2">Theo sản phẩm</h6>
            <div class="table-responsive">
              <table class="table table-bordered table-sm align-middle">
                <thead class="table-light text-center">
                  <tr>
                    <th>Sản phẩm</th>
                    <th>SL</th>
                    <th>Doanh thu</th>
                    <th>Giá vốn</th>
                    <th>Lãi gộp</th>
                    <th>Trạng thái</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="p in byProduct" :key="p.id_san_pham">
                    <td class="fw-semibold">{{ p.ten_san_pham }}</td>
                    <td class="text-center">{{ p.tong_so_luong }}</td>
                    <td class="text-end">{{ formatVND(p.doanh_thu) }}đ</td>
                    <td class="text-end text-danger">{{ p.tong_gia_von !== null ? formatVND(p.tong_gia_von) + 'đ' : 'Chưa có giá vốn' }}</td>
                    <td class="text-end fw-bold text-success">{{ p.lai_gop !== null ? formatVND(p.lai_gop) + 'đ' : '-' }}</td>
                    <td class="small">{{ p.trang_thai_gia_von }}</td>
                  </tr>
                  <tr v-if="byProduct.length === 0">
                    <td colspan="6" class="text-center text-muted py-3">Chưa có dữ liệu sản phẩm.</td>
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
  name: 'BaoCaoLaiGopView',
  data() {
    return {
      filter: { tu_ngay: '', den_ngay: '' },
      summary: null,
      byDay: [],
      byProduct: [],
      errorMsg: '',
    };
  },
  mounted() {
    this.loadData();
  },
  methods: {
    formatVND(v) {
      return Number(v || 0).toLocaleString('vi-VN');
    },
    loadData() {
      this.errorMsg = '';
      axios.get('http://127.0.0.1:8000/api/admin/thong-ke/bao-cao-lai-gop', {
        params: this.filter,
        headers: { Authorization: `Bearer ${localStorage.getItem('xs')}` },
      }).then(res => {
        if (res.data?.status === 1) {
          this.summary = res.data.summary;
          this.byDay = res.data.by_day || [];
          this.byProduct = res.data.by_product || [];
        } else {
          this.errorMsg = res.data?.message || 'Bạn không có quyền xem báo cáo lãi gộp!';
        }
      }).catch(err => {
        this.errorMsg = err.response?.data?.message || 'Không thể tải báo cáo lãi gộp!';
      });
    },
  },
};
</script>

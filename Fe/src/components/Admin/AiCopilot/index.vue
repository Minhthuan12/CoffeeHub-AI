<template>
  <div class="container-fluid py-2">
    <div class="card border-0 shadow-sm mb-3" style="border-radius: 14px;">
      <div class="card-body py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
          <div>
            <h5 class="mb-1 fw-bold" style="color: #3d1f00;">
              <i class="fa-solid fa-robot me-2 text-warning"></i>AI Copilot Quản Lý (UC36)
            </h5>
            <p class="text-muted mb-0" style="font-size: 13px;">
              Phân tích số liệu vận hành tổng hợp (chỉ đọc, ẩn danh thông tin cá nhân).
            </p>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group btn-group-sm" role="group">
              <button type="button" class="btn btn-outline-secondary" @click="setPreset(0)">Hôm nay</button>
              <button type="button" class="btn btn-outline-secondary" @click="setPreset(6)">7 ngày</button>
              <button type="button" class="btn btn-outline-secondary" @click="setPreset(29)">30 ngày</button>
            </div>
            <input type="date" v-model="tuNgay" class="form-control form-control-sm" style="width: 145px;">
            <span class="text-muted">→</span>
            <input type="date" v-model="denNgay" class="form-control form-control-sm" style="width: 145px;">
          </div>
        </div>

        <div v-if="lastRange.tu_ngay" class="mt-3 pt-2 border-top d-flex flex-wrap align-items-center gap-2" style="font-size: 12.5px;">
          <span class="badge bg-light text-dark border px-2 py-1">
            <i class="fa-regular fa-calendar me-1"></i>
            Dựa trên số liệu từ <b>{{ lastRange.tu_ngay }}</b> đến <b>{{ lastRange.den_ngay }}</b>
          </span>
          <span v-if="lastSummary" class="badge bg-success-subtle text-success border px-2 py-1">
            Doanh thu: {{ formatMoney(lastSummary.doanh_thu) }}đ ({{ lastSummary.so_don_da_thanh_toan }} đơn)
          </span>
          <span v-if="lastSummary" class="badge bg-primary-subtle text-primary border px-2 py-1">
            Lãi gộp: {{ formatMoney(lastSummary.lai_gop) }}đ ({{ lastSummary.bien_lai_gop_pct }}%)
          </span>
          <span v-if="lastSummary && lastSummary.so_nl_ton_thap > 0" class="badge bg-danger-subtle text-danger border px-2 py-1">
            NL tồn thấp: {{ lastSummary.so_nl_ton_thap }}
          </span>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm" style="border-radius: 14px;">
      <div class="card-body d-flex flex-column" style="height: 64vh; min-height: 440px;">
        <!-- Gợi ý nhanh -->
        <div class="mb-3 d-flex flex-wrap gap-2">
          <button
            v-for="(q, idx) in quickPrompts"
            :key="idx"
            type="button"
            class="btn btn-sm rounded-pill px-3"
            style="background: #fdf6ec; color: #6F4E37; border: 1px solid #ead8c3; font-size: 12.5px;"
            :disabled="loading"
            @click="askQuick(q)"
          >
            <i class="fa-solid fa-sparkles me-1"></i>{{ q }}
          </button>
        </div>

        <!-- Khung hội thoại -->
        <div ref="chatBox" class="flex-grow-1 overflow-auto pe-2 mb-3" style="background: #faf7f3; border-radius: 12px; padding: 14px;">
          <div v-if="messages.length === 0" class="text-center text-muted my-5">
            <i class="fa-solid fa-comments fa-2x mb-2" style="color: #c29b75;"></i>
            <p class="mb-0" style="font-size: 14px;">
              Chọn một câu hỏi gợi ý ở trên hoặc nhập câu hỏi của bạn về doanh thu, lãi gộp, tồn kho, kiểm kê...
            </p>
          </div>

          <div
            v-for="(m, idx) in messages"
            :key="idx"
            class="d-flex mb-3"
            :class="m.role === 'user' ? 'justify-content-end' : 'justify-content-start'"
          >
            <div
              class="p-3 shadow-sm"
              style="max-width: 82%; border-radius: 12px; white-space: pre-wrap; font-size: 13.5px; line-height: 1.5;"
              :style="m.role === 'user'
                ? 'background: #6F4E37; color: #fff;'
                : 'background: #fff; color: #2b1808; border: 1px solid #eee1d3;'"
            >
              <div v-if="m.role === 'assistant'" class="d-flex align-items-center gap-2 mb-2" style="font-size: 11.5px;">
                <span class="fw-bold text-uppercase" style="color: #6F4E37;">CoffeeHub Copilot</span>
                <span
                  v-if="m.source === 'gemini'"
                  class="badge bg-success-subtle text-success border"
                >Gemini AI</span>
                <span
                  v-else
                  class="badge bg-warning-subtle text-warning-emphasis border"
                  :title="m.fallback_reason || ''"
                >Fallback tổng hợp DB</span>
                <span v-if="m.tu_ngay" class="text-muted">({{ m.tu_ngay }} → {{ m.den_ngay }})</span>
              </div>
              <div>{{ m.content }}</div>
            </div>
          </div>

          <div v-if="loading" class="text-muted" style="font-size: 13px;">
            <i class="fa-solid fa-spinner fa-spin me-1"></i>Đang tổng hợp số liệu và phân tích...
          </div>
        </div>

        <!-- Ô nhập câu hỏi -->
        <form @submit.prevent="sendQuestion" class="d-flex gap-2 align-items-center">
          <div class="flex-grow-1 position-relative">
            <input
              v-model="question"
              type="text"
              maxlength="500"
              class="form-control"
              placeholder="Hỏi về doanh thu, lãi gộp, nguyên liệu sắp hết, hao hụt kiểm kê..."
              :disabled="loading"
            >
          </div>
          <small class="text-muted text-nowrap">{{ question.length }}/500</small>
          <button type="submit" class="btn px-4 text-white" style="background: #6F4E37;" :disabled="loading || !question.trim()">
            <i class="fa-solid fa-paper-plane me-1"></i>Gửi
          </button>
        </form>
      </div>
    </div>
  </div>
</template>

<script>
import axios from 'axios';

export default {
  name: 'AiCopilotAdmin',
  data() {
    const today = new Date();
    const weekAgo = new Date(today);
    weekAgo.setDate(today.getDate() - 6);

    return {
      tuNgay: weekAgo.toISOString().slice(0, 10),
      denNgay: today.toISOString().slice(0, 10),
      question: '',
      loading: false,
      messages: [],
      lastRange: { tu_ngay: '', den_ngay: '' },
      lastSummary: null,
      quickPrompts: [
        'Tóm tắt doanh thu và lãi gộp giai đoạn này?',
        'Món nào đang bán chạy nhất và món nào bán chậm?',
        'Nguyên liệu nào sắp hết hoặc cần nhập thêm 3 ngày tới?',
        'Tình hình hao hụt kiểm kê 30 ngày qua ra sao?',
      ],
    };
  },
  methods: {
    setPreset(daysBack) {
      const end = new Date();
      const start = new Date(end);
      start.setDate(end.getDate() - daysBack);
      this.denNgay = end.toISOString().slice(0, 10);
      this.tuNgay = start.toISOString().slice(0, 10);
    },
    formatMoney(val) {
      return Number(val || 0).toLocaleString('vi-VN');
    },
    askQuick(q) {
      this.question = q;
      this.sendQuestion();
    },
    async sendQuestion() {
      const q = this.question.trim();
      if (!q || this.loading) return;

      const historyPayload = this.messages.slice(-6).map((m) => ({
        role: m.role,
        content: m.content,
      }));

      this.messages.push({ role: 'user', content: q });
      this.question = '';
      this.loading = true;
      this.$nextTick(() => this.scrollToBottom());

      try {
        const res = await axios.post(
          'http://127.0.0.1:8000/api/admin/ai/copilot/chat',
          {
            question: q,
            history: historyPayload,
            tu_ngay: this.tuNgay || null,
            den_ngay: this.denNgay || null,
          },
          {
            headers: { Authorization: `Bearer ${localStorage.getItem('xs')}` },
          }
        );

        const d = res.data || {};
        this.lastRange = { tu_ngay: d.tu_ngay || '', den_ngay: d.den_ngay || '' };
        this.lastSummary = d.context_summary || null;

        this.messages.push({
          role: 'assistant',
          content: d.reply || 'Không có phản hồi.',
          source: d.source || 'fallback',
          fallback_reason: d.fallback_reason || null,
          tu_ngay: d.tu_ngay || '',
          den_ngay: d.den_ngay || '',
        });
      } catch (err) {
        const status = err.response?.status;
        const msg =
          err.response?.data?.message ||
          (status === 429
            ? 'Bạn đã gửi quá 10 yêu cầu/phút. Vui lòng thử lại sau!'
            : 'Không thể kết nối AI Copilot.');
        if (this.$toast?.error) {
          this.$toast.error(msg);
        }
        this.messages.push({
          role: 'assistant',
          content: `⚠️ ${msg}`,
          source: 'fallback',
        });
      } finally {
        this.loading = false;
        this.$nextTick(() => this.scrollToBottom());
      }
    },
    scrollToBottom() {
      const el = this.$refs.chatBox;
      if (el) {
        el.scrollTop = el.scrollHeight;
      }
    },
  },
};
</script>

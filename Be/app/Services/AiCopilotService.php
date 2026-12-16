<?php

namespace App\Services;

use App\Models\ChiTietHoaDon;
use App\Models\HoaDon;
use App\Models\NguyenLieu;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AiCopilotService
{
    protected GeminiClient $geminiClient;
    protected AiBaristaService $baristaService;

    public function __construct(?GeminiClient $geminiClient = null, ?AiBaristaService $baristaService = null)
    {
        $this->geminiClient   = $geminiClient ?? new GeminiClient();
        $this->baristaService = $baristaService ?? new AiBaristaService($this->geminiClient);
    }

    /**
     * Phân tích số liệu vận hành tổng hợp (chỉ đọc, ẩn danh PII) và trả lời câu hỏi quản lý.
     */
    public function answerQuestion(string $question, array $history = [], ?string $tuNgay = null, ?string $denNgay = null): array
    {
        $denDate = $denNgay ? Carbon::parse($denNgay)->endOfDay() : Carbon::now()->endOfDay();
        $tuDate  = $tuNgay ? Carbon::parse($tuNgay)->startOfDay() : $denDate->copy()->subDays(6)->startOfDay();
        if ($tuDate->gt($denDate)) {
            [$tuDate, $denDate] = [$denDate->copy()->startOfDay(), $tuDate->copy()->endOfDay()];
        }

        $tuStr  = $tuDate->format('Y-m-d');
        $denStr = $denDate->format('Y-m-d');

        $metrics     = $this->collectAggregatedMetrics($tuDate, $denDate);
        $contextText = $this->formatContextPrompt($metrics, $tuStr, $denStr);
        $historyText = $this->formatHistory($history);

        $systemInstruction = implode("\n", [
            'Bạn là AI Copilot hỗ trợ quản lý vận hành quán CoffeeHub (CHỈ ĐỌC, KHÔNG thực hiện hành động ghi).',
            'QUY TẮC BẮT BUỘC:',
            '1. Chỉ phân tích dựa trên SỐ LIỆU TỔNG HỢP được cung cấp bên dưới. Không tự bịa số liệu.',
            '2. Không bao gồm hay suy đoán thông tin cá nhân khách hàng/nhân viên.',
            '3. Trả lời bằng tiếng Việt ngắn gọn, rõ ràng, có gạch đầu dòng và con số cụ thể.',
            '',
            $contextText,
        ]);

        $prompt = $systemInstruction;
        if ($historyText !== '') {
            $prompt .= "\n\nLỊCH SỬ HỘI THOẠI GẦN ĐÂY:\n" . $historyText;
        }
        $prompt .= "\n\nCÂU HỎI QUẢN LÝ: " . trim($question);

        $gem = $this->geminiClient->generateText($prompt, [
            'timeout'           => 20,
            'temperature'       => 0.4,
            'max_output_tokens' => 1000,
        ]);

        if ($gem['ok']) {
            return [
                'reply'           => $gem['text'],
                'source'          => 'gemini',
                'fallback_reason' => null,
                'tu_ngay'         => $tuStr,
                'den_ngay'        => $denStr,
                'context_summary' => $metrics['summary'],
            ];
        }

        Log::warning('AI Copilot fallback to aggregated heuristic summary', [
            'reason'   => $gem['reason'],
            'model'    => $gem['model'],
            'tu_ngay'  => $tuStr,
            'den_ngay' => $denStr,
        ]);

        return [
            'reply'           => $this->buildFallbackReply($question, $metrics, $tuStr, $denStr),
            'source'          => 'fallback',
            'fallback_reason' => $gem['reason'],
            'tu_ngay'         => $tuStr,
            'den_ngay'        => $denStr,
            'context_summary' => $metrics['summary'],
        ];
    }

    /**
     * Thu thập số liệu tổng hợp (không chứa tên/SĐT/email khách hoặc nhân viên).
     */
    protected function collectAggregatedMetrics(Carbon $tuDate, Carbon $denDate): array
    {
        // 1. Doanh thu & hóa đơn (không lấy trường định danh cá nhân)
        $paidStats = HoaDon::where('tinh_trang', HoaDon::TRANG_THAI_DA_THANH_TOAN)
            ->whereBetween('created_at', [$tuDate, $denDate])
            ->selectRaw('COUNT(*) as so_don, COALESCE(SUM(tong_tien), 0) as tong_doanh_thu')
            ->first();

        $soDonPaid = (int) ($paidStats->so_don ?? 0);
        $doanhThu  = (float) ($paidStats->tong_doanh_thu ?? 0);
        $avgOrder  = $soDonPaid > 0 ? round($doanhThu / $soDonPaid, 0) : 0.0;

        $soDonMo = HoaDon::where('tinh_trang', HoaDon::TRANG_THAI_CHUA_THANH_TOAN)
            ->whereBetween('created_at', [$tuDate, $denDate])
            ->count();

        $soDonHuy = HoaDon::where('tinh_trang', HoaDon::TRANG_THAI_DA_HUY)
            ->whereBetween('created_at', [$tuDate, $denDate])
            ->count();

        $huyMonStats = DB::table('yeu_cau_huy_mons')
            ->where('trang_thai', 1)
            ->whereBetween('duyet_luc', [$tuDate, $denDate])
            ->selectRaw('COUNT(*) as so_luot, COALESCE(SUM(so_tien_hoan), 0) as tong_hoan')
            ->first();

        // 2. Giá vốn (COGS) & lãi gộp (bỏ qua dòng chi tiết đã hủy tinh_trang = 3)
        $cogsRow = DB::table('chi_tiet_hoa_dons')
            ->join('hoa_dons', 'chi_tiet_hoa_dons.id_hoa_don', '=', 'hoa_dons.id')
            ->where('hoa_dons.tinh_trang', HoaDon::TRANG_THAI_DA_THANH_TOAN)
            ->where('chi_tiet_hoa_dons.tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
            ->whereBetween('hoa_dons.created_at', [$tuDate, $denDate])
            ->selectRaw('
                COALESCE(SUM(chi_tiet_hoa_dons.so_luong * chi_tiet_hoa_dons.don_gia), 0) as doanh_thu_mon,
                COALESCE(SUM(CASE WHEN chi_tiet_hoa_dons.gia_von IS NOT NULL THEN chi_tiet_hoa_dons.so_luong * chi_tiet_hoa_dons.don_gia ELSE 0 END), 0) as doanh_thu_co_gia_von,
                COALESCE(SUM(COALESCE(chi_tiet_hoa_dons.gia_von, 0)), 0) as tong_gia_von,
                SUM(CASE WHEN chi_tiet_hoa_dons.gia_von IS NULL THEN 1 ELSE 0 END) as dong_chua_co_gia_von
            ')
            ->first();

        $doanhThuCoCogs = (float) ($cogsRow->doanh_thu_co_gia_von ?? 0);
        $tongGiaVon     = (float) ($cogsRow->tong_gia_von ?? 0);
        $laiGop         = round($doanhThuCoCogs - $tongGiaVon, 0);
        $bienLaiGop     = $doanhThuCoCogs > 0 ? round(($laiGop / $doanhThuCoCogs) * 100, 1) : 0.0;

        // 3. Top 5 bán chạy & Top 5 bán chậm
        $productSalesBase = DB::table('chi_tiet_hoa_dons')
            ->join('hoa_dons', 'chi_tiet_hoa_dons.id_hoa_don', '=', 'hoa_dons.id')
            ->join('san_phams', 'chi_tiet_hoa_dons.id_san_pham', '=', 'san_phams.id')
            ->where('hoa_dons.tinh_trang', HoaDon::TRANG_THAI_DA_THANH_TOAN)
            ->where('chi_tiet_hoa_dons.tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
            ->whereBetween('hoa_dons.created_at', [$tuDate, $denDate])
            ->selectRaw('san_phams.ten_san_pham, SUM(chi_tiet_hoa_dons.so_luong) as so_ly, SUM(chi_tiet_hoa_dons.so_luong * chi_tiet_hoa_dons.don_gia) as doanh_thu')
            ->groupBy('san_phams.id', 'san_phams.ten_san_pham');

        $topSelling    = (clone $productSalesBase)->orderByDesc('so_ly')->limit(5)->get();
        $bottomSelling = (clone $productSalesBase)->orderBy('so_ly', 'asc')->limit(5)->get();

        // 4. Tồn kho thấp (so_luong_ton <= muc_canh_bao)
        $lowStock = NguyenLieu::where('tinh_trang', 1)
            ->whereColumn('so_luong_ton', '<=', 'muc_canh_bao')
            ->orderByRaw('(so_luong_ton - muc_canh_bao) asc')
            ->select('ten_nguyen_lieu', 'don_vi_tinh', 'so_luong_ton', 'muc_canh_bao')
            ->limit(10)
            ->get();

        // 5. Dự báo tiêu thụ 3 ngày tới (chỉ lấy các nguyên liệu có nguy cơ thiếu, không đưa SĐT NCC)
        $forecast = $this->baristaService->getInventoryForecast();
        $forecastRisks = collect($forecast['details'] ?? [])
            ->filter(fn ($r) => !empty($r['nguy_co_thieu_hang']))
            ->sortBy('ton_du_kien_sau_3ngay')
            ->take(8)
            ->map(fn ($r) => [
                'ten'          => $r['ten_nguyen_lieu'],
                'don_vi'       => $r['don_vi_tinh'],
                'ton_hien_tai' => $r['ton_hien_tai'],
                'du_bao_3ngay' => $r['du_bao_tieu_thu_3ngay'],
                'can_nhap'     => $r['so_luong_can_nhap'],
            ])
            ->values()
            ->all();

        // 6. Hao hụt kiểm kê gần nhất (tinh_trang = 2 đã điều chỉnh)
        $kiemKeHaoHut = DB::table('chi_tiet_kiem_kes')
            ->join('kiem_kes', 'chi_tiet_kiem_kes.id_kiem_ke', '=', 'kiem_kes.id')
            ->join('nguyen_lieus', 'chi_tiet_kiem_kes.id_nguyen_lieu', '=', 'nguyen_lieus.id')
            ->where('kiem_kes.tinh_trang', 2)
            ->where('chi_tiet_kiem_kes.chenh_lech', '<', 0)
            ->where('kiem_kes.thoi_diem_duyet', '>=', $denDate->copy()->subDays(30)->startOfDay())
            ->selectRaw('nguyen_lieus.ten_nguyen_lieu, nguyen_lieus.don_vi_tinh, SUM(chi_tiet_kiem_kes.chenh_lech) as tong_lech, SUM(chi_tiet_kiem_kes.gia_tri_chenh_lech) as tong_gia_tri')
            ->groupBy('nguyen_lieus.id', 'nguyen_lieus.ten_nguyen_lieu', 'nguyen_lieus.don_vi_tinh')
            ->orderBy('tong_gia_tri', 'asc')
            ->limit(5)
            ->get();

        $tongHaoHutGiaTri = (float) DB::table('chi_tiet_kiem_kes')
            ->join('kiem_kes', 'chi_tiet_kiem_kes.id_kiem_ke', '=', 'kiem_kes.id')
            ->where('kiem_kes.tinh_trang', 2)
            ->where('chi_tiet_kiem_kes.chenh_lech', '<', 0)
            ->where('kiem_kes.thoi_diem_duyet', '>=', $denDate->copy()->subDays(30)->startOfDay())
            ->sum('chi_tiet_kiem_kes.gia_tri_chenh_lech');

        return [
            'summary' => [
                'so_don_da_thanh_toan' => $soDonPaid,
                'doanh_thu'            => $doanhThu,
                'gia_tri_don_tb'       => $avgOrder,
                'don_chua_thanh_toan'  => $soDonMo,
                'don_da_huy'           => $soDonHuy,
                'so_luot_huy_mon'      => (int) ($huyMonStats->so_luot ?? 0),
                'tong_tien_hoan_huy'   => (float) ($huyMonStats->tong_hoan ?? 0),
                'tong_gia_von'         => $tongGiaVon,
                'lai_gop'              => $laiGop,
                'bien_lai_gop_pct'     => $bienLaiGop,
                'dong_chua_co_gia_von' => (int) ($cogsRow->dong_chua_co_gia_von ?? 0),
                'so_nl_ton_thap'       => $lowStock->count(),
                'so_nl_can_nhap_3ngay' => (int) ($forecast['deficit_alerts'] ?? 0),
                'tong_hao_hut_kiem_ke' => abs($tongHaoHutGiaTri),
            ],
            'top_selling'    => $topSelling,
            'bottom_selling' => $bottomSelling,
            'low_stock'      => $lowStock,
            'forecast_risks' => $forecastRisks,
            'kiem_ke_losses' => $kiemKeHaoHut,
        ];
    }

    protected function formatContextPrompt(array $metrics, string $tuStr, string $denStr): string
    {
        $s = $metrics['summary'];
        $lines = [
            "SỐ LIỆU TỔNG HỢP TỪ {$tuStr} ĐẾN {$denStr}:",
            sprintf(
                "- Doanh thu đã thanh toán: %s đ (%d đơn; TB %s đ/đơn; chưa TT: %d; hủy đơn: %d; hủy món sau bếp: %d lượt / hoàn %s đ).",
                number_format($s['doanh_thu'], 0, ',', '.'),
                $s['so_don_da_thanh_toan'],
                number_format($s['gia_tri_don_tb'], 0, ',', '.'),
                $s['don_chua_thanh_toan'],
                $s['don_da_huy'],
                $s['so_luot_huy_mon'],
                number_format($s['tong_tien_hoan_huy'], 0, ',', '.')
            ),
            sprintf(
                "- Giá vốn & lãi gộp (chỉ tính dòng đã ghi gia_von): Giá vốn %s đ | Lãi gộp %s đ (%s%%) | Dòng chưa có giá vốn: %d.",
                number_format($s['tong_gia_von'], 0, ',', '.'),
                number_format($s['lai_gop'], 0, ',', '.'),
                $s['bien_lai_gop_pct'],
                $s['dong_chua_co_gia_von']
            ),
        ];

        if ($metrics['top_selling']->isNotEmpty()) {
            $lines[] = '- Top bán chạy: ' . $metrics['top_selling']
                ->map(fn ($p) => "{$p->ten_san_pham} ({$p->so_ly} ly, " . number_format($p->doanh_thu, 0, ',', '.') . 'đ)')
                ->implode('; ');
        }

        if ($metrics['bottom_selling']->isNotEmpty()) {
            $lines[] = '- Bán chậm trong kỳ: ' . $metrics['bottom_selling']
                ->map(fn ($p) => "{$p->ten_san_pham} ({$p->so_ly} ly)")
                ->implode('; ');
        }

        if ($metrics['low_stock']->isNotEmpty()) {
            $lines[] = '- Nguyên liệu tồn thấp (<= mức cảnh báo): ' . $metrics['low_stock']
                ->map(fn ($m) => "{$m->ten_nguyen_lieu}: {$m->so_luong_ton}/{$m->muc_canh_bao} {$m->don_vi_tinh}")
                ->implode('; ');
        } else {
            $lines[] = '- Nguyên liệu tồn thấp: Không có nguyên liệu dưới mức cảnh báo.';
        }

        if (!empty($metrics['forecast_risks'])) {
            $lines[] = '- Dự báo thiếu trong 3 ngày tới: ' . collect($metrics['forecast_risks'])
                ->map(fn ($r) => "{$r['ten']} (còn {$r['ton_hien_tai']} {$r['don_vi']}, dự báo dùng {$r['du_bao_3ngay']}, gợi ý nhập {$r['can_nhap']})")
                ->implode('; ');
        }

        if ($metrics['kiem_ke_losses']->isNotEmpty()) {
            $lines[] = '- Hao hụt kiểm kê 30 ngày qua (tổng giá trị ' . number_format($s['tong_hao_hut_kiem_ke'], 0, ',', '.') . 'đ): ' . $metrics['kiem_ke_losses']
                ->map(fn ($k) => "{$k->ten_nguyen_lieu} ({$k->tong_lech} {$k->don_vi_tinh})")
                ->implode('; ');
        }

        $joined = implode("\n", $lines);
        if (mb_strlen($joined, 'UTF-8') > 5000) {
            return mb_substr($joined, 0, 5000, 'UTF-8') . "\n...";
        }
        return $joined;
    }

    protected function formatHistory(array $history): string
    {
        $turns = array_slice($history, -6);
        $lines = [];
        foreach ($turns as $turn) {
            $role    = strtolower((string) ($turn['role'] ?? 'user')) === 'user' ? 'Quản lý' : 'Copilot';
            $content = mb_substr(trim((string) ($turn['content'] ?? '')), 0, 400, 'UTF-8');
            if ($content !== '') {
                $lines[] = "{$role}: {$content}";
            }
        }
        return implode("\n", $lines);
    }

    protected function buildFallbackReply(string $question, array $metrics, string $tuStr, string $denStr): string
    {
        $s = $metrics['summary'];
        $q = mb_strtolower(trim($question), 'UTF-8');

        $askRevenue  = (bool) preg_match('/(doanh thu|doanh số|đơn hàng|hóa đơn|tổng kết|tóm tắt|tổng quan)/u', $q);
        $askProfit   = (bool) preg_match('/(lãi gộp|lợi nhuận|giá vốn|cogs|biên lãi|lãi)/u', $q);
        $askProducts = (bool) preg_match('/(bán chạy|bán chậm|top món|món nào|sản phẩm|thực đơn|đồ uống|menu)/u', $q);
        $askStock    = (bool) preg_match('/(tồn kho|nguyên liệu|sắp hết|cần nhập|nhập thêm|dự báo|thiếu|kho)/u', $q);
        $askLoss     = (bool) preg_match('/(kiểm kê|hao hụt|thất thoát|chênh lệch|hủy món|hoàn tiền)/u', $q);

        // Không nhận ra ý định cụ thể (câu hỏi tự do / chào hỏi / ngoài từ khóa) -> vẫn giữ ngữ cảnh câu hỏi và tóm tắt nhanh
        $matchedAny = $askRevenue || $askProfit || $askProducts || $askStock || $askLoss;
        if (!$matchedAny) {
            return implode("\n", [
                "🤖 **Trả lời câu hỏi:** \"{$question}\" *(chế độ dự phòng nội bộ — chưa cấu hình GEMINI_API_KEY)*",
                sprintf(
                    "• Giai đoạn **%s → %s** ghi nhận **%s đ** doanh thu (%d đơn đã thanh toán), lãi gộp **%s đ** (%s%%), **%d** nguyên liệu tồn thấp.",
                    $tuStr,
                    $denStr,
                    number_format($s['doanh_thu'], 0, ',', '.'),
                    $s['so_don_da_thanh_toan'],
                    number_format($s['lai_gop'], 0, ',', '.'),
                    $s['bien_lai_gop_pct'],
                    $s['so_nl_ton_thap']
                ),
                '• Bạn có thể hỏi cụ thể hơn về: **doanh thu**, **lãi gộp / giá vốn**, **món bán chạy / bán chậm**, **tồn kho & dự báo nhập hàng**, hoặc **hao hụt kiểm kê / hủy món** để xem bảng chi tiết từng mục.',
            ]);
        }

        $parts = ["📊 **Số liệu kỳ {$tuStr} → {$denStr}** *(chế độ dự phòng nội bộ)*:"];

        if ($askRevenue) {
            $parts[] = sprintf(
                "• **Doanh thu & Đơn hàng**: **%s đ** từ **%d** đơn đã thanh toán (trung bình **%s đ/đơn**; đang mở: %d đơn, đã hủy: %d đơn).",
                number_format($s['doanh_thu'], 0, ',', '.'),
                $s['so_don_da_thanh_toan'],
                number_format($s['gia_tri_don_tb'], 0, ',', '.'),
                $s['don_chua_thanh_toan'],
                $s['don_da_huy']
            );
        }

        if ($askProfit) {
            $parts[] = sprintf(
                "• **Giá vốn & Lãi gộp (COGS)**: Lãi gộp **%s đ** (biên lợi nhuận **%s%%** | tổng giá vốn **%s đ**%s).",
                number_format($s['lai_gop'], 0, ',', '.'),
                $s['bien_lai_gop_pct'],
                number_format($s['tong_gia_von'], 0, ',', '.'),
                $s['dong_chua_co_gia_von'] > 0 ? "; lưu ý còn {$s['dong_chua_co_gia_von']} dòng cũ chưa có snapshot giá vốn" : ''
            );
        }

        if ($askProducts) {
            if ($metrics['top_selling']->isNotEmpty()) {
                $topStr = $metrics['top_selling']->take(5)->map(fn ($p) => "{$p->ten_san_pham} ({$p->so_ly} ly - " . number_format($p->doanh_thu, 0, ',', '.') . 'đ)')->implode('; ');
                $parts[] = "• **Top bán chạy**: {$topStr}.";
            } else {
                $parts[] = "• **Top bán chạy**: Chưa có đơn đã thanh toán trong khoảng ngày này.";
            }

            if ($metrics['bottom_selling']->isNotEmpty()) {
                $botStr = $metrics['bottom_selling']->take(5)->map(fn ($p) => "{$p->ten_san_pham} ({$p->so_ly} ly)")->implode('; ');
                $parts[] = "• **Nhóm bán chậm**: {$botStr}.";
            }
        }

        if ($askStock) {
            if ($metrics['low_stock']->isNotEmpty()) {
                $lowStr = $metrics['low_stock']->take(8)->map(fn ($m) => "{$m->ten_nguyen_lieu} (còn " . (float) $m->so_luong_ton . '/' . (float) $m->muc_canh_bao . " {$m->don_vi_tinh})")->implode('; ');
                $parts[] = "• **Nguyên liệu dưới/bằng mức cảnh báo ({$s['so_nl_ton_thap']} loại)**: {$lowStr}.";
            } else {
                $parts[] = "• **Cảnh báo tồn tối thiểu**: Hiện chưa có nguyên liệu nào dưới mức cảnh báo.";
            }

            if (!empty($metrics['forecast_risks'])) {
                $fcStr = collect($metrics['forecast_risks'])->take(6)->map(fn ($r) => "{$r['ten']} (tồn {$r['ton_hien_tai']}, dự báo dùng {$r['du_bao_3ngay']}, gợi ý nhập {$r['can_nhap']} {$r['don_vi']})")->implode('; ');
                $parts[] = "• **Dự báo thiếu 3 ngày tới ({$s['so_nl_can_nhap_3ngay']} loại)**: {$fcStr}.";
            } else {
                $parts[] = "• **Dự báo tiêu thụ 3 ngày tới**: Tồn kho hiện đủ đáp ứng tốc độ bán 14 ngày qua.";
            }
        }

        if ($askLoss) {
            if ($metrics['kiem_ke_losses']->isNotEmpty()) {
                $lossStr = $metrics['kiem_ke_losses']->map(fn ($k) => "{$k->ten_nguyen_lieu} ({$k->tong_lech} {$k->don_vi_tinh})")->implode('; ');
                $parts[] = "• **Hao hụt kiểm kê 30 ngày gần nhất**: Tổng giá trị **" . number_format($s['tong_hao_hut_kiem_ke'], 0, ',', '.') . " đ** — chi tiết: {$lossStr}.";
            } else {
                $parts[] = "• **Hao hụt kiểm kê 30 ngày gần nhất**: Không ghi nhận hao hụt âm nào từ phiếu kiểm kê đã duyệt.";
            }

            $parts[] = sprintf(
                "• **Hủy món sau khi gửi bếp trong kỳ**: **%d** lượt hủy đã duyệt (tổng hoàn **%s đ**).",
                $s['so_luot_huy_mon'],
                number_format($s['tong_tien_hoan_huy'], 0, ',', '.')
            );
        }

        return implode("\n", $parts);
    }
}

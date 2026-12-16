<?php

namespace App\Services;

use App\Models\SanPham;
use App\Models\NguyenLieu;
use App\Models\CongThucMon;
use App\Models\HoaDon;
use App\Models\ChiTietHoaDon;
use App\Models\NhaCungCap;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AiBaristaService
{
    protected GeminiClient $geminiClient;

    public function __construct(?GeminiClient $geminiClient = null)
    {
        $this->geminiClient = $geminiClient ?? new GeminiClient();
    }

    /**
     * Tạo câu trả lời tư vấn đồ uống từ AI Barista
     *
     * @param string $userMessage Câu hỏi/yêu cầu của khách
     * @param int|null $tableId Bàn khách đang ngồi
     * @param string|null $weather Ngữ cảnh thời tiết (nếu có: nắng nóng, mưa lạnh,...)
     * @return array [ 'reply' => string, 'recommendations' => array, 'source' => 'gemini'|'fallback' ]
     */
    public function generateBaristaResponse(string $userMessage, ?int $tableId = null, ?string $weather = null): array
    {
        // 1. Lấy danh sách thực đơn còn hàng
        $availableProducts = $this->getAvailableProducts();

        // 2. Thử gọi Google Gemini API qua GeminiClient dùng chung (timeout 6s)
        $attempt = $this->callGeminiApi($userMessage, $availableProducts, $weather);
        if (!empty($attempt['result'])) {
            return $attempt['result'];
        }

        Log::warning('AI Barista fallback to heuristic engine', [
            'reason' => $attempt['reason'] ?? 'unknown',
            'model'  => (string) config('services.gemini.model', 'gemini-1.5-flash'),
        ]);

        // 3. Fallback: Heuristic AI Barista Engine
        return $this->heuristicBaristaEngine($userMessage, $availableProducts, $weather);
    }

    /**
     * Lấy các món đang bán (tinh_trang = 1) và còn nguyên liệu
     */
    protected function getAvailableProducts()
    {
        return SanPham::where('tinh_trang', SanPham::TRANG_THAI_HOAT_DONG)
            ->select('id', 'ten_san_pham', 'gia_ban', 'kich_thuoc', 'mo_ta', 'hinh_anh', 'id_danh_muc', 'tinh_trang')
            ->get();
    }

    /**
     * Lọc cứng ở BE: chỉ giữ các ID thực sự nằm trong danh sách món đang bán (tinh_trang = 1),
     * đảm bảo trả về đúng tên và giá DB, loại bỏ hoàn toàn ID ngoài menu hoặc món đã tắt.
     */
    public function filterActiveRecommendations(array $recommendedIds, $activeProducts)
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $recommendedIds), fn ($id) => $id > 0)));
        if (empty($cleanIds)) {
            return collect();
        }

        $activeById = $activeProducts
            ->filter(fn ($p) => (int) ($p->tinh_trang ?? 1) === SanPham::TRANG_THAI_HOAT_DONG)
            ->keyBy('id');

        return collect($cleanIds)
            ->map(fn ($id) => $activeById->get($id))
            ->filter()
            ->take(3)
            ->values();
    }

    /**
     * Gọi Google Gemini API qua GeminiClient (timeout 6s)
     */
    protected function callGeminiApi(string $userMessage, $products, ?string $weather): array
    {
        $menuList = [];
        foreach ($products as $p) {
            $menuList[] = sprintf(
                "ID: %d | Tên: %s (%s) | Giá chuẩn: %s đ | Mô tả: %s",
                $p->id,
                $p->ten_san_pham,
                $p->kich_thuoc,
                number_format((float) $p->gia_ban, 0, ',', '.'),
                $p->mo_ta ?? 'Thức uống đặc trưng CoffeeHub'
            );
        }
        $menuContext = implode("\n", $menuList);

        $systemPrompt = "Bạn là Trợ lý AI Barista độc quyền của quán CoffeeHub.
Tính cách: Chu đáo, am hiểu sâu sắc về cà phê & trà, tư vấn lịch thiệp, tạo cảm giác thư giãn cho khách.
QUY TẮC BẮT BUỘC:
1. CHỈ ĐƯỢC GỢI Ý các món ĐANG BÁN có trong Danh mục thực đơn CoffeeHub dưới đây. Tuyệt đối KHÔNG gợi ý món ngoài menu, không tự bịa tên món mới hay tự sửa giá gốc.
2. Nếu nhắc tới giá tiền, phải dùng đúng Giá chuẩn trong danh sách bên dưới.
3. Trả lời bằng tiếng Việt tự nhiên, thân thiện, gợi ý 1 đến 2 món phù hợp nhất kèm gợi ý topping/upsell hợp lý.
4. Cuối câu trả lời, trả về một khối JSON theo định dạng chuẩn:
```json
{
  \"recommended_ids\": [mã_id_1, mã_id_2],
  \"upsell_topping\": \"Tên topping hoặc combo gợi ý thêm\"
}
```

DANH MỤC THỰC ĐƠN ĐANG BÁN (tinh_trang = 1) CỦA COFFEEHUB:
{$menuContext}
";

        $userPrompt = "Khách hàng nói: \"{$userMessage}\"";
        if (!empty($weather)) {
            $userPrompt .= " (Ngữ cảnh thời tiết hiện tại: {$weather})";
        }

        $gem = $this->geminiClient->generateText($systemPrompt . "\n\n" . $userPrompt, [
            'timeout'           => 6,
            'temperature'       => 0.7,
            'max_output_tokens' => 800,
        ]);

        if (!$gem['ok']) {
            return ['result' => null, 'reason' => $gem['reason']];
        }

        $rawText        = $gem['text'];
        $recommendedIds = [];
        $cleanReply     = $rawText;

        if (preg_match('/```json\s*(\{.*?\})\s*```/s', $rawText, $matches)) {
            $jsonContent = json_decode($matches[1], true);
            if (!empty($jsonContent['recommended_ids']) && is_array($jsonContent['recommended_ids'])) {
                $recommendedIds = $jsonContent['recommended_ids'];
            }
            $cleanReply = trim(str_replace($matches[0], '', $rawText));
        }

        $recProducts = $this->filterActiveRecommendations($recommendedIds, $products);

        return [
            'reason' => null,
            'result' => [
                'reply'           => $cleanReply,
                'recommendations' => $recProducts,
                'source'          => 'gemini',
            ],
        ];
    }

    /**
     * Heuristic Barista Engine (Quy tắc gợi ý chuyên nghiệp theo khẩu vị & ngữ cảnh)
     */
    protected function heuristicBaristaEngine(string $userMessage, $products, ?string $weather): array
    {
        $text = mb_strtolower($userMessage, 'UTF-8');
        $matchedIds = [];
        $advice = "";
        $upsell = "";

        // 0. Ưu tiên khớp tên món hoặc từ khóa cụ thể khách hỏi
        $directMatches = $products->filter(function ($p) use ($text) {
            $nameLower = mb_strtolower($p->ten_san_pham, 'UTF-8');
            if ($text !== '' && str_contains($text, $nameLower)) {
                return true;
            }
            $words = array_filter(preg_split('/\s+/u', $text), fn ($w) => mb_strlen($w, 'UTF-8') >= 3);
            foreach ($words as $w) {
                if (!in_array($w, ['cho', 'tôi', 'mình', 'muốn', 'uống', 'món', 'nào', 'bao', 'nhiêu', 'tiền', 'giá', 'của', 'quán', 'có', 'không', 'với', 'nhé', 'gợi', 'bán'], true) && str_contains($nameLower, $w)) {
                    return true;
                }
            }
            return false;
        });

        // 1. Phân loại theo nhu cầu khẩu vị, giá cả & ngữ cảnh
        if ($directMatches->isNotEmpty()) {
            $matchedIds = $directMatches->pluck('id')->take(2)->toArray();
            $advice = "Barista đã tìm thấy món phù hợp với yêu cầu **\"{$userMessage}\"** trong thực đơn đang phục vụ hôm nay:";
            $upsell = "Bạn có thể chọn Size S/M/L và điều chỉnh lượng Đá/Đường tùy thích khi bấm **+ Thêm vào giỏ** nhé!";
        } elseif (preg_match('/(rẻ|tiết kiệm|giá|bao nhiêu|sinh viên)/u', $text)) {
            $cheapest = $products->sortBy('gia_ban')->take(2);
            $matchedIds = $cheapest->pluck('id')->toArray();
            $advice = "Nếu bạn muốn chọn đồ uống **giá mềm, dễ uống** nhưng vẫn đậm vị quán, Barista gợi ý nhóm món có mức giá tốt nhất hôm nay:";
            $upsell = "Bạn có thể xem toàn bộ giá chi tiết của từng món ngay dưới thẻ gợi ý!";
        } elseif (preg_match('/(nóng|ấm|lạnh trời|mưa|se lạnh|cappuccino|latte)/u', $text)) {
            $advice = "Với tiết trời se lạnh hoặc gu thưởng thức ấm áp, một ly **đồ uống nóng / sữa mịn** sẽ cực kỳ thư giãn:";
            $matched = $products->filter(function ($p) {
                return preg_match('/(nóng|latte|cappuccino|trứng|socola)/ui', $p->ten_san_pham);
            });
            $matchedIds = $matched->pluck('id')->take(2)->toArray();
            $upsell = "Gợi ý: Thưởng thức ngay khi còn nóng để cảm nhận trọn vẹn lớp bọt sữa béo mịn nhé!";
        } elseif (preg_match('/(nắng|nóng bức|thanh mát|giải nhiệt|khát|mát mẻ|trưa|hè|đào|vải|chanh)/u', $text)) {
            // Nhóm trà trái cây giải nhiệt
            $advice = "Chào bạn! Hôm nay trời oi bức, Barista CoffeeHub gợi ý bạn thưởng thức dòng **Trà Trái Cây Thanh Mát** giúp giải nhiệt tức thì, vị chua ngọt tự nhiên sảng khoái.";
            $matched = $products->filter(function ($p) {
                return preg_match('/(trà|đào|mãng cầu|dâu|chanh|vải|cam)/ui', $p->ten_san_pham);
            });
            $matchedIds = $matched->pluck('id')->take(2)->toArray();
            $upsell = "Bạn có thể chọn thêm topping **Trân Châu Trắng** hoặc **Đào Miếng** để ly nước thêm phần trọn vị nhé!";
        } elseif (preg_match('/(tỉnh táo|tập trung|buổi sáng|sáng|đậm|cà phê đen|espresso|robusta|mệt|ngủ gật)/u', $text)) {
            // Nhóm cà phê truyền thống & pha máy đậm vị
            $advice = "Để khởi đầu ngày mới tràn đầy năng lượng hoặc cần sự tỉnh táo tập trung cao độ, Barista xin gợi ý ly **Cà Phê Đậm Vị** rang mộc chuẩn gu người Việt:";
            $matched = $products->filter(function ($p) {
                return preg_match('/(đen|espresso|americano|sữa đá)/ui', $p->ten_san_pham);
            });
            $matchedIds = $matched->pluck('id')->take(2)->toArray();
            $upsell = "Mách nhỏ: Bạn có thể thêm 1 shot Espresso tăng cường độ đậm nếu cần chạy deadline nhé!";
        } elseif (preg_match('/(ngọt|béo|muối|matcha|trà sữa|thư giãn|êm dịu|kem)/u', $text)) {
            // Nhóm signature béo thơm, êm dịu
            $advice = "Nếu bạn yêu thích vị ngọt ngào, êm dịu xen lẫn chút béo ngậy tinh tế, đừng bỏ lỡ món **Signature đặc sắc** được yêu thích nhất tại CoffeeHub:";
            $matched = $products->filter(function ($p) {
                return preg_match('/(muối|dừa|matcha|trà sữa|cappuccino)/ui', $p->ten_san_pham);
            });
            $matchedIds = $matched->pluck('id')->take(2)->toArray();
            $upsell = "Gợi ý: Lớp **Kem Cheese Béo Ngậy** hoặc **Kem Muối Biển** kết hợp cùng món này sẽ khiến bạn mê mẩn đấy!";
        } elseif (preg_match('/(ít ngọt|ít đường|không đường|diet|healthy)/u', $text)) {
            // Nhóm ít ngọt, healthy
            $advice = "Dành riêng cho bạn thích vị thanh dịu và hạn chế đường, Barista đã chọn ra các món chuẩn phong cách sống healthy:";
            $matched = $products->filter(function ($p) {
                return preg_match('/(americano|đen|không đường|trà nhài)/ui', $p->ten_san_pham);
            });
            $matchedIds = $matched->pluck('id')->take(2)->toArray();
            $upsell = "Đừng quên để lại ghi chú: *30% đường, nhiều đá* khi nhấn Đặt Món nhé!";
        } else {
            // Mặc định: Gợi ý các món Best-seller của quán
            $advice = "Chào bạn! Barista CoffeeHub rất vui được đón tiếp bạn. Dưới đây là những món **Best-seller được đông đảo khách hàng yêu thích nhất** tại quán hôm nay:";
            $matched = $products->filter(function ($p) {
                return preg_match('/(muối|sữa đá|trà đào|cappuccino)/ui', $p->ten_san_pham);
            });
            $matchedIds = $matched->pluck('id')->take(2)->toArray();
            $upsell = "Bạn có thể bấm **+ Thêm vào giỏ** ngay bên dưới để chọn Size và mức Đường/Đá theo ý thích!";
        }

        // Đảm bảo luôn có ít nhất 1-2 món
        if (empty($matchedIds)) {
            $matchedIds = $products->take(2)->pluck('id')->toArray();
        }

        $recProducts = $products->whereIn('id', $matchedIds)->values();

        $fullReply = $advice . "\n\n" . $upsell;

        return [
            'reply'           => $fullReply,
            'recommendations' => $recProducts,
            'source'          => 'fallback'
        ];
    }

    /**
     * AI Copilot: Dự báo tiêu thụ nguyên vật liệu 3 ngày tới (UC36)
     */
    public function getInventoryForecast(): array
    {
        // 1. Phân tích số lượng bán trong 14 ngày qua
        $startDate = Carbon::now()->subDays(14)->startOfDay();

        $sales = ChiTietHoaDon::join('hoa_dons', 'chi_tiet_hoa_dons.id_hoa_don', '=', 'hoa_dons.id')
            ->where('hoa_dons.tinh_trang', HoaDon::TRANG_THAI_DA_THANH_TOAN) // 1: Đơn đã thanh toán
            ->where('chi_tiet_hoa_dons.tinh_trang', '!=', ChiTietHoaDon::TRANG_THAI_DA_HUY)
            ->where('hoa_dons.created_at', '>=', $startDate)
            ->select('chi_tiet_hoa_dons.id_san_pham', \DB::raw('SUM(chi_tiet_hoa_dons.so_luong) as tong_ban'))
            ->groupBy('chi_tiet_hoa_dons.id_san_pham')
            ->get()
            ->keyBy('id_san_pham');

        // 2. Tính mức tiêu thụ trung bình mỗi ngày theo định lượng BOM
        $dailyMaterialUsage = []; // [id_nguyen_lieu => so_luong_ngay]

        foreach ($sales as $productId => $sale) {
            $dailyQty = $sale->tong_ban / 14.0;
            $recipes = CongThucMon::where('id_san_pham', $productId)->get();

            foreach ($recipes as $r) {
                if (!isset($dailyMaterialUsage[$r->id_nguyen_lieu])) {
                    $dailyMaterialUsage[$r->id_nguyen_lieu] = 0;
                }
                $dailyMaterialUsage[$r->id_nguyen_lieu] += ($dailyQty * (float)$r->so_luong);
            }
        }

        // 3. Dự báo nhu cầu 3 ngày tiếp theo (+ 15% hệ số an toàn cuối tuần)
        $safetyFactor = 1.15;
        $forecastDays = 3;

        $materials = NguyenLieu::leftJoin('nha_cung_caps', 'nguyen_lieus.id_nha_cung_cap', '=', 'nha_cung_caps.id')
            ->select(
                'nguyen_lieus.id',
                'nguyen_lieus.ten_nguyen_lieu',
                'nguyen_lieus.don_vi_tinh',
                'nguyen_lieus.so_luong_ton',
                'nguyen_lieus.muc_canh_bao',
                'nha_cung_caps.ten_nha_cung_cap',
                'nha_cung_caps.so_dien_thoai'
            )
            ->get();

        $forecastReport = [];
        $deficitCount = 0;

        foreach ($materials as $m) {
            $dailyNeed = $dailyMaterialUsage[$m->id] ?? 0.5; // Giả lập mức tối thiểu nếu chưa có nhiều đơn
            $predictedUsage3Days = round($dailyNeed * $forecastDays * $safetyFactor, 2);
            $remainingAfter3Days = round($m->so_luong_ton - $predictedUsage3Days, 2);

            $isDeficit = ($remainingAfter3Days < $m->muc_canh_bao);
            $suggestedImport = 0;
            if ($isDeficit) {
                $deficitCount++;
                $suggestedImport = round(($m->muc_canh_bao * 2) - $remainingAfter3Days, 1);
                if ($suggestedImport < 5) $suggestedImport = 5;
            }

            $forecastReport[] = [
                'id_nguyen_lieu'       => $m->id,
                'ten_nguyen_lieu'      => $m->ten_nguyen_lieu,
                'don_vi_tinh'          => $m->don_vi_tinh,
                'ton_hien_tai'         => (float)$m->so_luong_ton,
                'muc_canh_bao'         => (float)$m->muc_canh_bao,
                'du_bao_tieu_thu_3ngay'=> $predictedUsage3Days,
                'ton_du_kien_sau_3ngay'=> $remainingAfter3Days,
                'nguy_co_thieu_hang'   => $isDeficit,
                'so_luong_can_nhap'    => $suggestedImport,
                'nha_cung_cap'         => $m->ten_nha_cung_cap ?? 'Chưa gán',
                'sdt_lien_he'          => $m->so_dien_thoai ?? ''
            ];
        }

        return [
            'forecast_period' => '3 ngày tới',
            'safety_factor'   => '+15% buffer',
            'total_materials' => count($forecastReport),
            'deficit_alerts'  => $deficitCount,
            'details'         => $forecastReport
        ];
    }
}

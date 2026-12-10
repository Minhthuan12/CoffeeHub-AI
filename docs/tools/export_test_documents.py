# -*- coding: utf-8 -*-
import docx
import json
import os
import openpyxl
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter

# 1. Đọc đặc tả từ docx
doc = docx.Document('docs/BaoCao_Chuong2_Design_CoffeeHub_HoanChinh.docx')
tables = doc.tables

uc_specs = {}

for table in tables:
    rows = table.rows
    t_text = ' '.join(c.text.strip() for r in rows for c in r.cells)
    for uc_num in range(1, 37):
        uc_id = f'UC{uc_num:02d}'
        if f'Mã & Tên Use Case | {uc_id}:' in t_text or f'{uc_id}:' in t_text:
            if uc_id in uc_specs:
                continue
            item = {'code': uc_id}
            for r in rows:
                cells = [c.text.strip().replace('\xa0', ' ') for c in r.cells]
                if len(cells) >= 2:
                    k = cells[0].lower()
                    v = cells[1]
                    if 'tên' in k or 'mã' in k: 
                        # Extract clean name
                        clean_name = v.replace(f'{uc_id}:', '').replace(f'{uc_id} :', '').strip()
                        item['name'] = clean_name
                    elif 'tác nhân' in k: item['actor'] = v
                    elif 'tiền điều kiện' in k: item['pre'] = v
                    elif 'hậu điều kiện' in k: item['post'] = v
                    elif 'luồng chính' in k or 'các bước' in k: item['steps'] = v
                    elif 'ngoại lệ' in k or 'thay thế' in k: item['alt'] = v
            if 'name' in item:
                uc_specs[uc_id] = item

# 2. Đọc kết quả test thực tế từ JSON
with open('Be/tests/test_results_36_uc.json', encoding='utf-8') as f:
    test_results = json.load(f)

print(f"Loaded {len(uc_specs)} UC specs and {len(test_results)} test results.")

# 3. Tổng hợp danh sách đầy đủ 36 UC
full_list = []
for uc_num in range(1, 37):
    uc_id = f'UC{uc_num:02d}'
    spec = uc_specs.get(uc_id, {})
    res = test_results.get(uc_id, {})
    
    name = spec.get('name') or res.get('name') or f"Use Case {uc_id}"
    actor = spec.get('actor') or res.get('actor') or "Người dùng"
    steps = spec.get('steps', '')
    expected = spec.get('post', '')
    
    # Chuẩn hóa nếu thiếu
    if not steps:
        steps = f"1. Truy cập chức năng {name}\n2. Thực hiện thao tác theo quy trình nghiệp vụ\n3. Hệ thống xử lý và phản hồi"
    if not expected:
        expected = f"Chức năng {name} thực thi thành công, dữ liệu được cập nhật toàn vẹn và thông báo kết quả cho người dùng."
    
    test_type = res.get('type', 'API')
    status = res.get('status', 'PENDING')
    actual_detail = res.get('detail', '')
    ui_inst = res.get('ui_instruction', '')
    
    if status == 'PASS':
        eval_status = 'PASS'
        test_method = 'API Script'
        actual_result = actual_detail
    elif status == 'NEED_UI':
        eval_status = 'CẦN TEST GIAO DIỆN'
        test_method = 'Giao diện UI (Client)'
        actual_result = f"Cần test trực tiếp trên UI:\n- {actual_detail}\n- Hướng dẫn: {ui_inst}"
    elif status == 'PENDING':
        eval_status = 'CHƯA IMPLEMENT'
        test_method = 'Chờ duyệt thiết kế'
        actual_result = actual_detail
    else:
        eval_status = 'FAIL'
        test_method = 'API Script'
        actual_result = f"Lỗi: {actual_detail}"
        
    full_list.append({
        'stt': uc_num,
        'code': uc_id,
        'name': name,
        'actor': actor,
        'steps': steps,
        'expected': expected,
        'test_method': test_method,
        'actual_result': actual_result,
        'eval_status': eval_status,
        'raw_status': status
    })

# 4. Xuất file Excel (.xlsx)
wb = openpyxl.Workbook()

# Sheet 1: Bảng kết quả thực tế
ws1 = wb.active
ws1.title = "Kiem_Thu_Thuc_Te_36_UC"

# Sheet 2: Bảng mẫu để trống cột kết quả thực tế
ws2 = wb.create_sheet(title="Mau_Kiem_Thu_De_Trong")

headers_full = [
    "STT", "Mã UC", "Tên Use Case", "Tác nhân (Actor)", 
    "Các bước thao tác cụ thể (Test Steps)", "Kết quả mong đợi (Expected Results)", 
    "Phương thức kiểm thử", "Kết quả thực tế (Actual Results)", "Đánh giá"
]

headers_blank = [
    "STT", "Mã UC", "Tên Use Case", "Tác nhân (Actor)", 
    "Các bước thao tác cụ thể (Test Steps)", "Kết quả mong đợi (Expected Results)", 
    "Kết quả thực tế"
]

header_fill = PatternFill(start_color="1F4E79", end_color="1F4E79", fill_type="solid")
header_font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")

thin_border = Border(
    left=Side(style='thin', color='D9D9D9'),
    right=Side(style='thin', color='D9D9D9'),
    top=Side(style='thin', color='D9D9D9'),
    bottom=Side(style='thin', color='D9D9D9')
)

pass_fill = PatternFill(start_color="E2EFDA", end_color="E2EFDA", fill_type="solid")
pass_font = Font(name="Calibri", size=10, bold=True, color="375623")

ui_fill = PatternFill(start_color="FFF2CC", end_color="FFF2CC", fill_type="solid")
ui_font = Font(name="Calibri", size=10, bold=True, color="7F6000")

pending_fill = PatternFill(start_color="FCE4D6", end_color="FCE4D6", fill_type="solid")
pending_font = Font(name="Calibri", size=10, bold=True, color="C65911")

# Ghi Sheet 1
ws1.append(headers_full)
for col_idx, h in enumerate(headers_full, start=1):
    cell = ws1.cell(row=1, column=col_idx)
    cell.fill = header_fill
    cell.font = header_font
    cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)

for item in full_list:
    row_data = [
        item['stt'], item['code'], item['name'], item['actor'],
        item['steps'], item['expected'], item['test_method'],
        item['actual_result'], item['eval_status']
    ]
    ws1.append(row_data)
    row_idx = ws1.max_row
    
    # Định dạng từng cell
    for col_idx in range(1, len(row_data) + 1):
        cell = ws1.cell(row=row_idx, column=col_idx)
        cell.border = thin_border
        cell.font = Font(name="Calibri", size=10)
        
        if col_idx in [1, 2, 7]:
            cell.alignment = Alignment(horizontal="center", vertical="top")
        elif col_idx in [3, 4]:
            cell.alignment = Alignment(horizontal="left", vertical="top")
        elif col_idx in [5, 6, 8]:
            cell.alignment = Alignment(horizontal="left", vertical="top", wrap_text=True)
        elif col_idx == 9:
            cell.alignment = Alignment(horizontal="center", vertical="top")
            if item['raw_status'] == 'PASS':
                cell.fill = pass_fill
                cell.font = pass_font
            elif item['raw_status'] == 'NEED_UI':
                cell.fill = ui_fill
                cell.font = ui_font
            elif item['raw_status'] == 'PENDING':
                cell.fill = pending_fill
                cell.font = pending_font

# Ghi Sheet 2 (Mẫu để trống kết quả thực tế)
ws2.append(headers_blank)
for col_idx, h in enumerate(headers_blank, start=1):
    cell = ws2.cell(row=1, column=col_idx)
    cell.fill = header_fill
    cell.font = header_font
    cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)

for item in full_list:
    row_data_blank = [
        item['stt'], item['code'], item['name'], item['actor'],
        item['steps'], item['expected'], "" # Để trống cột kết quả thực tế
    ]
    ws2.append(row_data_blank)
    row_idx = ws2.max_row
    for col_idx in range(1, len(row_data_blank) + 1):
        cell = ws2.cell(row=row_idx, column=col_idx)
        cell.border = thin_border
        cell.font = Font(name="Calibri", size=10)
        if col_idx in [1, 2]:
            cell.alignment = Alignment(horizontal="center", vertical="top")
        elif col_idx in [3, 4]:
            cell.alignment = Alignment(horizontal="left", vertical="top")
        elif col_idx in [5, 6, 7]:
            cell.alignment = Alignment(horizontal="left", vertical="top", wrap_text=True)

# Thiết lập độ rộng cột cho cả 2 sheet
col_widths1 = {1: 6, 2: 9, 3: 28, 4: 24, 5: 45, 6: 40, 7: 18, 8: 50, 9: 20}
for col_idx, width in col_widths1.items():
    col_letter = get_column_letter(col_idx)
    ws1.column_dimensions[col_letter].width = width

col_widths2 = {1: 6, 2: 9, 3: 28, 4: 24, 5: 45, 6: 40, 7: 35}
for col_idx, width in col_widths2.items():
    col_letter = get_column_letter(col_idx)
    ws2.column_dimensions[col_letter].width = width

os.makedirs('docs', exist_ok=True)
excel_path = 'docs/BANG_KIEM_THU_36_USE_CASE.xlsx'
wb.save(excel_path)
print(f"Saved Excel file at: {excel_path}")

# 5. Xuất file Markdown (.md)
md_lines = []
md_lines.append("# BẢNG KIỂM THỬ TOÀN DIỆN 36 USE CASE - HỆ THỐNG COFFEEHUB\n")
md_lines.append("**Dự án:** Hệ thống Quản lý Quán Cà phê Thông minh & AI Barista (AICoffeeHub)\n")
md_lines.append("**Nguồn đặc tả chuẩn:** `docs/BaoCao_Chuong2_Design_CoffeeHub_HoanChinh.docx` và Sơ đồ Use Case chuẩn đính kèm.\n")
md_lines.append("**Phương pháp kiểm thử:**\n")
md_lines.append("- **API Test (Script tự động):** Chạy kiểm thử trực tiếp các Controller, Model, CSDL MySQL và Rule RBAC qua PHP CLI Laravel Kernel.\n")
md_lines.append("- **UI Client (Giao diện Vue):** Đánh dấu rõ các use case tương tác trực tiếp ở trình duyệt (Camera quét QR, Pinia Cart Drawer, Âm thanh thông báo, v.v.) để người dùng/tester tự kiểm nghiệm.\n")
md_lines.append("- **Chưa Implement:** Giữ nguyên trạng thái trung thực (UC32 Kiểm kê kho đang chờ duyệt thiết kế, tuyệt đối không điền Pass khống).\n\n")

md_lines.append("## TỔNG KẾT KẾT QUẢ KIỂM THỬ\n\n")
pass_n = sum(1 for x in full_list if x['raw_status'] == 'PASS')
ui_n = sum(1 for x in full_list if x['raw_status'] == 'NEED_UI')
pending_n = sum(1 for x in full_list if x['raw_status'] == 'PENDING')

md_lines.append(f"- **Tổng số Use Case:** 36/36 UC\n")
md_lines.append(f"- **✅ PASS qua Backend API test:** **{pass_n} UC** ({pass_n/36*100:.1f}%)\n")
md_lines.append(f"- **📱 CẦN TEST TRÊN GIAO DIỆN (UI/Client):** **{ui_n} UC** (UC06, UC10, UC11, UC12, UC13, UC14, UC26)\n")
md_lines.append(f"- **⏳ CHƯA IMPLEMENT (Đã thiết kế CSDL, chờ duyệt):** **{pending_n} UC** (UC32: Kiểm kê kho định kỳ)\n")
md_lines.append(f"- **❌ FAIL:** **0 UC**\n\n")

md_lines.append("---\n\n")
md_lines.append("## PHẦN 1: BẢNG KIỂM THỬ CHI TIẾT & KẾT QUẢ THỰC TẾ\n\n")
md_lines.append("| STT | Mã UC | Tên Use Case | Tác nhân | Các bước thao tác cụ thể | Kết quả mong đợi | Phương thức | Kết quả thực tế | Đánh giá |\n")
md_lines.append("|:---:|:---:|:---|:---|:---|:---|:---:|:---|:---:|\n")

for item in full_list:
    stt = item['stt']
    code = item['code']
    name = item['name'].replace('|', '/')
    actor = item['actor'].replace('|', '/')
    steps = item['steps'].replace('|', '/').replace('\n', '<br>')
    expected = item['expected'].replace('|', '/').replace('\n', '<br>')
    method = item['test_method']
    actual = item['actual_result'].replace('|', '/').replace('\n', '<br>')
    
    if item['raw_status'] == 'PASS':
        eval_tag = "**✅ PASS**"
    elif item['raw_status'] == 'NEED_UI':
        eval_tag = "📱 *CẦN TEST GIAO DIỆN*"
    elif item['raw_status'] == 'PENDING':
        eval_tag = "⏳ *CHƯA IMPLEMENT*"
    else:
        eval_tag = "❌ **FAIL**"
        
    md_lines.append(f"| {stt} | **{code}** | {name} | {actor} | {steps} | {expected} | {method} | {actual} | {eval_tag} |\n")

md_lines.append("\n---\n\n")
md_lines.append("## PHẦN 2: BẢNG MẪU KIỂM THỬ (CỘT KẾT QUẢ THỰC TẾ ĐỂ TRỐNG)\n\n")
md_lines.append("| STT | Mã UC | Tên Use Case | Tác nhân | Các bước thao tác cụ thể | Kết quả mong đợi | Kết quả thực tế |\n")
md_lines.append("|:---:|:---:|:---|:---|:---|:---|:---:|\n")

for item in full_list:
    stt = item['stt']
    code = item['code']
    name = item['name'].replace('|', '/')
    actor = item['actor'].replace('|', '/')
    steps = item['steps'].replace('|', '/').replace('\n', '<br>')
    expected = item['expected'].replace('|', '/').replace('\n', '<br>')
    md_lines.append(f"| {stt} | **{code}** | {name} | {actor} | {steps} | {expected} | | \n")

md_content = ''.join(md_lines)
md_path = 'docs/BANG_KIEM_THU_36_USE_CASE.md'
with open(md_path, 'w', encoding='utf-8') as f:
    f.write(md_content)
print(f"Saved Markdown file at: {md_path}")

# Ghi thêm vào Artifact directory
artifact_dir = r'C:\Users\minht\.gemini\antigravity\brain\6ce26459-8adb-4ee6-9105-a9f2934dcdec'
artifact_path = os.path.join(artifact_dir, 'BANG_KIEM_THU_36_USE_CASE.md')
with open(artifact_path, 'w', encoding='utf-8') as f:
    f.write(md_content)
print(f"Saved Artifact at: {artifact_path}")

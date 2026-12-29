# WHS-AI-02 — Tính khả thi và cổng dữ liệu (G0)

> **Trạng thái cổng:** `BLOCKED`  
> **Lý do:** Chưa có bằng chứng dữ liệu thật, manifest/checksum, quyền sử dụng và nhãn sự kiện kiểm kho xác minh. Chưa bắt đầu huấn luyện mô hình hoặc tạo endpoint/dự đoán.

| Thuộc tính | Giá trị |
| :--- | :--- |
| **Chủ sở hữu** | Huyền Anh (`@huyenanh247`) |
| **Người đánh giá** | Giang (`@GiangNguyenTruong0223`) |
| **Phạm vi** | Chỉ tính khả thi G0 và kế hoạch dữ liệu/đánh giá (không tự sửa tồn kho, không kết luận gian lận) |
| **Mã truy vết** | `WHS-FR-07`, `WHS-MF-07`, `WHS-AC-07`, `WHS-AI-02-RQ-01..10`, `WHS-MF-04` |
| **Chuẩn áp dụng** | `DATA-01..04`, `EXP-01..04`, `SYS-01..05`, `LOCAL-01..03` |
| **Tài liệu nguồn** | `Modules/Inventory/REQUIREMENTS.md` (v2.0, 15/12/2026), `AI_REQUIREMENTS_STANDARD.md` (v2.0, 15/12/2026) |

---

## 1. Nguồn dữ liệu, quyền, lưu giữ, lược đồ và nhãn

| Nguồn / Bảng | Chủ sở hữu & Quyền | Lưu giữ & Lược đồ | Thời điểm / Ngắt (cutoff) | Xác minh bất thường & Nhãn | Trạng thái |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Chuỗi nhập/xuất/điều chỉnh theo SKU–kho–ngày (`whs_receipts`, `whs_receipt_lines`, `whs_stock_movements`, kiểm kê) | `PENDING_EVIDENCE` (chưa có manifest/ACL chính thức) | `PENDING_EVIDENCE` (chưa chốt version/checksum/retention) | Chưa khóa cutoff/as-of snapshot | Nhãn do kiểm kho xác minh; **không dùng danh tính nhân viên làm nhãn gian lận** | `BLOCKED` |
| Sự kiện bất thường thực tế | `PENDING_EVIDENCE` | Chưa có dataset/manifest riêng | Chưa đối chiếu | Không suy nhãn từ output model; mẫu kiểm tra chủ quan cần 2 người gán độc lập (≥ 20% theo `DATA-02`) | `BLOCKED` |
| Dữ liệu lỗi tổng hợp (synthetic anomaly) | Nhóm phát triển (chỉ nội bộ/stress test) | Tách cờ riêng khỏi dữ liệu thật | Tách biệt tập đánh giá thật | **Không dùng để đạt ngưỡng G0/G2** | `SEPARATED_ONLY` |

---

## 2. Đối chiếu ngưỡng dữ liệu tối thiểu

| Hạng mục | Yêu cầu sàn | Bằng chứng hiện tại | Kết luận |
| :--- | :--- | :--- | :--- |
| Quy mô chuỗi & mốc | 20 chuỗi × 180 mốc | Chưa có số liệu kiểm đếm có nguồn | `BLOCKED` |
| Sự kiện bất thường xác minh | 100 sự kiện | Chưa có số liệu kiểm đếm có nguồn | `BLOCKED` |
| Tập test sự kiện | ≥ 30 sự kiện test | Chưa có số liệu kiểm đếm có nguồn | `BLOCKED` |
| Ngưỡng tham chiếu Anomaly | Event recall ≥ 0,75; precision ≥ 0,60; tối đa 1 false alert/chuỗi/30 mốc | Chưa có kết quả đo | `PENDING_G0_APPROVAL` |

---

## 3. Giao thức phân chia, đường cơ sở, ablation & ca khó

* **Chống rò rỉ (`DATA-03`):** Tách theo thời gian và nhóm chuỗi; khớp sự kiện với khóa trước khi mở kiểm tra; giữ tập test cuối chưa đụng đến; không shuffle đưa tương lai vào quá khứ.
* **Đường cơ sở tối thiểu (`EXP-02`):**
  1. Rolling z-score / MAD theo SKU–kho.
  2. Isolation forest cơ sở (trên cùng split/input/candidate pool).
* **Cắt bỏ (`EXP-03`):** Tối thiểu 2 ablation có lý do (không chỉ đổi seed); tách riêng phần học nếu dùng chung backbone.
* **Số liệu / CI / lát & ngưỡng (`EXP-04`):** Báo cáo overall và theo lát, CI 95% (bootstrap/block), chọn ngưỡng trên tập validation, phân tích ≥ 20 lỗi thực ở giai đoạn G2.
* **Ca khó bắt buộc (`WHS-AI-02-RQ-05`):**
  * Điều chỉnh hợp lệ sau kiểm kê
  * Mùa cao điểm
  * Chuyển kho hai đầu
  * Thiếu dữ liệu
  * Số lượng âm do lỗi đồng bộ
  * *(Bắt buộc có kịch bản kết hợp ≥ 2 điều kiện khó cùng lúc)*

---

## 4. Phụ thuộc `MF-04` / Sổ cái & Ranh giới vận hành

* **Phụ thuộc `WHS-MF-04`:** Chỉ mở danh sách cần đối soát; áp dụng phải qua quyền, kiểm tra phiên bản, trình xác thực và xác thực người dùng; **không tự điều chỉnh tồn kho**.
* **Vận hành nội bộ (`LOCAL-01..03`):** Cấm gọi API bên thứ ba / cloud fallback.
* **Vòng đời & kiểm thử (`SYS-01..05`):** Có `idempotency_key`, `input_snapshot`, `cutoff`, `model_version`, `checksum`, timeout/retry, `expired` khi đổi quyền/nguồn; kế hoạch ≥ 30 ca tích hợp trước G3/G4.
* **Giới hạn phạm vi:** Không mở rộng `MF-05`, `MF-04` (ngoài ranh giới đối soát) hoặc `AI-01`; phối hợp thứ tự review/merge với PR #9 (`WHS-MF-02`).

---

## 5. Điều kiện mở chặn (`BLOCKED` → `APPROVED_G0`)

- [ ] Nộp manifest/checksum và xác nhận quyền truy cập hợp pháp cho nguồn dữ liệu thật.
- [ ] Xác minh đủ 20 chuỗi × 180 mốc, 100 sự kiện xác minh và ≥ 30 sự kiện test (hoặc văn bản ngoại lệ được Leader duyệt trước khi train).
- [ ] Chốt `experiment_protocol.md` và xác nhận thứ tự xử lý cùng PR #9.

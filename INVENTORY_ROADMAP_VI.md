# Checklist triển khai Inventory — nhóm 4 người

Đây là checklist tiến độ, không thay thế yêu cầu giáo viên trong `Modules/Inventory/REQUIREMENTS.md`. Phạm vi theo đề: **5 nghiệp vụ kho + 2 chức năng AI**.

## Trạng thái hiện tại

- **Đã có:** tài liệu yêu cầu, module/route Inventory và trang thực hành kiểm tra snapshot khả dụng.
- **Đã làm:** nhánh tài liệu `docs/inventory-G0-customization` đã đẩy lên fork.
- **Chưa có bằng chứng hoàn thành:** backlog có tên người thật, `CUSTOMIZATION.md`, 5 nghiệp vụ kho production, 2 model AI, kiểm thử E2E và triển khai.
- **Chú ý:** trang `/modules/inventory/examples` chỉ là mẫu đào tạo; không phải kho thật.

## Làm theo thứ tự này

### Bước 1 — Chốt nhóm và giao việc

- [x] Có fork và nhánh tài liệu của Leader.
- [ ] Điền tên thật, reviewer và hạn hoàn thành.
- [ ] Tạo ticket/backlog cho từng mục; ghi owner, trạng thái và tiêu chí kiểm thử.
- [ ] Tạo PR cho nhánh tài liệu nếu nhóm cần đưa kế hoạch vào `main`.

**Phân công đề xuất**

| Người | Việc chính |
| --- | --- |
| Leader (bạn) | Điều phối, schema/API chung, MF-04, review PR và tích hợp. |
| Thành viên 2 | Stock movement, MF-01 nhận hàng, chuẩn bị hồ sơ dữ liệu AI. |
| Thành viên 3 | MF-02 đặt giữ/xuất, AI-01 dự báo sau khi dữ liệu sẵn sàng. |
| Thành viên 4 | MF-03 chuyển kho, MF-05 truy vết/trả hàng, AI-02 anomaly sau khi dữ liệu sẵn sàng. |

### Bước 2 — G0: ghi policy và thiết kế vào `CUSTOMIZATION.md`

- [ ] Lấy đúng policy giáo viên đã ghi; không tự đặt thêm quy tắc.
- [ ] Ghi vai trò/quyền, trạng thái phiếu, tồn khả dụng, chống trùng và các policy liên quan lot/serial, UoM, kiểm kê, tồn âm.
- [ ] Leader + Thành viên 2 thống nhất ERD, stock movement, transaction, idempotency và API trước khi nhiều người cùng code.
- [ ] Kiểm tra khả năng có dữ liệu/quyền dùng dữ liệu cho hai AI trước khi train.

**Chỉ chuyển bước khi:** policy được ghi vào thiết kế và schema/API dùng chung đã được cả nhóm thống nhất.

### Bước 3 — Chạy ứng dụng và chia branch

- [ ] Mỗi thành viên dùng fork/feature branch riêng; không dùng chung nhánh `docs/inventory-G0-customization`.
- [ ] Chạy dự án theo `README.md`; xác nhận đăng nhập, module và quyền trên môi trường dev.
- [ ] Mỗi task có PR riêng; chỉ Leader review/tích hợp.

### Bước 4 — Làm 5 nghiệp vụ kho

Làm theo thứ tự phụ thuộc:

1. **MF-01 Nhận hàng — Thành viên 2:** nhận đúng lượng được chấp nhận; serial trùng bị chặn; gửi lại phiếu không tăng tồn lần hai.
2. **MF-02 Đặt giữ/xuất — Thành viên 3:** reserve và dispatch riêng; xử lý đồng thời để không giữ/xuất vượt khả dụng; retry không trừ hai lần.
3. **MF-03 Chuyển kho — Thành viên 4:** theo dõi nguồn → đang chuyển → đích; nhận thiếu có đối soát.
4. **MF-04 Kiểm kê/điều chỉnh — Leader:** lưu snapshot/cutoff; quản lý duyệt adjustment; không sửa số tồn trực tiếp.
5. **MF-05 Lot/serial/hàng trả — Thành viên 4:** truy được lịch sử; hàng lỗi, hết hạn hoặc chưa rõ nguồn phải cách ly, không xuất bán.

**Mỗi luồng phải có:** migration/model, xử lý server, quyền, giao diện, audit và test cho thành công/lỗi/gửi trùng. Số tồn phải đối chiếu được từ stock movements.

### Bước 5 — G1/G2: làm hai AI

- [ ] **AI-01:** dữ liệu SKU-kho theo tuần; train model dự báo 4/8/12 tuần và p10/p50/p90.
- [ ] **AI-02:** dữ liệu nhập/xuất/điều chỉnh; nhãn anomaly phải được kiểm kho xác minh.
- [ ] Tách dữ liệu đúng thời gian; nộp manifest, train/eval code, checkpoint, baseline, 2 ablation và báo cáo metric/lỗi.
- [ ] Không gọi API ngoài hoặc dùng model tải sẵn nguyên trạng thay cho huấn luyện.

**Chỉ bắt đầu train khi:** nguồn/quyền dữ liệu và split được duyệt; nếu thiếu dữ liệu, báo Leader, không tự tạo dữ liệu giả làm bằng chứng đạt.

### Bước 6 — G3: tích hợp và kiểm thử

- [ ] Test quyền, retry/idempotency, hai người xử lý đồng thời, nguồn/version thay đổi và lỗi giữa các bước.
- [ ] Test Purchase → Inventory nhận hàng; Sales → Inventory giữ/xuất; transfer in-transit; kiểm kê; hàng trả/cách ly.
- [ ] Mỗi AI có ít nhất 30 ca tích hợp, gồm thiếu dữ liệu, không quyền, stale source, retry trùng, model down và người dùng từ chối.
- [ ] AI chỉ đề xuất: người có quyền quyết định; AI không tự sửa tồn, tạo đơn mua hay kết luận gian lận.

### Bước 7 — G4: demo và triển khai

- [ ] Demo đủ 5 nghiệp vụ + 2 AI, quyền, audit và các ca lỗi.
- [ ] Chạy test từ checkout sạch; review migration, backup/restore và rollback.
- [ ] Leader tích hợp PR, triển khai app/worker, chạy smoke test và ghi release/runbook.

## Việc Leader cần làm ngay

1. Điền tên thật của ba thành viên vào bảng phân công.
2. Tạo backlog và giao MF-01/MF-02/MF-03+MF-05/MF-04 như bảng trên.
3. Tạo `Modules/Inventory/CUSTOMIZATION.md`, chốt schema/API chung với Thành viên 2.
4. Cho Thành viên 2 bắt đầu MF-01 sau khi schema được thống nhất; các thành viên khác chuẩn bị thiết kế/test cho task của mình.

**Không đánh dấu hoàn thành chỉ vì có trang mẫu:** chỉ chuyển task sang Done khi PR đã review/merge và test acceptance của task đạt.

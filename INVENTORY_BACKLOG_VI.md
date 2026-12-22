# Backlog triển khai Inventory

Backlog ban đầu cho nhóm 4 người. Yêu cầu và tiêu chí nghiệm thu lấy từ [Modules/Inventory/REQUIREMENTS.md](./Modules/Inventory/REQUIREMENTS.md), [AI_REQUIREMENTS_STANDARD.md](./AI_REQUIREMENTS_STANDARD.md) và [INVENTORY_ROADMAP_VI.md](./INVENTORY_ROADMAP_VI.md).

> Đây là backlog trong repository để nhóm bắt đầu theo dõi. Chưa phải GitHub Issues và chưa có deadline vì nhóm chưa cung cấp lịch. Giang cần tạo/cập nhật ticket trên GitHub nếu nhóm dùng GitHub Issues, rồi điền số ticket và ngày bàn giao tại đây.

## Thành viên

| Vai trò | Người | Phần chính |
| --- | --- | --- |
| Leader | Giang | G0, backlog, duyệt schema/API, MF-04, review/integration, G3/G4 |
| Thành viên 2 | Tú Uyên | Schema/stock movement, MF-01, data readiness |
| Thành viên 3 | Huyền Anh | MF-02, AI-01 |
| Thành viên 4 | Hà | MF-03/MF-05, AI-02 |

## Bảng backlog

Tất cả việc dưới đây bắt đầu ở `Todo`; chỉ chuyển `Done` khi có PR đã merge và bằng chứng nghiệm thu. Điền deadline sau khi cả nhóm thống nhất lịch.

| ID | Việc | Owner | Reviewer | Phụ thuộc | Deadline | Trạng thái |
| --- | --- | --- | --- | --- | --- | --- |
| INV-00 | Chốt G0 và tạo hồ sơ `CUSTOMIZATION.md` | Giang | Tú Uyên | — | Chưa chốt | In progress |
| INV-01 | Review yêu cầu/hiện trạng; đề xuất ERD, stock movement và API contract | Tú Uyên | Giang | G0 draft đã có; chốt thiết kế sau quyết định INV-00 | Chưa chốt | Todo |
| INV-02 | MF-01 nhận hàng | Tú Uyên | Giang | INV-01 | Chưa chốt | Todo |
| INV-03 | MF-02 đặt giữ và xuất | Huyền Anh | Giang | INV-01, INV-02 | Chưa chốt | Todo |
| INV-04 | MF-03 chuyển kho/vị trí | Hà | Giang | INV-01 | Chưa chốt | Todo |
| INV-05 | MF-04 kiểm kê và điều chỉnh | Giang | Tú Uyên | INV-01, INV-02 | Chưa chốt | Todo |
| INV-06 | MF-05 truy vết lô/serial và hàng trả | Hà | Giang | INV-02, INV-03, INV-04 | Chưa chốt | Todo |
| INV-07 | G1: xác minh dữ liệu/quyền và khóa AI protocol | Tú Uyên; Huyền Anh/Hà phối hợp | Giang | INV-00 | Chưa chốt | Todo |
| INV-08 | AI-01 dự báo nhu cầu | Huyền Anh | Giang | INV-07 đạt | Chưa chốt | Todo |
| INV-09 | AI-02 phát hiện bất thường | Hà | Giang | INV-07 đạt | Chưa chốt | Todo |
| INV-10 | G3: tích hợp, kiểm thử end-to-end và vận hành nội bộ | Cả nhóm; Giang điều phối | Giang | INV-02..INV-09 | Chưa chốt | Todo |
| INV-11 | G4: nghiệm thu, release, runbook và rollback | Giang | Cả nhóm | INV-10 đạt | Chưa chốt | Todo |

## Quy trình bắt buộc theo tài liệu giáo viên

1. **Trước khi code:** đọc `CUSTOMIZATION_GUIDE.md`, kiến trúc ERP.Core, yêu cầu chung, `Modules/Inventory/REQUIREMENTS.md`, chuẩn AI và nguồn tham khảo liên quan.
2. **Khai báo trước:** ghi thay đổi vào `Modules/Inventory/CUSTOMIZATION.md` theo mẫu của giáo viên: FR/MF/AC, nguồn và giới hạn, phạm vi, route/API, roles/permissions, dữ liệu/schema/state, migration/recovery, queue/retry/idempotency, test và deploy/rollback. Không code policy chưa có căn cứ.
3. **Làm đúng quyền và danh tính Git:** mỗi thành viên fork repo nhóm; trong clone của thành viên, `origin` là fork cá nhân và `upstream` là repo nhóm (nhánh tích hợp do Giang chỉ định). Repo giáo viên chỉ để đọc, có thể thêm remote riêng nếu cần. Mỗi người dùng GitHub account và `user.name`/`user.email` của chính mình; kiểm tra author trước commit, không commit thay/giả danh người khác. PR gửi từ fork cá nhân về repo nhóm; không push thẳng vào repo dùng chung. Giang là người duy nhất có quyền ghi/merge/tích hợp vào repo nhóm. Thành viên vẫn có thể tham gia review PR.
4. **Bằng chứng trong PR:** ghi mã FR/MF/AC, nguồn cụ thể, phạm vi và phần chưa làm; liệt kê migration/recovery; ghi lệnh test và kết quả. Không đưa secret, `.env`, dữ liệu cá nhân/khách hàng hoặc model weights lớn lên Git.
5. **Tích hợp:** Giang review quyền server-side, transaction, retry/idempotency, migration, test và ảnh hưởng module khác; chỉ merge sau khi có bằng chứng đạt, rồi ghi nhận release/rollback.

## Nội dung và điều kiện hoàn thành

### INV-00 — G0 và hồ sơ custom

**Owner:** Giang · **Reviewer:** Tú Uyên

- [ ] Đối chiếu policy và acceptance criteria với yêu cầu giáo viên; ghi đúng vào `Modules/Inventory/CUSTOMIZATION.md`, không tự thêm policy.
- [ ] Đánh dấu riêng giá trị nào thực sự chưa được quy định; không hỏi lại mục đã rõ.
- [ ] Ghi vai trò/quyền, nguồn nghiệp vụ, mã WHS-FR/MF/AC, giới hạn tích hợp, test và cách rollback.
- [ ] Cùng nhóm kiểm tra khả năng có dữ liệu và quyền sử dụng cho hai AI; chưa train model ở bước này.
- [ ] Ghi reviewer, deadline và mã GitHub Issue nếu ticket được tạo.

**Hoàn tất khi:** hồ sơ được Tú Uyên review, không mâu thuẫn với yêu cầu giáo viên và các câu hỏi G0 chưa rõ được ghi cụ thể để xin xác nhận.

### INV-01 — Review yêu cầu, ERD, stock movement và API contract

**Owner:** Tú Uyên · **Reviewer:** Giang

**Việc Tú Uyên có thể bắt đầu ngay (chưa code nghiệp vụ production):**

1. Đọc `Modules/Inventory/REQUIREMENTS.md`, tập trung mục 3, 5–12 và WHS-MF-01/WHS-RQ-CORE-01/WHS-AC-01; đọc thêm `CUSTOMIZATION_GUIDE.md` và `AI_REQUIREMENTS_STANDARD.md`.
2. Kiểm tra module hiện tại: `Routes/web.php`, `Examples/README.md`, `Examples/Workflow.php`, `Examples/ai_contract.json`. Ghi rõ phần nào chỉ là ví dụ và phần nào chưa có trong production.
3. Rà soát `Modules/Inventory/CUSTOMIZATION.md`; comment/chuyển cho Giang các chỗ thiếu căn cứ hoặc policy cần hỏi, không tự chốt giá trị.
4. Ghi đề xuất field mapping từ source receipt, ERD/state diagram, stock movement/available, idempotency key, transaction/locking, version, quyền theo kho và API/event contract vào `Modules/Inventory/CUSTOMIZATION.md` theo các mục trong mẫu của giáo viên. Đính kèm sơ đồ trong PR nếu cần; không bắt buộc tạo thêm `DESIGN.md`. Chỗ còn mở phải ghi `Cần xác nhận`, không tự đặt schema/policy cuối cùng.
5. Lập test matrix cho MF-01: receipt hợp lệ; gửi lại cùng key; serial trùng; nhận thiếu; nhận thừa cần duyệt; sai quyền; lỗi giữa transaction.
6. Gửi Giang danh sách câu hỏi G0 ảnh hưởng schema/MF-01, tối thiểu phạm vi serial uniqueness, UoM/rounding, tolerance nhận thừa và role duyệt. Giang xin quyết định từ chủ nghiệp vụ/giáo viên.

**Chưa làm ở task này:** chưa tạo migration, chưa sửa số dư, chưa code luồng nhận hàng thật và chưa tự chọn câu trả lời cho policy còn mở. Tú Uyên làm trên fork/feature branch riêng, xác nhận `git user.name`/`git user.email` là danh tính của mình, commit bằng GitHub account của mình và gửi PR để Giang review; không ai commit thay Uyên. Chỉ bắt đầu migration/MF-01 sau khi G0 và schema/API được duyệt.

- [ ] Thiết kế ERD và trạng thái phiếu theo yêu cầu đã duyệt.
- [ ] Ghi cách lưu movement bất biến, tham chiếu chứng từ nguồn, business/idempotency key và chống xử lý trùng.
- [ ] Chốt cách tính available; hàng đang chuyển không được tính khả dụng ở cả hai kho.
- [ ] Chốt transaction/locking hoặc atomic update cho thao tác đồng thời, version check và phân quyền theo kho.
- [ ] Mô tả API/event contract với Purchase, Sales/POS/Ecommerce và Manufacturing.
- [ ] Gửi sơ đồ và contract cho cả nhóm review trước khi triển khai migration.

**Hoàn tất khi:** Giang review nội dung custom, ERD/API contract và test matrix; nội dung truy vết đúng yêu cầu/nguồn và các quyết định chưa rõ được ghi thành câu hỏi G0, không bị tự giả định.

### INV-02 — WHS-MF-01 nhận hàng

**Owner:** Tú Uyên · **Reviewer:** Giang

- [ ] Thực hiện receipt theo nguồn nhập hợp lệ, số lượng được chấp nhận, kho/vị trí và lot/serial khi áp dụng.
- [ ] Tạo movement trong transaction; không sửa số dư trực tiếp.
- [ ] Chống receipt gửi trùng; chặn serial trùng; hàng không đạt không vào available.
- [ ] Kiểm soát nhận thừa theo policy đã duyệt.
- [ ] Test WHS-AC-01: receipt hợp lệ, retry cùng key, serial trùng, thiếu/thừa, sai quyền và lỗi giữa transaction.

**Hoàn tất khi:** test WHS-AC-01 đạt và số dư đối soát được từ movement.

### INV-03 — WHS-MF-02 đặt giữ và xuất

**Owner:** Huyền Anh · **Reviewer:** Giang

- [ ] Tách trạng thái đặt giữ khỏi xác nhận xuất; tính available từ server.
- [ ] Bảo vệ tranh chấp đồng thời để tổng đặt giữ không vượt hàng được phép sử dụng.
- [ ] Xử lý partial fulfillment và giải phóng lượng giữ còn lại theo policy đã duyệt.
- [ ] Chống retry/dispatch trùng; trả lỗi rõ khi đơn nguồn đổi version hoặc người dùng không có quyền.
- [ ] Test WHS-AC-02 gồm hai đơn đồng thời tranh số hàng cuối, partial, retry và release.

**Hoàn tất khi:** test WHS-AC-02 đạt, không có oversell và movement xuất truy được về đơn nguồn.

### INV-04 — WHS-MF-03 chuyển kho/vị trí

**Owner:** Hà · **Reviewer:** Giang

- [ ] Chuyển trạng thái từ kho nguồn sang in-transit rồi kho đích; kiểm tra quyền ở cả hai đầu.
- [ ] Chỉ tăng tồn đích khi kiểm nhận; ghi nhận nhận thiếu và tạo đối soát.
- [ ] Không làm thay đổi tổng sở hữu do chuyển nội bộ; không để cùng lượng hàng khả dụng đồng thời ở hai kho.
- [ ] Test WHS-AC-03 gồm nhận đủ/thiếu, retry, quyền sai và hủy sau khi xuất.

**Hoàn tất khi:** test WHS-AC-03 đạt và số lượng tại nguồn/in-transit/đích đối soát được.

### INV-05 — WHS-MF-04 kiểm kê và điều chỉnh

**Owner:** Giang · **Reviewer:** Tú Uyên

- [ ] Lưu phạm vi/cutoff/snapshot số sổ riêng với số đếm thực tế.
- [ ] Đối soát movement phát sinh trong lúc kiểm kê; yêu cầu đếm lại và duyệt theo policy.
- [ ] Chỉ tạo adjustment movement sau phê duyệt; ghi người duyệt, lý do và liên kết đợt kiểm kê.
- [ ] Test WHS-AC-04: không sửa trực tiếp số sổ, chưa duyệt không đổi tồn, quyền sai, movement sau cutoff và retry.

**Hoàn tất khi:** mọi điều chỉnh có chứng từ và audit; không cập nhật balance trực tiếp.

### INV-06 — WHS-MF-05 truy vết lô/serial và hàng trả

**Owner:** Hà · **Reviewer:** Giang

- [ ] Truy từ lot/serial qua receipt, transfer, shipment và return.
- [ ] Phân loại hàng trả theo policy: tái nhập, cách ly hoặc loại bỏ.
- [ ] Hàng cách ly/hết hạn/không đạt không được cấp phát như hàng khả dụng.
- [ ] Test WHS-AC-05 gồm truy vết đầy đủ, không xác minh được nguồn, hàng lỗi và quyền sai.

**Hoàn tất khi:** test WHS-AC-05 đạt và mỗi trạng thái hàng trả có lịch sử cùng lý do.

### INV-07 — G1 dữ liệu và AI protocol

**Owner:** Tú Uyên · **Phối hợp:** Huyền Anh (AI-01), Hà (AI-02) · **Reviewer:** Giang

- [ ] Có manifest nguồn/quyền/schema/checksum/thời gian/số mẫu và exclusions.
- [ ] Chốt hướng dẫn nhãn, cutoff/horizon, train/validation/test split và leakage audit trước khi train.
- [ ] AI-01 kiểm tra dữ liệu demand theo SKU-kho-tuần; AI-02 kiểm tra movement theo SKU-kho-ngày và nhãn bất thường đã xác minh.
- [ ] Ghi quy mô sàn, metric, baseline, ablation và ngoại lệ cần xin duyệt trước train.
- [ ] Nếu thiếu dữ liệu hợp lệ/quyền hoặc nhãn, đánh dấu `Blocked` và xin quyết định; không thay bằng dữ liệu ngẫu nhiên để tuyên bố đạt.

**Hoàn tất khi:** Giang duyệt manifest/protocol và dữ liệu đạt yêu cầu hoặc có quyết định ngoại lệ bằng văn bản trước train.

### INV-08 — WHS-MF-06 / AI-01 dự báo nhu cầu

**Owner:** Huyền Anh · **Reviewer:** Giang

- [ ] Chỉ bắt đầu train sau khi INV-07 đạt.
- [ ] Xây pipeline, train code và checkpoint/adapter có tham số học; ghi config, seed, loss và checksum.
- [ ] Đánh giá theo ba rolling folds, có tập test cuối; so sánh baseline và ít nhất hai ablation.
- [ ] Báo forecast 4/8/12 tuần, p10/p50/p90, uncertainty và cờ censor; không tự tạo PO hoặc sửa tồn.
- [ ] Đạt metric đã chốt G0; phân tích ít nhất 20 lỗi và hoàn thành tối thiểu 30 ca tích hợp theo yêu cầu.

**Hoàn tất khi:** WHS-AC-06 và các gate AI G0–G3 có bằng chứng tái lập; không nghiệm thu bằng prompt hoặc output ghi cứng.

### INV-09 — WHS-MF-07 / AI-02 phát hiện bất thường

**Owner:** Hà · **Reviewer:** Giang

- [ ] Chỉ bắt đầu train sau khi INV-07 đạt; không dùng danh tính nhân viên làm nhãn gian lận.
- [ ] Xây pipeline/train code và checkpoint/adapter có tham số học; threshold chọn trên validation.
- [ ] Đánh giá theo split thời gian; so sánh baseline và ít nhất hai ablation.
- [ ] Output score, khoảng thời gian, nguồn và uncertainty; chỉ tạo đề nghị đối soát, không tự điều chỉnh tồn hoặc kết luận gian lận.
- [ ] Đạt metric đã chốt G0; phân tích ít nhất 20 lỗi và hoàn thành tối thiểu 30 ca tích hợp theo yêu cầu.

**Hoàn tất khi:** WHS-AC-07 và các gate AI G0–G3 có bằng chứng tái lập; không nghiệm thu bằng output ghi cứng.

### INV-10 — G3 tích hợp và end-to-end

**Owner:** Cả nhóm · **Điều phối/reviewer:** Giang

- [ ] Tích hợp năm luồng kho với Purchase, Sales/POS/Ecommerce và Manufacturing theo contract đã duyệt.
- [ ] Tích hợp hai AI qua job/state/ACL/version/idempotency; yêu cầu người dùng duyệt đề xuất.
- [ ] Hoàn tất ít nhất 30 ca tích hợp/task cho mỗi chức năng AI và test acceptance của WHS-MF-01..07.
- [ ] Kiểm tra timeout, retry, model down/OOM, worker restart; lỗi AI không làm dừng nghiệp vụ kho.
- [ ] Chứng minh inference chạy nội bộ/local-only theo yêu cầu; lưu kết quả test và bằng chứng.

**Hoàn tất khi:** test matrix end-to-end đạt, lỗi có trạng thái truy vết và các đề xuất AI không tự ghi sổ.

### INV-11 — G4 release và bàn giao

**Owner:** Giang · **Reviewer:** Cả nhóm

- [ ] Tái lập test từ checkout sạch; review migration, quyền, dependency và dữ liệu/secrets.
- [ ] Kiểm tra backup/restore, rollback, worker/scheduler và smoke test theo quyền.
- [ ] Demo đủ bảy luồng; bàn giao test report, API contract, model artifacts/card, hướng dẫn chạy và giới hạn đã biết.

**Hoàn tất khi:** release có phiên bản, bằng chứng nghiệm thu, runbook và phương án rollback.

## Quy ước làm việc

- Mỗi người làm trên fork/feature branch riêng; không commit code chung lên nhánh tài liệu.
- PR phải ghi mã backlog, requirement WHS, thay đổi, test command/kết quả và ảnh hưởng schema/API.
- Giang review; chỉ đánh dấu `Done` sau khi PR merge và test nghiệm thu đạt.
- Thành viên 3/4 có thể chuẩn bị sequence/state diagram và test trong lúc chờ schema; chưa triển khai code phụ thuộc contract chưa duyệt.
- Deadline để `Chưa chốt` cho đến khi nhóm thống nhất lịch; không tự gán ngày.

# Backlog triển khai Inventory

Backlog ban đầu cho nhóm 4 người. Yêu cầu và tiêu chí nghiệm thu lấy từ [Modules/Inventory/REQUIREMENTS.md](./Modules/Inventory/REQUIREMENTS.md), [AI_REQUIREMENTS_STANDARD.md](./AI_REQUIREMENTS_STANDARD.md) và [INVENTORY_ROADMAP_VI.md](./INVENTORY_ROADMAP_VI.md).

> Đây là backlog trong repository để nhóm bắt đầu theo dõi. Chưa phải GitHub Issues và chưa có deadline vì nhóm chưa cung cấp lịch. Giang cần tạo/cập nhật ticket trên GitHub nếu nhóm dùng GitHub Issues, rồi điền số ticket và ngày bàn giao tại đây.

## Thành viên

| Vai trò | Người | Phần chính |
| --- | --- | --- |
| Leader | Giang | G0, backlog, duyệt schema/API, MF-04, review/integration, G3/G4 |
| Thành viên 2 | Tú Huyên | Schema/stock movement, MF-01, data readiness |
| Thành viên 3 | Huyền Anh | MF-02, AI-01 |
| Thành viên 4 | Hà | MF-03/MF-05, AI-02 |

## Bảng backlog

Tất cả việc dưới đây bắt đầu ở `Todo`; chỉ chuyển `Done` khi có PR đã merge và bằng chứng nghiệm thu. Điền deadline sau khi cả nhóm thống nhất lịch.

| ID | Việc | Owner | Reviewer | Phụ thuộc | Deadline | Trạng thái |
| --- | --- | --- | --- | --- | --- | --- |
| INV-00 | Chốt G0 và tạo hồ sơ `CUSTOMIZATION.md` | Giang | Tú Huyên | — | Chưa chốt | In progress |
| INV-01 | Review yêu cầu/hiện trạng; đề xuất ERD, stock movement và API contract | Tú Huyên | Giang | G0 draft đã có; chốt thiết kế sau quyết định INV-00 | Chưa chốt | Todo |
| INV-02 | MF-01 nhận hàng | Tú Huyên | Giang | INV-01 | Chưa chốt | Todo |
| INV-03 | MF-02 đặt giữ và xuất | Huyền Anh | Giang | INV-01, INV-02 | Chưa chốt | Todo |
| INV-04 | MF-03 chuyển kho/vị trí | Hà | Giang | INV-01 | Chưa chốt | Todo |
| INV-05 | MF-04 kiểm kê và điều chỉnh | Giang | Tú Huyên | INV-01, INV-02 | Chưa chốt | Todo |
| INV-06 | MF-05 truy vết lô/serial và hàng trả | Hà | Giang | INV-02, INV-03, INV-04 | Chưa chốt | Todo |
| INV-07 | G1: xác minh dữ liệu/quyền và khóa AI protocol | Tú Huyên; Huyền Anh/Hà phối hợp | Giang | INV-00 | Chưa chốt | Todo |
| INV-08 | AI-01 dự báo nhu cầu | Huyền Anh | Giang | INV-07 đạt | Chưa chốt | Todo |
| INV-09 | AI-02 phát hiện bất thường | Hà | Giang | INV-07 đạt | Chưa chốt | Todo |
| INV-10 | G3: tích hợp, kiểm thử end-to-end và vận hành nội bộ | Cả nhóm; Giang điều phối | Giang | INV-02..INV-09 | Chưa chốt | Todo |
| INV-11 | G4: nghiệm thu, release, runbook và rollback | Giang | Cả nhóm | INV-10 đạt | Chưa chốt | Todo |

## Quy trình bắt buộc theo tài liệu giáo viên

1. **Trước khi code:** đọc `CUSTOMIZATION_GUIDE.md`, kiến trúc ERP.Core, yêu cầu chung, `Modules/Inventory/REQUIREMENTS.md`, chuẩn AI và nguồn tham khảo liên quan.
2. **Khai báo trước:** ghi thay đổi vào `Modules/Inventory/CUSTOMIZATION.md` theo mẫu của giáo viên: FR/MF/AC, nguồn và giới hạn, phạm vi, route/API, roles/permissions, dữ liệu/schema/state, migration/recovery, queue/retry/idempotency, test và deploy/rollback. Không code policy chưa có căn cứ.
3. **Làm đúng quyền và danh tính Git:** mỗi thành viên fork repo nhóm; trong clone của thành viên, `origin` là fork cá nhân và `upstream` là repo nhóm, dùng `main` làm nhánh tích hợp chung. Repo giáo viên chỉ để đọc, có thể thêm remote riêng nếu cần. Mỗi người dùng GitHub account và `user.name`/`user.email` của chính mình; kiểm tra author trước commit, không commit thay/giả danh người khác. PR gửi từ fork cá nhân về repo nhóm; không push thẳng vào `main`. Giang là người duy nhất có quyền ghi/merge/tích hợp vào repo nhóm. Thành viên vẫn có thể tham gia review PR.
4. **Quy ước branch:** dùng `<type>/<module>-<requirement-or-task-id>` viết thường, ngăn cách bằng dấu `-`; không thêm tên người nếu không có xung đột. Tài liệu INV-01 dùng `docs/inventory-inv-01`; nhánh code MF-01 sau khi được duyệt dùng `feat/inventory-whs-mf-01`; PR của cả hai nhánh đều target `main`. Git author/PR account mới là nơi ghi người thực hiện. Branch protection của `main` chưa được xác minh; Giang kiểm tra trước khi giao code chung.
5. **Bằng chứng trong PR:** ghi mã FR/MF/AC, nguồn cụ thể, phạm vi và phần chưa làm; liệt kê migration/recovery; ghi lệnh test và kết quả. Không đưa secret, `.env`, dữ liệu cá nhân/khách hàng hoặc model weights lớn lên Git.
6. **Tích hợp:** Giang review quyền server-side, transaction, retry/idempotency, migration, test và ảnh hưởng module khác; chỉ merge sau khi có bằng chứng đạt, rồi ghi nhận release/rollback.

## Nội dung và điều kiện hoàn thành

### INV-00 — G0 và hồ sơ custom

**Owner:** Giang · **Reviewer:** Tú Huyên

- [ ] Đối chiếu policy và acceptance criteria với yêu cầu giáo viên; ghi đúng vào `Modules/Inventory/CUSTOMIZATION.md`, không tự thêm policy.
- [ ] Đánh dấu riêng giá trị nào thực sự chưa được quy định; không hỏi lại mục đã rõ.
- [ ] Ghi vai trò/quyền, nguồn nghiệp vụ, mã WHS-FR/MF/AC, giới hạn tích hợp, test và cách rollback.
- [ ] Cùng nhóm kiểm tra khả năng có dữ liệu và quyền sử dụng cho hai AI; chưa train model ở bước này.
- [ ] Ghi reviewer, deadline và mã GitHub Issue nếu ticket được tạo.

**Hoàn tất khi:** hồ sơ được Tú Huyên review, không mâu thuẫn với yêu cầu giáo viên và các câu hỏi G0 chưa rõ được ghi cụ thể để xin xác nhận.

### INV-01 — Review yêu cầu, ERD, stock movement và API contract

**Owner:** Tú Huyên · **Reviewer:** Giang

**Phiếu giao việc chi tiết:** [INVENTORY_TU_HUYEN_INV01_VI.md](./INVENTORY_TU_HUYEN_INV01_VI.md)

**Mục tiêu:** trước hết tạo đề xuất schema/API và kiểm tra yêu cầu MF-01; chưa code nghiệp vụ production.

#### Bước 1 — Chuẩn bị đúng fork, branch và danh tính

1. Fork repository **nhóm** `GiangNguyenTruong0223/Nhom7_LapTrinhWeb` vào tài khoản GitHub của Tú Huyên; không fork repo giáo viên để làm nhánh nộp bài.
2. Clone fork cá nhân của mình. Đặt `origin` là fork cá nhân và thêm repo nhóm làm `upstream`; `upstream` của repo giáo viên chỉ để đọc.
3. Tạo branch tài liệu riêng `docs/inventory-inv-01`, dựa trên `upstream/main`. Không làm trên branch tài liệu của Giang hoặc branch dùng chung. Khi chuyển sang code MF-01 sau khi được duyệt, tạo branch mới `feat/inventory-whs-mf-01`, cũng dựa trên `upstream/main`.
4. Trước commit, kiểm tra `git remote -v`, `git config --get user.name` và `git config --get user.email`. Dùng tài khoản và danh tính Git thật của Tú Huyên; không dùng credential của Giang, không để người khác commit thay Tú Huyên.

#### Bước 2 — Đọc đúng nguồn trước khi thiết kế

1. Đọc `CUSTOMIZATION_GUIDE.md`, file kiến trúc ERP.Core, yêu cầu chung `REQUIREMENTS.md`, `Modules/Inventory/REQUIREMENTS.md`, `AI_REQUIREMENTS_STANDARD.md` và `REFERENCE_SOURCES.md`.
2. Đọc kỹ `WHS-FR-01`, `WHS-MF-01`, `WHS-RQ-CORE-01`, `WHS-AC-01` và yêu cầu về quyền, dữ liệu, version, transaction/idempotency.
3. Dùng Odoo 18 “One-step receipt and delivery” làm nguồn tham khảo được dẫn trong Inventory requirement; chỉ ghi hành vi nguồn thực sự chứng minh, không suy ra policy doanh nghiệp ngoài đề.

#### Bước 3 — Kiểm tra Inventory hiện có của nhóm

Đọc các file sau và ghi trong PR phần nào là ví dụ, phần nào còn thiếu:

- `Modules/Inventory/Routes/web.php`
- `Modules/Inventory/Examples/README.md`
- `Modules/Inventory/Examples/Workflow.php`
- `Modules/Inventory/Examples/fixtures.json`
- `Modules/Inventory/Examples/ai_contract.json`
- `Modules/Inventory/Config/config.php`

Hiện tại route đi vào trang examples; workflow chỉ tính snapshot khả dụng, không ghi tồn thật; AI contract chưa triển khai. Không coi các file mẫu/fixture là receipt production, stock ledger hay dataset huấn luyện.

#### Bước 4 — Review hồ sơ custom và đề xuất thiết kế

1. Rà `Modules/Inventory/CUSTOMIZATION.md`; kiểm tra policy đã ghi có đúng nguồn và mã yêu cầu không. Gửi Giang mọi chỗ sai/thiếu.
2. Trong `CUSTOMIZATION.md`, ghi **đề xuất** field mapping từ source receipt: mã chứng từ nguồn/version, SKU, lượng nhận/chấp nhận/từ chối, UoM, kho/vị trí và lot/serial/hạn dùng nếu áp dụng. Đây là mapping cần review, chưa phải schema cuối.
3. Đề xuất ERD/state flow và ranh giới transaction: receipt/source, dòng nhận, movement, liên kết lô/serial khi dùng; chống duplicate bằng request/business key; xác nhận không tạo movement trùng.
4. Đề xuất tính available và cách biểu diễn movement/balance để không sửa số dư trực tiếp; nêu locking/atomic update và version check cho xử lý đồng thời.
5. Ghi route/API/event contract cần cho MF-01 và nguồn Purchase. Chỉ đánh dấu pending nếu chưa có contract module nguồn; không tạo mock rồi ghi là tích hợp xong.
6. Gắn từng phần với WHS-FR-01/MF-01/RQ-CORE-01/AC-01, nguồn tham khảo, quyền, migration/recovery và kiểm tra. Ghi `Cần xác nhận` ở điểm thiếu policy; không bắt buộc tạo thêm `DESIGN.md`.

#### Bước 5 — Lập test matrix MF-01 trước khi code

| Ca kiểm tra | Kết quả mong đợi cần ghi trong test matrix |
| --- | --- |
| Receipt hợp lệ | Chỉ lượng được chấp nhận tạo movement; có liên kết source receipt. |
| Gửi lại cùng request/business key | Không tạo receipt hoặc movement lần hai (WHS-AC-01). |
| Serial trùng | Bị chặn theo phạm vi uniqueness được Giang/chủ nghiệp vụ xác nhận. |
| Nhận thiếu | Lưu lượng thực nhận/được chấp nhận; không tự điền lượng theo PO. |
| Nhận thừa ngoài tolerance | Chờ cách xử lý/người duyệt được xác nhận; không tự cho qua. |
| User không có quyền tại kho | Server từ chối, kể cả gọi URL trực tiếp. |
| Lỗi giữa xác nhận và ghi movement | Transaction không để trạng thái nửa chừng hoặc số dư lệch. |

#### Bước 6 — Báo câu hỏi cho Giang, chờ review

Gửi Giang các câu hỏi ảnh hưởng thiết kế: phạm vi serial uniqueness; UoM/độ chính xác/làm tròn; tolerance nhận thừa và role duyệt; chính sách tồn âm; quyền tại kho. Giang là người xin xác nhận chính thức từ chủ nghiệp vụ/giáo viên và ghi quyết định vào `CUSTOMIZATION.md`.

#### Bước 7 — Nộp kết quả theo quy trình giáo viên

1. Commit các thay đổi của mình trên branch cá nhân, với danh tính Git cá nhân.
2. Mở PR từ fork của Tú Huyên vào `main` của repo nhóm.
3. PR ghi WHS-FR-01/MF-01/RQ-CORE-01/AC-01, nguồn tham khảo, file thay đổi, test matrix/kết quả và các policy còn pending.
4. Giang review; Tú Huyên xử lý comment trên branch của mình. Chỉ Giang merge/tích hợp.

**Chưa làm ở INV-01:** không tạo migration, không sửa số dư, không code luồng nhận hàng thật, không huấn luyện AI và không tự chốt policy còn mở. Sau khi Giang duyệt G0 cùng schema/API, INV-02 mới là phần bắt đầu code MF-01.

- [ ] Thiết kế ERD và trạng thái phiếu theo yêu cầu đã duyệt.
- [ ] Ghi cách lưu movement bất biến, tham chiếu chứng từ nguồn, business/idempotency key và chống xử lý trùng.
- [ ] Chốt cách tính available; hàng đang chuyển không được tính khả dụng ở cả hai kho.
- [ ] Chốt transaction/locking hoặc atomic update cho thao tác đồng thời, version check và phân quyền theo kho.
- [ ] Mô tả API/event contract với Purchase, Sales/POS/Ecommerce và Manufacturing.
- [ ] Gửi sơ đồ và contract cho cả nhóm review trước khi triển khai migration.

**Hoàn tất khi:** PR của Tú Huyên có nội dung custom/đề xuất ERD/API/test matrix được Giang review; mọi nội dung truy vết đúng WHS-FR-01/MF-01/RQ-CORE-01/AC-01 và nguồn; câu hỏi chưa rõ được ghi thành G0, không bị tự giả định. Migration/MF-01 chỉ bắt đầu sau khi G0/schema được duyệt.

### INV-02 — WHS-MF-01 nhận hàng

**Owner:** Tú Huyên · **Reviewer:** Giang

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

**Owner:** Giang · **Reviewer:** Tú Huyên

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

**Owner:** Tú Huyên · **Phối hợp:** Huyền Anh (AI-01), Hà (AI-02) · **Reviewer:** Giang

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

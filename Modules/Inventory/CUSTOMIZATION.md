# Khai báo custom Inventory

| Trường | Nội dung |
| --- | --- |
| Mã thay đổi | INV-G0 |
| Module sở hữu dữ liệu | Inventory |
| Leader/owner | Giang |
| Reviewer thiết kế ban đầu | Tú Huyên |
| Trạng thái | Hồ sơ G0 ban đầu; các quyết định ghi “Cần xác nhận” chưa được tự chốt |
| Yêu cầu | WHS-FR-01..07; WHS-MF-01..07; WHS-RQ-CORE-01..05; WHS-AC-01..07 |

## 1. Nguồn và căn cứ

Đã đối chiếu repository giáo viên `ChienNguyensrdn/project-php-hk1-2026`, nhánh `upstream/main`, commit `0f5260ad1b490e4b714ba91bb6507fe199545b28`. Các tài liệu yêu cầu dưới đây khớp với bản đang có trong repository nhóm.

- [Hướng dẫn kỹ thuật custom](../../CUSTOMIZATION_GUIDE.md): policy repository, khai báo custom, module ownership, quyền, migration, queue, AI và tích hợp.
- [Yêu cầu Inventory của giáo viên](REQUIREMENTS.md): 5 luồng nghiệp vụ bắt buộc, 2 chức năng AI, RQ-CORE, các AC và những điểm G0 còn mở.
- [Chuẩn AI bắt buộc](../../AI_REQUIREMENTS_STANDARD.md): dữ liệu/quyền, split, train, baseline, ablation, metric và nghiệm thu.
- [Nguồn tham khảo phần mềm](../../REFERENCE_SOURCES.md): registry dẫn chứng nghiệp vụ và AI.

Nguồn phần mềm được yêu cầu đối chiếu:

| Yêu cầu | Nguồn tham khảo | Ranh giới sử dụng |
| --- | --- | --- |
| WHS-MF-01 | [Odoo 18 — One-step receipt and delivery](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/shipping_receiving/daily_operations/receipts_delivery_one_step.html) | Căn cứ thao tác/đối tượng; không tự suy ra policy doanh nghiệp không được nêu. |
| WHS-MF-02 | [Odoo 18 — At confirmation reservation](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/shipping_receiving/reservation_methods/at_confirmation.html) | Căn cứ reservation; hợp đồng ERP.Core ở RQ-CORE-02 mới là yêu cầu triển khai. |
| WHS-MF-03 | [Odoo 18 — Process batch transfers](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/barcode/operations/process_transfers.html) | Căn cứ thao tác chuyển; không tự thêm quy tắc duyệt/hủy. |
| WHS-MF-04 | [Odoo 18 — Inventory adjustments](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/warehouses_storage/inventory_management/count_products.html) | Căn cứ kiểm kê/điều chỉnh; ngưỡng cụ thể cần xác nhận. |
| WHS-MF-05 | [Odoo 18 — Product tracking](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/product_management/product_tracking.html) | Căn cứ lot/serial; phạm vi uniqueness và retention cần xác nhận. |
| WHS-MF-06 / AI-01 | [Microsoft Dynamics 365 — Demand forecasting algorithms](https://learn.microsoft.com/en-us/dynamics365/supply-chain/demand-planning/forecast-algorithm-types) | Chỉ tham khảo hành vi demand forecasting; model, dữ liệu và ngưỡng theo yêu cầu ERP.Core. |
| WHS-MF-07 / AI-02 | [Power BI — Anomaly detection](https://learn.microsoft.com/en-us/power-bi/visuals/power-bi-visualization-anomaly-detection) | Chỉ tham khảo hành vi phát hiện anomaly; model, dữ liệu và ngưỡng theo yêu cầu ERP.Core. |

## 2. Policy giáo viên áp dụng cho nhóm

1. **Phạm vi bắt buộc:** triển khai đủ 5 luồng nghiệp vụ WHS-MF-01..05 và 2 AI WHS-MF-06..07; phải có bằng chứng end-to-end, không nghiệm thu chỉ bằng CRUD.
2. **Không tự đặt policy nghiệp vụ:** mỗi thay đổi phải truy vết về WHS-FR/MF/AC và nguồn. Nguồn tham khảo chỉ chứng minh hành vi được dẫn; quy tắc chưa được nêu phải được chủ nghiệp vụ xác nhận trước khi code.
3. **Quyền:** kiểm tra ở server trên mọi request và bản ghi, gồm URL trực tiếp, file/export và job nền. Ẩn menu không thay thế authorization. Giới hạn kho/đơn vị cụ thể cần theo quyết định G0.
4. **Tồn kho:** tồn khả dụng dựa trên tồn thực tế trừ lượng đặt giữ và phần không được sử dụng; không tính trùng hàng đang chuyển. Mọi biến động phải gắn chứng từ nguồn và mã chống trùng; không sửa số dư trực tiếp. Tồn âm chỉ được phép nếu có policy được duyệt.
5. **Tính toàn vẹn:** xác nhận có kiểm tra version; xử lý tranh chấp bằng transaction/locking hoặc atomic update; retry cùng mã không tạo hiệu ứng nghiệp vụ lần hai.
6. **Module ownership:** nghiệp vụ và dữ liệu thuộc Inventory đặt trong `Modules/Inventory`. Thay đổi `app/`, bootstrap, Docker, dependency hoặc cấu hình dùng chung cần Leader review và đánh giá ảnh hưởng liên module.
7. **Migration:** có kế hoạch nâng cấp, phục hồi và tương thích dữ liệu cũ; không sửa migration đã chạy ở môi trường chung.
8. **Job nền:** tác vụ dài phải có queue, trạng thái, timeout, lỗi có thể truy vết và retry chống trùng; kiểm tra lại quyền và version khi worker xử lý.
9. **AI tự xây dựng:** mỗi task phải có dữ liệu/nhãn có quyền, pipeline huấn luyện, tham số học/checkpoint, baseline, ablation và báo cáo metric theo chuẩn AI. Prompt hoặc model tải sẵn chạy nguyên trạng không đủ điều kiện.
10. **AI chạy nội bộ:** Module AI không gọi API bên thứ ba cho inference, embedding, rerank, OCR, đánh giá hay fallback. Dịch vụ tự vận hành trong mạng nội bộ được phép nếu đáp ứng kiểm tra local-only/deny-egress.
11. **Dữ liệu và secrets:** không commit `.env`, mật khẩu/token, PII, tài liệu khách hàng, log nhạy cảm, database dump, `vendor` hay trọng số model lớn. Dữ liệu AI phải có manifest/quyền; thiếu dữ liệu hợp lệ thì dừng tại G0, không thay bằng dữ liệu ngẫu nhiên để tuyên bố đạt.
12. **Git/release:** `main` của repo nhóm là nhánh tích hợp; thành viên phát triển trên fork/feature branch và gửi PR vào `main`. Chỉ Giang (Leader) tích hợp/ghi lên repo nhóm hoặc môi trường chung sau khi review diff, test, migration và kế hoạch khôi phục. Branch protection của `main` cần Giang xác minh.

## 3. Phạm vi triển khai và hiện trạng Inventory của nhóm

### Phạm vi trong đề tài

- **WHS-MF-01 nhận hàng** (WHS-FR-01, WHS-RQ-CORE-01, WHS-AC-01). Thủ kho nhận từ nguồn hợp lệ tại vị trí được phép. Chặn serial trùng theo phạm vi đã duyệt và yêu cầu duyệt khi vượt dung sai. Ghi tăng đúng lượng chấp nhận trong một giao dịch. Gửi lại xác nhận không làm tăng tồn lần hai. Xem §9.1.
- **WHS-MF-02 đặt giữ/xuất:** tách reserve khỏi dispatch, chống oversell đồng thời và truy vết xuất (WHS-AC-02).
- **WHS-MF-03 chuyển kho/vị trí:** theo dõi source → in-transit → destination; không làm cùng lượng khả dụng ở hai kho (WHS-AC-03).
- **WHS-MF-04 kiểm kê/điều chỉnh:** snapshot/cutoff, đếm và duyệt; chỉ điều chỉnh bằng movement đã duyệt, không sửa số sổ trực tiếp (WHS-AC-04).
- **WHS-MF-05 lot/serial/trả hàng:** truy vết lịch sử; hàng cách ly không được xuất dù còn tồn thực tế (WHS-AC-05).
- **WHS-MF-06 / AI-01:** dự báo nhu cầu SKU-kho có bất định; đề nghị phục vụ MF-02, không tự tạo PO hoặc sửa tồn (WHS-AC-06).
- **WHS-MF-07 / AI-02:** phát hiện bất thường để đối soát MF-04; không tự điều chỉnh tồn hoặc kết luận gian lận (WHS-AC-07).

### Những gì đã được kiểm tra trong repository nhóm

Các file hiện có trong `Modules/Inventory`:

- `REQUIREMENTS.md`, `Config/config.php`, `Routes/web.php`.
- `Examples/README.md`, `Examples/Workflow.php`, `Examples/fixtures.json`, `Examples/ai_contract.json`.
- Đã có `CUSTOMIZATION.md`. Chưa thấy production migrations/models/services/tests trong module, stock ledger production hoặc model/checkpoint AI.

`Routes/web.php` chuyển `/modules/inventory` sang `/modules/inventory/examples` và yêu cầu `auth` cùng `can:access Inventory`. `Examples/Workflow.php` chỉ tính snapshot `on_hand - reserved`, trả `stock_changed: false`; tài liệu ví dụ nói rõ đây không phải reservation thật, chưa giải quyết stock ledger/serial/backorder/concurrency. `ai_contract.json` đánh dấu cả hai task `not_implemented`. Vì vậy các file này là mẫu đào tạo/contract, không phải bằng chứng các luồng production đã hoàn thành.

## 4. Dữ liệu, quyền và hợp đồng thiết kế

### Vai trò ban đầu theo yêu cầu

| Vai trò | Trách nhiệm trong yêu cầu | Cần xác nhận ở G0 |
| --- | --- | --- |
| Thủ kho | Thực hiện phiếu tại kho được cấp quyền. | Cách gán kho và quyền từng thao tác. |
| Quản lý kho | Duyệt kiểm kê/điều chỉnh. | Ngưỡng recount/approval và phạm vi ủy quyền. |
| Nhân viên nghiệp vụ | Yêu cầu giữ/nhận/xuất theo hồ sơ nguồn. | Phạm vi truy cập hồ sơ và các thao tác cụ thể. |

Authorization phải được kiểm tra tại server và theo bản ghi. Job nền kiểm tra lại quyền; kết quả AI gắn với requester, snapshot và version. Không coi việc ẩn nút hoặc `Super Admin` là bằng chứng phân quyền đạt.

### Quy tắc dữ liệu đã có trong yêu cầu

- Tồn, reservation, phần không sử dụng và hàng in-transit phải có cách biểu diễn tách bạch; không cộng trùng lượng.
- Mỗi movement có nguồn và idempotency/business key; số dư phải đối soát được từ giao dịch đã xác nhận.
- Phiếu kho có source, lines, lot/serial khi áp dụng, người thực hiện và trạng thái. Tài liệu yêu cầu mô tả nháp → chờ xử lý → hoàn tất; hủy trước khi hoàn tất; nhánh từ chối/hủy/điều chỉnh giữ lý do và liên kết bản gốc.
- Trạng thái đã xác nhận phải kiểm tra version để tránh ghi đè đồng thời.
- Chưa chốt tên bảng, schema chi tiết, index và endpoint. Tú Huyên cùng Giang ghi các nội dung này ở ERD/API contract trước khi tạo migration; không tự khẳng định mô hình bảng đã được duyệt.

### Giao tiếp liên module

Các tích hợp dự kiến là Purchase → nhận hàng; Sales/POS/Ecommerce → đặt giữ/xuất/trả; Manufacturing → xuất nguyên liệu/nhập thành phẩm. Mỗi message/request phải mang source record, request/event ID và version; receiver chống trùng. Hồ sơ chưa được module nguồn xác nhận không được coi là thành công. Đề xuất INV-01 tại §9.6 đang chờ duyệt và xác nhận từ Purchase.

## 5. Các giá trị nghiệp vụ cần xác nhận ở G0

Đây là các điểm yêu cầu giáo viên để mở; ghi nhận ở đây để không tự chọn giá trị. Giang xin chủ nghiệp vụ/giảng viên xác nhận trước khi hiện thực nhánh liên quan:

| Mục cần xác nhận | Vì sao cần quyết định | Owner theo dõi | Trạng thái |
| --- | --- | --- | --- |
| Cho phép tồn âm hay không, và nếu có thì ai được duyệt | Yêu cầu chỉ cho phép tồn âm theo policy đã duyệt. | Giang | Chưa xác nhận |
| Phạm vi serial uniqueness và quy tắc lot/serial | RQ yêu cầu serial duy nhất theo phạm vi đã chốt; phạm vi cụ thể chưa ghi. | Giang + Tú Huyên | Chưa xác nhận |
| Quy đổi UoM, độ chính xác và làm tròn | Yêu cầu nói quy đổi theo cấu hình, chưa nêu conversion/rounding cụ thể. | Giang + Tú Huyên | Chưa xác nhận |
| Tolerance nhận thừa và người duyệt | Nhận thừa ngoài dung sai cần duyệt nhưng ngưỡng/role chưa nêu. | Giang | Chưa xác nhận |
| Phạm vi nhận hàng theo kho và vị trí | Xác định quyền lập, xác nhận, hủy phiếu theo từng kho, vị trí và bản ghi. Xem G0-05 ở §9.8. | Giang | Chưa xác nhận |
| Cutoff kiểm kê, xử lý movement trong lúc đếm, ngưỡng recount | Phải đối soát movement sau snapshot; ngưỡng cụ thể chưa nêu. | Giang | Chưa xác nhận |
| Hủy transfer sau khi đã xuất; phân loại hàng trả | Có yêu cầu dùng phiếu hoàn chuyển và phân loại hàng trả; chi tiết policy cần xác nhận. | Giang + Hà | Chưa xác nhận |
| Retention truy vết và dữ liệu AI/quyền sử dụng | Yêu cầu cần nguồn/quyền/retention; chưa có bằng chứng nguồn dữ liệu nhóm được quyền dùng. | Tú Huyên; Giang quyết định gate | Chưa xác nhận |
| Metric/threshold và khả năng đáp ứng với dữ liệu/hardware hiện có | Chuẩn AI nêu ngưỡng ban đầu; phải kiểm tra feasibility và khóa protocol trước train, không hạ ngưỡng sau khi mở test. | Huyền Anh (AI-01), Hà (AI-02), Giang duyệt | Chưa xác nhận |
| Hiệu năng API “90% dưới 5 giây với 100 người dùng” | Yêu cầu ghi đây là mục tiêu tham khảo, chưa phải SLA/kết quả đo. | Giang | Chưa xác nhận |

Không hỏi lại các phần đã quy định như phạm vi 5+2, AC hiện có, không sửa balance trực tiếp, quyền server-side hay cấm API bên thứ ba cho Module AI. Chỉ xin quyết định các giá trị thực sự còn để mở.

## 6. AI: dữ liệu, train và nghiệm thu

### AI-01 — WHS-MF-06

- Input/target: xuất bán hoặc tiêu thụ SKU-kho-tuần, lịch hết hàng, khuyến mại đã biết và returns tách riêng; target là nhu cầu tương lai, phân biệt sales quan sát với demand mất do stockout.
- Phải có manifest nguồn/quyền, schema, thời gian, checksum, số mẫu và exclusions; sàn yêu cầu 20 chuỗi × 104 tuần hoặc độ phủ tương đương hai mùa; ba rolling folds và ít nhất 12 mốc test cuối.
- Huấn luyện global intermittent-demand quantile forecaster; báo forecast 4/8/12 tuần, p10/p50/p90 và censor flag.
- So sánh baseline theo protocol, ít nhất hai ablation, metric/slices/CI và ít nhất 20 lỗi; cần checkpoint/adapter có tham số học.
- Các ngưỡng từ chuẩn AI là ngưỡng ban đầu; G0 xác nhận feasibility trước khi train.
- Tích hợp vào MF-02 dưới dạng đề nghị người dùng xem xét; không tự tạo đơn mua hoặc sửa tồn.

### AI-02 — WHS-MF-07

- Input/target: movement theo SKU-kho-ngày; nhãn anomaly do kiểm kho xác minh. Không dùng danh tính nhân viên làm label gian lận; synthetic anomalies báo riêng.
- Sàn yêu cầu 20 chuỗi × 180 mốc, 100 sự kiện đã xác minh và ít nhất 30 sự kiện test; split theo thời gian/nhóm, threshold chọn trên validation.
- Huấn luyện temporal reconstruction/density hoặc supervised model; output score, khoảng thời gian, chỉ tiêu lệch, source và uncertainty.
- So sánh baseline theo protocol, ít nhất hai ablation, metric/slices/CI và ít nhất 20 lỗi; cần checkpoint/adapter có tham số học.
- Tích hợp thành danh sách cần đối soát trong MF-04; không tự điều chỉnh tồn hoặc kết luận gian lận.

### Điều kiện chung cho hai task

- Dataset phải hợp pháp/có quyền và đủ đại diện; nếu chưa đủ thì dừng G0, không thay bằng dữ liệu ngẫu nhiên để chứng minh đạt.
- Tách train/validation/test trước augmentation; task thời gian dùng split thời gian, cutoff và leakage audit; tập test cuối được giữ độc lập.
- Train/evaluate/inference nội bộ; không dùng API bên thứ ba. Ghi network allowlist/deny-egress và thử khi Internet bị chặn theo chuẩn AI.
- Mỗi chức năng cần ít nhất 30 ca tích hợp/task, checkpoint/checksum, baselines, ablations, report và ≥20 lỗi phân tích; trạng thái `not_implemented` chỉ đổi sau khi có bằng chứng.

## 7. Module, route, migration và kiểm thử dự kiến

- **Route hiện tại:** chỉ có redirect tới examples với auth/permission. Endpoint MF-01 và tên route ở §9.6 đang chờ duyệt; route mới phải theo module conventions và có auth/can ở server.
- **Schema/migration:** hiện chưa có migration nghiệp vụ trong module. Tú Huyên thiết kế schema và migration plan; migration cần upgrade/recovery và provider nạp migration theo cơ chế của dự án. Không sửa migration đã chạy chung.
- **Service/model/UI:** chưa có production implementation. Code nghiệp vụ đặt trong Inventory, không đổi tên `training_*` thành entity thật.
- **Tests:** ánh xạ từng test tới WHS-AC-01..07, permission/scope, retry/idempotency, concurrency, transaction failure, migration và tích hợp nguồn. AI thêm data split/leakage, baselines/ablations, model failure và local-only evidence.
- **Queue:** dùng cho việc dài như batch/AI khi cần; có trạng thái, timeout, retry chống trùng, lỗi có thể truy vết và kiểm tra lại quyền/version.
- **Deploy/rollback:** chưa triển khai production. Giang review diff, test, migration, backup/restore, smoke test và runbook trước khi tích hợp vào môi trường chung.

## 8. Trạng thái quyết định

| Mục | Trạng thái |
| --- | --- |
| Đã đối chiếu requirements/guide với `upstream/main` | Hoàn tất cho hồ sơ G0 ban đầu |
| Phạm vi 5 nghiệp vụ + 2 AI | Đã nêu bắt buộc trong yêu cầu giáo viên |
| Ghi policy giáo viên và hiện trạng code nhóm | Đã có nhận xét INV-01 tại §9.2, chờ Giang review |
| Các policy nghiệp vụ còn mở ở mục 5 | Chờ Giang xin xác nhận; chưa dùng làm logic production |
| Schema/API contract | Đã đề xuất tại §9, chưa phê duyệt |
| Production Inventory và hai model AI | Chưa triển khai đầy đủ |
| PR/triển khai môi trường chung | Chưa có bằng chứng nghiệm thu production |

## 9. INV-01 · Đề xuất thiết kế nhận hàng vào kho

| Phụ trách | Review | Mốc đối chiếu | Trạng thái |
|---|---|---|---|
| Đoàn Tú Huyên | Giang | 22/12/2026 · `11085ee70317` | Chờ duyệt G0 và thiết kế |

**Phạm vi** Phân tích tĩnh bản ZIP nhánh `docs/inventory-G0-customization`. Chưa triển khai nghiệp vụ. Các tên trường, quan hệ, route, chỉ mục và mã phản hồi bên dưới là đề xuất để review.

Mỗi lần xác nhận hợp lệ chỉ ghi tăng kho theo lượng đã kiểm nhận và chấp nhận. Nếu đơn mua ghi 10 chiếc, kho nhận 9 và loại 1 chiếc hỏng thì lượng thiếu là 1, lượng từ chối là 1 và kho chỉ tăng 8. Gửi lại cùng yêu cầu vẫn chỉ tăng tổng cộng 8 chiếc.

### 9.1. Truy vết yêu cầu

W là [yêu cầu Inventory](REQUIREMENTS.md), P là [phiếu INV-01](../../INVENTORY_TU_HUYEN_INV01_VI.md). Các dòng tham chiếu ứng với bản ZIP. Mã rút gọn ở cột đầu được dùng trong ma trận kiểm thử.

| Mã | Yêu cầu được đối chiếu | Căn cứ | Thiết kế và kiểm tra |
|---|---|---|---|
| WHS-FR-01 (FR) | Tăng tồn theo lượng được chấp nhận | W dòng 50, 58–60 | §9.3–9.5, T01, T04, T11 |
| WHS-MF-01 (MF) | Thủ kho mở nguồn hợp lệ, đếm, ghi thông tin theo dõi, xử lý lệch và xác nhận | W dòng 64–84, 41–44 | §9.3–9.6, T01–T06, T13 |
| WHS-RQ-CORE-01 (RQ) | Source receipt, SKU, lot/serial, UoM, vị trí, lượng, chống trùng và transaction | W dòng 248, bổ sung §3, §7–8 | §9.4–9.6, T02–T03, T06–T10, T12, T14 |
| WHS-AC-01 (AC) | Gửi lại xác nhận không tăng tồn lần hai | W dòng 86, 248 | §9.5–9.7, T02, T08, T10 |

Theo W dòng 232 và [registry](../../REFERENCE_SOURCES.md) dòng 5–11, 83, nguồn Odoo 18 ở §1 minh họa việc nhận hàng một bước. Các ràng buộc giao dịch căn cứ vào W §12 và [hướng dẫn custom](../../CUSTOMIZATION_GUIDE.md) §7. Không suy ra quyền duyệt hay dung sai từ Odoo.

### 9.2. Kết quả kiểm tra hiện trạng và nhận xét cho Giang

| File trong Inventory | Bằng chứng ở bản đối chiếu | Giới hạn |
|---|---|---|
| [Routes/web.php](Routes/web.php) dòng 6–10 | Redirect sang examples, middleware auth và can:access Inventory, gọi ExampleRoutes::register | Chưa thấy route xác nhận receipt |
| [Config/config.php](Config/config.php) dòng 2 | Tồn kho, nhóm Chuỗi cung ứng, enabled=true, đường dẫn /modules/inventory | Cấu hình hiển thị không chứng minh quyền theo kho |
| [Examples/README.md](Examples/README.md) dòng 5–11 | Bản nháp MF-02, revision, queue examples | Không có bằng chứng về nhận hàng MF-01 |
| [Examples/Workflow.php](Examples/Workflow.php) hàm requirement và evaluate | Mẫu MF-02 tính on_hand − reserved, trả stock_changed=false | Chưa ghi biến động thật hoặc xử lý hai giao dịch kho đồng thời |
| [Examples/fixtures.json](Examples/fixtures.json) | SKU-A tồn 10, giữ 5, yêu cầu 4 hoặc 6. Mức khả dụng tính tay là 5 | Dữ liệu giả cho hai nhánh mẫu, không dùng làm tập train/test theo [chuẩn AI](../../AI_REQUIREMENTS_STANDARD.md) §3 DATA-04 |
| [Examples/ai_contract.json](Examples/ai_contract.json) dòng 26, 40 | WHS-AI-01 và WHS-AI-02 cùng ghi not_implemented | Chưa có bằng chứng checkpoint hoặc mô hình đã học |

**Review hồ sơ G0** (P §3). Chính sách quyền, ghi sổ và chống lặp ở §2 điểm 3–5 phù hợp W §3–5, §8 và §12. Nguồn Odoo đã có tại §1. Dòng phạm vi MF-01 ban đầu mới gắn MF và AC, thiếu liên kết trực tiếp FR và RQ. Bảng §9.1 bổ sung truy vết từng yêu cầu. Ghi nhận “chưa có CUSTOMIZATION.md” ở bản gốc dòng 66 đã lỗi thời. Đã bổ sung quyền theo kho và vị trí vào bảng §5, chờ Giang xác nhận theo G0-05. Quyền duyệt điều chỉnh của quản lý kho chưa đủ căn cứ để gán quyền duyệt nhận thừa.

### 9.3. Đặc tả nhận hàng và ánh xạ dữ liệu · FR, MF, RQ, AC

#### 9.3.1. Đặc tả nghiệp vụ

| Nội dung | Đặc tả WHS-MF-01 theo W §3–6, §7 và §12 |
|---|---|
| Tác nhân, kích hoạt | Thủ kho tiếp nhận hàng tại kho được cấp quyền khi nhà cung cấp giao hàng. |
| Điều kiện trước | Có chứng từ nguồn được phép nhận và vị trí hợp lệ. Người thao tác đã được xác thực và có quyền trên phiếu. |
| Luồng chính | Mở chứng từ nguồn → đếm và kiểm tra từng dòng → ghi lô, serial, hạn dùng và đơn vị nếu áp dụng → phân loại chênh lệch → xác nhận. |
| Ngoại lệ | Từ chối serial trùng. Chuyển duyệt khi vượt dung sai. Ghi nhận hàng thiếu hoặc hỏng theo lượng thực tế. Khi nguồn không xác minh được, giữ phiếu để đối soát. |
| Điều kiện sau | Phiếu hoàn tất có lịch sử xác nhận. Tổng biến động nhập bằng lượng chấp nhận. Có thể truy ngược về từng dòng nguồn. Gửi lại cùng xác nhận không làm tăng tồn. |

#### 9.3.2. Bảng ánh xạ trường

Căn cứ P §4.1 và W §4–6, §12. Tên trường là tên logic để thảo luận. **Pending source contract** cho tên, kiểu, tính bắt buộc và quan hệ với Purchase. Mỗi số lượng phải gắn với đơn vị đo xác định.

| Trường đề xuất | Nguồn có thẩm quyền | Cách sử dụng và điểm mở |
|---|---|---|
| source_module, source_id, source_line_id | Chứng từ và dòng nguồn | Xác minh dòng thuộc chứng từ, được phép nhận và đúng SKU |
| source_version, receipt_version | Phiên bản do nguồn và Inventory quản lý riêng | So sánh lại trước ghi. Cơ chế kiểm tra nguồn từ xa chờ thống nhất |
| request_id, event_id | Bên gửi lệnh hoặc phát sự kiện | Theo dõi lần gọi hoặc sự kiện theo kênh tích hợp |
| business_key, idempotency_key | Hai bên thống nhất theo lần nhận và thao tác | Giữ nguyên khi thử lại. Không dùng riêng số đơn làm khóa vì có thể có nhiều lần nhận theo hợp đồng đã duyệt |
| receipt_id, line_id | Inventory | Liên kết phiếu với dòng và biến động |
| sku_id, expected_qty | Dòng nguồn đã xác minh | Lấy lượng dự kiến theo phạm vi nhận, kiểm tra phần còn được phép nhận |
| received_qty | Kết quả đếm của thủ kho | Lưu số thực đếm, kể cả thiếu hoặc thừa |
| accepted_qty, rejected_qty | Biên bản kiểm nhận | Đối chiếu tổng với thực nhận. Tách lượng chờ phân loại khi có, không cộng phần này vào tồn khả dụng |
| uom, base_uom, conversion_ref | Chứng từ và danh mục đơn vị | Ghi căn cứ chuyển đổi khi khác đơn vị. Chờ G0 về độ chính xác và làm tròn |
| warehouse_id, location_id | Nguồn, danh mục vị trí và phạm vi được cấp | Kiểm tra vị trí thuộc kho, còn hiệu lực và người dùng được thao tác |
| lot_id, serial_no, expiry_date | Nhãn hàng và kết quả quét đối chiếu cấu hình SKU | Chỉ thu khi áp dụng. Phạm vi duy nhất của serial chờ G0 |
| performed_by, recorded_at, received_at | Phiên xác thực, đồng hồ máy chủ và thời điểm nhận thực tế | Phân biệt thời điểm nghiệp vụ với thời điểm ghi sổ |
| status, discrepancy_reason, approval_ref | Luồng xử lý và biên bản duyệt | Ghi nguyên nhân thiếu, thừa, hỏng cùng quyết định liên quan khi áp dụng |
| original_receipt_id, cancellation_reason | Phiếu gốc và người có quyền | Lưu liên kết và lý do khi chính sách cho phép hủy |

### 9.4. Sơ đồ thực thể – liên kết (ERD) và đối soát tồn kho · FR, MF, RQ

P §4.2, W §4–5, §8, §12 và hướng dẫn custom §7. Sơ đồ chỉ thể hiện các biến động của luồng nhập MF-01. Các loại biến động khác tham chiếu chứng từ tương ứng. Bội số dưới đây minh họa thiết kế đang xin duyệt. Tham chiếu nguồn là liên kết logic giữa module. Khả năng tách lần nhận, gom phiếu và tách lô chờ xác nhận.

```mermaid
erDiagram
    SOURCE_DOC ||..|{ SOURCE_LINE : "gồm"
    SOURCE_DOC ||..o{ RECEIPT : "là căn cứ lập"
    SOURCE_LINE ||..o{ RECEIPT_LINE : "được đối chiếu với"
    RECEIPT ||..o{ RECEIPT_LINE : "gồm"
    RECEIPT ||..o{ RECEIPT_ACTION : "có lịch sử thao tác"
    RECEIPT_LINE ||..o{ TRACKING_DETAIL : "phân bổ theo lô hoặc serial"
    RECEIPT_LINE ||..o{ STOCK_MOVEMENT : "phát sinh"
    RECEIPT_ACTION ||..o{ STOCK_MOVEMENT : "ghi nhận khi xác nhận"
    TRACKING_DETAIL |o..o{ STOCK_MOVEMENT : "cung cấp thông tin truy vết"
    STOCK_BUCKET ||..o{ STOCK_MOVEMENT : "tập hợp"
    STOCK_BUCKET ||--o| BALANCE : "có số dư tổng hợp"

    SOURCE_DOC {
        string source_id PK "Mã chứng từ nguồn"
        int source_version "Phiên bản chứng từ"
    }
    SOURCE_LINE {
        string source_line_id PK "Mã dòng chứng từ nguồn"
        string source_id FK "Chứng từ nguồn"
        string sku_id "Mã hàng"
        decimal expected_qty "Số lượng dự kiến"
        string uom "Đơn vị tính"
    }
    RECEIPT {
        string receipt_id PK "Mã phiếu nhập kho"
        string source_id "Tham chiếu chứng từ nguồn"
        string delivery_id "Mã lần giao hàng"
        string warehouse_id "Mã kho nhận"
        string status "Trạng thái phiếu"
        int receipt_version "Phiên bản phiếu"
        string owner_id
        string source_module
        int source_version
        datetime received_at
        string original_receipt_id
        string cancellation_reason
    }
    RECEIPT_LINE {
        string line_id PK "Mã dòng phiếu nhập"
        string receipt_id FK "Phiếu nhập kho"
        string source_line_id "Tham chiếu dòng nguồn"
        string sku_id "Mã hàng"
        string location_id "Vị trí nhận"
        string uom "Đơn vị tính"
        decimal received_qty "Số lượng thực nhận"
        decimal accepted_qty "Số lượng chấp nhận"
        decimal rejected_qty "Số lượng từ chối"
        string conversion_ref
        string discrepancy_reason
        string approval_ref
    }
    TRACKING_DETAIL {
        string tracking_id PK "Mã chi tiết truy vết"
        string line_id FK "Dòng phiếu nhập"
        string lot_id "Mã lô nếu áp dụng"
        string serial_no "Số sê-ri nếu áp dụng"
        date expiry_date "Hạn sử dụng nếu áp dụng"
        decimal allocated_qty "Số lượng phân bổ"
    }
    RECEIPT_ACTION {
        string action_id PK "Mã thao tác trên phiếu"
        string receipt_id FK "Phiếu nhập kho"
        string business_key "Khóa nghiệp vụ"
        string idempotency_key "Khóa chống xử lý lặp"
        string performed_by "Người thực hiện"
        datetime recorded_at "Thời điểm ghi nhận"
        string action_type
        string request_id
        string event_id
        string content_hash
        string status_before
        string status_after
        int version_before
        int version_after
        string reason
        string result_ref
    }
    STOCK_MOVEMENT {
        string movement_id PK "Mã biến động tồn kho"
        string line_id FK "Dòng phiếu nhập"
        string action_id FK "Thao tác xác nhận"
        string tracking_id FK "Chi tiết truy vết nếu có"
        string bucket_id FK "Nhóm tồn kho"
        decimal quantity_delta "Lượng biến động có dấu"
        datetime recorded_at "Thời điểm ghi sổ"
        string allocation_key
    }
    STOCK_BUCKET {
        string bucket_id PK "Mã nhóm tồn kho"
        string sku_id "Mã hàng"
        string warehouse_id "Kho"
        string location_id "Vị trí lưu kho"
        string base_uom "Đơn vị tính cơ sở"
        string owner_id
        string lot_id
        string serial_no
        string group_key
    }
    BALANCE {
        string bucket_id PK, FK "Mã nhóm tồn kho"
        decimal on_hand "Số lượng tồn thực tế"
        decimal reserved "Số lượng đã đặt giữ"
        decimal unusable "Số lượng không được sử dụng"
        int version "Phiên bản số dư"
    }
```

**Cách đọc ERD.** PK là khóa chính, FK là khóa ngoại. Đường liền thể hiện quan hệ định danh khi khóa cha tham gia khóa chính của bảng con. Đường đứt thể hiện quan hệ không định danh. Vòng tròn biểu thị cận dưới 0, vạch đứng biểu thị 1 và chân quạ biểu thị nhiều. Phiếu nháp có thể chưa có dòng. Khi gửi xử lý phải có ít nhất một dòng theo đề xuất. Một dòng có thể chưa phát sinh biến động hoặc phát sinh nhiều biến động nếu tách lô.

**Ranh giới dữ liệu.** SOURCE_DOC và SOURCE_LINE mô tả chứng từ, dòng chứng từ do Purchase quản lý. Inventory giữ mã tham chiếu logic, không giả định có khóa ngoại vật lý xuyên phân hệ. Các trường trong hình là tập thuộc tính chính. Kiểu dữ liệu, tính bắt buộc, độ chính xác và phạm vi duy nhất còn chờ duyệt.

**Phạm vi đề xuất.** Hai thực thể đầu mô tả dữ liệu do Purchase cung cấp. Bảy bảng tiếp theo thuộc Inventory. Các tên, kiểu dữ liệu, độ dài, khả năng nhận NULL, ràng buộc và giá trị mặc định dưới đây là đề xuất để Giang review. Hợp đồng nguồn vẫn ở trạng thái `Pending source contract`.

**Quy ước.** PK là khóa chính, FK là khóa ngoại, REF là tham chiếu logic giữa các phân hệ. Dấu “—” nghĩa là chưa đề xuất ràng buộc bổ sung hoặc không đặt giá trị mặc định. Cột “Cho phép NULL” áp dụng cho dữ liệu đã lưu ở giai đoạn tương ứng. Phiếu nháp có thể chưa có dòng kiểm đếm, nhưng phải có ít nhất một dòng khi gửi xử lý. Trường có điều kiện vẫn phải kiểm tra theo nghiệp vụ.

**Khả chuyển.** DATETIME là kiểu thời điểm logic, lưu theo UTC và ánh xạ qua Laravel cho từng hệ quản trị. DECIMAL(18,4) chỉ minh họa độ chính xác lưu trữ, chưa chốt quy tắc quy đổi hoặc làm tròn G0-02. Các trạng thái dùng mã chuỗi có kiểm tra miền giá trị. Khóa định danh do hệ thống sở hữu cấp, cần đối chiếu kiểu khóa thực tế trước khi làm migration.

#### 9.4.1. Chứng từ nguồn (`SOURCE_DOC`)

Purchase cung cấp định danh và phiên bản chứng từ để Inventory xác minh căn cứ nhận hàng.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `source_id` | VARCHAR(64) | Không | PK | — |
| `source_version` | INTEGER | Không | — | — |

#### 9.4.2. Dòng chứng từ nguồn (`SOURCE_LINE`)

Mỗi dòng xác định một mã hàng, lượng dự kiến và đơn vị tính. Không thay số thực đếm bằng lượng đặt mua.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `source_line_id` | VARCHAR(64) | Không | PK | — |
| `source_id` | VARCHAR(64) | Không | FK | — |
| `sku_id` | VARCHAR(64) | Không | — | — |
| `expected_qty` | DECIMAL(18,4) | Không | ≥ 0 | — |
| `uom` | VARCHAR(16) | Không | — | — |

#### 9.4.3. Phiếu nhập kho (`RECEIPT`)

Mỗi phiếu thuộc một đơn vị và một lần giao. Đề xuất khóa duy nhất ghép (owner_id, source_module, source_id, delivery_id). Phiếu chỉ được hủy trước khi hoàn tất, phải ghi lý do và giữ liên kết gốc.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `receipt_id` | VARCHAR(64) | Không | PK | — |
| `source_id` | VARCHAR(64) | Không | REF | — |
| `delivery_id` | VARCHAR(64) | Không | — | — |
| `warehouse_id` | VARCHAR(64) | Không | — | — |
| `status` | VARCHAR(24) | Không | — | Nháp |
| `receipt_version` | INTEGER | Không | — | 1 |
| `owner_id` | VARCHAR(64) | Không | — | — |
| `source_module` | VARCHAR(32) | Không | — | — |
| `source_version` | INTEGER | Không | — | — |
| `received_at` | DATETIME | Có | — | — |
| `original_receipt_id` | VARCHAR(64) | Có | — | — |
| `cancellation_reason` | VARCHAR(500) | Có | — | — |

#### 9.4.4. Dòng phiếu nhập kho (`RECEIPT_LINE`)

Lưu số lượng đã kiểm nhận tại từng vị trí. Khi chốt dòng, tổng lượng chấp nhận và từ chối phải khớp thực nhận sau khi quy về cùng đơn vị. Chênh lệch phải có lý do.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `line_id` | VARCHAR(64) | Không | PK | — |
| `receipt_id` | VARCHAR(64) | Không | FK | — |
| `source_line_id` | VARCHAR(64) | Không | REF | — |
| `sku_id` | VARCHAR(64) | Không | — | — |
| `location_id` | VARCHAR(64) | Không | — | — |
| `uom` | VARCHAR(16) | Không | — | — |
| `received_qty` | DECIMAL(18,4) | Không | ≥ 0 | — |
| `accepted_qty` | DECIMAL(18,4) | Không | ≥ 0 | — |
| `rejected_qty` | DECIMAL(18,4) | Không | ≥ 0 | — |
| `conversion_ref` | VARCHAR(64) | Có | — | — |
| `discrepancy_reason` | VARCHAR(500) | Có | — | — |
| `approval_ref` | VARCHAR(64) | Có | — | — |

#### 9.4.5. Chi tiết theo dõi lô và số sê-ri (`TRACKING_DETAIL`)

Chỉ tạo chi tiết khi mặt hàng cần theo dõi. Tổng lượng phân bổ ghi sổ phải bằng lượng chấp nhận. Phạm vi duy nhất của serial chờ G0-01.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `tracking_id` | VARCHAR(64) | Không | PK | — |
| `line_id` | VARCHAR(64) | Không | FK | — |
| `lot_id` | VARCHAR(64) | Có | — | — |
| `serial_no` | VARCHAR(128) | Có | — | — |
| `expiry_date` | DATE | Có | — | — |
| `allocated_qty` | DECIMAL(18,4) | Không | > 0 | — |

#### 9.4.6. Nhật ký thao tác trên phiếu (`RECEIPT_ACTION`)

Lưu người thao tác, phiên bản, trạng thái và kết quả. Với lệnh xác nhận, đề xuất hai khóa duy nhất trong cùng phạm vi nghiệp vụ, một cho business_key và một cho idempotency_key. Kiểm tra cùng nội dung khi gửi lại.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `action_id` | VARCHAR(64) | Không | PK | — |
| `receipt_id` | VARCHAR(64) | Không | FK | — |
| `business_key` | VARCHAR(160) | Không | — | — |
| `idempotency_key` | VARCHAR(160) | Không | — | — |
| `performed_by` | VARCHAR(64) | Không | — | — |
| `recorded_at` | DATETIME | Không | — | — |
| `action_type` | VARCHAR(32) | Không | — | — |
| `request_id` | VARCHAR(64) | Không | — | — |
| `event_id` | VARCHAR(64) | Có | — | — |
| `content_hash` | CHAR(64) | Không | — | — |
| `status_before` | VARCHAR(24) | Có | — | — |
| `status_after` | VARCHAR(24) | Không | — | — |
| `version_before` | INTEGER | Có | — | — |
| `version_after` | INTEGER | Không | — | — |
| `reason` | VARCHAR(500) | Có | — | — |
| `result_ref` | VARCHAR(64) | Có | — | — |

#### 9.4.7. Biến động tồn kho (`STOCK_MOVEMENT`)

Mỗi dòng sổ liên kết với lần xác nhận và dòng phiếu. Trong MF-01 chỉ ghi tăng lượng chấp nhận. Khóa duy nhất (action_id, line_id, allocation_key) chống ghi lặp từng phân bổ. Không sửa hoặc xóa bút toán đã ghi.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `movement_id` | VARCHAR(64) | Không | PK | — |
| `line_id` | VARCHAR(64) | Không | FK | — |
| `action_id` | VARCHAR(64) | Không | FK | — |
| `tracking_id` | VARCHAR(64) | Có | FK | — |
| `bucket_id` | VARCHAR(64) | Không | FK | — |
| `quantity_delta` | DECIMAL(18,4) | Không | ≠ 0 | — |
| `recorded_at` | DATETIME | Không | — | — |
| `allocation_key` | VARCHAR(64) | Không | — | — |

#### 9.4.8. Nhóm tồn kho (`STOCK_BUCKET`)

Phân nhóm theo đơn vị sở hữu, mã hàng, kho, vị trí, đơn vị cơ sở và chiều theo dõi được áp dụng. Đề xuất khóa nhóm chuẩn hóa duy nhất, kể cả khi thiếu lô hoặc serial.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `bucket_id` | VARCHAR(64) | Không | PK | — |
| `sku_id` | VARCHAR(64) | Không | — | — |
| `warehouse_id` | VARCHAR(64) | Không | — | — |
| `location_id` | VARCHAR(64) | Không | — | — |
| `base_uom` | VARCHAR(16) | Không | — | — |
| `owner_id` | VARCHAR(64) | Không | — | — |
| `lot_id` | VARCHAR(64) | Có | — | — |
| `serial_no` | VARCHAR(128) | Có | — | — |
| `group_key` | VARCHAR(255) | Không | UNIQUE | — |

#### 9.4.9. Số dư tồn kho (`BALANCE`)

Mỗi nhóm có tối đa một số dư tổng hợp. Đối soát on_hand từ các biến động có dấu, kể cả số dư đầu kỳ được ghi sổ. Lượng khả dụng bằng on_hand − reserved − unusable. Không cho sửa số dư thủ công.

| Tên trường | Kiểu dữ liệu | Cho phép NULL | Ràng buộc | Mặc định |
|---|---|---|---|---|
| `bucket_id` | VARCHAR(64) | Không | PK, FK | — |
| `on_hand` | DECIMAL(18,4) | Không | — | 0 |
| `reserved` | DECIMAL(18,4) | Không | ≥ 0 | 0 |
| `unusable` | DECIMAL(18,4) | Không | ≥ 0 | 0 |
| `version` | INTEGER | Không | — | 1 |

#### 9.4.10. Đối soát và xử lý ngoại lệ

Ví dụ mã hàng A tại W1/B1 có tồn đầu 20 chiếc. Đơn mua 10, thực giao 9, hỏng 1. Hệ thống ghi một biến động +8, tồn cuối là 28. Lần xác nhận lặp trả về cùng mã biến động. Khi số dư lệch tổng sổ, truy tìm chứng từ nguồn và lập yêu cầu đối soát. Không ghi đè số dư.

Mọi biến động trong MF-01 có chứng từ nguồn, dòng phiếu và thao tác xác nhận. Các luồng khác có thể dùng loại chứng từ khác, cần Giang duyệt thiết kế sổ chung. Khi phiếu không theo dõi lô hoặc serial, dùng mã phân bổ ổn định cho dòng và để tracking_id trống.

### 9.5. Luồng nhận hàng và ghi sổ · MF, RQ, AC

P §4.2, W dòng 41–44, 64–86 và 248. Các trạng thái phiếu dùng đúng vòng đời W §4. Việc chờ duyệt hoặc đối soát là lý do tạm dừng xử lý, chưa đề xuất thêm trạng thái phiếu bắt buộc.

#### Biểu đồ trạng thái phiếu nhập kho (UML State Machine Diagram)

```mermaid
stateDiagram-v2
    direction LR
    state "Nháp" as Draft
    state "Chờ xử lý" as Pending
    state "Hoàn tất" as Completed
    state "Hủy" as Cancelled
    [*] --> Draft
    Draft --> Pending : Gửi xử lý [nguồn và vị trí hợp lệ]
    Pending --> Completed : Xác nhận [ghi sổ thành công]
    Draft --> Cancelled : Hủy phiếu [đủ quyền và có lý do]
    Pending --> Cancelled : Hủy phiếu [đủ quyền và có lý do]
    Completed --> [*]
    Cancelled --> [*]
```

Các nhãn trên mũi tên mô tả sự kiện và điều kiện chuyển trạng thái trong ngoặc vuông. Máy chủ kiểm tra quyền và phiên bản trước mỗi thay đổi. Phiếu vẫn ở trạng thái **Chờ xử lý** nếu cần duyệt nhận thừa, phải sửa serial hoặc giao dịch xác nhận bị hoàn tác.

#### Lưu đồ xử lý nghiệp vụ nhận hàng (WHS-MF-01)

```mermaid
flowchart TD
    A(["Bắt đầu"]) --> B["Thủ kho mở chứng từ nguồn"]
    B --> C{"Đủ quyền, nguồn và vị trí hợp lệ?"}
    C -->|Không| D["Từ chối và thông báo lý do"]
    C -->|Có| E["Kiểm đếm và phân loại hàng thực nhận"]
    E --> F["Ghi số lượng, đơn vị tính và thông tin lô hoặc serial nếu áp dụng"]
    F --> G{"Serial trùng hoặc dữ liệu sai?"}
    G -->|Có| H["Chặn xác nhận và yêu cầu sửa"]
    H --> E
    G -->|Không| I{"Nhận thừa vượt dung sai?"}
    I -->|Có| J{"Đã được phê duyệt?"}
    J -->|Chưa| K["Giữ phiếu ở trạng thái Chờ xử lý"]
    J -->|Có| L["Thủ kho gửi yêu cầu xác nhận"]
    I -->|Không| L
    L --> M["Kiểm tra lại quyền và khóa chống xử lý lặp"]
    M --> N{"Kết quả kiểm tra"}
    N -->|Đã xử lý cùng nội dung| O["Trả kết quả đã lưu"]
    N -->|Sai quyền hoặc xung đột| D
    N -->|Yêu cầu mới hợp lệ| P["Khóa bản ghi và đối chiếu phiên bản trong giao dịch"]
    P --> Q{"Đủ điều kiện ghi sổ?"}
    Q -->|Không| R["Hoàn tác giao dịch và thông báo lỗi"]
    Q -->|Có| S["Ghi biến động theo lượng chấp nhận và cập nhật số dư"]
    S --> T{"Giao dịch thành công?"}
    T -->|Không| R
    T -->|Có| U["Trả kết quả kiểm nhận cho Purchase"]
    U --> V(["Kết thúc lần xử lý"])
    K --> V
    D --> V
    R --> V
    O --> V
```

Lưu đồ mô tả một lần xử lý. Khi phần nhận thừa được duyệt, thủ kho có thể tiếp tục xử lý phiếu. Kết thúc một lần xử lý không đồng nghĩa với hoàn tất phiếu. Nếu lượng chấp nhận bằng 0, không tạo biến động tăng kho.

**Hủy phiếu.** Chỉ hủy trước khi hoàn tất, có quyền và đúng phiên bản. Giữ lý do, liên kết gốc, người thao tác và thời điểm cho hủy, từ chối hoặc điều chỉnh. Không hủy trực tiếp phiếu hoàn tất hoặc xóa movement. Sai lệch sau hoàn tất chuyển sang quy trình điều chỉnh được duyệt. Nếu gửi lặp sau khi đã hoàn tất, trả kết quả cũ theo bước 2 của trình tự xác nhận.

**Trình tự xác nhận đề xuất**

1. Xác thực và kiểm tra quyền theo thao tác, bản ghi, kho và vị trí trước khi trả cả kết quả cũ. Đối chiếu chứng từ với nguồn đáng tin cậy.
2. Mở transaction cục bộ. Giành quyền xử lý qua khóa duy nhất. Nếu cùng khóa và cùng nội dung đã hoàn tất, trả kết quả cũ trước khi xét phiên bản phiếu đã tăng. Nếu khác nội dung, báo xung đột. Nếu yêu cầu kia đang xử lý, chờ có giới hạn hoặc yêu cầu thử lại cùng khóa.
3. Khóa phiếu và các nhóm tồn theo thứ tự ổn định. Kiểm tra phiên bản, trạng thái, lượng còn được nhận, đơn vị, serial và phê duyệt. Chặn xác nhận lần hai của cùng phiếu dù bên gửi đổi khóa. Với nguồn ngoài module, cần cơ chế kiểm chứng phiên bản hoặc quyền nhận do nguồn cấp. Nếu không xác minh được, dừng để đối soát.
4. Kiểm tra số lượng không âm và phân bổ khớp. Đề xuất chỉ hoàn tất dòng khi lượng chấp nhận cộng lượng từ chối bằng thực nhận trong cùng đơn vị. Nếu còn phần chưa phân loại, chuyển đối soát. Trường hợp chấp nhận bằng 0 không sinh movement tăng.
5. Ghi biến động theo từng phân bổ hợp lệ, cập nhật số tổng hợp từ chính các biến động đó, tăng phiên bản và lưu kết quả cùng lịch sử trong một transaction. Nếu lỗi, rollback toàn bộ. Chỉ báo thành công sau commit.
6. Nếu cần báo kết quả cho Purchase, đề xuất lưu sự kiện chờ gửi trong cùng giao dịch và gửi sau commit. Bên nhận khử trùng theo ID sự kiện. Chưa xác nhận cơ chế liên module.

### 9.6. Hợp đồng Purchase → Inventory · FR, MF, RQ, AC

**Pending source contract** · P §4.3, W §7–8, §12. Đề xuất lệnh xác nhận qua `POST /modules/inventory/receipts/{receipt_id}/confirm` (tên route dự kiến `modules.inventory.receipts.confirm`) hoặc sự kiện có nội dung tương đương. Chưa xác nhận endpoint, cơ chế xác thực hay tích hợp end-to-end. Dữ liệu sau minh họa lệnh xác nhận của thủ kho sau khi nhận thông tin từ Purchase. EA là đơn vị chiếc trong ví dụ.

```json
{
  "source_module": "Purchase",
  "source_id": "PO-17",
  "source_version": 3,
  "receipt_id": "R-17",
  "receipt_version": 1,
  "request_id": "REQ-01",
  "business_key": "PO-17:delivery-A:confirm",
  "idempotency_key": "K-17",
  "warehouse_id": "W1",
  "location_id": "B1",
  "lines": [
    {
      "source_line_id": "L1",
      "sku_id": "A",
      "uom": "EA",
      "expected_qty": 10,
      "received_qty": 9,
      "accepted_qty": 8,
      "rejected_qty": 1,
      "discrepancy_reason": "Thiếu 1 chiếc, hỏng 1 chiếc"
    }
  ]
}
```

**Ví dụ sự kiện dự kiến nhận từ Purchase trước khi lập phiếu**

```json
{
  "event_type": "ReceiptExpected",
  "event_id": "E-PO17-A",
  "source_module": "Purchase",
  "source_id": "PO-17",
  "source_version": 3,
  "delivery_id": "delivery-A",
  "warehouse_id": "W1",
  "lines": [
    {"source_line_id": "L1", "sku_id": "A", "expected_qty": 10, "uom": "EA"}
  ]
}
```

**Ví dụ kết quả trả về sau khi xác nhận thành công**

```json
{
  "event_type": "ReceiptConfirmed",
  "event_id": "E-R17-2",
  "request_id": "REQ-01",
  "source_id": "PO-17",
  "source_version": 3,
  "receipt_id": "R-17",
  "receipt_version": 2,
  "status": "COMPLETED",
  "lines": [
    {"source_line_id": "L1", "uom": "EA", "received_qty": 9, "accepted_qty": 8,
     "rejected_qty": 1, "reason": "Thiếu 1 chiếc, hỏng 1 chiếc", "movement_ids": ["M-17"]}
  ]
}
```

**Ranh giới tích hợp.** [REQUIREMENTS chung](../../REQUIREMENTS.md) dòng 76, 90 và [Purchase](../Purchase/REQUIREMENTS.md) dòng 60, 136–145, 188, 206 xác định Purchase gửi dự kiến nhận và lấy kết quả kiểm hàng. Inventory sở hữu số lượng kho. Trong ZIP, Purchase có tài liệu và ví dụ, chưa thấy endpoint trao đổi phiếu thật. Đề xuất sự kiện đầu vào `ReceiptExpected` gồm định danh nguồn, version, ID lần giao và dòng dự kiến. Tạo hoặc tìm lại cùng phiếu nháp theo khóa nguồn và lần giao. Thủ kho nhập số đếm độc lập. Sau commit gửi `ReceiptConfirmed` gồm event_id, source_id, source_version, receipt_id, receipt_version, dòng nguồn, đơn vị, lượng thực nhận, chấp nhận, loại và lý do. Nếu chưa xác minh được nguồn, giữ phiếu để đối soát. Nếu chưa nhận xác nhận trả về sau ghi sổ, chỉ thử gửi lại sự kiện, không nhập lại hàng.

**Quyền.** Theo W §3 và đặc tả ERP.Core §5.1–5.3, chặn truy cập mới khi tắt module. Kiểm tra đăng nhập, quyền truy cập Inventory, doanh nghiệp/đơn vị, kho và bản ghi kể cả khi gọi URL trực tiếp. Nhân viên nghiệp vụ yêu cầu nhận theo hồ sơ nguồn. Thủ kho xử lý phiếu trong kho được giao. Chặn người không có quyền trước khi đọc kết quả lặp. Nếu dùng job, kiểm tra lại quyền và version khi thực thi.

Nếu gửi sự kiện, bổ sung event_id ổn định khi phát lại. Các trường theo dõi lô, serial và hạn dùng phụ thuộc cấu hình. Máy chủ tự xác định người thực hiện, đọc lại lượng dự kiến và kiểm tra kho, vị trí, dòng, phiên bản, lượng đếm và phê duyệt. Tác nhân tích hợp cũng cần quyền tương ứng. Quyền xem, lập, xác nhận, duyệt ngoại lệ và hủy được kiểm tra riêng trên từng bản ghi. Ma trận vai trò cụ thể chờ G0.

| Kết quả đề xuất | Phản hồi cho bên gửi | Tác động |
|---|---|---|
| Thành công, HTTP 200 | receipt_id R-17, phiên bản mới 2, source_id PO-17, dòng L1, lượng ghi 8 EA, danh sách movement_id | Ghi một lần. Khi phát lại cùng nội dung trả cùng kết quả |
| Từ chối, HTTP 403 hoặc 422 | Mã lỗi quyền hoặc trường dữ liệu cần sửa, request_id | Không ghi kho, không tiết lộ dữ liệu ngoài quyền |
| Xung đột, HTTP 409 | Lý do phiên bản cũ, khóa trùng khác nội dung hoặc thao tác đang chạy | Không ghi thêm. Tải lại khi phiên bản cũ, thử lại cùng khóa khi phù hợp |
| Cần đối soát hoặc duyệt | Trạng thái đề nghị REVIEW_REQUIRED, dòng, lý do và tham chiếu xử lý | Chưa tăng tồn. Chỉ xử lý tiếp sau quyết định hợp lệ và tái kiểm tra |
| Lỗi nội bộ, HTTP 5xx | Mã theo dõi để tra cứu | Nếu chưa commit thì rollback. Khi mất phản hồi sau commit, thử lại cùng khóa |

#### Kế hoạch kỹ thuật cho INV-02, chờ duyệt

Căn cứ hướng dẫn custom §4, §7–8 và W §8. Dự kiến ReceiptService nằm trong Inventory. Chỉ mục tra cứu theo nguồn và dòng, theo nhóm tồn và thời điểm, theo serial trong phạm vi đã duyệt. Dùng kiểu số chính xác, trạng thái không phụ thuộc ENUM. Migration mới nạp qua provider, thử cài mới và nâng cấp trên MySQL, PostgreSQL, SQL Server. Không chuyển bảng training_* thành dữ liệu thật. Chụp bản sao và thử phục hồi trước nâng cấp. Sau triển khai thử một lần nhận, một lần gửi lại và đối soát. Nếu lỗi, dừng ghi, bảo toàn nhật ký, khôi phục phiên bản tương thích và đối soát lại trước khi mở ghi. Không xóa sổ có giao dịch. Nếu cần queue gửi sự kiện, giữ mã theo dõi, giới hạn retry, timeout nhỏ hơn retry-after và chuyển đối soát khi hết lượt. Tên queue và tham số chờ duyệt. INV-01 không thay đổi cấu hình, migration hay môi trường.

#### Biểu đồ tuần tự UML · WHS-MF-01

Đề xuất dựa trên W §3–8, §12 và P §4.3. SD-01 minh họa một phương án trao đổi với Purchase, hiện ở trạng thái Pending source contract. SD-02 và SD-03 mô tả các thao tác đã qua kiểm tra quyền. Nếu không có quyền, máy chủ từ chối trước khi trả dữ liệu hoặc ghi sổ. Các nhánh xử lý chênh lệch dùng cấu hình G0 đã duyệt khi triển khai.

##### SD-01 · Tiếp nhận chứng từ nguồn và lập phiếu nhập kho

```mermaid
sequenceDiagram
participant P0 as Phân hệ Purchase
participant P1 as Dịch vụ Inventory
participant P2 as Cơ sở dữ liệu Inventory
P0->>P1: Gửi sự kiện ReceiptExpected
P1->>P1: Kiểm tra quyền, nguồn và phiên bản
alt Nguồn không hợp lệ hoặc thiếu quyền
P1-->>P0: Từ chối và trả lý do
else Nguồn hợp lệ
P1->>P2: Mở giao dịch, kiểm tra khóa lần giao
P2-->>P1: Trả kết quả tra cứu
alt Lần giao đã có phiếu nhập
P1->>P2: Đọc phiếu hiện có và kết thúc giao dịch
P2-->>P1: Trả mã phiếu đã lập
else Lần giao mới
P1->>P2: Lưu phiếu nháp và dòng nguồn, commit
P2-->>P1: Trả mã phiếu mới
end
P1-->>P0: Phản hồi mã phiếu và mã lần giao
end
```

##### SD-02 · Kiểm nhận hàng và xử lý chênh lệch

```mermaid
sequenceDiagram
actor P0 as Thủ kho
participant P1 as Giao diện nhập kho
participant P2 as Dịch vụ Inventory
participant P3 as Cơ sở dữ liệu Inventory
P0->>P1: Chọn phiếu nhập
P1->>P2: Yêu cầu xem phiếu
P2->>P3: Kiểm tra quyền và đọc phiếu
P3-->>P2: Trả dữ liệu theo quyền
P2-->>P1: Trả phiếu được phép xem
P1-->>P0: Hiển thị lượng dự kiến
P0->>P1: Nhập kết quả kiểm đếm
P1->>P2: Gửi số lượng, lô, serial và phiên bản
P2->>P3: Kiểm tra quyền, phiên bản và serial
P3-->>P2: Trả kết quả kiểm tra
alt Serial trùng hoặc dữ liệu không hợp lệ
P2-->>P1: Trả lỗi theo dòng hàng
P1-->>P0: Yêu cầu hiệu chỉnh
else Vượt dung sai và chưa được duyệt
P2->>P3: Lưu chênh lệch, giữ phiếu chờ xử lý
P2-->>P1: Yêu cầu phê duyệt
P1-->>P0: Thông báo chờ duyệt
else Kết quả kiểm nhận hợp lệ
P2->>P3: Lưu lượng chấp nhận và từ chối
P3-->>P2: Trả phiên bản mới
P2-->>P1: Cho phép gửi yêu cầu xác nhận
P1-->>P0: Hiển thị kết quả kiểm nhận
end
```

##### SD-03 · Xác nhận phiếu nhập và ghi sổ biến động tồn kho

```mermaid
sequenceDiagram
actor P0 as Thủ kho
participant P1 as Giao diện nhập kho
participant P2 as Dịch vụ Inventory
participant P3 as Cơ sở dữ liệu Inventory
participant P4 as Phân hệ Purchase
P0->>P1: Xác nhận nhập kho
P1->>P2: Gửi mã phiếu, phiên bản và khóa
P2->>P2: Kiểm tra quyền theo kho và phiếu
P2->>P3: Mở giao dịch và kiểm tra khóa
P3-->>P2: Trả trạng thái xử lý
alt Yêu cầu lặp cùng nội dung đã hoàn tất
P2->>P3: Kết thúc giao dịch đọc
P2-->>P1: Trả kết quả đã lưu
P1-->>P0: Hiển thị phiếu đã hoàn tất
else Khóa cũ nhưng nội dung khác
P2->>P3: Hoàn tác giao dịch
P2-->>P1: Trả lỗi xung đột
P1-->>P0: Yêu cầu kiểm tra lại
else Yêu cầu mới
P2->>P3: Khóa phiếu và các nhóm tồn
P3-->>P2: Trả phiên bản và trạng thái
P2->>P2: Kiểm tra lại điều kiện xác nhận
alt Phiếu hợp lệ và ghi sổ thành công
P2->>P3: Ghi biến động theo lượng chấp nhận
P2->>P3: Cập nhật số dư và chốt phiếu
P2->>P3: Lưu kết quả và sự kiện chờ gửi
P2->>P3: Xác nhận giao dịch (COMMIT)
P3-->>P2: Giao dịch đã hoàn tất
P2-->>P1: Trả mã phiếu và lượng ghi sổ
P1-->>P0: Thông báo nhập kho thành công
P2-)P4: Phát sự kiện ReceiptConfirmed
else Sai phiên bản hoặc lỗi ghi sổ
P2->>P3: Hoàn tác giao dịch (ROLLBACK)
P2-->>P1: Trả nguyên nhân thất bại
P1-->>P0: Hiển thị hướng xử lý
end
end
```

**Giới hạn giao dịch.** SD-03 chỉ ghi biến động khi lượng chấp nhận dương. Kiểm tra trạng thái và phiên bản trong cùng giao dịch để ngăn xác nhận lại bằng khóa khác. Ví dụ thực nhận 9, loại 1, ghi tăng 8 và giữ nguyên kết quả nếu gửi lại cùng lệnh. Nếu Purchase chưa nhận được kết quả sau commit, chỉ phát lại sự kiện đã lưu với cùng event_id. Không chạy lại giao dịch nhập kho.

### 9.7. Test matrix · N/A — design-only

P §5, W §6–8, §12. Mã viết tắt tra ở §9.1. Mỗi ca độc lập, giả định tồn ban đầu 20 EA, không có giao dịch khác trừ khi ca kiểm thử nêu rõ. Kiểm tra cả sổ, phiếu và số tổng hợp. Các ca phụ thuộc G0 dùng cấu hình đã duyệt khi thực thi.

| Ca · mã | Đầu vào và thao tác | Kết quả mong đợi | Cách kiểm tra |
|---|---|---|---|
| T01 · FR, MF | Dữ liệu §9.6, một phân bổ hợp lệ, người được cấp quyền | Nhận 9, chấp nhận 8, loại 1. Kho tăng 8 lên 28 | Truy movement +8 về R-17, L1, PO-17. Đối chiếu tổng sổ với 28 |
| T02 · MF, AC | Gửi T01 hai lần với K-17, sau đó thử lại cùng business_key với request_id mới | Cùng kết quả nghiệp vụ, một phiếu, một lần tăng | So ID phiếu và movement, đếm theo khóa nghiệp vụ, tồn vẫn 28 |
| T03 · MF, RQ | Serial S1 đã tồn tại trong phạm vi G0, nhận tiếp S1 | Chặn trùng, giữ nguyên số dư | So bản ghi serial, số movement và thông báo lỗi trước/sau |
| T04 · FR, MF | Dự kiến 10, nhận và chấp nhận 7, thiếu 3, đủ điều kiện chốt | Lưu 10 và 7 riêng, tăng 7 lên 27 | Đọc dòng phiếu, lý do thiếu, tổng movement và số dư |
| T05 · MF, RQ | Nhận vượt ngưỡng đã duyệt, chưa có phê duyệt | Dừng chờ duyệt, chưa ghi tăng | Kiểm tra lý do và trạng thái, không có movement, tồn 20 |
| T06 · MF, RQ | Người chỉ có quyền W2 gọi trực tiếp URL xác nhận tại W1 | Từ chối, không trả dữ liệu W1 | Kiểm tra phản hồi quyền, phiên bản phiếu, sổ và tồn không đổi |
| T07 · MF, RQ | Mô phỏng lỗi sau ghi movement trước khi hoàn tất | Hoàn tác toàn bộ thay đổi của lần xác nhận | Đọc lại từ kết nối khác, tồn 20, không có movement mồ côi. Thử lại hợp lệ chỉ tăng một lần |
| T08 · AC, RQ | Hai lệnh T01 cùng đến trước commit | Chỉ một giao dịch tạo hiệu lực | Đồng bộ hai phiên, so ID sau khi thử lại, sổ +8, tồn 28 |
| T09 · MF, RQ | Lệnh mới mang phiên bản 1 khi phiếu đã sang 2 | Báo xung đột, giữ dữ liệu mới | So phiên bản, số dư và lịch sử trước/sau |
| T10 · AC, RQ | Đã chốt T01, gửi K-17 với lượng nhận khác | Báo xung đột khóa, không thay kết quả cũ | Đọc lại phiếu và sổ, tồn 28 |
| T11 · MF | Nhận 3, từ chối cả 3 do hỏng | Không phát sinh movement tăng khả dụng | So lượng loại và lượng khả dụng trước/sau, đối chiếu cách lưu hàng hỏng theo G0 |
| T12 · MF, RQ | Hai phiếu độc lập cùng nhóm tồn, chấp nhận 4 và 6 | Sau khi cả hai hoàn tất, tồn 30 | Đối soát hai movement và số tổng hợp, không mất lần cập nhật nào |
| T13 · MF, RQ | Hủy khi đang chờ và thử hủy một phiếu đã hoàn tất | Phiếu chờ được hủy khi đủ quyền, phiếu hoàn tất bị chặn | Kiểm tra lý do, liên kết gốc, lịch sử, tồn và movement cũ |
| T14 · MF, RQ | Purchase bị tắt trước xác nhận hoặc ngắt kết nối sau commit | Trước ghi giữ phiếu đối soát. Sau ghi chỉ phát lại kết quả | Kiểm tra mã sự kiện, trạng thái gửi, sổ chỉ ghi một lần sau khôi phục |

### 9.8. Quyết định G0 cần Giang xác nhận

P §6, W §3–5, §6 MF-01 và §9. Giang ưu tiên tra policy giáo viên. Chỉ xin quyết định khi nguồn chưa quy định. Mỗi mục còn mở cần lưu căn cứ, kết quả, người duyệt và ngày xác nhận.

| Mã | Câu hỏi | Ảnh hưởng | Trạng thái |
|---|---|---|---|
| G0-01 | Serial duy nhất toàn hệ thống, theo SKU, kho hay phạm vi khác? | Khóa duy nhất, T03 | Pending |
| G0-02 | Dùng hệ số đổi UoM nào, bao nhiêu chữ số, làm tròn ở bước nào và theo cách nào? | Phân bổ, đối soát sổ, T01 và T04 | Pending |
| G0-03 | Tính dung sai nhận thừa theo dòng hay phiếu, ngưỡng bao nhiêu và ai duyệt? | Chuyển duyệt, T05 | Pending |
| G0-04 | Có cho phép tồn âm không, nếu có thì trong trường hợp nào và ai duyệt? | Quy tắc chung khi xuất hoặc đảo giao dịch | Pending |
| G0-05 | Ai được lập, xác nhận, hủy và duyệt theo từng kho hoặc vị trí? | Phạm vi bản ghi, T06 | Pending |

**Điểm phối hợp với Purchase và Giang** Xác nhận nguồn cấp ID lần giao, cơ chế nhận từng phần, kiểm tra version, kênh trả kết quả và cách đối soát khi mất phản hồi. Xác nhận nơi ghi nhận hàng hỏng theo cấu hình. Chỉ chuyển sang INV-02 khi G0 và thiết kế được duyệt.

## 10. Sổ biến động dùng chung · Bản đề xuất để review

Tú Huyên phụ trách schema, nâng cấp và hồi quy receipt. Hà xác nhận ánh xạ operation cho MF-03. Giang review và quyết định tích hợp. Căn cứ là hướng dẫn của Giang tại PR #7, WHS-FR/MF/AC-01, 03, 04 và bảng đối chiếu nguồn Odoo 18 tại [REQUIREMENTS.md](REQUIREMENTS.md#L232). Đây là bản đề xuất, chưa phê duyệt merge.

### Truy vết và chống trùng

- Giữ một sổ số lượng duy nhất là whs_stock_movements. whs_stock_operations chỉ giữ chứng từ, mã thao tác, khóa chống trùng và hash, không chứa số lượng. Không thêm API, quyền, job hoặc bảng số dư. Giữ nguyên xác minh phía server của INV-02.
- Nối hai bảng qua operation_id và source_type. Với receipt, operation_id và source_id đều là UUID phiếu, source_line_id là UUID dòng receipt. Qua whs_receipts lấy nguồn và version, qua whs_receipt_lines lấy mã dòng nguồn ngoài, lô và hạn dùng. Giữ receipt_line_id duy nhất và bắt buộc cho receipt, để NULL cho nghiệp vụ khác.
- Một phiếu receipt bị từ chối toàn bộ có bản ghi thao tác nhưng không tạo movement. Một dòng có lượng chấp nhận dương ghi đúng lượng đó. Các bộ kiểm thử nguồn dùng fixture, chưa tích hợp Purchase.
- Đề xuất khóa duy nhất (source_type, idempotency_key) trên thao tác. Mỗi dòng có thể có nhiều vế, mỗi (operation_id, source_line_id, movement_type) chỉ ghi một lần. SKU, ID kho, vị trí và dòng tối đa 100 ký tự, UoM 32, khóa 160. MF-03 cần kiểm tra giới hạn SKU 64 ở đầu vào, không cắt chuỗi. Chốt quy tắc hoa/thường của ID trước khi tích hợp thêm module vì collation MySQL và SQLite có thể khác nhau.
- INV-02 tiếp tục kiểm tra quyền trước khi replay. Cùng khóa và payload trả kết quả cũ, khác nội dung trả 409. Với transfer và adjustment, ràng buộc unique chỉ chặn ghi trùng. Service chủ quản còn phải so hash nghiệp vụ chuẩn hóa, trả lại kết quả cũ khi khớp và trả 409 khi khác. Không dùng request ID thay định danh thao tác. Chưa thử cạnh tranh đồng thời.

### Mapping đề nghị Hà và Giang xác nhận

| Thao tác | Vế giảm | Vế tăng |
|---|---|---|
| Xuất chuyển | dispatch_out tại nguồn | transit_in vào in_transit |
| Nhận từng phần | transit_out từ in_transit | receive_in tại đích |
| Nhập | Không có | receipt_in theo lượng đạt |
| Điều chỉnh sau duyệt | adjustment âm nếu giảm | adjustment dương nếu tăng |

Mỗi lần xuất hoặc nhận một phần có UUID operation riêng và khóa ổn định khi thử lại. Cùng source_id của phiếu chuyển và source_line_id của dòng xuyên suốt các lần. Hai vế cùng thao tác, SKU, UoM, trị tuyệt đối và transaction. Dòng in_transit không gắn ID kho hay vị trí vật lý. Ví dụ xuất 5 rồi nhận 2 và 1, nguồn giảm 5, đích tăng 3, đang chuyển còn 2. Chỉ tổng hợp on_hand theo SKU, kho, vị trí và UoM khi tính tồn vật lý. Tồn khả dụng còn phụ thuộc giữ chỗ và các hạn chế khác.

Dùng BIGINT có dấu theo UoM nguồn. Chưa quy đổi hoặc làm tròn. Service nghiệp vụ phải kiểm quyền, khóa nguồn, kiểm tra còn đủ hàng và không tạo tồn âm. Ràng buộc từng dòng không thể bảo đảm cân hai vế, hạn mức nhận hoặc quyền duyệt. MF-04 chỉ ghi sau khi duyệt. Hủy sau xuất chưa chứng minh hàng đã quay về nên chưa tạo movement hoàn. Không coi các fixture MF-03/MF-04 là tích hợp production.

### Nâng cấp và khôi phục

1. Mốc kiểm tra là main 86684dc. Chỉ dùng schema chuẩn INV-02 trên MySQL 8.0.16+ InnoDB hoặc SQLite bật foreign keys. Dừng ghi kể cả worker, sao lưu nhất quán, thử khôi phục bản sao. Rà trigger, view, FK phụ thuộc, index tùy chỉnh và dung lượng đủ cho bảng tạm. Không chạy online.
2. Không sửa hai migration cũ. Từ bản đã có receipt, chạy migration 2026_12_30_000001_share_stock_ledger.php qua Artisan. Đối soát số lượng trước DDL, dựng bảng tạm, sao chép dữ liệu, so số dòng, ID, FK, thời điểm và lượng rồi đổi tên. MySQL dùng RENAME TABLE nguyên tử cho bước đổi tên, không phải toàn bộ quá trình DDL.
3. So lại snapshot receipt, dòng, kết quả, movement và tổng theo kho/đơn vị trước khi bật ghi. Nếu lỗi giữa DDL, giữ ngừng ghi, kiểm tra migrations, whs_movement_stage, whs_movement_previous và whs_stock_operations. Không xóa thủ công hoặc ép chạy lại. Khôi phục cả bản sao đã kiểm chứng trong môi trường riêng và đối chiếu trước khi chuyển lại.
4. Chỉ rollback khi migration này là bước cuối, còn duy nhất dữ liệu receipt có thể dựng lại. Khôi phục code INV-02 sau khi schema cũ đã trở lại. Nếu có transfer/adjustment, down từ chối để tránh mất dữ liệu. Khi đó giữ schema và sửa tiến, không phục hồi bản cũ đè giao dịch phát sinh.
5. Kiểm thử bằng tests/Inventory/verify_ledger.php trong DB riêng trống tên ledger_test_* hoặc --sqlite. Script dựng bản cũ, tạo receipt bằng service, nâng cấp, kiểm tra replay/conflict, down/up có dữ liệu và từ chối rollback mất dữ liệu. Không chạy Artisan migrate trên DB này trước. Dùng DB khác đã migrate đầy đủ cho tests/Inventory/verify.php.

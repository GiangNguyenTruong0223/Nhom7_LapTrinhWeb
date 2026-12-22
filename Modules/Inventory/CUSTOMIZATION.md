# Khai báo custom Inventory

| Trường | Nội dung |
| --- | --- |
| Mã thay đổi | INV-G0 |
| Module sở hữu dữ liệu | Inventory |
| Leader/owner | Giang |
| Reviewer thiết kế ban đầu | Tú Huyền |
| Trạng thái | Hồ sơ G0 ban đầu; các quyết định ghi “Cần xác nhận” chưa được tự chốt |
| Yêu cầu | WHS-FR-01..07; WHS-MF-01..07; WHS-AC-01..07 |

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

- **WHS-MF-01 nhận hàng:** nhận từ nguồn hợp lệ, chỉ tăng lượng được chấp nhận; retry không tăng tồn lần hai (WHS-AC-01).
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
- **Chưa có** `CUSTOMIZATION.md`, production migrations/models/services/tests trong module, stock ledger production hoặc model/checkpoint AI.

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
- Chưa chốt tên bảng, schema chi tiết, index và endpoint. Tú Huyền cùng Giang ghi các nội dung này ở ERD/API contract trước khi tạo migration; không tự khẳng định mô hình bảng đã được duyệt.

### Giao tiếp liên module

Các tích hợp dự kiến là Purchase → nhận hàng; Sales/POS/Ecommerce → đặt giữ/xuất/trả; Manufacturing → xuất nguyên liệu/nhập thành phẩm. Mỗi message/request phải mang source record, request/event ID và version; receiver chống trùng. Hồ sơ chưa được module nguồn xác nhận không được coi là thành công. Contract/API cụ thể đang chờ INV-01.

## 5. Các giá trị nghiệp vụ cần xác nhận ở G0

Đây là các điểm yêu cầu giáo viên để mở; ghi nhận ở đây để không tự chọn giá trị. Giang xin chủ nghiệp vụ/giảng viên xác nhận trước khi hiện thực nhánh liên quan:

| Mục cần xác nhận | Vì sao cần quyết định | Owner theo dõi | Trạng thái |
| --- | --- | --- | --- |
| Cho phép tồn âm hay không, và nếu có thì ai được duyệt | Yêu cầu chỉ cho phép tồn âm theo policy đã duyệt. | Giang | Chưa xác nhận |
| Phạm vi serial uniqueness và quy tắc lot/serial | RQ yêu cầu serial duy nhất theo phạm vi đã chốt; phạm vi cụ thể chưa ghi. | Giang + Tú Huyền | Chưa xác nhận |
| Quy đổi UoM, độ chính xác và làm tròn | Yêu cầu nói quy đổi theo cấu hình, chưa nêu conversion/rounding cụ thể. | Giang + Tú Huyền | Chưa xác nhận |
| Tolerance nhận thừa và người duyệt | Nhận thừa ngoài dung sai cần duyệt nhưng ngưỡng/role chưa nêu. | Giang | Chưa xác nhận |
| Cutoff kiểm kê, xử lý movement trong lúc đếm, ngưỡng recount | Phải đối soát movement sau snapshot; ngưỡng cụ thể chưa nêu. | Giang | Chưa xác nhận |
| Hủy transfer sau khi đã xuất; phân loại hàng trả | Có yêu cầu dùng phiếu hoàn chuyển và phân loại hàng trả; chi tiết policy cần xác nhận. | Giang + Hà | Chưa xác nhận |
| Retention truy vết và dữ liệu AI/quyền sử dụng | Yêu cầu cần nguồn/quyền/retention; chưa có bằng chứng nguồn dữ liệu nhóm được quyền dùng. | Tú Huyền; Giang quyết định gate | Chưa xác nhận |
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

- **Route hiện tại:** chỉ có redirect tới examples với auth/permission. Endpoint production và tên route chưa được thiết kế; route mới phải theo module conventions và có auth/can ở server.
- **Schema/migration:** hiện chưa có migration nghiệp vụ trong module. Tú Huyền thiết kế schema và migration plan; migration cần upgrade/recovery và provider nạp migration theo cơ chế của dự án. Không sửa migration đã chạy chung.
- **Service/model/UI:** chưa có production implementation. Code nghiệp vụ đặt trong Inventory, không đổi tên `training_*` thành entity thật.
- **Tests:** ánh xạ từng test tới WHS-AC-01..07, permission/scope, retry/idempotency, concurrency, transaction failure, migration và tích hợp nguồn. AI thêm data split/leakage, baselines/ablations, model failure và local-only evidence.
- **Queue:** dùng cho việc dài như batch/AI khi cần; có trạng thái, timeout, retry chống trùng, lỗi có thể truy vết và kiểm tra lại quyền/version.
- **Deploy/rollback:** chưa triển khai production. Giang review diff, test, migration, backup/restore, smoke test và runbook trước khi tích hợp vào môi trường chung.

## 8. Trạng thái quyết định

| Mục | Trạng thái |
| --- | --- |
| Đã đối chiếu requirements/guide với `upstream/main` | Hoàn tất cho hồ sơ G0 ban đầu |
| Phạm vi 5 nghiệp vụ + 2 AI | Đã nêu bắt buộc trong yêu cầu giáo viên |
| Ghi policy giáo viên và hiện trạng code nhóm | Đã ghi trong file này; chờ Tú Huyền review |
| Các policy nghiệp vụ còn mở ở mục 5 | Chờ Giang xin xác nhận; chưa dùng làm logic production |
| Schema/API contract | Chưa làm; INV-01 |
| Production Inventory và hai model AI | Chưa triển khai đầy đủ |
| PR/triển khai môi trường chung | Chưa có bằng chứng nghiệm thu production |

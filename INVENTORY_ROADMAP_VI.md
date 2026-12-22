# Hướng dẫn đầy đủ đề tài Inventory (WHS)

Tài liệu này gom yêu cầu, phân công nhóm 4 người, các bước phát triển và triển khai vào một chỗ để nhóm có thể dùng như checklist. Nội dung được tổng hợp từ bộ yêu cầu Inventory và quy định kỹ thuật hiện có trong repo.

> **Cơ sở lập kế hoạch:** theo xác nhận của Leader, yêu cầu trong repo là yêu cầu giáo viên giao; phạm vi **5 luồng nghiệp vụ + 2 chức năng AI là bắt buộc**. Dùng đúng policy giáo viên đã ghi, không hỏi lại những mục đã rõ và không tự thêm quy tắc. Nếu tài liệu ghi một giá trị cụ thể còn chưa chốt, đánh dấu phần đó ở G0; việc AI vẫn phải kiểm tra khả năng có dữ liệu/quyền sử dụng trước khi train.

## Bắt đầu tại đây — Checklist tiến độ hiện tại

| Bước | Trạng thái | Việc tiếp theo |
| --- | --- | --- |
| Chọn đề tài và xác định phạm vi 5 nghiệp vụ + 2 AI | Đã xác định theo yêu cầu giáo viên | Dùng đủ 7 flow làm mục tiêu nghiệm thu |
| Fork, remote và nhánh tích hợp `main` | `main` và nhánh tài liệu tồn tại trên fork nhóm | Thành viên làm trên fork/feature branch và mở PR về `main`; nhánh `docs/inventory-G0-customization` chỉ chứa tài liệu |
| Viết kế hoạch và phân công theo vai trò | Đã có bản chi tiết và tên đủ 4 người | Chốt reviewer và hạn cho từng ticket |
| Backlog có task, owner, trạng thái, deadline | Đã tạo backlog trong repo | Giang chốt deadline và tạo/cập nhật GitHub Issues nếu nhóm dùng Issues |
| Ghi policy giáo viên vào hồ sơ custom | Đã ghi bản G0 ban đầu, đang chờ review | Tú Huyền review `Modules/Inventory/CUSTOMIZATION.md`; Giang xin quyết định các mục G0 còn mở |
| Schema/API dùng chung và môi trường phát triển | Chưa hoàn thành | Leader + Tú Huyền thống nhất ERD, stock movement, quyền, idempotency |
| 5 nghiệp vụ Inventory production | Chưa hoàn thành | Bắt đầu MF-01 sau khi schema được thống nhất |
| Dataset/model AI, tích hợp G3/G4 và triển khai | Chưa hoàn thành | Làm theo các bước G1–G4 bên dưới |

### Danh sách nhóm và vai trò

| Vai trò | Tên | Phụ trách chính |
| --- | --- | --- |
| Leader | **Giang** | G0, backlog, schema/API review, MF-04, review PR, tích hợp và triển khai |
| Thành viên 2 | **Tú Huyền** | Schema/stock movement, MF-01, hồ sơ dữ liệu AI |
| Thành viên 3 | **Huyền Anh** | MF-02, tích hợp Sales/POS/Ecommerce, AI-01 |
| Thành viên 4 | **Hà** | MF-03/MF-05, tích hợp Purchase/Manufacturing, AI-02 |

**Việc Giang (Leader) làm ngay:** (1) chốt deadline và ghi ID GitHub Issue vào [backlog](./INVENTORY_BACKLOG_VI.md) nếu nhóm dùng Issues, (2) nhờ Tú Huyền review `Modules/Inventory/CUSTOMIZATION.md` và xin xác nhận các mục G0 còn mở, (3) cùng Tú Huyền thống nhất schema/API, rồi giao Tú Huyền bắt đầu MF-01. Hướng dẫn chi tiết cho từng người và từng flow nằm ở các mục dưới.

## Thứ tự thực tế: Leader làm trước, sau đó mới giao code

### A. Leader hoàn tất trước khi giao việc triển khai

1. **Chốt danh sách nhóm:** tên Giang, Tú Huyền, Huyền Anh và Hà đã được ghi ở bảng trên. Bổ sung reviewer và ngày bàn giao cho từng ticket.
2. **Backlog:** đã tạo [INVENTORY_BACKLOG_VI.md](./INVENTORY_BACKLOG_VI.md) với owner, phụ thuộc và tiêu chí đạt. Giang chốt hạn; nếu nhóm dùng GitHub Issues thì tạo/cập nhật issue và ghi số issue vào backlog.
3. **Ghi yêu cầu giáo viên:** bản đầu của `Modules/Inventory/CUSTOMIZATION.md` đã đối chiếu `upstream/main`; nhờ Tú Huyền review. Giang chỉ xin quyết định cho các mục được đánh dấu “Chưa xác nhận”, không hỏi lại policy đã rõ.
4. **Chốt hợp đồng dùng chung:** cùng Tú Huyền xác định ERD, stock movement, cách tính available, trạng thái phiếu, idempotency key, transaction/locking, version check, permission theo kho và API giữa các luồng. Gửi bản ngắn cho cả nhóm review trước khi code.
5. **Cách làm Git:** repo nhóm hiện có `main` và nhánh tài liệu. Dùng `main` làm nhánh tích hợp chung; thành viên dùng fork/feature branch riêng và gửi PR về `main`. Nhánh `docs/inventory-G0-customization` chỉ dành cho tài liệu, không dùng làm nhánh code chung. Giang xác minh branch protection của `main` trước khi tích hợp code.
6. **Xác nhận sẵn sàng:** cả 4 người chạy được dự án dev; từng người biết task, file/module mình sở hữu, test cần đạt và nơi tạo PR.

### B. Khi nào Leader được giao code?

Chỉ bắt đầu code nghiệp vụ khi đã có đủ:

- Tên owner/reviewer và ticket cụ thể cho task.
- Policy giáo viên đã được ghi vào `CUSTOMIZATION.md`; các mục thực sự chưa quy định được đánh dấu riêng.
- Schema/API dùng chung đã được cả nhóm thống nhất.
- Môi trường dev chạy được; mỗi người có fork/branch riêng.

**Nếu chưa đủ:** giao chuẩn bị thiết kế/test/data feasibility thôi, không để mỗi người tự nghĩ schema hoặc policy rồi code lệch nhau.

### C. Sau đó giao thành viên theo thứ tự phụ thuộc

1. **Tú Huyền (Thành viên 2) bắt đầu trước:** làm stock movement/schema nền và MF-01 nhận hàng. Gửi ERD/migration/API draft cho Leader review; sau khi thống nhất mới hoàn thiện service, giao diện và test.
2. **Huyền Anh (Thành viên 3):** chuẩn bị test/sequence MF-02 trong lúc chờ schema; bắt đầu code reserve/dispatch khi hợp đồng stock movement và API đã được duyệt.
3. **Hà (Thành viên 4):** chuẩn bị state diagram MF-03/MF-05; bắt đầu code transfer/trace khi schema và trạng thái in-transit/lot đã được thống nhất.
4. **Leader:** làm MF-04 sau khi stock movement của MF-01 có thể dùng; review PR và bảo đảm snapshot/cutoff tương thích schema chung.
5. **AI:** Tú Huyền khảo sát nguồn và quyền dữ liệu; Huyền Anh/Hà chuẩn bị protocol cho AI-01/02 song song với nghiệp vụ. Chỉ train sau khi dataset/split qua G1; tích hợp sau khi model qua G2.

### D. Cách Leader nhận việc và chuyển trạng thái

1. Thành viên mở PR nhỏ từ branch riêng, ghi mã WHS, việc đã làm, test command/kết quả và policy/schema liên quan.
2. Leader so PR với acceptance criteria; review quyền, transaction, chống trùng, migration, test và ảnh hưởng module khác.
3. PR thiếu test hoặc lệch schema: trả về owner sửa, trạng thái `In review`/`Blocked`; không merge để “làm sau”.
4. Chỉ chuyển ticket sang `Done` sau khi PR được merge vào nhánh tích hợp và test acceptance đạt.
5. Sau mỗi MF, Leader cập nhật backlog và báo nhóm phụ thuộc nào đã được mở để thành viên kế tiếp bắt đầu.

## 1. Đề tài và mục tiêu

**Tên đề tài:** Xây dựng phân hệ Quản lý tồn kho (Inventory/WHS) cho ERP.

Inventory là nguồn dữ liệu gốc về số lượng hàng thực tế, hàng đã đặt giữ, nhập/xuất/chuyển kho và lịch sử lô/serial. Phân hệ liên kết với:

- **Purchase:** nhận hàng theo đơn mua và trả kết quả kiểm nhận.
- **Sales, POS, Ecommerce:** kiểm tra khả dụng, đặt giữ, xuất và xử lý trả hàng.
- **Manufacturing:** xuất nguyên liệu, nhập thành phẩm, truy vết lô.

### Người dùng chính

| Vai trò | Trách nhiệm |
| --- | --- |
| Nhân viên nghiệp vụ | Tạo yêu cầu nhận, giữ hoặc xuất dựa trên hồ sơ nguồn hợp lệ. |
| Thủ kho | Đếm, nhận, chuẩn bị, xuất, chuyển và kiểm kê tại kho được cấp quyền. |
| Quản lý kho | Duyệt điều chỉnh, chênh lệch lớn và các trường hợp cần kiểm soát. |

Quyền phải kiểm tra ở server trên mọi request, record, export và job nền; không chỉ ẩn nút trên giao diện.

## 2. Toàn bộ yêu cầu chức năng của Inventory

### Năm luồng nghiệp vụ bắt buộc

#### WHS-MF-01 — Nhận hàng vào kho

- **Mục tiêu:** tăng tồn đúng lượng thực tế được chấp nhận.
- **Điều kiện trước:** có nguồn nhập được phép và vị trí nhận hợp lệ.
- **Các bước:** mở đơn/phiếu nguồn → đếm hàng → ghi SKU, đơn vị, vị trí, lot/serial/hạn dùng nếu áp dụng → ghi hàng thiếu/thừa/hỏng → xác nhận phiếu → tạo stock movement và cập nhật tồn.
- **Ngoại lệ:** serial trùng phải bị chặn; nhận thừa ngoài dung sai phải xin duyệt; hàng không đạt không tự vào tồn khả dụng.
- **AC-01:** gửi lại xác nhận cùng mã không được tăng tồn lần hai.

#### WHS-MF-02 — Đặt giữ và xuất hàng

- **Mục tiêu:** không giữ/xuất vượt lượng khả dụng và truy vết được hàng đã xuất.
- **Các bước:** nhận yêu cầu xuất hợp lệ → tính khả dụng theo kho/vị trí/lot → đặt giữ → chọn và chuẩn bị hàng → xác nhận lượng thực xuất → tạo movement xuất → giải phóng lượng giữ tương ứng.
- **Quy tắc:** đặt giữ và xuất là hai bước riêng. Có thể giao từng phần nếu policy được duyệt. Mọi cập nhật phải xử lý tranh chấp đồng thời bằng transaction/lock hoặc atomic update.
- **Ngoại lệ:** thiếu hàng trả lượng có thể đáp ứng; hai yêu cầu cùng tranh số hàng cuối không được giữ vượt tồn.
- **AC-02:** tổng lượng giữ hợp lệ không vượt lượng được phép sử dụng; xuất trùng không trừ thêm.

#### WHS-MF-03 — Chuyển hàng giữa kho/vị trí

- **Mục tiêu:** chuyển hàng có thể theo dõi tại kho nguồn, trạng thái đang vận chuyển và kho đích.
- **Các bước:** lập phiếu và chọn nguồn/đích → kiểm tra quyền ở cả hai đầu và lượng khả dụng → xác nhận xuất chuyển tại nguồn → ghi lượng in-transit → kho đích kiểm nhận → xác nhận lượng nhận hoặc tạo chênh lệch đối soát.
- **Ngoại lệ:** nhận thiếu phải tạo đối soát; hủy sau khi đã xuất phải dùng phiếu hoàn chuyển theo policy được duyệt.
- **AC-03:** một lượng hàng không được tính khả dụng đồng thời ở cả hai kho; chuyển nội bộ không làm thay đổi tổng sở hữu.

#### WHS-MF-04 — Kiểm kê và duyệt điều chỉnh

- **Mục tiêu:** so sánh số đếm thực tế với số sổ tại một mốc xác định và điều chỉnh có phê duyệt.
- **Các bước:** tạo đợt theo kho/hàng/vị trí → lưu snapshot số sổ và cutoff → đếm hàng → ghi số đếm/chênh lệch → xử lý movement phát sinh kể từ snapshot → yêu cầu đếm lại nếu policy yêu cầu → quản lý duyệt lượng và lý do → tạo movement điều chỉnh có tham chiếu đợt.
- **Ngoại lệ:** movement phát sinh trong lúc đếm phải được đối soát đúng cutoff; chênh lệch lớn cần đếm lại theo ngưỡng đã duyệt.
- **AC-04:** người dùng không được sửa trực tiếp số sổ thay cho phiếu điều chỉnh; mọi điều chỉnh có người duyệt, lý do và audit.

#### WHS-MF-05 — Truy vết lô/serial và xử lý hàng trả

- **Mục tiêu:** truy ngược được nguồn nhập và đường đi của lot/serial; hàng trả có trạng thái sử dụng rõ ràng.
- **Các bước:** tìm lot/serial/chứng từ → xem receipt, transfer, shipment và đơn nguồn → ghi nhận hàng trả/nguyên nhân → phân loại tái nhập, cách ly hoặc loại bỏ → duyệt movement và thông báo phân hệ liên quan.
- **Ngoại lệ:** không xác minh được nguồn thì cách ly; hàng hết hạn hoặc lỗi không tự vào tồn khả dụng.
- **AC-05:** hàng cách ly không được xuất cho đơn bán dù còn số lượng tồn thực tế.

### Hai chức năng AI bắt buộc theo tài liệu trong repo

#### WHS-AI-01 / WHS-MF-06 — Dự báo nhu cầu đa SKU/kho

- **Input:** xuất bán/tiêu thụ theo SKU-kho-tuần, lịch hết hàng, khuyến mại đã biết và trả hàng tách riêng.
- **Target:** nhu cầu tuần tương lai; phân biệt lượng bán quan sát với nhu cầu bị mất do hết hàng.
- **Output:** dự báo 4/8/12 tuần; p10/p50/p90; cờ nhu cầu bị censor; snapshot/cutoff/model version/source version; abstain khi dữ liệu không đủ.
- **Hard cases:** SKU mới, tuần không bán, hết hàng kéo dài, trả hàng lớn, đổi UoM; phải có test khi ít nhất hai điều kiện khó xảy ra cùng lúc.
- **Gắn nghiệp vụ:** hỗ trợ kế hoạch đặt giữ/bổ sung; không tự tạo PO, không tự sửa tồn. Người có quyền xem và chấp nhận/từ chối.
- **Nguồn hành vi tham khảo:** [Microsoft Dynamics 365 — Demand forecasting algorithms](https://learn.microsoft.com/en-us/dynamics365/supply-chain/demand-planning/forecast-algorithm-types).

#### WHS-AI-02 / WHS-MF-07 — Phát hiện bất thường luân chuyển/điều chỉnh

- **Input:** nhập/xuất/điều chỉnh theo SKU-kho-ngày, lượng, lý do và thời điểm.
- **Ground truth:** sự kiện bất thường được kiểm kho xác minh. Không dùng danh tính nhân viên làm nhãn gian lận; dữ liệu lỗi tổng hợp phải gắn nhãn riêng.
- **Output:** anomaly score, khoảng thời gian, chỉ tiêu lệch, hồ sơ nguồn, confidence/uncertainty; abstain khi không đủ căn cứ.
- **Hard cases:** điều chỉnh hợp lệ sau kiểm kê, mùa cao điểm, chuyển kho hai đầu, thiếu dữ liệu, lượng âm do lỗi đồng bộ.
- **Gắn nghiệp vụ:** mở danh sách cần đối soát; không tự điều chỉnh tồn và không kết luận gian lận. Người có quyền duyệt hành động nghiệp vụ.
- **Nguồn hành vi tham khảo:** [Microsoft Power BI — Anomaly detection](https://learn.microsoft.com/en-us/power-bi/visuals/power-bi-visualization-anomaly-detection).

### Quy tắc số dư và toàn vẹn dữ liệu

- `available = on_hand - reserved - unusable`; áp dụng chính xác theo policy/UoM đã được duyệt.
- Hàng đang vận chuyển không được tính khả dụng ở kho nguồn hoặc kho đích.
- Không sửa số dư trực tiếp: mỗi biến động phải có stock movement, chứng từ nguồn và idempotency key.
- Gửi lại cùng request không được tạo hiệu ứng nghiệp vụ lần thứ hai.
- Lưu trạng thái trước/sau, người thao tác, thời điểm và lý do cho hành động nhạy cảm.
- Chuyển trạng thái cần version check để tránh người sau ghi đè thay đổi của người trước.

## 3. Yêu cầu dữ liệu, AI và nghiệm thu

### Dữ liệu AI tối thiểu theo đề bài trong repo

**Forecast:**

- Sàn 20 chuỗi SKU-kho × 104 mốc tuần (hoặc độ phủ tương đương hai mùa).
- Ba rolling-origin folds; tập test cuối ít nhất 12 mốc.
- Tách theo thời gian, không random split; feature phải đúng cutoff/as-of.

**Anomaly:**

- Sàn 20 chuỗi × 180 mốc.
- Có 100 sự kiện bất thường đã xác minh và ít nhất 30 sự kiện test.
- Chia theo thời gian và nhóm chuỗi; synthetic anomaly báo cáo riêng, không dùng thay sự kiện đã xác minh.

Mỗi dataset phải có nguồn/quyền sử dụng, schema, định nghĩa nhãn, khoảng thời gian, checksum, split IDs, leakage audit và phân bố lớp. Nếu không đủ dữ liệu hoặc quyền sử dụng, dừng ở G0 và xin quyết định; không chế dữ liệu rồi tuyên bố đạt.

### Huấn luyện và ngưỡng AI

- Tự train hoặc fine-tune tham số thực; nộp train/eval/inference code, loss/objective, config, seed, model/checkpoint checksum và hướng dẫn tái lập.
- Mỗi task có ít nhất hai baseline công bằng, tối thiểu hai ablation có lý do và báo cáo metric theo slice/CI; giữ test cuối cho tới khi cấu hình được khóa.
- **Forecast:** báo cáo WAPE hoặc MASE trên ba folds; lỗi gộp giảm tương đối ít nhất 10% so với seasonal-naive/strongest baseline đã khóa; báo pinball loss và coverage interval 80%, mục tiêu coverage 70–90%.
- **Anomaly:** event recall ít nhất 0,75 và precision ít nhất 0,60 tại cùng threshold; tối đa 1 false alert/chuỗi/30 mốc; khóa cách ghép event trước evaluate.
- Theo chuẩn chung, mỗi task phải phân tích ít nhất 20 lỗi model. Ngưỡng là yêu cầu ban đầu; mọi điều chỉnh phải được phê duyệt ở G0 trước khi train, không tự hạ sau khi xem test.
- Model chạy trên hạ tầng nhóm tự vận hành; không dùng API bên thứ ba, cloud fallback, prompt-only hoặc model tải sẵn nguyên trạng để thay phần học.

### Kiểm thử tích hợp bắt buộc

Mỗi task AI có ít nhất **30 ca tích hợp**, gồm happy path, thiếu dữ liệu, OOD/cold-start, mâu thuẫn, confidence thấp/abstain, không có quyền, nguồn đổi version, retry trùng, model down và người dùng từ chối. Hai hard cases riêng của từng task phải có test data và expected result.

Kiểm thử vận hành AI thêm: 1 và 5 job đồng thời, timeout, model down, worker restart giữa job, OOM có kiểm soát, retry chống trùng và rollback checkpoint. AI lỗi không được làm nghiệp vụ kho ngừng hoạt động.

### Yêu cầu phi chức năng/production

- HTTPS/TLS khi triển khai; không lộ mật khẩu, token, khóa tích hợp hay dữ liệu riêng qua UI/export/log.
- Job dài có trạng thái queued/running/proposed/abstained/failed/accepted/rejected/expired và mã theo dõi.
- Quyền được xác minh khi tạo job, khi chạy và trước khi trả/áp kết quả; nguồn hoặc ACL đổi thì kết quả cũ hết hiệu lực.
- Mục tiêu tham khảo: ít nhất 90% API thông thường dưới 5 giây ở 100 người dùng đồng thời trên cấu hình/bộ dữ liệu đã chốt; không coi đây là SLA đã đo.
- Hiển thị đơn vị, múi giờ doanh nghiệp, bộ lọc và trạng thái rõ; quy tắc làm tròn/đổi UoM phải được xác nhận.
- Không phụ thuộc `ENUM` hoặc SQL riêng một DB; kiểm thử tương thích MySQL, PostgreSQL và SQL Server. Báo cáo hiện có mới xác minh vùng mẫu trên MySQL.

### Ma trận RQ riêng cho hai AI

| RQ | AI-01 Forecast | AI-02 Anomaly |
| --- | --- | --- |
| RQ-01 Dữ liệu/nhãn | SKU-kho-tuần, stockout, promotion, returns riêng; target là nhu cầu tương lai, tách lost demand do hết hàng. | SKU-kho-ngày nhập/xuất/điều chỉnh, quantity/reason/time; ground truth do kiểm kho xác minh, không dùng nhân viên làm nhãn gian lận. |
| RQ-02 Thành phần học | Global forecaster cho intermittent demand và quantile; đánh giá riêng slow/fast mover; lưu loss/config/seed/checkpoint. | Temporal reconstruction/density hoặc supervised anomaly; threshold chỉ chọn trên validation; lưu loss/config/seed/checkpoint. |
| RQ-03 Data/split | Ít nhất 20 chuỗi × 104 tuần hoặc tương đương hai mùa; ba rolling folds, test cuối ≥12 mốc. | Ít nhất 20 chuỗi × 180 mốc; 100 sự kiện xác minh, ≥30 sự kiện test; split theo thời gian và nhóm chuỗi. |
| RQ-04 Output | Forecast 4/8/12 tuần; p10/p50/p90; censor flag; snapshot/cutoff/model/source version; uncertainty và abstain. | Score, khoảng thời gian, chỉ tiêu lệch, source, confidence; snapshot/cutoff/model/schema version và abstain. |
| RQ-05 Hard cases | SKU mới, tuần không bán, stockout dài, return spike, đổi UoM; test ít nhất một tổ hợp hai ca khó. | Điều chỉnh hợp lệ sau kiểm kê, mùa cao điểm, chuyển kho hai đầu, thiếu dữ liệu, quantity âm do sync; test tổ hợp ca khó. |
| RQ-06 Baseline/ablation | Seasonal naive, Croston/SBA, lag-linear theo protocol; ≥2 baseline công bằng và ≥2 ablation. | Rolling z-score/MAD, Isolation Forest theo protocol; ≥2 baseline công bằng và ≥2 ablation. |
| RQ-07 Metric/ngưỡng | WAPE/MASE giảm lỗi tương đối ≥10% so baseline đã khóa; báo pinball loss và coverage interval 80%, mục tiêu 70–90%. | Event recall ≥0,75, precision ≥0,60 cùng threshold; tối đa 1 false alert/chuỗi/30 mốc; chốt event matching trước test. |
| RQ-08 Gắn nghiệp vụ | Gợi ý kế hoạch MF-02; không tự tạo PO/sửa tồn; phải có người xác nhận. | Mở đối soát MF-04; không tự điều chỉnh tồn/kết luận gian lận; phải có người xác nhận. |
| RQ-09 Vận hành | Local model; idempotency, retry/timeout/failed state, registry/checksum; stale source/ACL làm hết hạn. | Cùng yêu cầu vận hành AI-01; không dùng endpoint bên ngoài để thay phần học. |
| RQ-10 Bằng chứng | ≥30 ca tích hợp, ≥20 lỗi phân tích/task, test độc lập, chạy lại từ checkout sạch, demo accept/reject/model down. | Cùng yêu cầu AI-01; map WHS-FR-07 → MF-07 → AC-07 trong test matrix. |

Baseline phải dùng cùng split/candidate pool/feature cutoff. Nếu một baseline chỉ là một họ rule/model, bổ sung một đối chứng thống kê hoặc backbone đóng băng theo protocol để đủ so sánh. Ablation không phải đổi seed; phải tắt/bỏ thành phần có giả thuyết rõ.

### Nguồn tham khảo và ranh giới sử dụng

Các nguồn sau chỉ làm căn cứ cho hành vi/đối tượng được mô tả; không chứng minh mọi policy trong doanh nghiệp. Không lấy quy tắc duyệt, dung sai, công thức hoặc quyền từ suy đoán:

| Luồng | Nguồn tham khảo |
| --- | --- |
| MF-01 nhận hàng | [Odoo 18 — One-step receipt and delivery](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/shipping_receiving/daily_operations/receipts_delivery_one_step.html) |
| MF-02 đặt giữ | [Odoo 18 — At confirmation reservation](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/shipping_receiving/reservation_methods/at_confirmation.html) |
| MF-03 chuyển kho | [Odoo 18 — Process batch transfers](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/barcode/operations/process_transfers.html) |
| MF-04 kiểm kê | [Odoo 18 — Inventory adjustments](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/warehouses_storage/inventory_management/count_products.html) |
| MF-05 truy vết lô | [Odoo 18 — Product tracking](https://www.odoo.com/documentation/18.0/applications/inventory_and_mrp/inventory/product_management/product_tracking.html) |
| AI-01 dự báo | [Microsoft Dynamics 365 — Demand forecasting algorithms](https://learn.microsoft.com/en-us/dynamics365/supply-chain/demand-planning/forecast-algorithm-types) |
| AI-02 anomaly | [Microsoft Power BI — Anomaly detection](https://learn.microsoft.com/en-us/power-bi/visuals/power-bi-visualization-anomaly-detection) |

### Chi tiết hồ sơ dữ liệu và protocol AI phải nộp

- Mỗi dataset manifest phải ghi nguồn/URL hoặc chủ dữ liệu, license/consent, thời điểm thu thập, khoảng thời gian, đơn vị mẫu, schema/version, checksum, số lượng mẫu gốc và sau làm sạch, phân bố nhãn và các trường hợp bị loại.
- Không đưa PII hoặc dữ liệu khách hàng lên Git hay dịch vụ ngoài để gán nhãn/train. Dataset công khai phải có mapping giải thích được sang thực thể ERP. Dữ liệu tổng hợp chỉ bổ sung train/stress test/fixture; không được dùng riêng tập test tổng hợp do chính rule tạo ra để tuyên bố đạt.
- Label guide phải định nghĩa positive/negative/unknown, cutoff/horizon và cách xử lý nhãn chưa quan sát. Với nhãn chủ quan, tối thiểu 20% mẫu kiểm tra được hai người gán độc lập; báo cáo agreement, cách xử lý bất đồng; test cuối phải được người đánh giá xác nhận.
- Nếu dữ liệu độc lập không có cấu trúc thời gian: mặc định chia train/validation/test 70/15/15 trước augmentation; cùng nhóm hàng/lô/nguồn không được lọt sang nhiều split trái protocol. Với bài toán thời gian: ít nhất ba rolling-origin folds và giữ test cuối riêng. Fit normalizer/feature transform chỉ trên train; không dùng thông tin sau cutoff.
- `experiment_protocol.md` phải khóa câu hỏi nghiệp vụ, target, feature/cutoff, data/split hashes, metric chính/phụ, baseline, model đề xuất, tuning budget, hardware/time budget, seeds, ngưỡng deploy và người review trước khi train.
- Báo cáo phải có overall và từng slice khó, số mẫu từng slice, metric phù hợp, CI 95% (bootstrap theo đơn vị độc lập hoặc block/time series), ba seed nếu có ngẫu nhiên và ít nhất 20 lỗi thật/task (input ID, dự đoán, ground truth, nguyên nhân, ảnh hưởng, cách xử lý). Không dùng test cuối để chọn checkpoint/threshold.
- Ngoài ngưỡng riêng Forecast/Anomaly ở phần trên, chuẩn chung yêu cầu metric chính cải thiện tối thiểu 5 điểm phần trăm với metric 0–1 so với baseline mạnh nhất đã khóa; task Forecast dùng ngưỡng giảm lỗi tương đối 10%. Nếu baseline gần trần hoặc ngưỡng không phù hợp, Leader/chủ nhiệm phải duyệt tiêu chí thay thế tại G0.

### Luồng xử lý AI từ yêu cầu đến quyết định

Áp dụng cho cả MF-06 và MF-07; khác nhau ở dữ liệu/output/ranh giới nghiệp vụ đã nêu:

1. Người dùng chọn SKU/kho/khoảng thời gian hoặc phạm vi kiểm kê; server xác minh quyền trên hồ sơ.
2. Server chụp snapshot có version/cutoff; kiểm tra schema, chất lượng và dữ liệu được phép dùng. Nếu thiếu dữ kiện, trả lý do/abstain, không bịa target.
3. Tạo request có idempotency key, source/model version; đưa job vào queue và trả mã theo dõi.
4. Worker kiểm tra lại ACL, source version và checkpoint trước inference. Quyền hoặc nguồn đã thay đổi thì dừng/expire.
5. Validate schema/ngưỡng output. Forecast tạo đề nghị 4/8/12 tuần; anomaly tạo đề nghị đối soát theo thời gian/chỉ tiêu lệch. Kết quả không đủ chắc phải abstain.
6. Giao diện cho người có quyền xem dữ liệu gốc, đề nghị, nguồn và uncertainty; người dùng có thể accept/reject/override kèm lý do.
7. Khi accept, kiểm tra lại quyền/version/validator. AI-01 chỉ hỗ trợ kế hoạch MF-02, không tự tạo PO hoặc sửa tồn; AI-02 chỉ mở đối soát MF-04, không tự điều chỉnh hay kết luận gian lận.
8. Lưu quyết định/audit/source trace. Feedback chỉ đưa vào dataset phiên bản sau khi người phụ trách review; nguồn/ACL đổi làm đề nghị cũ expired.

Trạng thái request phải truy vết được: `requested → queued → running → proposed/abstained/failed → accepted/rejected/expired`. Job timeout, model down hoặc OOM phải có failed state/mã theo dõi; retry không tạo hiệu ứng trùng và không làm dừng nghiệp vụ kho. Hai người accept đồng thời phải chỉ tạo một hiệu ứng hoặc người sau nhận conflict.

### Bằng chứng chạy nội bộ và không gọi dịch vụ ngoài

- Dùng model/server do nhóm vận hành; ghi service owner, image/model version, checksum, port và endpoint được phép. Không dùng hosted inference, external OCR/embedding/rerank, cloud fallback, remote judge/telemetry hoặc gửi dữ liệu ra dịch vụ ngoài.
- Cấu hình allowlist theo service/port, kiểm tra URL và redirect; runtime phải deny-egress Internet, gồm DNS/IPv4/IPv6/proxy ngoài, đồng thời chỉ giữ kết nối nội bộ đã khai báo.
- Chạy nghiệm thu khi Internet bị chặn, với model/artifact đã chuẩn bị; thử endpoint vendor/IP/domain ngoài và redirect nội bộ→ngoài, tất cả phải bị chặn trước khi gửi dữ liệu.
- Lặp lại test trên nhánh timeout/retry/error để chứng minh không có cloud fallback; lưu network policy, danh sách endpoint, dependency audit và network trace/deny logs.
- Rà soát log/metrics để không lộ prompt, dữ liệu nguồn, PII hay secret. `OLLAMA_NO_CLOUD` đơn độc không phải bằng chứng deny-egress.

### Tình huống tích hợp xuyên module cần demo

1. Purchase xác nhận PO → Inventory nhận hàng → ghi đúng lượng nhận → gửi lại sự kiện không tạo receipt/movement trùng.
2. Sales xác nhận đơn → Inventory đặt giữ/xuất → lượng khả dụng và giữ còn lại chính xác; request trùng không trừ hai lần.
3. Inventory transfer: xuất tại kho A → in-transit → kho B kiểm nhận; thiếu hàng được đối soát, tổng sở hữu không biến mất/tăng lên.
4. Manufacturing xuất nguyên liệu/nhập thành phẩm với nguồn và lot liên kết.
5. Hàng trả từ đơn bán được truy về shipment/lot; hàng lỗi vào quarantine, không cấp cho đơn khác.
6. Dashboard/report nếu được dùng phải áp ACL; biểu đồ/export không làm lộ dữ liệu ngoài quyền.
7. Kịch bản ERP xuyên module đầy đủ hơn: Sales xác nhận đơn → Inventory giữ/xuất → Invoicing tạo hóa đơn → Accounting ghi nhận; Purchase xác nhận PO → Inventory nhận → Invoicing ghi nhận hóa đơn nhà cung cấp → Accounting xử lý công nợ. Gửi lại event không tạo chứng từ trùng; sai lệch số lượng phải đối soát.

## 4. Phân công nhóm 4 người

Tên thành viên đã được điền theo thông tin Leader cung cấp. Bổ sung tên Leader, reviewer và hạn cụ thể vào backlog; các thay đổi dùng chung phải được trao đổi và review.

| Người | Phần phụ trách | Bàn giao |
| --- | --- | --- |
| **Giang (Leader)** | Làm việc với giảng viên và chốt G0; quản lý backlog; duyệt kiến trúc/schema/API; phụ trách MF-04; review PR; điều phối tích hợp liên module, kiểm thử G3/G4, demo và deploy. | Phạm vi/policy được duyệt; `Modules/Inventory/CUSTOMIZATION.md`; MF-04; checklist review; test report, release/runbook. |
| **Tú Huyền (Thành viên 2)** | Thiết kế stock ledger/schema chung với Leader; MF-01 nhận hàng; chuẩn bị data manifest, quyền nguồn và data-quality/leakage checks cho AI. | Migration/model/service nhận hàng, unique/idempotency, serial validation, test MF-01 và hồ sơ dữ liệu. |
| **Huyền Anh (Thành viên 3)** | MF-02 đặt giữ/xuất; tích hợp hợp đồng Sales/POS/Ecommerce; đầu mối AI-01 forecast sau khi G0/G1 duyệt. | Reservation/dispatch có concurrency protection, test oversell, API contract, pipeline/checkpoint/report forecast. |
| **Hà (Thành viên 4)** | MF-03 chuyển kho; MF-05 lot/serial/hàng trả; tích hợp Purchase/Manufacturing; đầu mối AI-02 anomaly sau khi G0/G1 duyệt. | Transfer/in-transit, trace/return/quarantine, integration tests, pipeline/checkpoint/report anomaly. |

**Nguyên tắc làm nhóm:** AI-01/02 là phần lớn; Tú Huyền phụ trách chất lượng/nguồn dữ liệu, Leader review protocol và kết quả, chủ model chịu trách nhiệm train/eval. Nếu kỹ năng hoặc thời gian không cân bằng, Leader đổi người nhưng phải giữ một owner rõ ràng cho từng yêu cầu.

### 4.1. Phiếu công việc chi tiết cho từng người

Tên Giang, Tú Huyền, Huyền Anh và Hà đã được điền ở danh sách nhóm. Giang bổ sung ngày bắt đầu/ngày bàn giao và reviewer vào backlog trước khi giao việc. Mỗi người chỉ nhận một owner chính cho đầu việc; thay đổi schema/API dùng chung phải được Leader review trước.

#### Leader — điều phối, G0, MF-04 và tích hợp

**Trước khi giao code**

1. Tạo danh sách 4 người và ghi kỹ năng/thời gian có thể dành cho dự án.
2. Xin quyết định G0 cho các policy được liệt kê ở Bước 2; ghi câu trả lời, người duyệt, ngày duyệt và mã MF bị ảnh hưởng.
3. Review bản G0 của `Modules/Inventory/CUSTOMIZATION.md` cùng Tú Huyền; xin xác nhận các mục còn mở, sau đó cập nhật quyết định, ngày và người duyệt.
4. Chốt ERD/state diagram/API contract dùng chung với Tú Huyền; chốt cách reservation/stock movement và in-transit trước khi các thành viên code.
5. Hoàn thiện [backlog](./INVENTORY_BACKLOG_VI.md), chốt hạn và tạo/cập nhật GitHub Issues nếu nhóm dùng Issues; giữ owner, reviewer, dependency và acceptance tests khớp giữa hai nơi.

**Khi triển khai MF-04**

1. Tạo đợt kiểm kê theo kho/hàng/vị trí và lưu phạm vi, cutoff, người tạo, version, snapshot số sổ.
2. Ghi số đếm; không hiển thị hoặc cho sửa số sổ như thể đó là số đếm.
3. Khi có movement sau snapshot, tính/hiển thị để đối soát theo cutoff đã duyệt.
4. Thực hiện recount theo ngưỡng policy; yêu cầu quản lý duyệt lượng điều chỉnh và lý do.
5. Sau duyệt, tạo adjustment movement có liên kết đợt kiểm kê; cập nhật balance qua cùng transaction.
6. Viết test: adjustment chưa duyệt không đổi tồn; user không đủ quyền bị từ chối; movement sau cutoff không tạo adjustment sai; retry không tạo movement lần hai; audit có người/lý do/thời điểm.

**Review và tích hợp**

- Review từng PR theo AC, quyền, transaction/locking, retry, migration và test; yêu cầu sửa ở fork thành viên, không sửa âm thầm.
- Chỉ merge sau khi test liên quan chạy đạt; giữ branch tích hợp sạch và cập nhật backlog.
- Chạy test liên module, review rollback/backup, tổ chức demo; Leader là người duy nhất tích hợp lên repo gốc theo quy định.

#### Tú Huyền (Thành viên 2) — stock movement, MF-01 và hồ sơ dữ liệu AI

**Trước G0 (chưa code policy-dependent):**

1. Đọc MF-01/RQ-CORE-01, MF-05 liên quan lot/serial và mẫu `Modules/Inventory/Examples/Workflow.php`.
2. Lập field mapping từ source receipt sang SKU, quantity, UoM, warehouse/location, lot/serial, hạn dùng và accepted/rejected quantity.
3. Liệt kê câu hỏi chưa rõ (serial unique theo kho hay toàn hệ thống; hàng hỏng nằm trạng thái nào; dung sai nhận thừa do ai duyệt); gửi Leader, không tự quyết.
4. Kiểm kê nguồn dữ liệu hợp lệ cho forecast/anomaly; ghi chủ dữ liệu, quyền, thời gian, mẫu/nhãn còn thiếu.

**Sau khi G0/schema được duyệt:**

1. Tạo migration/model/service cho receipt và stock movement trong `Modules/Inventory`; provider phải nạp migration theo cơ chế Laravel module của dự án.
2. Tạo route/controller/request có auth + permission; validate whitelist, scope theo kho, source receipt và trạng thái/version.
3. Xử lý xác nhận bằng transaction; tạo movement đúng accepted quantity; dùng unique business/idempotency key để chống gửi trùng.
4. Chặn serial trùng theo phạm vi G0; ghi lượng thiếu/thừa/hỏng và lý do; không đưa hàng không đạt vào available.
5. Tạo giao diện list/detail/create/confirm và thông báo lỗi có bước tiếp theo.
6. Viết test cho MF-01/AC-01: receipt hợp lệ, gửi lại cùng key, serial trùng, thiếu hàng, nhận thừa cần duyệt, quyền sai, lỗi giữa transaction.

**Bàn giao:** migration, model/service/controller/view, API contract, tests, hướng dẫn chạy migration và bảng nguồn/nhãn AI có quyền. Không đưa dữ liệu riêng/PII hoặc model weights vào Git.

#### Huyền Anh (Thành viên 3) — MF-02, Sales/POS/Ecommerce và AI-01

**Trước G0:**

1. Đọc MF-02/RQ-CORE-02 và hợp đồng yêu cầu từ Sales/POS/Ecommerce.
2. Vẽ sequence riêng cho reserve và dispatch; lập test tranh chấp hai đơn cùng yêu cầu 5 sản phẩm cuối.
3. Ghi rõ trường nào lấy từ order nguồn, cách trả partial quantity và release reservation; các policy chưa rõ phải xin quyết định.
4. Cùng Tú Huyền đánh giá khả năng lấy sales/consumption, stockout, promotion và returns theo SKU-kho-tuần.

**Sau khi G0/schema được duyệt — MF-02:**

1. Nhận source order có quyền, kiểm tra trạng thái/version và lấy available từ server; không tin số tồn do browser gửi.
2. Reserve trong transaction/row lock/atomic update phù hợp DB; bảo đảm hai request đồng thời không vượt available.
3. Tách trạng thái reserved khỏi dispatched; cho phép partial theo policy; xác nhận xuất tạo movement, giải phóng lượng giữ tương ứng.
4. Trả lỗi thiếu hàng hoặc conflict rõ ràng; dùng idempotency key để retry không giữ/xuất lần hai.
5. Test: đủ hàng, thiếu hàng, hai đơn tranh tồn, retry, đổi version, user không quyền, partial shipment và release remainder.

**Sau G1 — AI-01:**

1. Khóa protocol/split; tạo feature as-of cutoff, tách lost demand do stockout khỏi observed sales.
2. Train global intermittent-demand quantile forecaster; lưu loss/config/seed/checkpoint/checksum.
3. Chạy seasonal-naive, Croston/SBA, lag-linear theo cùng folds; làm hai ablation.
4. Báo WAPE/MASE, pinball loss, interval coverage, ba folds và slow/fast/new SKU; phân tích ít nhất 20 lỗi.
5. Đóng gói inference nội bộ; trả đề nghị MF-02, không tự tạo PO hoặc thay đổi tồn; hoàn tất 30 ca tích hợp AI-01.

**Bàn giao:** code nghiệp vụ + tests MF-02; protocol, train/eval/inference, checkpoint/artifact manifest, model card, metric/slices/CI/error analysis và test matrix AI-01.

#### Hà (Thành viên 4) — MF-03, MF-05, Purchase/Manufacturing và AI-02

**Trước G0:**

1. Đọc MF-03/RQ-CORE-03, MF-05/RQ-CORE-05 và hợp đồng Purchase/Manufacturing.
2. Vẽ state diagram source → in-transit → destination; ghi cách đối soát nhận thiếu và xử lý hủy sau khi đã xuất.
3. Vẽ trace path receipt → transfer → shipment → return theo lot/serial; ghi câu hỏi về quarantine/expiry/retention để Leader xin duyệt.
4. Kiểm kê nguồn anomaly hợp lệ: movement theo SKU-kho-ngày, lý do, thời điểm và kết quả kiểm kho đã xác minh.

**Sau khi G0/schema được duyệt — MF-03/MF-05:**

1. Tạo transfer có source/destination, lines, lot, requested/shipped/received quantity, status và version.
2. Khi xuất tại nguồn, chuyển lượng sang in-transit; chỉ khi đích nhận mới tăng tồn đích. Không làm tổng sở hữu tăng/giảm do transfer.
3. Nếu nhận thiếu, giữ phần chênh ở trạng thái đối soát; không tự ghi mất hàng. Hủy sau xuất phải có hoàn chuyển theo policy.
4. Tạo lot/serial trace liên kết source receipt, movement, transfer, shipment, order và return.
5. Phân loại hàng trả; quarantine/expired/failed inspection không được cộng vào available; thông báo phân hệ nguồn.
6. Test: quyền hai kho; nhận đủ/thiếu; source shipped/destination pending; retry; trace từ serial đã bán đến receipt/return; hàng cách ly không xuất được.

**Sau G1 — AI-02:**

1. Dùng nhãn bất thường do kiểm kho xác minh; tách dữ liệu lỗi tổng hợp và không sử dụng danh tính nhân viên làm label.
2. Train temporal reconstruction/density hoặc supervised model; chọn threshold validation-only.
3. So với rolling z-score/MAD và Isolation Forest hoặc baseline đã duyệt; làm hai ablation.
4. Báo event recall/precision, false alert theo chuỗi/mùa vụ, slices/CI; phân tích ít nhất 20 lỗi.
5. Trả đề nghị đối soát MF-04, không tự điều chỉnh tồn/kết luận gian lận; hoàn tất 30 ca tích hợp AI-02.

**Bàn giao:** nghiệp vụ MF-03/MF-05 + tests; trace diagram; pipeline/checkpoint/model card/report/test matrix AI-02.

### 4.2. Mẫu giao ticket và báo cáo tiến độ

Mỗi ticket phải điền đủ:

```text
Mã/tên: WHS-MF-xx hoặc WHS-AI-xx
Owner:
Reviewer:
Phụ thuộc:
Policy G0 liên quan/đã duyệt:
Files/module dự kiến:
Acceptance criteria và test data:
Lệnh test/kết quả:
Nhánh/PR:
Trạng thái: Todo / In progress / Blocked / In review / Done
Blocked bởi / người cần quyết định:
Ngày bắt đầu / hạn bàn giao:
```

Mỗi thành viên cập nhật báo cáo ngắn mỗi lần bàn giao: việc hoàn thành, file/PR, test chạy và kết quả, điều đang bị block, bước kế tiếp. Chỉ chuyển `Done` khi PR được review/merge và AC/test có bằng chứng; “code xong trên máy” chưa phải hoàn tất.

## 5. Quy trình từ bắt đầu đến triển khai — theo G0 đến G4

### Bước 1 — Chuẩn bị repository và backlog

1. Dùng `main` của repo nhóm làm nhánh tích hợp; Leader xác nhận quyền fork và branch protection.
2. Dùng [backlog đã tạo](./INVENTORY_BACKLOG_VI.md), đối chiếu đủ `WHS-FR-01..07`, `WHS-MF-01..07`, `WHS-RQ-CORE-01..05`, `WHS-AI-01/02-RQ` và `WHS-AC-01..07`.
3. Giang chốt deadline; nếu theo dõi trên GitHub Issues thì tạo/cập nhật issue và ghi ID vào backlog. Không tạo ticket trùng hoặc giao một task cho nhiều owner chính.
4. Mỗi thành viên làm trên fork/feature branch; PR về `main`, nêu mã yêu cầu, nguồn, migration, test và giới hạn. Chỉ Leader ghi/tích hợp repo nhóm.

**Đầu ra:** backlog có chủ sở hữu; chưa viết nghiệp vụ dựa trên policy chưa được duyệt.

### Bước 2 — G0: Ghi yêu cầu giáo viên và kiểm tra điều kiện AI

1. Rà soát bản G0 đã ghi tại `Modules/Inventory/CUSTOMIZATION.md` với Tú Huyền; xác nhận 5 luồng nghiệp vụ + 2 AI, mã FR/MF/RQ/AC và policy giáo viên. Không hỏi lại scope/policy đã nêu và không tự thêm quy tắc.
2. Với điểm mà tài liệu thực sự chưa cho giá trị (ví dụ số dung sai hoặc retention), ghi “chưa quy định”; chỉ mục đó mới cần Leader xin quyết định, không chặn các phần đã rõ.
3. Gắn từng flow với nguồn tham khảo và ghi giới hạn: nguồn Odoo/Microsoft chứng minh hành vi được nêu, không tự chứng minh mọi policy doanh nghiệp.
4. Kiểm tra dữ liệu AI: nguồn/quyền dùng, ai xác minh nhãn, đủ số liệu theo yêu cầu, thời gian và phần cứng; đây là đánh giá khả thi, không phải hỏi lại scope 2 AI.
5. Khóa `experiment_protocol.md`: target, cutoff, split, baseline, metric/ngưỡng, hardware và reviewer trước khi train.

`Modules/Inventory/CUSTOMIZATION.md` phải có FR/MF/AC, nguồn/giới hạn, route/API, roles/permissions, bảng/index/state, transaction/queue/retry/idempotency, migration/recovery, tests, deploy/rollback và thiết kế AI.

**G0 đạt khi:** yêu cầu/policy đã được ghi truy vết vào hồ sơ custom, dữ liệu/quyền AI đã được đánh giá, protocol/metric có reviewer. Nếu thật sự thiếu dữ liệu, ghi rõ blocker và xin quyết định; không chế dữ liệu để giả đạt.

### Bước 3 — Thiết kế schema/API và môi trường

1. Vẽ ERD và state diagram cho receipt, reservation, shipment, transfer, count, adjustment, return, lot/serial.
2. Tách dữ liệu gốc Inventory khỏi hồ sơ nguồn Sales/Purchase/POS; liên kết bằng source ID, event/request ID và version.
3. Thiết kế stock movement bất biến, idempotency key/unique constraint, transaction boundary và cách lock khi cùng SKU-kho bị cập nhật.
4. Thiết kế permission theo vai trò + kho; job nền phải kiểm tra lại quyền và version.
5. Chạy ứng dụng dev theo bước Docker trong phần 9 dưới đây; mỗi người kiểm tra login, module route và quyền.

**Đầu ra:** `CUSTOMIZATION.md`, ERD/API contract, migration plan, test matrix ban đầu và môi trường phát triển hoạt động.

### Bước 4 — Phát triển nghiệp vụ thật theo thứ tự

Không đổi tên bảng `training_*` để giả thành production. Mỗi flow thực hiện: migration/model → Form Request/validation → service/transaction → controller/route có auth/permission → UI → audit/job nếu cần → tests → PR.

1. **MF-01 nhận hàng — Tú Huyền.** Source receipt hợp lệ; lượng nhận; lot/serial/UoM/location; nhận trùng không tăng hai lần; serial trùng bị chặn; hàng thừa ngoài dung sai cần duyệt.
2. **MF-02 giữ/xuất — Huyền Anh.** Tính available từ server; reserve và dispatch riêng; bảo vệ oversell khi hai request cùng tới; partial fulfillment và release phần giữ còn lại; xuất trùng không trừ thêm.
3. **MF-03 chuyển kho — Hà.** Hai kho và quyền tương ứng; source → in-transit → destination; ghi lượng nhận thực/chênh lệch; tổng sở hữu không tăng/giảm do chuyển nội bộ.
4. **MF-04 kiểm kê — Leader.** Snapshot/cutoff; count; movement phát sinh sau snapshot; recount; duyệt lượng/lý do; tạo adjustment movement; không update balance trực tiếp.
5. **MF-05 truy vết/trả hàng — Hà.** Truy từ serial/lot đến receipt, transfer, shipment và return; phân loại tái nhập/cách ly/loại bỏ; hàng lỗi/hết hạn không vào available.

**Điều kiện hoàn tất mỗi flow:** AC tương ứng đạt bằng test thật; quyền/record scope đúng; retry không trùng; giao dịch lỗi không để số dư nửa chừng; audit đủ; số dư tái lập từ movement.

### Bước 5 — G1: Chuẩn bị AI dataset, có thể song song với nghiệp vụ sau G0

1. Tú Huyền lập manifest nguồn/quyền/schema/checksum/thời gian/số mẫu và cleaning exclusions.
2. Owner AI viết labeling guide: positive/negative/unknown, cutoff/horizon, quy trình adjudication; nhãn không lấy từ output model.
3. Chia train/validation/test trước augmentation; thời gian forecast/anomaly phải dùng rolling-origin/time split và giữ test cuối riêng; các nhóm cùng SKU-kho/source không rò giữa split trái với protocol.
4. Ghi split IDs/hash, phân bố, missingness, leakage audit, metric/slices và dữ liệu khó.
5. Chốt bằng văn bản ngoại lệ nếu dữ liệu dưới sàn trước train.

**G1 đạt khi:** manifest/label guide/split/leakage audit và data feasibility được review; không train trước rồi mới chia test.

### Bước 6 — G2: Huấn luyện/đánh giá AI

**AI-01 Forecast, Huyền Anh**

1. Xây pipeline từ snapshot doanh số/tiêu thụ, stockout, promotion và returns tại cutoff.
2. Train global forecaster cho intermittent demand/quantile; ghi loss, feature, config, seed, library, checkpoint và checksum.
3. So sánh tối thiểu seasonal-naive/Croston-SBA/lag-linear phù hợp protocol; dùng cùng split và dữ liệu được nhìn tại thời điểm dự báo.
4. Làm ít nhất hai ablation; đánh giá WAPE/MASE, pinball, interval coverage, ba rolling folds, slow/fast/new series và hard cases.
5. Đạt ngưỡng đã chốt ở G0; output 4/8/12 tuần, p10/p50/p90, censor flag; abstain khi thiếu căn cứ.

**AI-02 Anomaly, Hà**

1. Tạo chuỗi nhập/xuất/điều chỉnh theo SKU-kho-ngày; nhãn là bất thường được kiểm kho xác minh, không phải danh tính người thao tác.
2. Train temporal reconstruction/density hoặc supervised model; threshold chỉ chọn trên validation.
3. So sánh rolling z-score/MAD và Isolation Forest hoặc baseline thứ hai được protocol duyệt.
4. Làm ít nhất hai ablation; đánh giá event recall/precision, false alerts theo chuỗi/mùa vụ và các hard cases.
5. Output score/time-window/source/confidence; abstain khi thiếu dữ kiện; chỉ mở danh sách cần người kiểm tra.

**G2 đạt khi:** train/eval/inference chạy tái lập; checkpoint thật có tham số học; baseline, hai ablation, metric/CI/slices, ít nhất 20 lỗi phân tích/task và test độc lập được giữ kín. Không nghiệm thu bằng prompt, screenshot hay output ghi cứng.

### Bước 7 — G3: Tích hợp AI và toàn bộ nghiệp vụ

1. Tạo API/UI/job/registry cho request; lưu `input_snapshot/hash`, requester, permission, cutoff, source/schema/model/checkpoint version, output và thời điểm.
2. Vòng đời job: `requested → queued → running → proposed/abstained/failed → accepted/rejected/expired`.
3. Kiểm tra ACL lúc tạo job, lúc chạy và trước khi trả/áp kết quả; nguồn/version/quyền đổi thì expire.
4. Chấp nhận đề xuất phải kiểm tra lại quyền/version/validator và có người dùng xác nhận; không để model tự sửa tồn, tự tạo PO hoặc kết luận gian lận.
5. Xử lý timeout/model down/OOM/worker restart/retry với failed state và idempotency; luồng kho gốc vẫn hoạt động.
6. Hoàn thành ít nhất 30 ca tích hợp/task và test mọi AC của MF-01..07; chạy xuyên Purchase → nhận kho và Sales → giữ/xuất kho.
7. Kiểm thử logs/network allowlist/deny-egress và runtime không gọi API bên thứ ba; không dùng `OLLAMA_NO_CLOUD` đơn độc làm bằng chứng.

**G3 đạt khi:** migration/API/UI/queue/model registry, ACL/version/idempotency, 30 tests/task, ca lỗi model và vận hành đều có kết quả lưu lại.

### Bước 8 — G4: Nghiệm thu, release và bàn giao

1. Chạy demo đủ 7 flow từ nguồn đến kết quả, gồm ca đúng, lỗi, retry và quyền không hợp lệ.
2. Tái lập test từ checkout sạch; review migration cả cài mới/nâng cấp; kiểm tra backup/restore và rollback.
3. Leader kiểm tra PR, dependency, quyền, queue/worker, dữ liệu riêng/secrets, kết quả test và runbook.
4. Leader triển khai theo thứ tự: backup/khôi phục thử → chốt diff/version → build → migration đã review → đồng bộ app/worker/scheduler → clear cache/restart worker → smoke test theo quyền → ghi nhận release.
5. Bàn giao test matrix, test report, API contract, model card cho hai task, experiment protocol/artifact manifest, hướng dẫn chạy, giới hạn đã biết và phương án rollback.

**G4 đạt khi:** demo end-to-end 7 flow, tái lập được, có rollback và bằng chứng chạy nội bộ/local-only theo yêu cầu AI; Leader là người tích hợp repo gốc.

## 6. Phân công theo đầu việc và thứ tự phụ thuộc

| Mã | Owner | Phụ thuộc | Test/chứng cứ tối thiểu |
| --- | --- | --- | --- |
| G0 + backlog + CUSTOMIZATION | Leader | Không | Xác nhận phạm vi/policy/data/metric và danh sách AC |
| Schema/stock movement | Tú Huyền + Leader review | G0 | Migration, unique/idempotency, audit, balance reconciliation |
| MF-01 receipt | Tú Huyền | Schema/source Purchase | Duplicate receipt, duplicate serial, excess receipt |
| MF-02 reservation/dispatch | Huyền Anh | Schema + balance từ MF-01 | Hai đơn tranh 5 món cuối; partial; duplicate dispatch |
| MF-03 transfer | Hà | Schema + permission hai kho | In-transit; receive short; cancel-after-ship reconciliation |
| MF-04 count/adjustment | Leader | Stock movement + snapshot | Movement sau snapshot; recount; approve/deny |
| MF-05 lot/serial/returns | Hà | MF-01/02/03 | Trace receipt→shipment→return; quarantine not available |
| AI dataset/manifests | Tú Huyền; AI owners phối hợp | G0 + có quyền data | Manifest, labels, splits, hashes, leakage audit |
| AI-01 | Huyền Anh; Leader review | G1 | Checkpoint, baselines, ablations, report, 30 integration tests |
| AI-02 | Hà; Leader review | G1 | Checkpoint, baselines, ablations, report, 30 integration tests |
| G3/G4, release | Leader; cả nhóm sửa lỗi | MF + AI gates | E2E matrix, clean-checkout run, rollback, demo/runbook |

## 7. Kiểm thử nghiệm thu chi tiết

### Nghiệp vụ

- Receipt cùng idempotency key gửi hai lần: chỉ một movement; serial trùng bị chặn.
- Reservation tranh chấp: hai đơn cùng yêu cầu 5 sản phẩm cuối không thể được giữ tổng 10.
- Dispatch gửi lại: không trừ tồn lần hai; thiếu hàng chỉ xuất phần được policy cho phép.
- Transfer: sau khi nguồn xuất mà đích chưa nhận, lượng ở trạng thái in-transit; không khả dụng ở cả hai kho.
- Count: nếu có movement sau snapshot phải xử lý cutoff; điều chỉnh chỉ sau quyền duyệt; balance không sửa trực tiếp.
- Return: trace được nguồn; hàng cách ly/hết hạn không cấp cho đơn bán.
- ACL: user không có quyền không thể xem ID khác qua URL, polling, export hoặc job; disable module chặn request mới.
- Rebuild: tổng balance theo SKU-kho-lot khớp tổng movements; khác biệt phải có công cụ đối soát.

### AI

- Mỗi task tối thiểu 30 integration cases; ít nhất 20 lỗi model/task được phân tích.
- Có ca thiếu data, OOD/cold-start, mâu thuẫn, abstain, ACL deny, stale source/version, duplicate retry, model timeout/down và user reject.
- Test job đồng thời 1/5; restart worker; OOM có kiểm soát; rollback checkpoint.
- Forecast: SKU mới, tuần zero-sales, stockout kéo dài, return spike, UoM change; ít nhất một tổ hợp hai khó.
- Anomaly: adjustment hợp lệ, mùa cao điểm, transfer hai đầu, missing data, negative quantity do sync; ít nhất một tổ hợp hai khó.
- Không dùng test cuối để chọn threshold/checkpoint; báo cáo CI/slices và số mẫu mỗi slice.

## 8. Bàn giao file/artifact của nhóm

- `Modules/Inventory/CUSTOMIZATION.md`: phạm vi, FR/MF/AC, nguồn, route/API, quyền, schema, migration, queue, test, deploy/rollback.
- `experiment_protocol.md`: câu hỏi, target, cutoff, split hashes, metrics, baseline, ablation, hardware, seeds, threshold và reviewer.
- Dataset manifest/labeling guide/split IDs/checksums; không commit dữ liệu riêng hoặc trọng số lớn vào Git.
- Train/evaluate/inference scripts, model cards, checkpoint/artifact checksums và hướng dẫn tái lập.
- API contract, test matrix, test report, error analysis, runbook Docker, release note và known limitations.

## 9. Cách chạy dự án hiện tại để phát triển

Trong PowerShell tại thư mục dự án:

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
docker compose --profile mysql up -d --build
docker compose --profile mysql exec app php artisan key:generate
docker compose --profile mysql up -d --no-build --force-recreate app worker
docker compose --profile mysql exec app php artisan config:clear
docker compose --profile mysql exec app php artisan migrate --seed
docker compose --profile mysql exec app php artisan erp:make-super-admin admin@example.com
```

Sau đó mở `http://localhost:8080`. Tạo email quản trị thử riêng cho môi trường phát triển. Không chạy các lệnh reset database trên môi trường dùng chung.

Kiểm thử đang có của `tests/Training/verify.php` và `tests/Training/live.php` kiểm tra runtime mẫu/đào tạo; **không thay** test suite cho 5 nghiệp vụ Inventory thật hoặc 30 ca cho mỗi AI.

## 10. Cách làm Git/PR cho nhóm

1. Mỗi thành viên làm trên fork riêng, `origin` là fork; `upstream` là repo gốc.
2. Tạo feature branch theo việc, ví dụ `feat/inventory-whs-mf-01`.
3. Trước commit xem `git diff`; chỉ stage file thuộc phần việc; chạy test được giao.
4. Mở PR về `main`; ghi mã WHS, nguồn, thay đổi schema/migration, kết quả test và cách rollback.
5. Leader review quyền, dữ liệu, migration, retry, queue, ảnh hưởng module khác; yêu cầu sửa trong fork nếu cần.
6. Chỉ Leader merge/tích hợp lên repo gốc; ghi release version và kết quả smoke test.

## 11. Những gì hiện đã có và chưa có trong repo

| Hạng mục | Tình trạng theo source/report hiện có |
| --- | --- |
| Tên đề tài Inventory/WHS và yêu cầu 5 nghiệp vụ + 2 AI | Đã có trong tài liệu và Leader xác nhận là yêu cầu giáo viên; cần chép policy vào hồ sơ custom |
| Module metadata và route `/modules/inventory` | Đã có |
| Trang ví dụ `/modules/inventory/examples` | Đã có; bản nháp/revision/ACL/audit/queue thuộc vùng `training_*` |
| Workflow mẫu kiểm tra `on_hand - reserved` trước đề nghị giữ | Đã có; chỉ đánh giá snapshot, không giữ hàng thật, không stock ledger, không giải quyết concurrent oversell |
| Fixture và test runtime training | Đã có báo cáo ngày 15/12/2026; MySQL được kiểm tra cho phạm vi mẫu |
| Nghiệp vụ production MF-01..MF-05 | Chưa có bằng chứng hoàn thành |
| Dataset/train/eval/checkpoint AI-01/AI-02 | Chưa triển khai; contract hiện ghi `not_implemented` |
| G0/CUSTOMIZATION và đánh giá khả thi dữ liệu AI | Hồ sơ G0 ban đầu đã tạo, chờ review; đánh giá dữ liệu/quyền AI chưa hoàn tất |
| E2E đủ 7 flow, G3/G4 và production deploy Inventory | Chưa có bằng chứng trong báo cáo hiện có |

**Trạng thái báo cáo trung thực hiện nay:** đã có yêu cầu, khung module, prototype đào tạo, backlog và hồ sơ G0 ban đầu; chưa hoàn thành phân hệ Inventory production. Giang cần chốt deadline/Issue ID, nhờ Tú Huyền review `CUSTOMIZATION.md`, xin xác nhận các policy G0 còn mở và cùng Tú Huyền chốt schema/API. Sau khi schema/API được duyệt, Giang giao Tú Huyền bắt đầu MF-01. Đánh giá dữ liệu/quyền AI vẫn phải hoàn tất trước G1.

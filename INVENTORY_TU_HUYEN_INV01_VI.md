# Phiếu giao việc INV-01 — Tú Huyền (Thành viên 2)

## Thông tin task

| Trường | Nội dung |
| --- | --- |
| Mã task | INV-01 |
| Người thực hiện | Tú Huyền |
| Reviewer/Leader | Giang |
| Trạng thái | Todo |
| Deadline | Chưa chốt — Giang và Tú Huyền thống nhất |
| Loại việc | Đọc yêu cầu, kiểm tra hiện trạng, đề xuất thiết kế; chưa code production |
| Yêu cầu cần truy vết | WHS-FR-01, WHS-MF-01, WHS-RQ-CORE-01, WHS-AC-01 |

## Mục tiêu

Đọc đúng yêu cầu của giáo viên, kiểm tra Inventory hiện có trong repo nhóm, rồi đề xuất thiết kế cho schema/API dùng chung và luồng nhận hàng MF-01. Giang duyệt thiết kế và các policy G0 trước khi Tú Huyền bắt đầu migration hoặc code nghiệp vụ.

## Vì sao chưa code ngay?

Trong repo nhóm, Inventory hiện có trang ví dụ và workflow kiểm tra snapshot `on_hand - reserved`. Mẫu không ghi nhận receipt hoặc stock movement thật, không giải quyết tranh chấp tồn production; `Examples/ai_contract.json` cũng ghi hai AI là `not_implemented`. Chưa có bằng chứng về stock ledger, migrations nghiệp vụ hoặc model AI production.

Do đó task này là **thiết kế và chuẩn bị bằng chứng**, không đổi tên hay mở rộng bảng `training_*` thành nghiệp vụ production.

## Quy trình thực hiện

### 1. Đọc hướng dẫn giáo viên trước

Đọc các tài liệu sau:

- `CUSTOMIZATION_GUIDE.md`
- File kiến trúc ERP.Core được liên kết trong `CUSTOMIZATION_GUIDE.md`
- `REQUIREMENTS.md` ở thư mục gốc
- `Modules/Inventory/REQUIREMENTS.md`
- `AI_REQUIREMENTS_STANDARD.md`
- `REFERENCE_SOURCES.md`

Đọc kỹ các phần/mã liên quan tới WHS-FR-01, WHS-MF-01, WHS-RQ-CORE-01, WHS-AC-01, phân quyền, transaction, version và idempotency.

**Nguyên tắc:** truy vết mỗi đề xuất về mã yêu cầu và nguồn. Nguồn tham khảo Odoo chỉ chứng minh hành vi được nêu trong tài liệu; không tự suy diễn policy doanh nghiệp.

### 2. Kiểm tra hiện trạng trong module

Đọc và ghi nhận ngắn trong PR:

- `Modules/Inventory/Routes/web.php`
- `Modules/Inventory/Config/config.php`
- `Modules/Inventory/Examples/README.md`
- `Modules/Inventory/Examples/Workflow.php`
- `Modules/Inventory/Examples/fixtures.json`
- `Modules/Inventory/Examples/ai_contract.json`

Ghi rõ:

- Route hiện đi tới trang `examples` và có kiểm tra đăng nhập/quyền.
- `Workflow.php` là workflow mẫu tính snapshot, không cập nhật tồn kho thật.
- Fixture là dữ liệu kiểm thử mẫu, không phải dataset huấn luyện.
- AI contract là mô tả task; `not_implemented` không phải bằng chứng đã có model.
- Những phần production nào chưa có bằng chứng trong module.

### 3. Review hồ sơ custom

Mở `Modules/Inventory/CUSTOMIZATION.md` và:

- Kiểm tra policy đã ghi có khớp yêu cầu giáo viên không.
- Đánh dấu phần thiếu mã WHS-FR/MF/AC, thiếu nguồn hoặc diễn đạt dễ bị hiểu thành policy đã chốt.
- Không xóa hoặc tự thay đổi policy giáo viên.
- Gửi nhận xét/chỗ cần sửa cho Giang; các quyết định cuối cùng do Giang ghi nhận sau khi xác nhận với chủ nghiệp vụ/giáo viên.

### 4. Đề xuất schema và luồng MF-01

Ghi đề xuất vào `Modules/Inventory/CUSTOMIZATION.md`. Đây là **bản đề xuất để review**, chưa phải schema được duyệt.

#### 4.1. Field mapping từ chứng từ nguồn

Liệt kê trường đề xuất và nguồn của trường đó, tối thiểu xem xét:

- Mã chứng từ nguồn, dòng chứng từ và version/event/request ID.
- SKU/sản phẩm và số lượng dự kiến, thực nhận, chấp nhận, từ chối.
- Đơn vị tính.
- Kho và vị trí nhận.
- Lot/serial/hạn dùng nếu nghiệp vụ hoặc cấu hình yêu cầu.
- Người thực hiện, thời điểm, trạng thái và lý do chênh lệch.
- Business/idempotency key để chống xác nhận receipt trùng.

Không khẳng định trường hoặc quan hệ là bắt buộc nếu yêu cầu/nguồn chưa chứng minh; ghi rõ mục nào cần G0 xác nhận.

#### 4.2. ERD, trạng thái và stock movement

Đề xuất, chưa chốt tên bảng:

- Chứng từ nhận và dòng nhận liên kết với chứng từ nguồn.
- Movement chỉ sinh theo lượng được chấp nhận và có thể truy ngược về source.
- Lot/serial chỉ gắn khi áp dụng; phạm vi uniqueness được để mở cho đến khi Giang xác nhận.
- Số dư không được chỉnh trực tiếp; balance phải đối soát được từ movement.
- Trạng thái receipt theo yêu cầu giáo viên; hủy chỉ trong trạng thái được phép và phải giữ lý do/liên kết bản gốc.
- Transaction, unique/idempotency key, locking/atomic update và version check để request trùng hoặc đồng thời không làm lệch tồn.

#### 4.3. API/event contract và quyền

Ghi đề xuất cho request từ Purchase/source receipt:

- Thông tin source ID, request/event ID, version, dòng hàng và số lượng.
- Trạng thái/response thành công, bị từ chối, conflict hoặc cần đối soát.
- Chống xử lý trùng ở phía nhận.
- Quyền được kiểm tra trên server và theo kho/bản ghi; không tin kho hoặc số lượng do client tự khai nếu không được kiểm chứng.
- Nếu module nguồn chưa có contract, ghi `Pending source contract`; không tạo mock rồi báo đã tích hợp end-to-end.

### 5. Lập test matrix trước khi code

Ghi input, kết quả mong đợi, mã yêu cầu và cách kiểm tra cho các ca:

| Ca | Kết quả mong đợi |
| --- | --- |
| Receipt hợp lệ | Chỉ lượng được chấp nhận sinh movement; movement liên kết được với source. |
| Gửi lại cùng request/business key | Không tạo receipt hoặc movement lần hai; đạt WHS-AC-01. |
| Serial trùng | Bị chặn theo phạm vi đã được xác nhận. |
| Nhận thiếu | Lưu lượng thực nhận/được chấp nhận; không tự lấy lượng dự kiến làm lượng thực nhận. |
| Nhận thừa ngoài tolerance | Chờ policy/người duyệt đã xác nhận; không tự cho qua. |
| Người dùng không có quyền tại kho | Server từ chối, kể cả gọi URL trực tiếp. |
| Lỗi trong lúc xác nhận | Transaction không để trạng thái nửa chừng hoặc số dư không đối soát được. |

### 6. Báo các câu hỏi cần Giang xin xác nhận

Gửi Giang danh sách câu hỏi MF-01/schema còn mở:

- Serial phải duy nhất trong phạm vi nào?
- Đổi UoM, độ chính xác và làm tròn theo quy tắc nào?
- Nhận thừa bao nhiêu thì cần duyệt, ai có quyền duyệt?
- Có cho phép tồn âm không; nếu có, ai được duyệt?
- Quyền thực hiện nhận hàng được giới hạn theo kho/vị trí thế nào?

Tú Huyền không tự chọn câu trả lời. Giang xin xác nhận chính thức, ghi kết quả/người duyệt/ngày vào `CUSTOMIZATION.md`.

### 7. Làm việc và gửi PR theo Git

1. Fork repo nhóm `GiangNguyenTruong0223/Nhom7_LapTrinhWeb` vào tài khoản của Tú Huyền.
2. Clone fork cá nhân; `origin` là fork cá nhân, `upstream` là repo nhóm. Repo giáo viên chỉ để đọc.
3. Tạo branch tài liệu `docs/inventory-inv-01` từ `upstream/main`.
4. Kiểm tra `git remote -v`, `git config --get user.name` và `git config --get user.email`; dùng danh tính/tài khoản GitHub của Tú Huyền.
5. Chỉ sửa file thuộc task; trước commit kiểm tra `git diff` và stage đúng file.
6. Commit, push branch cá nhân rồi mở PR vào `main` của repo nhóm.
7. PR phải ghi mã WHS-FR-01/MF-01/RQ-CORE-01/AC-01, nguồn tham khảo, file thay đổi, test matrix/kết quả và policy còn pending.
8. Giang review/merge; Tú Huyền sửa phản hồi trên branch của mình. Không push thẳng repo nhóm; không ai commit thay Tú Huyền.

## Deliverables cần bàn giao

- PR trên branch cá nhân với thay đổi vào `Modules/Inventory/CUSTOMIZATION.md`.
- Ghi nhận hiện trạng module và giới hạn của ví dụ hiện có.
- Field mapping và đề xuất ERD/state flow/stock movement/API cho review.
- Test matrix WHS-MF-01/WHS-AC-01.
- Danh sách policy/câu hỏi G0 chưa được xác nhận.
- Trong PR ghi rõ đây là **thiết kế**, không phải production implementation; nếu chưa chạy test code thì ghi `N/A — design-only`, không báo test pass.

## Không thuộc task INV-01

- Không tạo migration hoặc model/service/controller production.
- Không cập nhật số dư trực tiếp hoặc biến workflow mẫu thành receipt thật.
- Không tự chốt tolerance, serial scope, UoM, tồn âm hoặc quyền duyệt.
- Không huấn luyện AI; phần dữ liệu AI thuộc bước G1 sau khi kiểm tra nguồn/quyền.

## Điều kiện hoàn thành

- Giang review/approve PR và các đề xuất schema/API.
- Mọi đề xuất truy vết được về yêu cầu và nguồn cụ thể.
- Policy chưa được xác nhận được giữ ở trạng thái pending và giao Giang xin quyết định.
- Không có migration/code production trong PR INV-01; việc đó chỉ bắt đầu ở INV-02 sau khi G0/schema được duyệt.

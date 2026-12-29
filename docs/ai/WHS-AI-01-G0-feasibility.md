# WHS-AI-01 — Gate G0 Feasibility Assessment (No Training)

- **Issue:** #8 (INV-03)
- **Branch:** `feat/inventory-whs-mf-02`
- **Status:** `PENDING_G0`
- **Scope:** Đánh giá khả thi dự báo nhu cầu (Demand Forecasting) ở mức Gate G0. **Không** huấn luyện mô hình, **không** dùng dữ liệu giả.

## 1. Dữ liệu & Phụ thuộc (PENDING)
- `PENDING_G0`: Xác nhận đủ lịch sử `whs_stock_movements` / `whs_stock_dispatches` (tối thiểu 90 ngày dữ liệu thật).
- `PENDING_G0`: Chốt ngưỡng sai số (MAE/MAPE) và tần suất cập nhật dự báo với Product Owner.

## 2. Guardrails (LOCKED)
- `LOCKED`: Không sinh dữ liệu tổng hợp (synthetic data) để train/báo cáo độ chính xác.
- `LOCKED`: Không tự động tạo đơn đặt hàng hay trừ kho từ output AI.
- `LOCKED`: Không mở rộng sang `WHS-AI-02` (anomaly detection) trong PR này
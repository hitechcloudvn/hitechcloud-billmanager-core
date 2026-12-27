# Nhật ký thay đổi

## [0.1.0] - 2026-12-27

### Thêm
- Lõi dùng chung của các module xử lý HiTechCloud cho ISPsystem BILLmanager 6: giao thức dòng lệnh, XML features/lỗi, cầu nối BILLmanager (mgrctl + cơ sở dữ liệu), module dịch vụ (open, suspend, resume, close, prolong, setparam, sync_item, check_connection, tune_connection) và module registrar (open, transfer, prolong, update_ns, cancel_prolong, close, sync_item, get_contact_type), dựa trên `hitechcloud/reseller`.
- Bộ sinh tệp cho mười repo module, công cụ xem danh mục kèm markup.
- Mô phỏng giao thức (CSDL BILLmanager bằng SQLite, `mgrctl` giả, User API giả có trạng thái) và bộ kiểm thử dùng chung cho mọi repo module.

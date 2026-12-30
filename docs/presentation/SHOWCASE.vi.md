<p align="center"><img src="images/banner-vi.png" alt="HiTechCloud Reseller Core cho BILLmanager"></p>

# Showcase: HiTechCloud Reseller Core cho BILLmanager

[English](SHOWCASE.md) · **Tiếng Việt** · [Về README](../../README.vi.md)

Mã PHP dùng chung của mười module xử lý HiTechCloud cho BILLmanager 6.

Tải về: [PowerPoint](hitechcloud-billmanager-core-vi.pptx) · [PDF](hitechcloud-billmanager-core-vi.pdf)

## Một lớp giao thức cho mười module

| Trước đây | Với dự án này |
| --- | --- |
| Module nào cũng phải viết lại giao thức BILLmanager | Runner xử lý lệnh, XML và lỗi cho tất cả |
| Thao tác hỏng không để lại dấu vết cho bộ phận tính cước | Lỗi được ghi vào thao tác rồi chuyển thành task |
| Muốn thử phải có riêng một máy chủ BILLmanager | Bộ mô phỏng chạy chính các tệp thực thi trong CI |

## Lõi cung cấp những gì

<img src="images/features-vi.png" alt="Giao thức lệnh; Cầu nối BILLmanager; Tra biểu giá; Công cụ danh mục; Sinh module; Mô phỏng giao thức">

## Khi BILLmanager chạy một lệnh

<img src="images/flow-vi.png" alt="Khởi chạy → Đọc dữ liệu → Gọi API → Kết thúc">

## Trong repo có gì

| Thành phần | Nhiệm vụ |
| --- | --- |
| src/Runner.php, src/Xml/ | Điểm vào dòng lệnh, XML features và XML lỗi |
| src/Billing/ | Đọc CSDL và gọi mgrctl |
| src/Module/ | ServiceModule và RegistrarModule |
| src/ProductResolver.php | Từ biểu giá đến sản phẩm HiTechCloud |
| bin/ | Công cụ danh mục và bộ sinh module |
| testing/ + src/Testing/ | BILLmanager mô phỏng và bộ test dùng chung |

## Làm việc với lõi

1. Clone repo rồi chạy composer update
2. Chạy PHPUnit: test đơn vị và mô phỏng giao thức
3. Liệt kê một nhóm sản phẩm bằng công cụ danh mục

```bash
git clone \
  https://github.com/hitechcloudvn/hitechcloud-billmanager-core
cd hitechcloud-billmanager-core
composer update
vendor/bin/phpunit

# products, cycles and marked-up prices of a group
export HITECHCLOUD_TOKEN=hbuat_...
bin/hitechcloud-billmanager-catalog cloudserver \
  --markup=1.2 --rounding=1000
```

## Tình trạng và giới hạn

- **Chưa chạy trên BILLmanager thật.** Làm theo tài liệu ISPsystem, kiểm bằng mô phỏng và đã chạy trên OTE
- **User API không có.** Tạm ngưng ngoài nhóm máy chủ, đổi addon, rút yêu cầu huỷ, xoá tên miền
- **Chưa làm.** Nhập và đồng bộ biểu giá, thống kê, đổi mật khẩu, nhập tên miền, whois
- **Yêu cầu.** BILLmanager 6 trên AlmaLinux 9 hoặc Ubuntu 24.04, php-cli 8.1+

## Xem trước bài giới thiệu

[<img src="images/deck-vi.png" alt="Xem trước bài giới thiệu">](hitechcloud-billmanager-core-vi.pdf)

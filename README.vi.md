<p align="center"><img src="docs/presentation/images/banner-vi.png" alt="HiTechCloud Reseller Core cho BILLmanager: Mã PHP dùng chung của mười module xử lý HiTechCloud cho BILLmanager 6"></p>

# HiTechCloud Reseller Core cho BILLmanager

[English](README.md) · **Tiếng Việt**

Lõi của các module xử lý HiTechCloud cho [ISPsystem BILLmanager 6](https://www.ispsystem.com/billmanager). Một đầu nói giao thức dòng lệnh của BILLmanager, đầu kia gọi User API công khai của [my.hitechcloud.vn](https://my.hitechcloud.vn), qua [hitechcloud-reseller-php](https://github.com/hitechcloudvn/hitechcloud-reseller-php) và SDK chính thức [hitechcloud-sdk](https://github.com/hitechcloudvn/hitechcloud-sdk). Nhà cung cấp hosting không cần cài riêng: zip của từng module đã kèm sẵn.

**Showcase**: [tính năng, luồng xử lý, thành phần](docs/presentation/SHOWCASE.vi.md) · **Bài giới thiệu**: [PowerPoint](docs/presentation/hitechcloud-billmanager-core-vi.pptx), [PDF](docs/presentation/hitechcloud-billmanager-core-vi.pdf)

<p align="center"><img src="docs/presentation/images/features-vi.png" alt="Lõi cung cấp những gì: Giao thức lệnh; Cầu nối BILLmanager; Tra biểu giá; Công cụ danh mục; Sinh module; Mô phỏng giao thức"></p>

## Cách hoạt động

<p align="center"><img src="docs/presentation/images/flow-vi.png" alt="Khởi chạy → Đọc dữ liệu → Gọi API → Kết thúc"></p>

## Module theo nhóm dịch vụ

| Nhóm | Repo | Module BILLmanager | Loại sản phẩm nhận |
|---|---|---|---|
| Cloud Server | [hitechcloud-billmanager-cloudserver](https://github.com/hitechcloudvn/hitechcloud-billmanager-cloudserver) | `pmhitechcloudcloudserver` | `hitechcloudcloudserver`, `vds` |
| Cloud GPU | [hitechcloud-billmanager-gpu](https://github.com/hitechcloudvn/hitechcloud-billmanager-gpu) | `pmhitechcloudgpu` | `hitechcloudgpu`, `vds` |
| Máy chủ riêng & Colocation | [hitechcloud-billmanager-dedicated](https://github.com/hitechcloudvn/hitechcloud-billmanager-dedicated) | `pmhitechclouddedicated` | `hitechclouddedicated`, `dedic`, `colocation` |
| Lưu trữ & Sao lưu | [hitechcloud-billmanager-storage](https://github.com/hitechcloudvn/hitechcloud-billmanager-storage) | `pmhitechcloudstorage` | `hitechcloudstorage`, `storage`, `backupservice` |
| Hosting & Email | [hitechcloud-billmanager-hostingemail](https://github.com/hitechcloudvn/hitechcloud-billmanager-hostingemail) | `pmhitechcloudhostingemail` | `hitechcloudhostingemail`, `vhost` |
| Chứng chỉ SSL | [hitechcloud-billmanager-ssl](https://github.com/hitechcloudvn/hitechcloud-billmanager-ssl) | `pmhitechcloudssl` | `hitechcloudssl` |
| DNS Hosting | [hitechcloud-billmanager-dns](https://github.com/hitechcloudvn/hitechcloud-billmanager-dns) | `pmhitechclouddns` | `hitechclouddns`, `dnshost` |
| Bản quyền phần mềm | [hitechcloud-billmanager-licenses](https://github.com/hitechcloudvn/hitechcloud-billmanager-licenses) | `pmhitechcloudlicenses` | `hitechcloudlicenses` |
| Dịch vụ quản lý & Mạng | [hitechcloud-billmanager-services](https://github.com/hitechcloudvn/hitechcloud-billmanager-services) | `pmhitechcloudservices` | `hitechcloudservices` |
| Tên miền (registrar) | [hitechcloud-billmanager-domains](https://github.com/hitechcloudvn/hitechcloud-billmanager-domains) | `pmhitechclouddomains` | `domain` |

## Giao thức chạy module
BILLmanager 6 chạy module xử lý như một chương trình riêng: `/usr/local/mgr5/processing/pmXXX --command <lệnh> --item <mã dịch vụ> --runningoperation <mã>`, mô tả bằng tệp `/usr/local/mgr5/etc/xml/billmgr_mod_pmXXX.xml` ([ISPsystem: module xử lý tự viết](https://www.ispsystem.com/docs/b6c/developer-section/integration-and-extension-of-billmanager/modules/creating-modules/how-to-add-a-custom-processing-module), [module registrar](https://www.ispsystem.com/docs/b6c/developer-section/integration-and-extension-of-billmanager/modules/creating-modules/how-to-add-a-domain-registrar-module)). Mỗi module HiTechCloud là một chương trình như vậy, viết bằng PHP giống ví dụ registrar PHP của chính ISPsystem:

1. đọc dịch vụ, biểu giá và cấu hình module: CSDL BILLmanager (`item`, `itemparam`, `pricelist`, `pricelistparam`, `itemtype`, `service_profile*`) bằng thông tin kết nối lấy từ `mgrctl paramlist`, cấu hình lấy qua `mgrctl processing.edit` (BILLmanager trả tham số mã hoá ở dạng đã giải mã);
2. gọi HiTechCloud User API qua [`hitechcloud/reseller`](https://github.com/hitechcloudvn/hitechcloud-reseller-php) và SDK chính thức [`hitechcloud/sdk`](https://github.com/hitechcloudvn/hitechcloud-sdk) (không viết client thứ hai);
3. kết thúc bằng hàm BILLmanager đúng tài liệu (`<itemtype>.open`, `domain.open`, `service.postsuspend`, `service.postresume`, `service.postclose`, `service.postprolong`, `service.postsetparam`, `service.changepricelist.rollback`, `service.saveparam`, `service.setexpiredate`, `service.setstatus`) qua `mgrctl`.

Khi lỗi, module in XML lỗi của BILLmanager đúng một lần, ghi lỗi vào thao tác đang chạy (`runningoperation.edit`) để BILLmanager tự chạy lại; với lỗi cấu hình (hoặc sau 10 lần) thì chuyển thao tác sang chế độ thủ công và tạo việc cho bộ phận phụ trách module (`runningoperation.setmanual`, `task.gettype`, `task.edit`).

## Ánh xạ lệnh (module dịch vụ)

| Lệnh BILLmanager | HiTechCloud User API | Hoàn tất |
|---|---|---|
| `features` | không (mô tả module: loại sản phẩm, cấu hình, tính năng) | stdout |
| `check_connection` | `GET /details` bằng giá trị vừa nhập trong form | `<doc><ok/></doc>` hoặc lỗi |
| `tune_connection` | không (điền danh sách chọn của form cấu hình) | form đã sửa |
| `open` | `POST /order/{product}` (chu kỳ theo kỳ đặt mua, hostname, tuỳ chọn cấu hình) rồi `POST /invoice/{id}/credit`. Mã dịch vụ gốc lưu ở `hitechcloud_service_id`; chạy lại không đặt mua lần hai, chỉ thanh toán hoá đơn đang mở | `<itemtype>.open` |
| `prolong` | `POST /service/{id}/renew` + trả bằng số dư; mỗi ngày hết hạn chỉ gửi một lần (chạy lại không gia hạn hai lần) | `service.postprolong` |
| `suspend` / `resume` | Cloud Server, GPU: tạm ngưng/mở lại mọi VM. Máy chủ riêng: tắt/bật nguồn. Nhóm khác: **User API không có tạm ngưng** → báo lỗi + tạo việc, hoặc (cấu hình *Tạm ngưng = chỉ trong BILLmanager*) chỉ đổi trạng thái trong BILLmanager, dịch vụ gốc vẫn chạy và vẫn tính tiền | `service.postsuspend` / `service.postresume` |
| `setparam` | đổi biểu giá → `POST /service/{id}/upgrade` sang sản phẩm của biểu giá mới (+ trả bằng số dư). Bị từ chối → `service.changepricelist.rollback`. Thay đổi add-on **không** được chuyển lên HiTechCloud | `service.postsetparam` |
| `close` | `POST /service/{id}/cancel` cuối kỳ đã trả (mặc định) hoặc ngay; dịch vụ đã huỷ/chấm dứt thì không gửi gì | `service.postclose` |
| `sync_item` | `GET /service/{id}`: trạng thái và hạn thanh toán kế tiếp lưu vào `hitechcloud_status`, `hitechcloud_next_due` (không ghi đè ngày hết hạn trong BILLmanager, là thứ khách của bạn trả tiền) | `service.saveparam` |

Module registrar: xem [hitechcloud-billmanager-domains](https://github.com/hitechcloudvn/hitechcloud-billmanager-domains).

## Biểu giá → sản phẩm HiTechCloud

Với mỗi biểu giá (tariff) BILLmanager, module tìm mã sản phẩm HiTechCloud theo thứ tự:

1. tham số biểu giá `hitechcloud_product_id` và `hitechcloud_config` (JSON tuỳ chọn cấu hình), từ form biểu giá `pricelist.pmhitechcloud<nhóm>` khai báo trong XML của module;
2. cấu hình module **Product map**: mỗi dòng một biểu giá, `<mã biểu giá>=<mã sản phẩm> [JSON tuỳ chọn]`, ví dụ `12=3028 {"3656":{"21223":1}}`;
3. *tên nội bộ* (internal name) của biểu giá nếu là số.

Kỳ đặt mua quyết định chu kỳ HiTechCloud (1, 3, 6, 12, 24, 36, 48, 60 tháng). Dùng công cụ danh mục để xem sản phẩm, chu kỳ và giá đã cộng markup:

```bash
HITECHCLOUD_TOKEN=hbuat_... lib/hitechcloud-billmanager-cloudserver/vendor/bin/hitechcloud-billmanager-catalog cloudserver --markup=1.2 --rounding=1000
```

## Yêu cầu

BILLmanager 6 trên AlmaLinux 9 hoặc Ubuntu 24.04, `php-cli` 8.1 trở lên có `pdo_mysql`, `simplexml`, `dom`, `curl`, `mbstring` và cho phép `proc_open` (module gọi `mgrctl`). Tài khoản my.hitechcloud.vn có token cá nhân (`hbuat_…`, nên dùng: mỗi lần BILLmanager gọi là một tiến trình mới, token tránh đăng nhập mật khẩu mỗi lần) và đủ số dư.

## Giới hạn

1. **Chưa chạy trên BILLmanager thật.** BILLmanager là phần mềm thương mại, bản dùng thử phải cài trên máy chủ riêng (không hỗ trợ Docker) và hiện không có máy để cài. Module làm theo tài liệu và ví dụ PHP của ISPsystem; được kiểm bằng mô phỏng giao thức (bên dưới) và trên sandbox OTE của HiTechCloud. Hãy thử trên BILLmanager của bạn với môi trường OTE trước và báo lỗi nếu có.
2. Form biểu giá `pricelist.pmhitechcloud<nhóm>` làm theo ví dụ Nextcloud của ISPsystem; nếu BILLmanager của bạn không hiện form này, dùng cấu hình *Product map*.
3. Loại sản phẩm chuẩn (`vds`, `dedic`, `vhost`…) có thể đòi trường riêng khi mở dịch vụ. Nên dùng loại tự tạo `hitechcloud<nhóm>` (tạo ở *Products → Product types*, tên nội bộ đúng như bảng), không có trường bắt buộc nào.
4. Tạm ngưng, thay đổi add-on, rút yêu cầu huỷ và xoá tên miền không có trong User API; module báo lỗi rõ ràng (hoặc dùng cấu hình "chỉ trong BILLmanager" một cách tường minh), không giả thành công.
5. Dịch vụ gốc tính tiền vào tài khoản HiTechCloud của bạn từ lúc tạo, không phụ thuộc khách của bạn.
6. Chưa làm: `import_pricelist`/`sync_pricelist` (biểu giá tạo tay theo công cụ danh mục), `stat`, `changepassword`, `transition_controlpanel`, `import` và `whois` tên miền.

## Kiểm thử

`vendor/bin/phpunit` chạy kiểm thử đơn vị và **mô phỏng giao thức**: chương trình module sinh ra được chạy đúng như BILLmanager chạy, với CSDL SQLite có các cột của BILLmanager, `mgrctl` giả áp dụng đúng tác dụng đã mô tả của từng hàm hoàn tất, và User API giả có trạng thái (`testing/`). CI còn chạy câu SQL thật trên MySQL, PHPStan mức 6, PHP_CodeSniffer (PSR-12) và gitleaks. Các repo module dùng lại cùng bộ kiểm thử (`HiTechCloud\BillManager\Testing\ServiceModuleTestCase`, `RegistrarModuleTestCase`).

OTE (27/12/2026, khách sandbox, mọi yêu cầu khoá vào `ote.hitechcloud.vn`): chương trình module của mọi nhóm đã chạy qua BILLmanager mô phỏng với OTE API thật; kết quả ghi trong README từng module.

## Giấy phép

MIT

## Tài liệu dự án

[Giấy phép](LICENSE) · [Chính sách bảo mật](SECURITY.md) · [Đóng góp](CONTRIBUTING.md) · [Quy tắc ứng xử](CODE_OF_CONDUCT.md) · [Hỗ trợ](SUPPORT.md) · [Nhật ký thay đổi](CHANGELOG.vi.md)

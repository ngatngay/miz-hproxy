# Miz HProxy

## Quy định chung

- Chỉ hỗ trợ Ubuntu 24.04 LTS và 26.04 LTS; không bổ sung fallback, alias hoặc migration cho phiên bản cũ.
- PHP >= 8.3; Ubuntu 24.04 dùng PHP 8.3, Ubuntu 26.04 dùng PHP 8.5. HAProxy 3.2, Apache2 và SQLite.
- Thư mục dự án là `/miz-hproxy`, dữ liệu tại `/miz-hproxy/data`, database tại `/miz-hproxy/data/data.db`.
- Installer, panel PHP-FPM và service chạy bằng root. Giữ user/group `miz-hproxy` cho thư mục dự án và `www-data` cho Apache.
- Chỉ sửa những gì người dùng yêu cầu. Không refactor lan rộng, không thêm dependency không cần thiết.
- Khi được yêu cầu lập plan, chỉ lập plan, chưa sửa code.
- Không tự động sửa README.md, commit, push, tạo PR hoặc merge. Chỉ thực hiện khi người dùng yêu cầu rõ ràng.

## Quy ước mã nguồn

- PHP theo PSR-12; HTML, CSS, JavaScript và Bash thụt lề 4 spaces.
- Tên hàm, biến dùng snake_case; hằng số dùng UPPER_CASE.
- Ưu tiên hàm native, hạn chế hàm bọc không có giá trị nghiệp vụ.
- Không thêm kiểm tra, lớp hoặc abstraction thừa. Giữ code ngắn, rõ ràng, dễ bảo trì.
- Dùng `__DIR__` cho đường dẫn require tương đối. Escape dữ liệu HTML bằng hàm `e()` hiện có.
- Giữ các endpoint và cách tổ chức file hiện tại; chỉ tách hoặc gom file khi có yêu cầu.

## PHP và SQLite

- Quy ước cho code mới hoặc phần được sửa: không dùng `throw` hoặc `try ... catch`; dùng `try ... finally` khi thực sự cần dọn tài nguyên.
- Dùng `PDO::ERRMODE_SILENT` khi thiết lập kết nối SQLite. Kiểm tra giá trị trả về khi cần xử lý lỗi; không dựa vào exception.
- Dùng prepared statement cho dữ liệu động. Với dữ liệu lớn, dùng vòng lặp `while` và `fetch()` thay vì `fetchAll()`.
- Không thêm lock hoặc transaction nếu không cần thiết cho tính toàn vẹn dữ liệu.
- CLI và service dùng `echo` để in thông báo, không thêm `error_log()` hoặc `fwrite(STDERR, ...)`. Nếu không thể tiếp tục, in lỗi và `exit(1)`.
- Không tự ý chuyển schema, đổi cấu trúc dữ liệu hoặc sửa các phần code cũ nằm ngoài phạm vi yêu cầu.

## Chạy lệnh shell trong PHP

- Gọi trực tiếp `exec()`, không tạo hàm bọc chỉ để chạy lệnh.
- Dùng `$cmd` cho câu lệnh, `$cmd_out` cho kết quả và `$cmd_code` cho mã thoát.
- Đặt lại `$cmd_out = []` trước mỗi lần gọi.
- Dùng `escapeshellarg()` cho từng đối số động, gộp stderr vào stdout bằng `2>&1` khi cần.
- Kiểm tra mã thoát theo ngữ nghĩa của từng lệnh; không báo lỗi nhiều lần cho cùng một tác vụ.

## Panel và xác thực

- Dùng Apache Basic Auth với username cố định `admin`. Apache bảo vệ cả panel và `/file-manager/`; PHP chỉ kiểm tra `REMOTE_USER` để tránh truy cập khi chưa cấu hình Apache.
- Không thêm session, không xác thực hoặc lưu mật khẩu trong SQLite.
- Lệnh `miz-passwd` dùng `MIZ_PASSWD` hoặc nhập ẩn hai lần, tối thiểu 8 ký tự ASCII chữ/số. Dùng `htpasswd` mặc định, không lưu plaintext trong file.
- File mật khẩu duy nhất là `/miz-hproxy/data/.htpasswd`, quyền 640, owner/group `miz-hproxy:miz-hproxy`. Cài mới chỉ tạo mật khẩu khi file chưa tồn tại hoặc rỗng; tự sinh 12 ký tự nếu không có ENV.
- Giữ giao diện đơn giản, CSS thuần, kích thước và khoảng cách nhất quán. Không bổ sung thư viện UI nếu không được yêu cầu.
- Báo lỗi nghiệp vụ trực tiếp trên trang thay vì tự đặt HTTP status code; mã xác thực do Apache quản lý.

## Services và cấu hình

- Tên systemd: `miz-panel.service`, `miz-config.service`, `miz-certs.service`. Không sử dụng tiền tố service cũ.
- PHP-FPM pool `miz-panel`, socket `/run/php/php-fpm-0-miz-panel.sock`.
- Service PHP chạy qua CLI, dùng ENV `MIZ_HPROXY_SERVICE=true`. Giữ vòng lặp `while (true)`, sleep và cơ chế restart bằng systemd; không busy-loop.
- `panel/_service-config.php` xử lý cờ update, sinh cấu hình HAProxy/Apache và đồng bộ chứng chỉ. Không đổi luồng cờ update hoặc cơ chế reload nếu không được yêu cầu.
- `panel/_service-certs.php` hiện là placeholder; không giả định service gia hạn SSL đã hoàn thiện. Không tự triển khai khi chưa được yêu cầu.
- Dùng acme.sh hiện có; chỉ cập nhật file vendor khi được yêu cầu.
- Kiểm tra cấu hình Apache/HAProxy trước khi reload hoặc restart. Không thay đổi server thật khi kiểm thử.

## Kiểm thử

- Chạy `php -l` cho file PHP được sửa, `bash -n` cho Bash và `git diff --check`.
- Kiểm tra luồng thực tế có liên quan, tên service, các đường dẫn và tham chiếu sau khi đổi tên.
- Không chạy installer trên hệ thống đang sử dụng chỉ để kiểm thử. Dùng môi trường cô lập hoặc mock cho các thao tác root/systemd.
- Báo rõ những gì đã kiểm thử thành công và những gì chưa kiểm thử.

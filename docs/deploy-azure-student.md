# Hướng dẫn Deploy MENT WMS miễn phí 100% trên Azure for Students (Phương án A)

Kiến trúc này chạy **hoàn toàn trên Microsoft Azure** bằng gói **Azure for Students** ($100 credit / 12 tháng, **không cần thẻ tín dụng**). Không cần GitHub Student Developer Pack, không cần Cloudflare, không cần mua tên miền bên ngoài.

## 1. Tổng quan kiến trúc & chi phí thực tế

| Thành phần | Dịch vụ & Cấu hình | Chi phí dự kiến / tháng |
| --- | --- | --- |
| Máy chủ Web + Reverb | Azure Linux VM `Standard_B2ats_v2` (Ubuntu 24.04, 2 vCPU, 1 GB RAM + 2 GB Swap, 750 giờ miễn phí/tháng trong 12 tháng) | **$0.00** |
| Ổ đĩa hệ điều hành | Standard HDD 30 GB (chọn lúc tạo VM, **không** dùng Premium SSD) | **~$1.54** |
| Public IPv4 + Tên miền Azure | Standard Public IP + DNS miễn phí sẵn có `<ten-ban-dat>.southeastasia.cloudapp.azure.com` | **~$3.65** |
| Cơ sở dữ liệu | **Azure SQL Database Free Offer** (100.000 vCore-giây/tháng, 32 GB dữ liệu, Auto-pause 60 phút) | **$0.00** |
| Web Server & HTTPS tự động | **Caddy 2** (tự cấp & tự gia hạn HTTPS từ Let's Encrypt, tự động chuyển sang **ZeroSSL** nếu đuôi `cloudapp.azure.com` chạm giới hạn tuần) | **$0.00** |
| **Tổng cộng** | Trừ vào $100 credit sinh viên | **~$5.20/tháng (~$62/năm)** |

> **Kết quả:** Chạy 24/7 trọn vẹn **12 tháng miễn phí** và vẫn còn dư ~$38 trong gói credit sinh viên, hoàn toàn không cần nhập thẻ ngân hàng hay tạo tài khoản bên thứ ba nào ngoài Azure.

### Nguyên tắc giữ Azure SQL Database ở mức $0/tháng

Azure SQL Free Offer tặng **100.000 vCore-giây/tháng** (tương đương ~55 giờ chạy liên tục ở mức 0.5 vCore) và tính 0 vCore-giây khi ở trạng thái **Auto-pause**.

Để DB luôn ngủ khi không có người dùng truy cập:
- Dùng cấu hình mẫu [`deploy/azure/.env.azure-free.example`](../deploy/azure/.env.azure-free.example): `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=file`, `CACHE_STORE=file`.
- **Không** chạy `php artisan queue:work` (nếu chạy, worker sẽ query bảng `jobs` mỗi 3 giây làm DB không bao giờ ngủ và hết quota sau ~2 ngày).
- Chỉ chạy cron `php artisan notifications:prune` **1 lần/ngày lúc 02:00**, không chạy `schedule:run` mỗi phút.
- Khi DB đang ngủ, lần mở trang đầu tiên sau >60 phút rảnh sẽ mất **15 - 40 giây** để Azure SQL tự khởi động lại; các thao tác sau đó chạy bình thường.

---

## 2. Bước 1 - Tạo Azure SQL Database (Free Offer - $0/tháng)

Vào **Azure Portal** (https://portal.azure.com) -> tìm **SQL databases** -> bấm **Create**:

1. **Tab Basics:**
   - **Subscription:** `Azure for Students`
   - **Resource group:** Tạo mới, ví dụ `rg-ment-wms`
   - **Want to try Azure SQL Database for free?:** Bấm **Apply offer** (bắt buộc để hưởng gói $0/tháng).
   - **Database name:** `ment_wms`
   - **Server:** Bấm **Create new**:
     - **Server name:** đặt tên duy nhất, ví dụ `ment-wms-sql-2026` (tạo ra host `ment-wms-sql-2026.database.windows.net`).
     - **Location:** `Southeast Asia` (Singapore - ping thấp nhất từ Việt Nam).
     - **Authentication method:** `Use SQL authentication`
     - **Server admin login:** ví dụ `mentadmin`
     - **Password:** mật khẩu mạnh (>=12 ký tự, chữ hoa, chữ thường, số, ký tự đặc biệt như `!@`, **tránh ký tự `#`**).
   - **Compute + storage:** Kiểm tra đã chọn **Serverless**, **Max vCores: 1** (hoặc 2), **Auto-pause delay: 1 hour (60 minutes)**, và mục **Behavior when free limit reached** chọn **Auto-pause database until next month** (tuyệt đối không chọn "Continue using database for additional charges" để tránh trừ credit).
   - **Backup storage redundancy:** `Locally-redundant backup storage`.
2. **Tab Networking:**
   - **Connectivity method:** `Public endpoint`
   - **Allow Azure services and resources to access this server:** `No` (chỉ mở đúng 1 IP của VM ở Bước 4 cho an toàn).
   - **Add current client IP address:** `No` (chỉ bật tạm nếu bạn cần nối từ SSMS ở máy cá nhân).
3. Bấm **Review + create** -> **Create** (chờ ~3 phút).

---

## 3. Bước 2 - Tạo Azure VM Ubuntu 24.04 (`Standard_B2ats_v2` - miễn phí 750h/tháng)

Trên **Azure Portal** -> tìm **Virtual machines** -> **Create** -> **Azure virtual machine**:

1. **Tab Basics:**
   - **Subscription:** `Azure for Students`
   - **Resource group:** `rg-ment-wms` (dùng chung với DB)
   - **Virtual machine name:** `vm-ment-wms`
   - **Region:** `Southeast Asia` (cùng vùng với Azure SQL để độ trễ ~1-2 ms)
   - **Availability options:** `No infrastructure redundancy required`
   - **Security type:** `Standard` (hoặc `Trusted launch`)
   - **Image:** `Ubuntu Server 24.04 LTS - x64 Gen2`
   - **Size:** Bấm **See all sizes** -> tìm và chọn **`Standard_B2ats_v2`** (2 vCPU, 1 GiB RAM - miễn phí 750 giờ/tháng). Nếu vùng không có `B2ats_v2`, chọn **`Standard_B1s`** (1 vCPU, 1 GiB RAM, cũng miễn phí 750h/tháng).
   - **Authentication type:** `SSH public key`
   - **Username:** `azureuser`
   - **Key pair name:** `ment-wms-key` (sẽ tải file `ment-wms-key.pem` về máy).
   - **Public inbound ports:** `Allow selected ports` -> chọn đủ 3 cổng: **`SSH (22)`**, **`HTTP (80)`**, **`HTTPS (443)`** (cổng 80 dùng để Caddy tự xác thực chứng chỉ HTTPS và tự chuyển hướng sang 443).
2. **Tab Disks (RẤT QUAN TRỌNG để tránh tốn $10/tháng):**
   - **OS disk size:** `30 GiB` (hoặc mức nhỏ nhất mặc định)
   - **OS disk type:** Đổi từ *Premium SSD* sang **`Standard HDD (locally-redundant storage)`** (~$1.54/tháng).
   - Bật **Delete with VM** để sau này nếu xóa VM sẽ dọn luôn ổ đĩa.
3. **Tab Networking:**
   - Giữ mặc định **Public IP: (new)** (Standard SKU).
   - Bật **Delete public IP and NIC when VM is deleted**.
4. **Tab Management / Monitoring:**
   - Tắt **Boot diagnostics** (Disable) để khỏi tạo thêm Storage Account phát sinh phí nhỏ.
5. Bấm **Review + create** -> **Create** -> **Download private key and create resource** (lưu file `ment-wms-key.pem` cẩn thận).

---

## 4. Bước 3 - Bật tên miền miễn phí của Azure (`*.southeastasia.cloudapp.azure.com`)

1. Sau khi VM tạo xong (~2 phút), mở trang tổng quan (**Overview**) của `vm-ment-wms`.
2. Ghi lại **Public IP address** (ví dụ `20.xxx.xxx.xxx`).
3. Ngay bên cạnh dòng **DNS name**, bấm vào dòng chữ **`Not configured`**.
4. Ở ô **DNS name label**, nhập tên bạn muốn (chữ thường, số, dấu `-`, không trùng với người khác trong vùng), ví dụ `ment-wms-demo` -> Azure sẽ tạo ngay tên miền:
   ```
   ment-wms-demo.southeastasia.cloudapp.azure.com
   ```
5. Bấm **Save** (tên miền có hiệu lực gần như ngay lập tức sau 10 - 30 giây).

---

## 5. Bước 4 - Mở tường lửa Azure SQL chỉ cho đúng IP của VM

1. Vào **Azure Portal** -> mở **SQL server** `ment-wms-sql-2026` (biểu tượng SQL server, không phải database).
2. Menu trái chọn **Security** -> **Networking**.
3. Mục **Firewall rules** -> bấm **+ Add a firewall rule**:
   - **Rule name:** `allow-ment-wms-vm`
   - **Start IP:** `<Public IP của vm-ment-wms>`
   - **End IP:** `<Public IP của vm-ment-wms>`
4. Bấm **Save**.

---

## 6. Bước 5 - Cài đặt môi trường, HTTPS tự động (Caddy) và triển khai MENT WMS

Từ máy tính cá nhân (PowerShell trên Windows), SSH vào VM:

```powershell
# Cấp quyền đọc riêng cho file khóa (chỉ làm 1 lần trên Windows)
icacls .\ment-wms-key.pem /reset
icacls .\ment-wms-key.pem /inheritance:r /grant:r "$($env:USERNAME):(R)"

ssh -i .\ment-wms-key.pem azureuser@<PUBLIC_IP_CUA_VM>
```

### 5.1. Clone mã nguồn và chạy script cài đặt tự động

```bash
sudo mkdir -p /var/www/ment-wms
sudo chown -R azureuser:azureuser /var/www/ment-wms
git clone https://github.com/ngmnhat612/ment-wms.git /var/www/ment-wms
cd /var/www/ment-wms

# Cài Swap 2 GB + PHP 8.2 + msodbcsql18 + pdo_sqlsrv + Composer + Node 22 + Caddy + Supervisor + UFW (22/80/443)
sudo bash deploy/azure/setup-ubuntu.sh
```

*(Quá trình biên dịch `sqlsrv`/`pdo_sqlsrv` mất khoảng 4 - 6 phút. Cuối script sẽ in `pdo_sqlsrv`, `sqlsrv`, `ODBC Driver 18 for SQL Server` và phiên bản `Caddy` xác nhận thành công.)*

### 5.2. Tạo file `.env` production

```bash
cd /var/www/ment-wms
cp deploy/azure/.env.azure-free.example .env

# Sinh 2 chuỗi ngẫu nhiên dùng cho REVERB_APP_KEY và REVERB_APP_SECRET
openssl rand -hex 16
openssl rand -hex 16

nano .env
```

Điền chính xác các mục sau trong `.env`:
- `APP_URL=https://ment-wms-demo.southeastasia.cloudapp.azure.com` *(đổi theo tên DNS bạn đặt ở Bước 3)*
- `DB_HOST=ment-wms-sql-2026.database.windows.net`
- `DB_DATABASE=ment_wms`, `DB_USERNAME=mentadmin`, `DB_PASSWORD="..."`
- `SEED_DEMO_DATA=true` *(chỉ bật lần đầu nếu muốn có sẵn dữ liệu mẫu để demo; tắt lại `false` ngay sau khi seed)*
- `SEED_ADMIN_PASSWORD="..."` (mật khẩu quản trị >= 12 ký tự)
- `REVERB_APP_KEY=...`, `REVERB_APP_SECRET=...`
- `VITE_REVERB_HOST="ment-wms-demo.southeastasia.cloudapp.azure.com"` *(trùng với host ở `APP_URL`)*

Lưu file (`Ctrl+O`, `Enter`, `Ctrl+X`), sau đó sinh `APP_KEY` (không cần `vendor/` trước):

```bash
APP_KEY_VAL="base64:$(openssl rand -base64 32)"
sed -i "s|^APP_KEY=.*|APP_KEY=${APP_KEY_VAL}|" .env
```

### 5.3. Cấu hình Caddy (HTTPS tự động), Supervisor (Reverb) và Cron dọn thông báo

```bash
# 1. Caddy (thay đúng tên miền Azure và email của bạn)
DOMAIN="ment-wms-demo.southeastasia.cloudapp.azure.com"
EMAIL="email-sinh-vien-cua-ban@edu.vn"

sudo cp /var/www/ment-wms/deploy/azure/Caddyfile.example /etc/caddy/Caddyfile
sudo sed -i "s|your-email@student.edu.vn|${EMAIL}|g" /etc/caddy/Caddyfile
sudo sed -i "s|ment-wms.southeastasia.cloudapp.azure.com|${DOMAIN}|g" /etc/caddy/Caddyfile
sudo caddy validate --config /etc/caddy/Caddyfile
sudo systemctl restart caddy

# Xem log Caddy ~10-20 giây để xác nhận chứng chỉ HTTPS đã cấp xong (bấm Ctrl+C để thoát)
sudo journalctl -u caddy -n 30 --no-pager

# 2. Supervisor cho Laravel Reverb WebSocket
sudo cp /var/www/ment-wms/deploy/azure/supervisor-reverb.conf /etc/supervisor/conf.d/ment-wms-reverb.conf
sudo supervisorctl reread
sudo supervisorctl update

# 3. Cron chạy 1 lần/ngày lúc 02:00 (không chạy mỗi phút để Azure SQL tự ngủ)
sudo tee /etc/cron.d/ment-wms >/dev/null <<'EOF'
0 2 * * * www-data /usr/bin/php8.2 /var/www/ment-wms/artisan notifications:prune >> /var/www/ment-wms/storage/logs/prune.log 2>&1
EOF
sudo chmod 644 /etc/cron.d/ment-wms
```

> **Vì sao dùng Caddy thay vì Certbot?** Nếu Let's Encrypt bị chạm giới hạn 50 chứng chỉ/tuần cho đuôi chung `southeastasia.cloudapp.azure.com`, Caddy sẽ **tự động chuyển sang ZeroSSL** bằng chính địa chỉ `EMAIL` bạn khai báo ở trên mà không cần bạn đăng ký thêm tài khoản hay chạy lại lệnh thủ công.

### 5.4. Chạy deploy lần đầu (build + migrate + seed + kiểm tra HTTPS `/health`)

```bash
cd /var/www/ment-wms
bash deploy/azure/deploy.sh --skip-pull --seed
```

Nếu cuối lệnh in `{"status":"ok","database":"ok"}` là toàn bộ **HTTPS + Caddy + PHP 8.2 + Azure SQL + Reverb** đã chạy thông suốt!

*(Nếu lúc đầu bạn đặt `SEED_DEMO_DATA=true`, hãy sửa lại thành `SEED_DEMO_DATA=false` trong `.env` và chạy `sudo -u www-data php8.2 artisan optimize` ngay sau khi seed xong.)*

### Kiểm tra trên trình duyệt

1. Mở `https://ment-wms-demo.southeastasia.cloudapp.azure.com/health` -> hiện `{"status":"ok","database":"ok"}` và có ổ khóa HTTPS hợp lệ.
2. Mở `https://ment-wms-demo.southeastasia.cloudapp.azure.com` -> đăng nhập bằng `admin@warehouse.local` và mật khẩu `SEED_ADMIN_PASSWORD`.
3. Mở DevTools (`F12`) -> tab **Network** -> lọc **WS** -> kiểm tra kết nối `wss://.../app/...` trả về mã **101 Switching Protocols** (thông báo realtime Reverb đã hoạt động).

---

## 7. Vận hành & cập nhật sau này

### Cập nhật mã nguồn mới từ GitHub

Mỗi khi merge PR mới lên `main`, SSH vào VM và chạy 1 lệnh:

```bash
cd /var/www/ment-wms && bash deploy/azure/deploy.sh
```

### Kiểm soát chi phí trên Azure

1. Vào **Azure Portal** -> **Cost Management + Billing** -> **Budgets** -> tạo cảnh báo ở mức **$10/tháng** để nhận email sớm nếu có tài nguyên nào cấu hình nhầm.
2. Trong tab **Azure SQL Database** -> **Overview**, theo dõi biểu đồ *Free vCore seconds remaining* hằng tháng.
3. Trước buổi **bảo vệ đồ án** 5 phút, chỉ cần mở trước trang web 1 lần để Azure SQL tự tỉnh dậy (DB sẽ thức liên tục trong 60 phút kể từ thao tác cuối, không có độ trễ lúc trình bày).

### Khắc phục sự cố nhanh

| Triệu chứng | Nguyên nhân & Cách xử lý |
| --- | --- |
| Lần mở đầu báo lỗi kết nối DB hoặc quay ~20s | Azure SQL Free Offer vừa tự thức dậy sau Auto-pause. Tải lại trang sau 10 - 15 giây sẽ bình thường. |
| Trình duyệt báo chưa có HTTPS ngay sau khi `restart caddy` | Kiểm tra NSG trên Azure VM đã mở đủ port `80` và `443` chưa, và xem log `sudo journalctl -u caddy -n 50 --no-pager` (ZeroSSL fallback đôi khi mất 30 - 60 giây để hoàn tất lần cấp đầu tiên). |
| Lỗi `502 Bad Gateway` | Kiểm tra `sudo systemctl status php8.2-fpm` và xác nhận `groups caddy` có nhóm `www-data`. |
| Lỗi `SQLSTATE[28000] Login failed` | Kiểm tra `DB_PASSWORD` có chứa ký tự `#` hay sai mật khẩu admin SQL không; sau khi sửa `.env` nhớ chạy `sudo -u www-data php8.2 artisan optimize:clear && sudo -u www-data php8.2 artisan optimize`. |
| Lỗi `Cannot open server ... Client with IP address ... is not allowed` | Chưa thêm Public IP của VM vào Firewall Rules của Azure SQL Server (xem Bước 4). |
| Thông báo realtime không hiện | Kiểm tra `sudo supervisorctl status ment-wms-reverb`, xem log `tail -n 50 /var/www/ment-wms/storage/logs/reverb.log`, và kiểm tra đã chạy `npm run build` sau khi điền `VITE_REVERB_HOST` chưa. |

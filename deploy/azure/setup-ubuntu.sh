#!/usr/bin/env bash
# Cài đặt môi trường production cho MENT WMS trên Ubuntu 24.04 LTS (Azure VM Standard_B2ats_v2 - 1 GB RAM).
# Dùng Caddy làm web server + HTTPS tự động (Let's Encrypt + ZeroSSL fallback) cho tên miền Azure DNS.
# Chạy bằng quyền root: sudo bash deploy/azure/setup-ubuntu.sh

set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
    echo "Vui lòng chạy script này với sudo: sudo bash $0" >&2
    exit 1
fi

DEPLOY_USER="${SUDO_USER:-azureuser}"
APP_DIR="${APP_DIR:-/var/www/ment-wms}"
UBUNTU_VERSION="$(lsb_release -rs)"

echo "=== [1/9] Tạo Swap 2 GB (bắt buộc cho VM 1 GB RAM khi biên dịch PECL/Composer/Vite) ==="
if [[ ! -f /swapfile ]]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    if ! grep -q '^/swapfile ' /etc/fstab; then
        echo '/swapfile none swap sw 0 0' >> /etc/fstab
    fi
fi
sysctl -w vm.swappiness=10 >/dev/null
cat >/etc/sysctl.d/99-ment-wms-swap.conf <<'EOF'
vm.swappiness=10
EOF

echo "=== [2/9] Cài đặt gói hệ thống cơ bản (Supervisor, UFW, công cụ biên dịch) ==="
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y \
    acl \
    build-essential \
    ca-certificates \
    curl \
    debian-archive-keyring \
    debian-keyring \
    git \
    gnupg \
    lsb-release \
    software-properties-common \
    supervisor \
    ufw \
    unzip

echo "=== [3/9] Cài đặt PHP 8.2 (FPM + CLI + các extension bắt buộc cho MENT WMS) ==="
add-apt-repository -y ppa:ondrej/php
apt-get update
apt-get install -y \
    php8.2-bcmath \
    php8.2-cli \
    php8.2-common \
    php8.2-curl \
    php8.2-dev \
    php8.2-fpm \
    php8.2-gd \
    php8.2-intl \
    php8.2-mbstring \
    php8.2-opcache \
    php8.2-xml \
    php8.2-zip \
    php-pear

update-alternatives --set php /usr/bin/php8.2
update-alternatives --set php-config /usr/bin/php-config8.2
update-alternatives --set phpize /usr/bin/phpize8.2

echo "=== [4/9] Cài đặt Microsoft ODBC Driver 18 + extension sqlsrv & pdo_sqlsrv ==="
curl -fsSL "https://packages.microsoft.com/config/ubuntu/${UBUNTU_VERSION}/packages-microsoft-prod.deb" \
    -o /tmp/packages-microsoft-prod.deb
dpkg -i /tmp/packages-microsoft-prod.deb
rm -f /tmp/packages-microsoft-prod.deb

apt-get update
ACCEPT_EULA=Y apt-get install -y msodbcsql18 unixodbc unixodbc-dev

pecl channel-update pecl.php.net || true

if ! php8.2 -m | grep -qi '^sqlsrv$'; then
    printf "\n" | pecl install sqlsrv-5.12.0
fi

if ! php8.2 -m | grep -qi '^pdo_sqlsrv$'; then
    printf "\n" | pecl install pdo_sqlsrv-5.12.0
fi

cat >/etc/php/8.2/mods-available/sqlsrv.ini <<'EOF'
; priority=20
extension=sqlsrv.so
EOF

cat >/etc/php/8.2/mods-available/pdo_sqlsrv.ini <<'EOF'
; priority=30
extension=pdo_sqlsrv.so
EOF

phpenmod -v 8.2 sqlsrv pdo_sqlsrv

echo "Kiểm tra extension SQL Server đã nạp:"
php8.2 -m | grep -i sqlsrv
odbcinst -q -d

echo "=== [5/9] Tối ưu PHP 8.2 và PHP-FPM cho VM 1 GB RAM ==="
cat >/etc/php/8.2/fpm/conf.d/99-ment-wms.ini <<'EOF'
memory_limit = 256M
upload_max_filesize = 25M
post_max_size = 30M
max_execution_time = 120
expose_php = Off

opcache.enable = 1
opcache.memory_consumption = 96
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 10000
opcache.validate_timestamps = 0
EOF

cat >/etc/php/8.2/cli/conf.d/99-ment-wms.ini <<'EOF'
memory_limit = 512M
max_execution_time = 0
EOF

PHP_FPM_POOL="/etc/php/8.2/fpm/pool.d/www.conf"
sed -i 's/^pm = .*/pm = dynamic/' "${PHP_FPM_POOL}"
sed -i 's/^pm\.max_children = .*/pm.max_children = 5/' "${PHP_FPM_POOL}"
sed -i 's/^pm\.start_servers = .*/pm.start_servers = 2/' "${PHP_FPM_POOL}"
sed -i 's/^pm\.min_spare_servers = .*/pm.min_spare_servers = 1/' "${PHP_FPM_POOL}"
sed -i 's/^pm\.max_spare_servers = .*/pm.max_spare_servers = 3/' "${PHP_FPM_POOL}"
sed -i 's/^;pm\.max_requests = .*/pm.max_requests = 500/' "${PHP_FPM_POOL}"
sed -i 's/^;request_terminate_timeout = .*/request_terminate_timeout = 120s/' "${PHP_FPM_POOL}"

echo "=== [6/9] Cài đặt Composer 2 và Node.js 22 LTS ==="
if ! command -v composer >/dev/null 2>&1; then
    EXPECTED_CHECKSUM="$(curl -fsSL https://composer.github.io/installer.sig)"
    php8.2 -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    ACTUAL_CHECKSUM="$(php8.2 -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    if [[ "${EXPECTED_CHECKSUM}" != "${ACTUAL_CHECKSUM}" ]]; then
        rm -f /tmp/composer-setup.php
        echo "Lỗi kiểm tra checksum Composer installer." >&2
        exit 1
    fi
    php8.2 /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi

if ! command -v node >/dev/null 2>&1 || [[ "$(node -v | cut -d. -f1)" != "v22" ]]; then
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    apt-get install -y nodejs
fi

echo "=== [7/9] Cài đặt Caddy (Web server + HTTPS tự động Let's Encrypt & ZeroSSL fallback) ==="
if ! command -v caddy >/dev/null 2>&1; then
    curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' \
        | gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
    curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' \
        | tee /etc/apt/sources.list.d/caddy-stable.list >/dev/null
    chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg
    chmod o+r /etc/apt/sources.list.d/caddy-stable.list
    apt-get update
    apt-get install -y caddy
fi

# Cho phép user caddy kết nối tới Unix socket /run/php/php8.2-fpm.sock của www-data
usermod -aG www-data caddy

echo "=== [8/9] Cấu hình tường lửa UFW (chỉ mở SSH 22, HTTP 80, HTTPS 443) ==="
ufw default deny incoming
ufw default allow outgoing
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable

echo "=== [9/9] Khởi tạo thư mục ứng dụng và bật các service ==="
mkdir -p "${APP_DIR}"
chown -R "${DEPLOY_USER}:www-data" "${APP_DIR}"

if [[ -d "${APP_DIR}/storage" ]]; then
    setfacl -R -m "u:www-data:rwX" -m "u:${DEPLOY_USER}:rwX" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
    setfacl -R -d -m "u:www-data:rwX" -m "u:${DEPLOY_USER}:rwX" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
fi

systemctl enable --now php8.2-fpm caddy supervisor

echo ""
echo "Hoàn tất cài đặt hệ thống!"
echo "  PHP:      $(php8.2 -v | head -n 1)"
echo "  Composer: $(COMPOSER_ALLOW_SUPERUSER=1 composer --version)"
echo "  Node.js:  $(node -v) / npm $(npm -v)"
echo "  Caddy:    $(caddy version)"
echo "  Swap:     $(free -h | awk '/Swap:/ {print $2}')"

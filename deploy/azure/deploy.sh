#!/usr/bin/env bash
# Script triển khai và cập nhật MENT WMS trên Azure Ubuntu VM (Caddy + PHP 8.2-FPM + Reverb).
# Chạy bằng user triển khai (không chạy toàn bộ script bằng root):
#   cd /var/www/ment-wms && bash deploy/azure/deploy.sh
# Tùy chọn:
#   --skip-pull   Bỏ qua git pull (dùng cho lần deploy đầu tiên hoặc khi đang test nhánh riêng)
#   --seed        Chạy toàn bộ DatabaseSeeder (chỉ dùng 1 lần ở lần deploy đầu tiên)

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${APP_DIR}"

SKIP_PULL=false
RUN_FULL_SEED=false

for arg in "$@"; do
    case "${arg}" in
        --skip-pull) SKIP_PULL=true ;;
        --seed) RUN_FULL_SEED=true ;;
        *)
            echo "Tham số không hỗ trợ: ${arg}" >&2
            echo "Cách dùng: bash deploy/azure/deploy.sh [--skip-pull] [--seed]" >&2
            exit 1
            ;;
    esac
done

if [[ ! -f .env ]]; then
    echo "Chưa tìm thấy file .env trong ${APP_DIR}." >&2
    echo "Hãy sao chép từ deploy/azure/.env.azure-free.example và điền thông tin trước." >&2
    exit 1
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    echo "APP_KEY chưa được tạo. Hãy chạy: php8.2 artisan key:generate" >&2
    exit 1
fi

if [[ "${SKIP_PULL}" == "false" ]]; then
    echo "=== [1/7] Cập nhật mã nguồn từ Git ==="
    git pull --ff-only origin main
else
    echo "=== [1/7] Bỏ qua git pull (--skip-pull) ==="
fi

echo "=== [2/7] Cài đặt thư viện PHP (production) ==="
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress

echo "=== [3/7] Build tài nguyên frontend (Vite) ==="
npm ci --no-audit --no-fund
npm run build

echo "=== [4/7] Đồng bộ quyền thư mục storage và bootstrap/cache ==="
sudo chown -R "$(whoami):www-data" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
sudo setfacl -R -m "u:www-data:rwX" -m "u:$(whoami):rwX" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
sudo setfacl -R -d -m "u:www-data:rwX" -m "u:$(whoami):rwX" "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

echo "=== [5/7] Đánh thức Azure SQL (nếu đang Auto-pause), chạy migration và đồng bộ phân quyền ==="
sudo -u www-data php8.2 artisan optimize:clear

DB_READY=false
for attempt in 1 2 3 4 5; do
    if sudo -u www-data php8.2 -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); Illuminate\Support\Facades\DB::select("SELECT 1");' >/dev/null 2>&1; then
        DB_READY=true
        break
    fi
    echo "  Azure SQL đang khởi động (lần thử ${attempt}/5), đợi 15 giây..."
    sleep 15
done

if [[ "${DB_READY}" != "true" ]]; then
    echo "Không kết nối được tới Azure SQL Database. Kiểm tra DB_HOST/DB_USERNAME/DB_PASSWORD và Firewall Azure SQL." >&2
    exit 1
fi

sudo -u www-data php8.2 artisan migrate --force

if [[ "${RUN_FULL_SEED}" == "true" ]]; then
    sudo -u www-data php8.2 artisan db:seed --force
else
    sudo -u www-data php8.2 artisan db:seed --class=PermissionCatalogSeeder --force
fi

sudo -u www-data php8.2 artisan permission:cache-reset

echo "=== [6/7] Tối ưu cache Laravel và khởi động lại dịch vụ ==="
sudo -u www-data php8.2 artisan optimize

if sudo supervisorctl status ment-wms-reverb >/dev/null 2>&1; then
    sudo supervisorctl restart ment-wms-reverb
fi

sudo systemctl reload php8.2-fpm
sudo systemctl reload-or-restart caddy

echo "=== [7/7] Kiểm tra tình trạng /health ==="
APP_URL_LINE="$(grep -E '^APP_URL=' .env | tail -n 1 | cut -d= -f2- | tr -d '"'\''\r')"
HEALTH_URL="${APP_URL_LINE%/}/health"
echo "Kiểm tra: ${HEALTH_URL}"
curl -fsS "${HEALTH_URL}"
echo ""
echo "Triển khai hoàn tất!"

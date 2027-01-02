#!/usr/bin/env bash
# ECS 生产环境部署脚本（由 GitHub Actions 在 push main 后通过 SSH 执行）
set -euo pipefail

export COMPOSER_ALLOW_SUPERUSER=1
APP_DIR=/www/wwwroot/zhikao
PHP=/usr/bin/php8.5

cd "$APP_DIR"

echo "==> [1/5] 拉取 main 最新代码"
git fetch origin main
git reset --hard origin/main

echo "==> [2/5] 安装后端依赖并迁移数据库"
cd "$APP_DIR/apps/api"
"$PHP" /usr/bin/composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
"$PHP" artisan migrate --force
"$PHP" artisan filament:assets || true
"$PHP" artisan storage:link || true
"$PHP" artisan optimize:clear >/dev/null 2>&1 || true
chown -R www-data:www-data storage bootstrap/cache public/css public/js public/fonts 2>/dev/null || true

echo "==> [3/5] 安装前端生产依赖并应用构建产物"
cd "$APP_DIR/apps/web"
# 只装生产依赖；构建产物由 GitHub Actions 构建后 scp 到 /tmp（避免 2GB 服务器本地 next build 内存耗尽）
npm ci --omit=dev --no-audit --no-fund --prefer-offline
if [ -f /tmp/zhikao-web-next.tar.gz ]; then
  rm -rf .next
  tar -xzf /tmp/zhikao-web-next.tar.gz -C "$APP_DIR/apps/web"
  rm -f /tmp/zhikao-web-next.tar.gz
else
  echo "未收到 CI 构建产物，回退为服务器本地构建"
  npm ci --no-audit --no-fund --prefer-offline
  API_ORIGIN=http://127.0.0.1:8000 NODE_OPTIONS=--max-old-space-size=1024 npm run build
fi

echo "==> [4/5] 重启服务"
systemctl restart zhikao-web
systemctl reload nginx
sleep 2

echo "==> [5/5] 健康检查"
curl -fsS -m 10 http://127.0.0.1:8000/api/health >/dev/null
curl -fsS -m 10 -o /dev/null http://127.0.0.1:3000/

echo "==> 部署完成：$(date '+%F %T %Z') commit $(git rev-parse --short HEAD)"

# DEPLOYMENT GUIDE (Ubuntu VPS)

## 1. Prerequisites
- Ubuntu 24.04 LTS, PHP 8.4 (`fpm`, `cli`, `mysql`, `mbstring`, `zip`, `xml`, `dom`, `fileinfo`, `redis`)
- MySQL 8.0+, Redis, Nginx, Supervisor, Node.js 22+ (build step)

## 2. Production Setup
1. Clone repo to `/var/www/exam-platform`.
2. `composer install --no-dev --optimize-autoloader`
3. `npm ci && npm run build`
4. Copy `.env.production.example` to `.env`, configure `DB_*`, `REDIS_*`, `APP_URL`, and run `php artisan key:generate`.
5. Run `php artisan migrate --force --seed`.
6. Cache config/routes/views: `php artisan optimize`.
7. Configure Nginx (`deploy/nginx.conf.example`) with HTTPS (Certbot) and Supervisor (`deploy/supervisor-worker.conf.example`) + cron `* * * * * cd /var/www/exam-platform && php artisan schedule:run >> /dev/null 2>&1`.

## 3. Health Check, Backup, Restore & Rollback
- **Health check:** `GET /up` returns HTTP `200` when app & database are responsive.
- **Backup:** Schedule `deploy/backup-mysql.sh` daily (`14`-day retention) plus daily snapshot of `storage/app/private/tenants/`.
- **Restore:** Run `deploy/restore-mysql.sh <file.sql.gz>`.
- **Rollback:** Checkout previous release tag, run `composer install --no-dev`, `php artisan migrate:rollback --step=1` (only if reversible), `php artisan optimize:clear && php artisan optimize`, and `supervisorctl restart exam-platform-worker:*`.

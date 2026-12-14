# Deploy to shared hosting (no Node, no queue worker)

## 1. Check the host
- PHP at least the version Laravel 13 requires (see `composer.json`, `php -v`). Latest stable preferred.
- Extensions: `php -m` must list `intl`, `mbstring`, `zip`, `gd`, `fileinfo`, `pdo_mysql`.
- Cron available. `mysqldump` on the shell is optional (otherwise `backup:run` uses a PHP data-only export).
- Confirm whether the document root can point to `public/` (open item).

## 2. Build locally
```
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```
Upload the whole project including `vendor/` and `public/build`. Never upload or commit `.env` from your machine; create it on the server from `.env.example` (`APP_ENV=production`, `APP_DEBUG=false`, DB credentials, `php artisan key:generate`).

## 3. Layout
Option A (document root can be `public/`): point it there. Done.

Option B (only `public_html`): keep the app outside the web root.
```
/home/user/app/          <- everything except public/
/home/user/public_html/  <- contents of public/ (index.php, build/, fonts/, .htaccess)
```
Edit `public_html/index.php`, replace the three `__DIR__.'/../...'` paths with the app folder:
```php
if (file_exists($maintenance = __DIR__.'/../app/storage/framework/maintenance.php')) { require $maintenance; }
require __DIR__.'/../app/vendor/autoload.php';
$app = require_once __DIR__.'/../app/bootstrap/app.php';
```

## 4. Permissions and optimise
```
chmod -R 775 storage bootstrap/cache
php artisan migrate --force
php artisan storage:link   # if symlinks allowed; else skip
php artisan config:cache && php artisan route:cache && php artisan view:cache
```
After every `.env` change run `php artisan config:cache` again.

## 5. Cron (one line, runs the scheduler incl. the daily `backup:run`)
```
* * * * * php /home/user/app/artisan schedule:run >> /dev/null 2>&1
```

## 6. Verify
- `GET /health` returns `{"status":"ok",...}` (503 if DB or storage fails).
- `php artisan backup:run` creates `db-*.sql` and `uploads-*.zip` in `storage/backups/`; files older than 7 days are deleted. Backups are on the same host: copy them off-site manually until off-site backup exists.

## 7. Authentication (spec 002)
- `.env`: `SESSION_LIFETIME=120` (inactivity timeout, minutes), `SESSION_SECURE_COOKIE=true` when the site is on HTTPS, `CACHE_STORE=database` (or file) because login throttling uses the cache. Run `php artisan config:cache` after changes.
- Behind a proxy or load balancer, set `TRUSTED_PROXIES` to the proxy IPs (comma separated, or `*` if the host only lets traffic in through the proxy). Without it the proxy IP is logged and throttled instead of the client IP.
- After the first `php artisan migrate --force`, create the first Super Admin once:
  `php artisan app:create-admin` (asks name, email or phone, password; refuses a second Super Admin without `--force`).
- Never run `db:seed` in production: the seeder reads `ADMIN_*` from `.env` for local development only.

## 8. Roles and permissions (spec 003)
- After every release run `php artisan migrate --force`, then `php artisan db:seed --class=PermissionSeeder` and `php artisan db:seed --class=RoleSeeder`. Both are idempotent and need no cache clear. (Do not run plain `db:seed` in production, see section 7.)
- `PermissionSeeder` upserts the key catalogue (add new `module.action` keys to its `KEYS` list). `RoleSeeder` always gives the Admin role every key; the other four default roles are created only on the first run, so later edits made in the Roles screen are never overwritten. New keys for them must be ticked in the Roles screen.
- The default matrix lives in `database/seeders/role_defaults.php` (applies on first seed only).
- A user with no role and no Super Admin flag can only see the account page.

## 9. Audit log (spec 005)
- Run `php artisan migrate --force` (creates `audit_logs`). `.env`: `APP_TIMEZONE=Asia/Dhaka` (default). Times are stored and shown in it; changing it later does not convert old rows.
- `audit_logs` and `login_logs` are insert-only inside the app (no edit or delete code or route) and kept forever. phpMyAdmin or any direct SQL access can bypass that protection, and shared hosting cannot block it at database level. Keep the database password with the owner only, never give it to staff, and keep the regular backups (`backup:run`, copied off-site).

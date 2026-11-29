# DEPLOYMENT

## Syarat server

- PHP ^8.3 + ekstensi: mbstring, pdo_mysql, sqlite3 (uji), gd, bcmath, intl, zip
- Composer 2, Node 20+, MySQL 8 / MariaDB
- Web root → `public/`, HTTPS wajib (PWA + cookie aman)

## Deploy pertama

Cara cepat (satu perintah):

```bash
composer install --no-dev --optimize-autoloader
npm ci --ignore-scripts && npm run build
cp .env.example .env
# isi APP_URL, DB_*, MAIL_*, LICENSE_* (jangan pakai APP_KEY dari mesin lain)
php artisan app:install --optimize
```

`app:install` melakukan: generate APP_KEY (bila kosong), `storage:link`
(termasuk memperbaiki junction rusak), `migrate --force`, `db:seed --force`
(plans + template; demo hanya bila `--demo`), dan `pwa:vapid`.

Manual, bila ingin kontrol per langkah:

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan pwa:vapid
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

`.env` produksi minimal:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain
SESSION_SECURE_COOKIE=true
LICENSE_DEV_BYPASS=false
QUEUE_CONNECTION=database
```

Jangan pernah commit `.env`, `*.zip`, dump SQL, atau `vendor/`
(lihat `docs/audit/SECURITY-INCIDENT-2026-11-29.md`).

## Operasional

- **Scheduler** (reminder, recurring, late fee, backup, Web Push report):
  `* * * * * php /path/artisan schedule:run >> /dev/null 2>&1`
  Semua command memakai `withoutOverlapping()`.
- **Queue worker** wajib untuk email, reminder, dan **Web Push**
  (`SendWebPushNotification`):
  `php artisan queue:work --tries=3 --backoff=30` via Supervisor/systemd.
  Tanpa worker, job menumpuk di tabel `jobs` dan push tidak terkirim.
- **Backup**: `php artisan db:backup` 03:30 → simpan off-server; uji restore
  berkala (termasuk MySQL, bukan hanya SQLite).
- **Demo**: `DatabaseSeeder` skip akun demo di production; paksa hanya dengan
  `SEED_DEMO=true` (lalu hapus akun demo).
- **Health**: `GET /up` (tanpa rahasia).
- **Web Push**: klien butuh HTTPS + service worker; `VAPID_SUBJECT` sebaiknya
  `mailto:` kontak resmi.
- **Storage**: `storage/` dan `bootstrap/cache/` harus writable oleh user web.

## Setelah deploy (checklist)

- [ ] Ganti password superadmin, hapus akun demo
- [ ] `composer audit` bersih, `APP_DEBUG=false`
- [ ] Cron + queue worker aktif (cek `failed_jobs` kosong)
- [ ] Uji kirim email nyata + terima push di satu device
- [ ] Backup pertama berhasil + uji restore
- [ ] Rotasi kredensial gateway/2FA setelah perubahan APP_KEY

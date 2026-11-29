# Deploy / Install (shared hosting & VPS)

Dump SQL (`invocely.sql` / `invocely.zip`) **sengaja tidak disertakan** di repo:
dump lama berisi data sesi/cache/audit dan kunci terenkripsi yang sudah tidak
valid, sehingga berisiko (dan cepat basi terhadap migrasi baru). Schema + data
demo dibangun ulang dari migrasi & seeder — selalu sinkron dengan kode.

## VPS / hosting dengan SSH

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
# isi DB_*, APP_URL, MAIL_*, LICENSE_* di .env
php artisan migrate --force
php artisan db:seed --force        # plans + templates; demo HANYA jika SEED_DEMO=true
php artisan storage:link
npm ci && npm run build            # atau unggah folder public/build
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan pwa:vapid              # opsional: kunci Web Push
```

Scheduler & queue (wajib untuk reminder, recurring, dan Web Push):

```cron
* * * * * cd /path/app && php artisan schedule:run >> /dev/null 2>&1
```

```bash
php artisan queue:work --tries=3   # jalankan via supervisor/systemd
```

## cPanel / shared hosting (tanpa SSH)

1. Buat database + user MySQL lewat menu **MySQL Databases** (All Privileges).
2. Unggah project (tanpa `vendor/`, `node_modules/`, `.env`), arahkan document
   root ke folder `public/`.
3. Jika tersedia **Terminal** di cPanel:
   ```bash
   composer install --no-dev --optimize-autoloader
   cp .env.example .env && php artisan key:generate
   php artisan migrate --force && php artisan db:seed --force
   php artisan storage:link
   ```
4. Jika tidak ada Terminal: jalankan instalasi di lokal/VPS dengan database
   yang sama, lalu ekspor **hanya schema + data yang dibutuhkan** (jangan
   sertakan tabel `sessions`, `cache`, `jobs`, `failed_jobs`), impor via
   phpMyAdmin. Jangan pernah menaruh file `.env` atau dump berisi data asli di
   dalam repo.

## Data demo

- `SuperadminSeeder` + `DemoDataSeeder` hanya jalan di `local/development/testing`
  atau bila `SEED_DEMO=true`.
- Kredensial demo (ganti/hapus setelah deploy):
  - `superadmin@invocely.test` / `superadmin123`
  - `demo@invocely.test` / `password`
- Produksi: `SEED_DEMO` kosong/false, `LICENSE_DEV_BYPASS=false`,
  `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`.

## Checklist keamanan setelah pasang

- [ ] `APP_KEY` baru (jangan pakai key dari mesin lain)
- [ ] `php artisan pwa:vapid` (kunci push per instalasi)
- [ ] `php artisan storage:link`
- [ ] Rotasi password superadmin/demo, hapus akun demo
- [ ] Cron scheduler + queue worker aktif
- [ ] Backup harian database + `storage/app`

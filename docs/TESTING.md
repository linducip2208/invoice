# TESTING

## Menjalankan unit/feature test

```bash
cp .env.example .env
php artisan key:generate
php artisan test            # sqlite :memory:, 255 tests / 919 assertions
php artisan test --compact
npm run build               # validasi aset
composer validate --strict  # validasi manifest
composer audit              # gate CI: 0 advisory
```

`phpunit.xml` memaksa isolasi penuh (sqlite memory, array cache/session/mail,
sync queue) — tidak butuh kredensial eksternal. `Http::fake()` dipakai untuk
IndexNow (BlogTest) dan kontrak gateway (`PaymentGatewayContractTest`).
Web Push diuji dengan fake PSR-18 client, sehingga enkripsi + delivery +
prune 410 tetap terverifikasi tanpa jaringan.

## E2E (Playwright)

Butuh server + database yang **baru di-seed**; fixture quote bersifat
mutating (accept/decline/withdraw), jadi suite harus dijalankan serial.

```bash
# 1. DB E2E
DB_CONNECTION=sqlite DB_DATABASE=$(pwd)/database/e2e.sqlite php artisan migrate --force
DB_CONNECTION=sqlite DB_DATABASE=$(pwd)/database/e2e.sqlite php artisan db:seed --force
DB_CONNECTION=sqlite DB_DATABASE=$(pwd)/database/e2e.sqlite php artisan db:seed --class=E2eSeeder --force

# 2. Server
php artisan serve --host=127.0.0.1 --port=8001 &

# 3. Suite (desktop + mobile, 84 skenario)
npx playwright test --workers=1 --reporter=line
```

Tanpa reseed, 4 test quote-approval akan gagal karena fixture sudah
`converted/rejected` — itu fixture basi, bukan regresi.
CI menjalankan alur yang sama (job `e2e` di `.github/workflows/ci.yml`).

Screenshot untuk dokumen/listing:

```bash
node scripts/capture-screenshots.mjs   # butuh server 8001 + data demo
```

## Konvensi

- Setiap test butuh workspace: buat user + workspace + attach + (opsional)
  `giveProPlan()` dari `tests/TestCase.php` (plan-gated route butuh subscription).
- `seedPlans()` wajib sebelum subscription (free plan auto-create abort 500 bila tak ada).
- Assertion tampilan harus locale-aware: `assertSee(__('Clients'))`, bukan string Inggris.
- Isolasi workspace: terima 403 atau 404 (terdokumentasi di tiap test).
- Jangan kembalikan `ExampleTest` placeholder; tiap test harus punya assertion bermakna.

## Cakupan saat ini

255 test. Area terbesar: QuoteApproval 50, WebPush 11, 2FA 12, Pseo 10,
Webhook 9, Redesign 9, Invoice 8, Blog 8, ApiToken 8, Client 6, PWA 6,
PaymentGatewayContract 6, TenantWebhook 6, CustomDomain 6, Payment 5,
Import 5, ScheduledReport 4, Isolation 4, FinancialInvariants 4,
Workspace 4, Scheduler 4, plus render-smoke semua halaman admin.

Belum tercakup otomatis (butuh kredensial/device): sandbox gateway nyata,
SMTP nyata, WhatsApp/QRIS/AI, OCR gambar asli, install PWA di device,
visual regression per viewport, audit screen-reader manusia.

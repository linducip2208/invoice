# Invocely — Invoice Management Platform

Aplikasi Laravel 13 + Tabler UI untuk invoice, quotation, pembayaran,
recurring, rekonsiliasi bank, laporan, langganan, blog, dan PWA — dengan
isolasi multi-workspace.

## Fitur (yang benar-benar ada)

Invoice + PDF + email, quotation + konversi sekali, payment manual/parsial +
8 gateway Indonesia (butuh kredensial), credit note, late fee, reminder
terjadwal, recurring, e-faktur XML helper, laporan (aging/cashflow/PL/tax),
accounting export anti formula-injection, bank reconcile, OCR struk,
langganan + plan limits backend, tim + 2FA + API token + webhook keluar,
client portal publik, blog + SEO/PSEO, PWA installable + Web Push, dark mode.

Status per fitur + bukti uji: `docs/audit/FEATURE-MATRIX.md`.
Skor audit: **93/100, STAGING ONLY** (`docs/audit/FINAL-AUDIT.md`).
Keterbatasan jujur: `docs/audit/KNOWN-LIMITATIONS.md`.

## Mulai cepat

```bash
composer install
cp .env.example .env
php artisan app:install --demo   # key, storage link, migrate, seed, VAPID
npm install && npm run build
php artisan serve
```

Atau manual: `php artisan key:generate && php artisan migrate --seed`.

Login dev (local saja): `superadmin@invocely.test / superadmin123`,
`demo@invocely.test / password`.

> Keamanan: repo ini pernah membocorkan `APP_KEY` lewat arsip zip (lihat
> `docs/audit/SECURITY-INCIDENT-2026-11-29.md`). APP_KEY sudah dirotasi,
> arsip dihapus dari seluruh history, dan dependency bersih dari advisory.
> Jangan pernah commit `.env`, `*.zip`, dump SQL, atau `vendor/`.

## Perintah penting

```bash
php artisan app:install          # installer satu perintah (lihat --help)
php artisan test                 # 255 tests, sqlite memory (919 assertions)
npx playwright test --workers=1  # 84 skenario E2E hijau 2026-11-29 (reseed dulu: migrate --seed + E2eSeeder)
npm run build                    # build aset produksi
composer audit                   # 0 advisory (gate CI)
php artisan schedule:run         # scheduler (cron tiap menit di prod)
php artisan queue:work           # worker antrean (wajib untuk email & push)
php artisan db:backup            # backup (sqlite copy / mysqldump via env password)
```

## Dokumen

- `docs/TESTING.md`, `docs/DEPLOYMENT.md`, `docs/PWA.md`, `docs/API.md`
- `SECURITY.md` — kebijakan pelaporan kerentanan + riwayat disclosure
- `docs/screenshots/` — tangkapan layar dashboard, invoice, quote, portal, PWA
  (`node scripts/capture-screenshots.mjs` di server yang sudah di-seed)
- `docs/audit/SCORECARD.md` — skor per fitur + jalan ke 100/100
- `docs/audit/SECURITY-INCIDENT-2026-11-29.md` — insiden & remediasi APP_KEY
- `docs/audit/`: BASELINE, IMPLEMENTATION-PLAN, FEATURE-ROUTE-MATRIX,
  UI-MIGRATION-MATRIX, SIDEBAR-ROUTE-AUDIT, DOCS-*-AUDIT/COVERAGE,
  TABLER-MIGRATION-REPORT, TEST-EVIDENCE, REMAINING-RISKS, FINAL-AUDIT,
  RELEASE-CHECKLIST

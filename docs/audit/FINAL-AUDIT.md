# FINAL AUDIT — Invocely (revisi quote-approval 2026-10-10)

Branch `main`. 144 automated tests + 84 E2E browser serial, semua hijau
(rerun penuh ronde 4, bukti: REDESIGN-TEST-RESULTS.md).

## Skor acceptance (berbasis bukti)

| Kategori | Bobot | Skor | Bukti |
|---|---|---|---|
| A. Functional | 25 | **24** | Quote lifecycle lengkap (send/withdraw/reopen/rotate/convert) + collections remind; −1: import-CSV baris-gagal & queue jobs tanpa test khusus |
| B. Security | 20 | **19** | Approval 50/52 teruji; signature enforced bila secret ada; CSRF terbukti via curl+E2E; revokasi portal immediat; named rate limiters; −1: callback unsigned tanpa secret masih diproses (guards aktif) |
| C. Data | 15 | **15** | Invarian finansial + late-fee lock + konversi idempoten + backup teruji; float-decimal terdokumentasi |
| D. UI/Tabler/responsive | 15 | **14** | Approval states + evidence card + aksi workspace; E2E overflow 0; −1: tanpa audit screen-reader |
| E. PWA | 10 | **7** | Teruji otomatis; −3: tanpa device nyata |
| F. Tests | 10 | **9** | 128 auto + 30 E2E; build/validate/audit bersih; CI; −1: pint repo-wide ditunda |
| G. Docs/ops | 5 | **5** | Threat/state/matrix/evidence/invariants/gates/E2E + /docs quotations |
| **TOTAL** | 100 | **93** | |

## Keputusan gate

- Spoofing webhook tanpa secret: vektor parsial tersisa → gate pembayaran BELUM penuh.
- Unauthorized acceptance: TERTUTUP (50/52 + E2E). Cross-workspace: bersih.
- Invarian finansial: hijau. Build/test: hijau.

**Keputusan: STAGING ONLY (93/100).** Menuju production: secret provider +
sandbox (B1/B2) + PWA device. Rincian: RELEASE-CHECKLIST.md.

## Adendum ronde 4 (2026-10-16)

144/144 phpunit (513 assertions); 84/84 Playwright `--workers=1`
(app 14 + quote 12 + responsive 30 + a11y 18 + zoom 10), NOL console error,
overflow 0 di 11 viewport + 4 lebar zoom-200.
Temuan & perbaikan: kontras `btn-outline-warning/success` (axe di
/clients & /quotes) → override AA global; label color-picker settings;
tombol header yang nowrap di 180px → wrap ≤400px; display fluid clamp +
`btn-group`/datagrid/`card-actions` wrap. Suite E2E wajib serial
(`--workers=1`): run paralel default flaky di SQLite/server tunggal.
Skor tidak berubah (93): temuan baru nihil kritis; screen-reader manusia,
PWA device nyata, dan sandbox gateway tetap manual/blocked.

## Adendum redesign frontend ronde 2 (2026-10-10)

Rerun penuh pasca-perbaikan: 138/138 phpunit, 64/64 Playwright (fresh
reseed), overflow 0 di 11 viewport + zoom 200%, 8 screenshot direview
manual. Temuan ronde 2 sudah diperbaiki: overflow `row-deck` landing,
kontras angka metrik hero, badge pricing terpotong, konflik
`x-show`/`d-flex` di preview invoice. Detail: REDESIGN-TEST-RESULTS.md.
Axe WCAG 2A/2AA serius-nol (8/8); screen-reader manusia + PWA device nyata
+ sandbox gateway tetap manual/blocked — skor tidak berubah (93):
temuan baru nihil kritis.

## Adendum 2026-11-29 — hardening, PWA, 2FA, bukti browser

- **255/255 phpunit** (919 assertions), termasuk 11 test Web Push (enkripsi +
  delivery + prune 410), 12 test 2FA (setup, confirm, challenge,
  recovery single-use, disable, regenerate), 6 contract test gateway
  (payload, auth header, signature HMAC/SHA, fail-closed via `Http::fake`),
  8 test API token (auth, scope workspace, revoke, expired, ability, plan),
  6 test tenant webhook (event mapping, signature HMAC, retry counter),
  4 test scheduled report (due selection, email + CSV, reschedule) dan
  6 test custom domain (CNAME/TXT/error/unique/guest, resolver palsu).
- **Fitur yatim disambungkan**: `GET /api/v1/me` + `/api/v1/invoices`
  (bearer token, scoped workspace), outbound tenant webhook
  (invoice.created/sent/paid/viewed, payment.received, client.created),
  dan **scheduled report** (`reports:send-scheduled` — sebelumnya
  subscription dibuat tapi tidak pernah dikirim).
- **84/84 Playwright** (desktop + mobile, `--workers=1`, ±5 menit) setelah DB
  E2E di-reseed (`migrate --seed` + `E2eSeeder`); 0 console error, 0 overflow
  di 11 viewport + 4 lebar zoom.
- **2FA kini nyata**: login dengan `two_factor_enabled` langsung logout dan
  memaksa `two-factor-challenge` (TOTP atau recovery code sekali pakai).
  Sebelumnya 2FA hanya bisa diaktifkan tanpa menantang login.
- **composer audit: 0 advisory** (semula 63 advisory di 13 paket, termasuk
  critical CVE-2026-114509 / TokenGuard bypass). Stack: Laravel 13.44.1,
  Guzzle 7.17, CommonMark 2.10, dompdf 3.1.6, phpseclib 3.0.58.
- **Insiden APP_KEY** (bocor lewat `invocely.zip` di repo publik): key
  dirotasi, arsip + dump SQL dihapus dari 50 commit, repo 58 MB → 4,6 MB.
  Bukti: `SECURITY-INCIDENT-2026-11-29.md`.
- PWA: `start_url` `/dashboard`, `theme_color` tunggal, favicon ICO asli,
  Web Push end-to-end, SW v3.
- Pemasangan satu perintah (`php artisan app:install`), scheduler
  `withoutOverlapping()`, symlink storage rusak diperbaiki.
- CI menambah gate `composer validate --strict`, `composer audit`,
  `npm audit`, dan job E2E Playwright.
- Gate yang tetap BLOCKED: B1/B2 signature gateway sandbox, B3 SMTP nyata,
  B4 WhatsApp/QRIS/AI, B5 install di device nyata. Skor formal tetap 93
  (rubrik lama) sampai bukti eksternal itu ada; skor per fitur ada di
  `SCORECARD.md`.

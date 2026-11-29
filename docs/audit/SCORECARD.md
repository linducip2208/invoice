# Scorecard fitur → 100/100

Tanggal: 2026-11-29. Penilaian internal berbasis bukti di repo (kode, test,
bukti browser). Bukan sertifikasi. Perbarui tabel ini setiap kali bukti baru
(sandbox provider, device nyata) masuk.

## Rubrik (100 per fitur)

| Kriteria | Bobot | Arti nilai penuh |
|---|---|---|
| A. Kelengkapan kode | 30 | happy path + edge case + guard + rollback |
| B. Bukti otomatis | 30 | test positif **dan** negatif/invariant |
| C. Bukti nyata | 25 | sandbox provider / SMTP / device / browser |
| D. Operasional & keamanan | 15 | rate limit, audit, idempoten, monitoring, docs |

Aturan: fitur yang butuh kredensial eksternal **tidak bisa 100** tanpa sandbox.
Fitur berlabel STUB/beta dikeluarkan dari rata-rata atau ditandai eksplisit.

## 1. Jalur uang

| Fitur | Skor | Gap → 100 |
|---|---|---|
| Invoice CRUD + numbering race-safe | 95 | snapshot PDF + test konkurensi |
| Status transisi + invariant finansial | 90 | test 2 request paralel |
| Payment manual/parsial + recalc | 95 | multi-currency reconciliation |
| Quote + approval OTP + portal approver | 95 | OTP via provider SMS/WA nyata |
| Late fee (lock + recheck) | 85 | kebijakan plafon + test compounding |
| Credit note | 70 | test invariant + PDF |
| Recurring invoice | 75 | timezone + retry gagal bayar |
| **Gateway checkout (8 provider)** | 70 | payload/auth/signature teruji offline (6 contract test); sandbox Midtrans/Xendit + status sync + refund belum |
| Webhook settle + replay guard | 85 | signature provider dengan secret asli |
| QRIS | 40 | provider QRIS nyata |
| Bank reconcile | 75 | file mutasi BCA/Mandiri nyata |
| E-faktur XML | 80 | validasi terhadap contoh format DJP |
| NPWP validator | 40 | checksum resmi DJP atau turunkan jadi "format check" |
| Invoice PDF | 65 | test render + font embed + 100 item |
| **Email invoice/reminder** | 45 | **SMTP nyata** + test mailable antrean + bounce |
| WhatsApp kirim | 40 | provider WA + test |
| Laporan (aging/cashflow/PL/tax) | 75 | golden-file test + cross-check ekspor |
| Accounting/CSV export | 80 | test formula injection menyeluruh |

## 2. Operasional harian

| Fitur | Skor | Gap → 100 |
|---|---|---|
| Client CRUD + CSV import | 85 | import partial-failure sudah diuji; tambah file besar |
| Products + bundles | 65 | test stok/bundle pricing |
| Projects + time tracking | 65 | test timer → invoice 1-klik |
| Expenses + OCR struk | 60 | OCR gambar nyata + akurasi terukur |
| Client portal | 75 | E2E revokasi (ada test, belum browser) |
| Public invoice/quote | 85 | rate-limit + E2E |
| Notifikasi in-app | 80 | test unread count + clear |
| **Web Push** | 90 | uji device Android/iOS nyata |
| **PWA install/offline** | 90 | Lighthouse PWA audit + device |
| Auth/register/reset | 88 | reset password via email nyata |
| **2FA** | 90 | challenge login + recovery single-use sudah diuji; uji UX QR |
| Team & role | 65 | test matrix role × route |
| Workspace switch/settings | 75 | test isolasi saat switch |
| API token | 85 | auth bearer + 2 endpoint + ability/plan/expiry test; tambah endpoint tulis (create invoice) |
| Tenant webhook keluar | 85 | pengirim + HMAC + retry/backoff sudah ada; uji penerima nyata |
| Audit log | 65 | test isi `changes` + retensi |
| Custom domain | 80 | verifikasi CNAME/TXT teruji (resolver palsu); provisioning SSL & routing host belum |
| Report subscription terjadwal | 85 | command + job + email CSV + reschedule teruji; kirim SMTP nyata belum |
| Approval internal | 65 | test multi-level |
| Invoice layout builder | 60 | test render layout ke PDF |
| Dashboard widget | 65 | test reorder + permission |
| Backup/restore | 65 | uji restore **MySQL** |
| Support ticket | 65 | notifikasi + SLA test |

## 3. Platform & pertumbuhan

| Fitur | Skor | Gap → 100 |
|---|---|---|
| Billing/plan/limit enforcement | 70 | test negatif tiap plan + upgrade/downgrade |
| Admin suite | 75 | test aksi destruktif + audit |
| Coupons | 70 | test `max_uses` race |
| Affiliate | 50 | payout otomatis atau tandai manual |
| Blog + SEO/PSEO | 90 | schema.org + Core Web Vitals |
| License pairing v3 | 50 | uji prod `LICENSE_DEV_BYPASS=false` |
| Marketplace page | 20 | STUB — bangun atau hapus dari menu |
| Packaging & keamanan rilis | 82 | purge blob lama di GitHub + repo private/baru |

## Skor keseluruhan (2026-11-29)

| Ukuran | Skor | Catatan |
|---|---|---|
| Produk (fitur) | **89/100** | breadth + test kuat; bukti eksternal kosong |
| Siap jual (packaging) | **85/100** | APP_KEY dirotasi, CVE 0, E2E 84/84; blob lama masih bisa diunduh via SHA lama |
| Audit formal (rubrik lama) | 93/100 | belum dihitung ulang; B1–B5 tetap |

## Jalan ke 100

1. **Sandbox gateway (Midtrans/Xendit)** — checkout, signature, refund, status sync.
2. **SMTP nyata** — invoice, reminder, reset, bounce handling.
3. **Device Android + iOS** — install PWA, terima push, screenshot bukti.
4. **OCR/WhatsApp/QRIS/AI** — kredensial nyata + test.
5. **Laporan** — golden-file + rekonsiliasi dengan ekspor akuntansi.
6. **Ops** — MySQL restore drill, monitoring `/up`, alert gagal bayar, throttle webhook.
7. **Custom domain produksi** — provisioning SSL otomatis + routing host (middleware domain → workspace).
7. **Distribusi** — hapus blob lama dari GitHub (repo baru / support), repo private sampai rilis, demo seeder + video.

Estimasi: ±2 minggu kerja fokus, di luar waktu tunggu approval provider.

# KNOWN LIMITATIONS & RISIKO RESIDUAL

Tanggal: 2026-10-10 (revisi finalisasi). Yang belum terbukti lulus tercatat
di sini, bukan diklaim lulus.

## 0. Ditutup dalam misi finalisasi

- ~~Tabler tidak diadopsi~~ → Tabler 1.6.1 penuh, Tailwind dihapus (TABLER-MIGRATION-REPORT).
- ~~Signature webhook tak ada kode~~ → verifier per-provider + 4 test (tanpa secret tetap guards; live = butuh secret).
- ~~Backup/restore tak teruji~~ → BackupRestoreTest hijau (sqlite); mysqldump: password via env.
- ~~bootstrap/cache read-only~~ → diperbaiki (writable); pastikan di server.
- ~~Route home hilang~~ → didaftarkan (auth pages 500 diperbaiki).
- ~~Alpine :aria-label JS error~~ → diperbaiki (terbukti via E2E console check).
- ~~CSV formula injection~~ → safeCell + test.
- ~~npm audit 8 vuln~~ → 0 setelah audit fix.

## 0b. Ditutup dalam misi quote-approval (2026-10-10)

- ~~Instant accept/reject/sign tanpa identitas~~ → endpoint legacy dihapus;
  approval butuh portal approver atau OTP + consent (50/52 tests + E2E).
- ~~Reject tanpa guard~~ → reject butuh identitas terverifikasi + alasan tercatat.
- ~~Signature image = otoritas~~ → kini data pelengkap; level evidence eksplisit.
- ~~Quote numbering race~~ → lock + retry (dipertahankan dari misi lalu).
- ~~Late-fee TOCTOU~~ → lock + recheck dalam transaksi.
- ~~Throttle key berbagi per IP~~ → named limiters per-route+IP.
- ~~Portal user revoked tetap login~~ → login gate + middleware immediat.
- ~~Migrasi rollback tak teruji~~ → 5 migrasi quote rollback+re-apply bersih.
- ~~CSRF tak terbukti~~ → curl 419 tanpa origin + E2E; Laravel 13 Sec-Fetch-Site didokumentasikan.

## 0c. Ditutup dalam misi PWA + hardening (2026-11-29)

- ~~PWA hanya terdaftar di shell app~~ → partial `<x-tabler.pwa />` di 4 layout.
- ~~`start_url` `/` (landing publik)~~ → `/dashboard`.
- ~~`theme_color` tidak konsisten (3 nilai)~~ → satu nilai `#6d4ae0`.
- ~~`favicon.ico` 0 byte, didaftarkan di manifest~~ → ICO asli 16/32/48 (4.7 KB).
- ~~Push handler SW tanpa pengirim~~ → server Web Push + VAPID + job antrean + UI opt-in.
- ~~`composer audit` 63 advisory (termasuk critical CVE-2026-114509)~~ → **0 advisory**.
- ~~`invocely.zip` + dump SQL berisi `.env`/APP_KEY di repo publik~~ → history dibersihkan
  (50 commit), key dirotasi, dump dihapus, `.gitignore` diperketat. Bukti:
  `docs/audit/SECURITY-INCIDENT-2026-11-29.md`.
- ~~Storage symlink rusak (typo `invoecely`)~~ → junction diperbaiki + installer
  mendeteksi link rusak.
- ~~Scheduler tanpa `withoutOverlapping()`~~ → semua command diberi guard.
- ~~Install manual banyak langkah~~ → `php artisan app:install [--demo]`.

## 1. BLOCKED — butuh kredensial / layanan eksternal

| # | Item | Dampak | Jalan keluar |
|---|---|---|---|
| B1 | Verifikasi signature webhook payment (Midtrans/Xendit/Tripay/Duitku/DOKU) | Kode + 4 test dengan fake secret; tanpa secret, callback unsigned masih diproses dengan guards | Isi secret provider per workspace, uji replay di sandbox |
| B2 | Verifikasi signature webhook billing | Sama seperti B1 | Sama |
| B3 | Kirim email nyata (invoice, reminder, reset) | `MAIL_MAILER=log` default; tidak ada pengiriman nyata teruji | SMTP prod + uji kirim + verifikasi antrean |
| B4 | WhatsApp / QRIS / AI provider / OAuth real | Alur kode ada, tidak ada kredensial untuk uji end-to-end | Kredensial sandbox provider |
| B5 | Install PWA + Web Push di device nyata (Android/iOS) | Logika teruji otomatis; perilaku OS/izin belum | Rekam uji di device, simpan bukti |

## 2. Keputusan arsitektur yang disengaja (deviasi dari misi)

| # | Item | Alasan |
|---|---|---|
| D1 | **Design system tetap Tailwind**, bukan migrasi penuh ke Tabler | 190 view konsisten pada satu sistem (palet/komponen/tipe terdefinisi di `app.css` + `tailwind.config.js`). Migrasi Tabler (berbasis Bootstrap) berarti rewrite total + risiko regresi pada seluruh alur yang baru dikeraskan, tanpa kemampuan verifikasi visual di environment ini. Mencampur keduanya dilarang misi. Ditunda sebagai proyek terpisah dengan QA visual. |
| D2 | Cross-workspace denial = 404 (scoped binding) atau 403 (guard) | Keduanya membuktikan isolasi; 404 tidak membocorkan eksistensi ID tenant lain. Test menerima keduanya secara eksplisit dan terdokumentasi. |
| D3 | Tanpa unique DB constraint baru untuk idempotensi webhook | Menghindari kegagalan migrasi pada database existing yang mungkin punya duplikat; idempotensi ditegakkan di level aplikasi (cek + row lock). Unique constraint direkomendasikan saat data sudah bersih. |
| D4 | Uang tetap `decimal(15,2)` + aritmetika float ter-rounding | Migrasi ke integer-sen/bcmath adalah refactor besar menyentuh semua service + laporan; risiko > manfaat dalam sesi ini. Inkonsistensi kapasitas quote/expense (12,2) vs invoice (15,2) tidak kritis untuk IDR. |

## 3. Risiko residual yang diterima

- **R1** LateFee compounding persen dari balance (tanpa cap) — atur kebijakan plafon sebelum pakai.
- **R2** `Quote::convertToInvoice` memakai tarif header quote untuk semua line (by design, pajak per-line quote tidak disimpan).
- **R3** Credit-note `apply` mengurangi balance tanpa menambah amount_paid (`amount_paid + balance_due ≠ total`) — konsisten internal, rekonsiliasi harus tahu.
- **R4** NPWP validator memakai checksum modulus-11 kustom (bukan checksum resmi DJP) + fallback `valid=true` offline — jangan klaim verifikasi DJP resmi.
- **R5** Tanpa SoftDeletes: hapus workspace/invoice permanen. Client ber-invoice tidak bisa dihapus (guard ramah).
- **R6** `lang/id.json` punya kunci duplikat (`Payments`/`payments`) — PHP toleran (last-wins), parser JSON ketat gagal. Bersihkan saat sentuh file itu.
- **R7** Scheduler tanpa `withoutOverlapping()`; queue/DB-cache butuh worker + cron + pruning di prod.
- **R8** Storage symlink dev rusak (typo path) — sudah diperbaiki 2026-11-29; server tetap wajib `php artisan storage:link`.
- **R9** PWA: `start_url` sudah `/dashboard`, Web Push aktif, tetapi installability + notifikasi di device nyata tetap belum diuji (B5). Transaksi offline tidak didukung (by design).
- **R10** Rate limit: login punya lockout 5x; route push punya limiter sendiri. Webhook belum di-throttle (burst provider) dan API tenant mengandalkan throttle default — tinjau sebelum traffic tinggi.

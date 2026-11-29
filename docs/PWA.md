# PWA

- **Satu partial untuk semua layout**: `resources/views/components/tabler/pwa.blade.php`
  (`<x-tabler.pwa />`) dipakai oleh `layout` (app), `guest`, `public`, dan
  `admin-layout`. Isinya: `<link rel="manifest">`, `theme-color`,
  meta iOS (`apple-mobile-web-app-*`), `apple-touch-icon`, favicon, dan
  registrasi service worker. Jadi install prompt + fallback offline aktif
  juga saat pengunjung mulai dari halaman publik/login.
- Manifest: `public/manifest.webmanifest` (`id` `/`, `start_url` `/dashboard`,
  `scope` `/`, `display` standalone, `orientation` any, ikon 192/512 + maskable
  di `public/icons/`).
- **`theme_color` tunggal**: manifest `#6d4ae0` = default `branding('primary_color')`,
  dan meta `theme-color` mengambil nilai branding yang sama. Kalau
  `primary_color` diubah lewat admin branding, meta ikut berubah tetapi
  manifest statis tetap `#6d4ae0` — ubah manual bila perlu seragam total.
- Favicon: `public/favicon.ico` (ICO asli, 16/32/48 px). Bisa diganti per
  tenant lewat Admin → Branding (`branding('favicon_path')`); partial otomatis
  memakai file itu bila ada.
- MIME: `.htaccess` memaksa `application/manifest+json` untuk `.webmanifest`.
- Service worker `public/sw.js` (v3): precache hanya aset statis publik;
  navigasi network-first + fallback `offline.html`; **`/api/` network-only
  (tidak pernah di-cache)**; hanya same-origin GET; `skipWaiting` + hapus cache lama.
- Transaksi keuangan butuh server — tidak ada antrean offline (by design).
- Setelah deploy: bump `CACHE` bila mengubah aset precache (manifest/favicon
  juga di-precache, jadi perubahan keduanya wajib bump); verifikasi
  installability di Chrome (Application → Manifest) dan uji logout/ganti akun
  (tidak boleh ada data akun lama saat offline).
- Belum ada: tombol install kustom (`beforeinstallprompt`) dan langganan push
  (handler `push` di SW sudah ada, UI subscribe belum).

## Web Push (notifikasi OS)

Beda dengan notifikasi in-app: push tampil di HP/laptop **walau aplikasi
tertutup**, dan hanya dikirim ke perangkat yang sudah opt-in.

- **UI**: kartu "Notifikasi & Aplikasi" di `/profile`
  (`resources/views/profile/partials/push-settings.blade.php`) + tombol
  "Install aplikasi" di menu profil. Logika di `resources/js/tabler.js`.
- **Perangkat**: tabel `push_subscriptions` (per user, satu baris per
  endpoint; `endpoint_hash` unik per user, key asli tidak pernah di-log).
- **Rute**: `GET /push/key`, `POST /push/subscribe`, `DELETE /push/subscribe`
  (auth + named rate limiter `push-key`/`push-subscribe`).
- **Pengirim**: `App\Services\WebPushService` (minishlink/web-push v11) —
  RFC 8030 + VAPID RFC 8292 + aes128gcm RFC 8188. Endpoint 404/410 otomatis
  dihapus dari DB.
- **Pemicu**: observer `AppNotificationObserver` — setiap notifikasi in-app
  baru otomatis di-queue ke `SendWebPushNotification`. **Butuh queue worker**
  (`php artisan queue:work`); dengan `QUEUE_CONNECTION=sync` pengiriman jalan
  di request (tidak disarankan untuk produksi).
- **Kunci VAPID**: `php artisan pwa:vapid` (idempoten; `--force` untuk rotasi,
  yang membatalkan semua subscription lama). Tanpa env, kunci dibuat otomatis
  saat subscriber pertama dan disimpan terenkripsi di `app_settings`.
  `VAPID_SUBJECT` idealnya `mailto:` atau URL kontak.
- **iOS**: push hanya jalan setelah "Add to Home Screen" (iOS 16.4+); tombol
  install Chrome/Android muncul via `beforeinstallprompt`.
- **Uji**: `tests/Feature/WebPushTest.php` (subscribe/unsubscribe, isolasi
  antar-user, kunci terenkripsi, enkripsi + delivery via fake PSR-18 client,
  prune 410).

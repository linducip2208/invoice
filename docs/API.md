# API v1

Bearer-token API untuk integrasi (plan **Business**, fitur `api_access`).
Dibuat di `/api-tokens`; token hanya ditampilkan sekali.

## Autentikasi

```http
Authorization: Bearer inv_ab12cd_<40 karakter acak>
Accept: application/json
```

- Token disimpan sebagai SHA-256 (plaintext tidak pernah disimpan).
- Terikat ke satu workspace; semua query di-scope ke workspace itu.
- Expiry opsional, ability per token (`*` atau daftar seperti `invoices.read`).
- Rate limit: 60 request/menit per token.
- Status: `401` token salah/expired/revoked, `403` plan tanpa `api_access`
  atau ability kurang.

## Endpoint

### `GET /api/v1/me`

```bash
curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  https://domain/api/v1/me
```

```json
{
  "data": {
    "workspace": { "id": 1, "name": "Demo Company", "currency": "IDR" },
    "user": { "id": 1, "name": "Demo User", "email": "demo@invocely.test" },
    "token": { "name": "Integrasi", "abilities": ["*"] }
  }
}
```

### `GET /api/v1/invoices`

Query: `status` (draft/sent/paid/...), `per_page` (1-100, default 25).

```bash
curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  "https://domain/api/v1/invoices?status=sent&per_page=10"
```

```json
{
  "data": [
    {
      "id": 12,
      "invoice_no": "INV-20261129-0012",
      "status": "sent",
      "total": "1500000.00",
      "amount_paid": "0.00",
      "balance_due": "1500000.00",
      "currency": "IDR",
      "issue_date": "2026-11-29T00:00:00.000000Z",
      "due_date": "2026-12-29T00:00:00.000000Z",
      "client": "PT Contoh"
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

Hanya field aman yang diekspos (tanpa items, catatan internal, token, dsb).

## Webhook keluar

Daftarkan di `/tenant-webhooks`. Event yang tersedia:
`invoice.created`, `invoice.sent`, `invoice.paid`, `invoice.viewed`,
`payment.received`, `client.created`.

Pengiriman lewat queue (retry 3x, backoff 5s/30s), body JSON:

```json
{
  "event": "invoice.paid",
  "sent_at": "2026-11-29T10:00:00+07:00",
  "data": { "id": 12, "invoice_no": "INV-...", "status": "paid", "total": "1500000.00" }
}
```

Header:

```http
X-Invocely-Event: invoice.paid
X-Invocely-Signature: sha256=<hex hmac-sha256 dari raw body, key = secret webhook>
```

Verifikasi (PHP):

```php
$raw = file_get_contents('php://input');
$expected = 'sha256=' . hash_hmac('sha256', $raw, $webhookSecret);

if (! hash_equals($expected, $_SERVER['HTTP_X_INVOCELY_SIGNATURE'] ?? '')) {
    http_response_code(401);
    exit;
}
```

Balas `2xx` cepat; kerja berat lakukan async. Kegagalan menaikkan
`failure_count` dan di-retry oleh queue worker.

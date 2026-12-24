# Warung Bang Uzi – Backend (Lumen)

Backend REST API untuk aplikasi order mandiri Warung Bang Uzi: pengunjung scan QR meja, memesan, dan bayar
dengan QRIS dinamis. Kasir, dapur, dan owner memakai panel staf.

- Spesifikasi: PRD & ERD (16 Nov 2026)
- Kontrak API dengan frontend: `../warung-bang-uzi/docs/api-contract.md`
- Stack: Lumen 10, MySQL 8, JWT (`tymon/jwt-auth`), Guzzle (Midtrans)

## Menjalankan

```bash
composer install
cp .env.example .env          # isi APP_KEY, JWT_SECRET, DB_PASSWORD, MOCK_CALLBACK_TOKEN
php artisan migrate --seed    # 9 tabel ERD + order_sequences, data sama dengan mock frontend
php -S localhost:8000 -t public
php artisan schedule:work     # job rekonsiliasi pembayaran tiap 1 menit (terminal lain)
```

Generate secret:

```bash
php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'   # APP_KEY
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'                    # JWT_SECRET
php -r 'echo bin2hex(random_bytes(16)), PHP_EOL;'                    # MOCK_CALLBACK_TOKEN
```

Database: `warung_bang_uzi_db` di `localhost:2010` (lihat `.env`).

Frontend (`warung-bang-uzi/.env`):

```env
VITE_USE_MOCK_API=false
VITE_API_BASE_URL=/api
VITE_API_PROXY_TARGET=http://localhost:8000
```

Production: arahkan cron ke `* * * * * php artisan schedule:run`, isi `CORS_ALLOWED_ORIGINS` dengan domain
frontend, set `APP_DEBUG=false`, dan pakai HTTPS.

### Akun seed (password `warung123`)

| Email | Peran | Aktif |
|---|---|---|
| uzi@contoh.id | owner | ya |
| rina@contoh.id | kasir | ya |
| dimas@contoh.id | kasir | tidak |
| sari@contoh.id | dapur | ya |
| agus@contoh.id | dapur | ya |

QR meja A5: `/t/m4n8b2v6c0x3z7l1k5j9h3g7f1d5s9a2` (B3 nonaktif).

## Pembayaran QRIS

`PAYMENT_PROVIDER` menentukan gateway:

| Nilai | Kegunaan |
|---|---|
| `mock` | Development tanpa kredensial. Membuat string QRIS berformat EMVCo (dengan CRC) yang bisa dirender frontend, tetapi tidak menerima uang sungguhan |
| `midtrans` | Midtrans Core API (`payment_type: qris`). Isi `MIDTRANS_SERVER_KEY`, `MIDTRANS_IS_PRODUCTION` |

Webhook gateway: `POST /api/payments/callback/{provider}`. Hanya provider aktif yang diterima.
Untuk Midtrans, set Payment Notification URL ke `https://<domain-api>/api/payments/callback/midtrans`.

### Mensimulasikan pembayaran (mode mock)

Sesuai kontrak, tidak ada endpoint `__dev/simulate` di Lumen. Gunakan salah satu:

```bash
# CLI: provider_ref atau order_code (payment terakhir)
php artisan payments:simulate UZI261117-0001 paid      # paid | failed | expired

# Atau webhook mock, dengan token rahasia dari .env
curl -X POST localhost:8000/api/payments/callback/mock \
  -H "Content-Type: application/json" -H "X-Callback-Token: $MOCK_CALLBACK_TOKEN" \
  -d '{"provider_ref":"MOCK...","status":"paid","amount":60000}'
```

### Alur status

- Webhook, tombol "Cek status" kasir, job rekonsiliasi, dan kedaluwarsa saat polling memakai satu fungsi yang sama
  (`PaymentService::applyStatus`), dengan row lock dan idempoten pada `provider_ref`.
- Semua webhook dicatat mentah di `payment_callbacks` sebelum diproses. `processed = 1` bila mengubah status.
- Nominal callback yang tidak sama dengan `payments.amount` ditolak (dicatat di log).
- QRIS yang lewat `expires_at` langsung ditandai `expired` saat order di-poll, jadi pengunjung tidak perlu menunggu job.
- Bila pembayaran ternyata lunas setelah QRIS ditandai kedaluwarsa (callback terlambat), pembayaran tetap diakui
  dan order menjadi `dibayar`, karena uangnya sudah masuk. QRIS lain yang masih pending untuk order itu dimatikan.

## Struktur

```
app/
  Console/Commands/      payments:reconcile, payments:simulate
  Http/Controllers/      Auth, Public, PublicOrder, StaffOrder, Kitchen, MenuItem, Category, Table, User, PaymentCallback
  Http/Middleware/       Authenticate (JWT + cek is_active dari DB), RequireRole, Cors
  Models/                User, DiningTable, Category, MenuItem, Order, OrderItem, Payment, PaymentCallback, OrderStatusLog
  Services/
    OrderService.php     validasi item, quote, buat order, nomor urut harian, batal, transisi dapur
    PaymentService.php   buat QRIS, webhook, rekonsiliasi, kedaluwarsa
    MenuImageStorage.php unggah foto menu (data URL → public/storage/menu)
    Payment/             PaymentGateway (interface), MockGateway, MidtransGateway
config/                  app, auth, jwt, database, payment, cors
routes/api.php           semua route di bawah prefix /api
```

## Catatan implementasi kontrak

- Uang dikirim sebagai string `"25000.00"` (`decimal:2`), sesuai checklist kontrak. Frontend menerima string ataupun number.
- Timestamp disimpan dalam UTC. "Hari ini", tanggal di `order_code`, dan `?date=` memakai `Asia/Jakarta`.
- `order_code` = `UZI` + `YYMMDD` + `-` + 4 digit, dari tabel `order_sequences` dengan `SELECT ... FOR UPDATE`.
- Rate limit order QR: 5 per meja per menit (cache, `ORDER_RATE_LIMIT_PER_MINUTE`).
- Bila gateway gagal membuat QRIS saat order dibuat, order dihapus lagi dan API mengembalikan 502, supaya
  pengunjung bisa mencoba ulang tanpa order yatim.
- Pajak: `TAX_RATE` (default 0, menunggu keputusan owner soal PB1/service).
- Batas waktu QRIS: `QRIS_TTL_MINUTES` (default 15).

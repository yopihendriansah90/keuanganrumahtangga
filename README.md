# Harmoni Kas

Harmoni Kas adalah buku kas untuk pasangan. Aplikasi Laravel 13 ini mencatat kas, dompet, transfer, tabungan impian, dan laporan bulanan. Bot Telegram menerima teks dan foto nota untuk ditinjau sebelum masuk ke buku kas.

## Jalankan secara lokal

Siapkan PHP 8.3 atau lebih baru dengan ekstensi PDO MySQL, Composer, Node.js 22.12 atau lebih baru, dan MySQL 8. Buat dua database dari klien MySQL.

~~~sql
CREATE DATABASE harmoni_kas CHARACTER SET utf8mb4;
CREATE DATABASE harmoni_kas_test CHARACTER SET utf8mb4;
~~~

Salin `.env.example` ke `.env` dan sesuaikan port MySQL. Nilai contoh memakai `root` dan kata sandi kosong untuk pengembangan lokal. Jika port 3306 sudah terpakai, MySQL lokal dapat dipetakan ke port lain melalui `DB_PORT`.

~~~sh
composer install
php artisan key:generate
php artisan migrate
npm ci
composer dev
~~~

Buka [Harmoni Kas lokal](http://127.0.0.1:8000) dan daftar rumah tangga. `composer dev` menjalankan Laravel, worker antrean, dan Vite. Untuk mencoba aset produksi, jalankan `npm run build` dan `php artisan serve` dengan server Vite berhenti.

## Pengujian

- Jalankan `php artisan test` untuk tes integrasi Laravel. Suite memakai `harmoni_kas_test`, terpisah dari database pengembangan.
- Jalankan `npm run test:browser` saat aplikasi lokal aktif. Gunakan `HARMONI_QA_URL` jika port berbeda. Vibium membuat akun uji baru dan menyimpan tangkapan layar di `storage/app/private/qa/`.
- Gunakan [CHECKLIST.md](CHECKLIST.md) untuk skenario QA dan [SPEC.md](SPEC.md#acuan-uiux-v1) untuk acuan visual.

## Telegram dan Groq

Isi `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME` (tanpa `@`), `TELEGRAM_WEBHOOK_SECRET`, dan `GROQ_API_KEY` di lingkungan yang menjalankan Laravel. `GROQ_MODEL` memilih model vision. Daftarkan URL HTTPS `/webhooks/telegram` sebagai webhook bot dengan `secret_token` yang sama. Jalankan worker database dengan `php artisan queue:work --tries=3 --timeout=85`.

Di web, buka **Integrasi Telegram** dan buat kode. Kirim perintah tautan di chat privat bot. Kirim pemasukan atau pengeluaran sebagai teks atau foto nota. Pilih dompet dan kategori, koreksi draf jika diperlukan, lalu konfirmasi catatan.

Pada staging dan produksi, pakai akun layanan MySQL khusus, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`. Jalankan `php artisan schedule:run` setiap menit agar kode dan draf kedaluwarsa dihapus. Gunakan [dokumentasi Telegram](https://core.telegram.org/bots/api#setwebhook) untuk pendaftaran webhook dan [dokumentasi vision Groq](https://console.groq.com/docs/vision) untuk konfigurasi model.

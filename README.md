# Harmoni Kas

Harmoni Kas adalah buku kas untuk pasangan. Aplikasi Laravel 13 ini mencatat kas, dompet, transfer, tabungan impian, dan laporan bulanan. Setiap rumah tangga memakai bot Telegram sendiri untuk mengelola keuangan lewat menu, teks, dan foto nota, dengan konfirmasi sebelum perubahan disimpan.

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

## Mengisi nominal Rupiah

Kolom uang menampilkan awalan **Rp** dan menambahkan titik ribuan saat Anda mengetik: `1000000` menjadi `1.000.000`. Anda juga dapat menempelkan `1.000.000` atau `Rp 1.000.000`. Gunakan rupiah bulat tanpa desimal atau singkatan. Nominal transaksi dan target minimal Rp 1; saldo awal serta biaya admin boleh kosong atau nol. Batas setiap nominal adalah Rp 999.999.999.999.999. Nomor rekening tetap diisi sesuai identitas aslinya.

## Pengujian

- Jalankan `php artisan test` untuk tes integrasi Laravel. Suite memakai `harmoni_kas_test`, terpisah dari database pengembangan.
- Jalankan `npm run test:browser` saat aplikasi lokal aktif. Gunakan `HARMONI_QA_URL` jika port berbeda. Vibium membuat akun uji baru dan menyimpan tangkapan layar di `storage/app/private/qa/`.
- Jalankan `npm run test:telegram-browser` untuk pengaturan bot/AI dan pairing dua tenant di desktop/ponsel. Pengujian membuat database `harmoni_kas_browser_test` dan server lokal sementara, memakai Telegram/Groq tiruan, serta tidak mengubah kredensial aplikasi pengembangan.
- Gunakan [CHECKLIST.md](CHECKLIST.md) untuk skenario QA dan [SPEC.md](SPEC.md#acuan-uiux-v1) untuk acuan visual.

## Telegram dan Groq per rumah tangga

1. Pengelola aplikasi menetapkan `TELEGRAM_WEBHOOK_BASE_URL` ke URL HTTPS publik. Nilainya hanya alamat dasar, tanpa `/webhooks/telegram`. `GROQ_MODEL` memilih model yang mendukung teks dan vision; cocokkan model dengan akun Groq saat aktivasi.
2. Suami membuat bot sendiri melalui BotFather, lalu membuka **Integrasi Telegram** untuk memasukkan token bot dan kunci API Groq milik keluarga. Identitas bot diverifikasi, webhook/menu didaftarkan, dan kredensial disimpan terenkripsi. Gunakan **Uji koneksi AI** untuk memeriksa kunci; uji foto nota untuk memastikan model vision dapat dipakai.
3. Suami dan istri login dengan akun masing-masing, memilih **Buat kode pairing saya**, lalu mengirim `/tautkan KODE` ke bot yang tercantum. Kode berlaku 10 menit, sekali pakai, dan hanya berlaku pada bot keluarga tersebut. Putus pairing hanya melepas akun anggota yang melakukannya.
4. Jalankan worker `php artisan queue:work --tries=3 --timeout=85` dan scheduler `php artisan schedule:run` setiap menit. Scheduler membersihkan kode/draf yang kedaluwarsa.

Gunakan `/menu` untuk pemasukan/pengeluaran, transfer dan biaya, setor/tarik tabungan, membuat/edit dompet serta kategori, membuat target, dan membatalkan transaksi. Bot juga menerima satu kegiatan per pesan seperti `beli makan 50rb` atau `transfer 500rb dari BCA ke tunai, biaya 2.500`, serta foto nota belanja. Menu bertahap tetap tersedia tanpa AI. Bot meminta isian yang belum jelas dan konfirmasi ringkasan; draf berlaku 15 menit sejak dibuat. Gunakan **Ubah** untuk koreksi atau `/batal` untuk membatalkan draf. `/batalkan` membalik transaksi tersimpan sesuai izin dan saldo.

Perintah pemeriksaan yang tersedia saat ini: `/saldo`, `/riwayat` (10 transaksi per halaman), `/ringkasan 2026-12`, dan `/laporan 2026-12` untuk PDF langsung. Periode bawaan mengikuti bulan berjalan Asia/Jakarta. Laporan memakai data dan perhitungan yang sama dengan web. Perluasan di bawah belum tersedia pada runtime.

## Rencana ekspor dan asisten Telegram

**Status 6 Desember 2026: spesifikasi dan backlog sudah disusun; fitur berikut belum diimplementasikan atau diuji.** Kebutuhan/desain ada pada [AC-30 sampai AC-37](SPEC.md#ekspor-dan-asisten-telegram-ac-30ac-37), pekerjaan pada [T-28 sampai T-35](TASKS.md#backlog-ekspor-dan-asisten-telegram), dan verifikasi pada [U-30 sampai U-39](CHECKLIST.md#pengujian-ekspor-dan-asisten-telegram). Hasil pengujian integrasi tenant sebelumnya tidak mencakup perluasan ini.

Perilaku yang ditargetkan setelah rilis:

| Permintaan | Hasil yang direncanakan |
|---|---|
| `rekapan buku kas bulan ini` atau `/laporan` | Bot menyebut periode dan menanyakan **PNG**, **PDF**, atau **Batal**. |
| `/laporan 2026-12 png` | Buku kas lengkap dikirim sebagai file PNG asli, beberapa halaman bila panjang. |
| `/laporan 2026-12 pdf` | PDF dikirim langsung dari snapshot laporan. |
| `/help` atau `/bantuan` | Panduan fitur, contoh perintah, dan tombol tindakan tanpa membutuhkan AI. |
| `bagaimana cara transfer?` | AI menjelaskan fitur berdasarkan panduan yang tersedia. |
| `/tanya pengeluaran makan bulan ini berapa?` | Jawaban dari data keuangan keluarga dengan periode/filter yang jelas. |
| `bandingkan pengeluaran istri bulan ini dan bulan lalu` | Perbandingan yang dihitung server; pertanyaan lanjutan dapat memakai konteks anggota selama 15 menit. |

`/ringkasan` tetap berupa teks. Anggota dapat menanyakan seluruh data keuangan keluarganya sesuai izin baca buku kas; akses ini tidak mencakup kredensial, tabel sistem, atau profil/langganan. Server memvalidasi permintaan dan menjalankan kueri terbatas pada tenant. Pertanyaan tidak menjalankan SQL bebas atau perubahan keuangan; pencatatan tetap membutuhkan draf dan konfirmasi.

PNG berisi ringkasan dan semua rincian buku kas dengan nomor halaman, bukan hanya kartu total. PNG dikirim sebagai lampiran `image/png` agar kualitas asli dipertahankan. PDF/PNG memakai snapshot yang sama; transaksi setelah waktu snapshot memerlukan laporan baru. Pilihan format kedaluwarsa setelah 15 menit. Panduan, pertanyaan, dan ekspor tidak mengganti draf transaksi yang sedang dikerjakan.

Persiapan operasi untuk implementasi mendatang: pastikan PHP GD mendukung FreeType, font TTF laporan dapat dibaca worker, penyimpanan privat dapat ditulis, serta worker dan scheduler aktif. Antrean akan membuat/mengirim berkas di luar lock ledger, mencatat progres tiap halaman, dan membersihkan berkas/snapshot setelah satu jam. Setelah kode/migrasi perluasan tersedia, jalankan migrasi, restart worker, serta sinkronisasi menu bot melalui prosedur operasional yang sudah ada. Panduan ini tidak menambahkan perintah Artisan baru.

Saat pengiriman gagal sebagian, bot ditargetkan melanjutkan halaman yang belum diketahui berhasil. Jika timeout membuat hasil kirim tidak pasti, bot akan menghentikan retry halaman tersebut dan memberi penjelasan; pengguna perlu memeriksa chat sebelum meminta laporan baru. Jika berkas sudah dibersihkan atau pairing/bot berubah, diperlukan permintaan baru. Panduan deterministik serta perintah ekspor tetap dapat digunakan tanpa Groq; pertanyaan bahasa alami/AI memerlukan kunci tenant. Verifikasi pengiriman Telegram dan kualitas jawaban Groq riil dilakukan di staging sebelum fitur dinyatakan siap.

## Tunnel HTTPS untuk pengembangan lokal

Dengan aplikasi lokal aktif di port 8000 dan `cloudflared` tersedia, jalankan:

~~~sh
cloudflared tunnel --url http://127.0.0.1:8000
~~~

Isi URL HTTPS yang dihasilkan pada `TELEGRAM_WEBHOOK_BASE_URL` di `.env`, lalu:

~~~sh
php artisan config:clear
php artisan telegram:sync-webhooks --all
php artisan queue:restart
php artisan telegram:check
~~~

URL tunnel sementara dapat berubah; ulangi pembaruan alamat dan sinkronisasi jika berubah. Perintah `telegram:check --tenant=ID` menampilkan status tersimpan tanpa rahasia; `telegram:sync-webhooks --tenant=ID` menyinkronkan satu tenant. Pemeriksaan status belum membuktikan worker atau model vision berfungsi: kirim chat/foto, konfirmasi draf, dan cocokkan buku kas web. Aktifkan `APP_DEBUG=false` sebelum aplikasi dapat diakses publik. Pada staging/produksi gunakan akun MySQL khusus dan cookie HTTPS (`SESSION_SECURE_COOKIE=true`).

## Migrasi integrasi lama

Jalankan `php artisan migrate` lalu `php artisan queue:restart`. Ledger dan saldo tetap dipertahankan. Token global dari `.env` tidak lagi dipakai untuk bot/Groq; pemilik tenant mengatur kredensial melalui web dan setiap anggota melakukan pairing ulang. Webhook lama tanpa identifier tenant ditolak, dan job lama tidak dapat memproses data. Simpan `APP_KEY` dengan aman dan pertahankan nilainya agar kredensial terenkripsi tetap dapat dibaca.

Rotasi token bot dengan identitas yang sama mempertahankan pairing, tetapi membatalkan kode, draf, dan job lama. Bot yang berbeda memerlukan pairing ulang semua anggota. Satu identitas bot hanya dapat dimiliki satu tenant. Menonaktifkan bot membatalkan pairing dan mencoba melepas webhooknya.

Pengujian lokal menggunakan layanan tiruan. Aktivasi riil menunggu URL HTTPS, token bot, dan kunci Groq yang diatur tenant. Lihat [CHECKLIST.md](CHECKLIST.md#pengujian-telegram-saas) untuk bukti dan cakupan verifikasi.


## Atribusi

Ikon antarmuka menggunakan Font Awesome Free oleh Fonticons, Inc., berlisensi [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Font dan kode paket mengikuti lisensi SIL OFL 1.1 dan MIT.
#   k e u a n g a n r u m a h t a n g g a  
 
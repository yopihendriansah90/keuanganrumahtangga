# Spesifikasi SaaS Keuangan Rumah Tangga

Status: draf V1 untuk tim developer dan QA.

## Tujuan dan pengguna utama

Membantu pasangan suami istri, terutama rumah tangga muda, mencatat pemasukan, pengeluaran, perpindahan saldo, dan tabungan impian dalam satu buku kas. Pasangan dapat mencatat melalui web, chat teks Telegram, atau foto nota Telegram. Keberhasilan V1 diukur dengan catatan yang dapat ditelusuri, saldo dompet yang konsisten, dan laporan PDF yang cocok dengan buku kas. Setiap rumah tangga hanya dapat mengakses datanya sendiri.

## Alur pengguna

1. Suami mendaftarkan akun dan nama rumah tangga, lalu membuat satu akun istri. Istri masuk dengan akun sendiri dan mengganti kata sandi awal.
2. Pasangan menyiapkan dompet, saldo awal jika ada, dan kategori. Mereka mencatat pemasukan, pengeluaran, atau transfer dan melihat hasilnya di buku kas keluarga.
3. Pengguna membuat target tabungan impian, menghubungkan dompet khusus, lalu menyetor atau menarik dana. Progres mengikuti saldo dompet.
4. Masing-masing pasangan dapat membuat kode pairing di web dan mengirimkannya ke bot melalui chat privat. Setelah tertaut, pengguna mengirim teks atau foto nota. Bot membuat draf, meminta informasi yang kurang, dan menyimpan transaksi setelah pengguna mengonfirmasi.
5. Pengguna memilih bulan, memeriksa saldo pembuka dan penutup, membuka pratinjau laporan, lalu mengunduh PDF.

## Kebutuhan yang sudah jelas dan kriteria penerimaan

Bagian ini menetapkan ruang lingkup fungsional V1. Setiap ID terhubung ke tugas di [TASKS.md](TASKS.md) dan pemeriksaan QA di [CHECKLIST.md](CHECKLIST.md).

| ID | Fitur | Kriteria penerimaan |
|---|---|---|
| AC-01 | Akun keluarga | Diberikan pendaftaran yang valid, ketika suami mengisi nama rumah tangga, akun suami dan rumah tangga dibuat bersama. Ketika suami membuat akun istri dengan email dan kata sandi awal, istri dapat login. Dua permintaan pembuatan akun istri yang bersamaan tetap menghasilkan paling banyak satu akun istri. |
| AC-02 | Privasi dan hak transaksi | Diberikan dua rumah tangga, ketika suami atau istri membuka buku kas atau PDF, ia dapat melihat transaksi seluruh keluarganya. Akses keluarga lain ditolak. Pemasukan dan pengeluaran hanya dapat dicatat pada dompet pribadi sendiri atau dompet bersama, dari web, teks Telegram, maupun foto nota. |
| AC-03 | Dompet dan kategori | Pengguna melihat tabel dompet dengan pencarian nama dan filter kepemilikan, serta daftar kategori pemasukan dan pengeluaran di halaman tersendiri. Form tambah dan edit terbuka di modal. Pengguna dapat membuat dompet tunai, e-wallet, atau bank dengan kepemilikan suami, istri, atau bersama. Dua rekening sebank dengan nomor berbeda dapat dipilih terpisah. Pengguna dapat mengedit nama dan identitas rekening dompet sendiri atau bersama tanpa mengubah saldo, tipe, atau kepemilikan. Kategori tersedia untuk keluarga tersebut. Kedua pasangan dapat mengubah nama kategori, dengan jenis tetap. Jika simpan gagal, modal yang sama terbuka membawa isian dan pesan validasi. |
| AC-04 | Pemasukan dan pengeluaran | Tombol Catat Transaksi membuka modal untuk memilih jenis, nominal, dompet, kategori, dan keterangan. Pilihan kategori mengikuti jenis yang dipilih. Setelah simpan, halaman asal dimuat ulang dengan konfirmasi. Jika validasi gagal, modal terbuka dengan isian dan pesan terkait. Diberikan saldo Rp200.000, pemasukan Rp50.000 dan pengeluaran Rp30.000 menghasilkan saldo Rp220.000. Keduanya terlihat di buku kas. Pengeluaran melebihi saldo ditolak tanpa mengubah buku kas. |
| AC-05 | Transfer dan biaya admin | Diberikan saldo asal Rp200.000 dan saldo tujuan Rp10.000, ketika pengguna berwenang mentransfer Rp50.000 dengan biaya Rp2.500, saldo menjadi Rp147.500 dan Rp60.000. Dompet pribadi pasangan boleh menjadi penerima dalam keluarga yang sama. Biaya dicatat sekali pada dompet asal. Transfer tanpa biaya menjaga total kas keluarga. Saldo asal yang kurang dari pokok plus biaya membuat seluruh transfer ditolak. |
| AC-06 | Koreksi | Diberikan transaksi tersimpan, ketika pencatat yang masih berwenang membatalkannya, transaksi asli tetap terlihat dan efeknya dibalik sekali. Pembatalan transfer membalik pokok dan biaya sekaligus. Jika ada saldo yang akan menjadi negatif, pembatalan ditolak sepenuhnya. Transaksi pengganti dapat dicatat secara terpisah. |
| AC-07 | Tabungan impian | Diberikan target Rp100.000.000 yang terhubung ke satu dompet khusus, ketika pengguna menyetor Rp2.000.000 dan menarik Rp500.000, progres menjadi Rp1.500.000. Satu dompet hanya dapat terhubung ke satu target aktif. Setoran dan penarikan mengikuti hak atas dompet asal. Transaksi harian pada dompet khusus ditolak. |
| AC-08 | Pairing Telegram | Diberikan kode dari web, ketika kode valid dikirim melalui chat privat bot, Telegram tertaut ke akun yang membuat kode. Kode kedaluwarsa atau sudah dipakai ditolak. Setelah tautan diputus, draf dari tautan itu tidak dapat dikonfirmasi. |
| AC-09 | Chat teks Telegram | Diberikan akun tertaut, ketika pengguna mengirim `beli makan bubur bareng istri 50.000`, bot menawarkan pengeluaran Rp50.000 dengan deskripsi yang sesuai dan kategori Makan bila tersedia. `50ribu`, `50rb`, `50k`, dan `50K` menghasilkan nominal yang sama. Bot meminta pilihan jika kategori atau dompet belum jelas. Hanya konfirmasi pemilik draf yang dapat menyimpan transaksi, dan pengulangan konfirmasi tetap menghasilkan satu catatan. |
| AC-10 | Buku kas dan PDF | Diberikan saldo akhir Januari Rp220.000, ketika Februari dibuka, saldo awalnya Rp220.000. Tabel menampilkan nomor urut mulai dari 1 pada periode terpilih, tanggal, keterangan, dompet, kategori jika berlaku, pencatat, mutasi, dan saldo berjalan. Pratinjau dan PDF bulan terpilih memakai transaksi, nomor urut, serta saldo pembuka dan penutup yang sama dengan buku kas. Pokok transfer internal tidak masuk total pemasukan atau pengeluaran keluarga. Biaya admin masuk sekali. |
| AC-11 | Profil dan status langganan | Diberikan suami atau istri yang login, ketika profil dibuka, pengguna melihat nama rumah tangga, anggota, dan status langganan `Gratis`. |
| AC-12 | Ekstraksi foto nota | Diberikan satu foto nota belanja yang terbaca, ketika foto dikirim ke bot, sistem otomatis membuat satu draf pengeluaran. Gunakan total akhir setelah pajak dan diskon. AI merangkum belanja dari nama toko dan barang utama yang terbaca serta menyarankan satu kategori bila ada padanan. Jika subtotal Rp100.000, diskon Rp10.000, pajak Rp5.000, total Rp95.000, uang tunai Rp100.000, dan kembalian Rp5.000, nominal draf adalah Rp95.000. |
| AC-13 | Tinjau dan simpan nota | Diberikan draf nota, ketika pengguna meninjaunya, ia dapat mengoreksi nominal dan deskripsi serta memilih kategori dan dompet yang diizinkan. Setelah konfirmasi sah, satu pengeluaran muncul di buku kas dengan nilai yang ditinjau. Pengiriman ulang update Telegram atau konfirmasi tidak membuat draf atau transaksi ganda. |
| AC-14 | Nota gagal dibaca | Diberikan foto buram, total terpotong atau ambigu, gambar yang bukan nota, atau kegagalan Groq, ketika pemrosesan selesai, bot menjelaskan kendalanya dan menawarkan foto ulang atau input teks. Saldo dan buku kas tetap sama. Instruksi yang tercetak di foto diperlakukan sebagai isi nota dan tidak dapat menjalankan tindakan. |

## Acuan UI/UX V1

Gunakan [sistem desain Harmoni Kas](referensi%20desain/harmoni_kas/DESIGN.md) untuk palet teal, tipografi Plus Jakarta Sans untuk judul dan Inter untuk teks serta tabel, dan komponen bersama seperti kartu, tombol, input, serta modal. Pakai angka tabular untuk nominal rupiah. Tampilkan label kepemilikan Bersama, Suami, atau Istri serta label jenis transaksi agar maknanya tetap terbaca tanpa mengandalkan warna.

Gunakan `code.html` untuk membaca susunan komponen dan `screen.png` untuk meninjau hierarki visual. Perilaku dan data aplikasi mengikuti kriteria penerimaan V1. Contoh seperti auto-debit, sinkronisasi bank, unggah nota dari web, dan tanda tangan PDF berada di luar lingkup V1.

| Layar atau referensi | Aset | Penerapan V1 |
|---|---|---|
| Dashboard Modern Redesign | [HTML](referensi%20desain/dashboard_utama_harmoni_kas_modern_redesign/code.html) · [Screenshot](referensi%20desain/dashboard_utama_harmoni_kas_modern_redesign/screen.png) | Acuan utama dashboard. Tampilkan ringkasan kas keluarga, pemasukan dan pengeluaran bulan terpilih, kelompok dompet, progres tabungan, dan transaksi terkini dengan tautan ke buku kas bulanan. |
| Dashboard awal | [HTML](referensi%20desain/dashboard_utama_harmoni_kas/code.html) · [Screenshot](referensi%20desain/dashboard_utama_harmoni_kas/screen.png) | Gunakan kartu nota sebagai acuan urutan informasi draf. Di chat privat Telegram, tampilkan nama toko bila terbaca, total akhir, deskripsi, serta pilihan kategori dan dompet yang diizinkan. Sediakan koreksi dan konfirmasi sesuai AC-12 hingga AC-14. |
| Dompet & Rekening Pasangan | [HTML](referensi%20desain/dompet_rekening_pasangan_ac_02_ac_03_harmoni_kas/code.html) · [Screenshot](referensi%20desain/dompet_rekening_pasangan_ac_02_ac_03_harmoni_kas/screen.png) | Gunakan ringkasan saldo dan label kepemilikan sebagai acuan. Tampilkan daftar dompet dalam tabel dengan aksi sesuai hak akses. Dompet pribadi pasangan boleh dipilih sebagai tujuan transfer dalam rumah tangga yang sama (AC-02, AC-03, AC-05). |
| Tabungan Impian | [HTML](referensi%20desain/tabungan_impian_ac_07_harmoni_kas/code.html) · [Screenshot](referensi%20desain/tabungan_impian_ac_07_harmoni_kas/screen.png) | Tampilkan kartu target dengan saldo terkumpul, nominal target, persentase, dan status dompet khusus. Sediakan setoran, penarikan, serta riwayat mutasi. Hitung progres dari saldo dompet khusus (AC-07). |
| Buku Kas Bulanan | [HTML](referensi%20desain/buku_kas_bulanan_ac_10_harmoni_kas/code.html) · [Screenshot](referensi%20desain/buku_kas_bulanan_ac_10_harmoni_kas/screen.png) | Tampilkan pemilih bulan, saldo pembuka dan penutup, ringkasan pemasukan dan pengeluaran, serta tabel dengan saldo berjalan. Bedakan pokok transfer internal dan biaya admin. Tampilkan transaksi asli yang dibatalkan serta mutasi pembalikannya (AC-05, AC-06, AC-10). |
| Pratinjau Ekspor PDF | [HTML](referensi%20desain/buku_kas_bulanan_modal_pratinjau_ekspor_pdf_ac_10/code.html) · [Screenshot](referensi%20desain/buku_kas_bulanan_modal_pratinjau_ekspor_pdf_ac_10/screen.png) | Buka modal dari aksi ekspor di buku kas. Tampilkan periode dan isi laporan dengan aksi **Tutup** dan **Unduh PDF**. Pratinjau dan unduhan memakai data serta perhitungan buku kas untuk bulan terpilih (AC-10). |

Gunakan navigasi dan pola formulir yang sama untuk layar tanpa prototipe, seperti akun, pencatatan kas, integrasi Telegram, dan profil. Susun kartu dalam kisi di layar lebar dan satu kolom di ponsel. Jika tabel perlu digulir mendatar, batasi gulir pada area tabel dan pastikan semua kolom dapat dijangkau.

Sediakan fokus keyboard yang terlihat dan label yang jelas pada kontrol. Saat modal dibuka, pindahkan fokus ke dalam modal, izinkan penutupan dengan Escape, dan kembalikan fokus ke tombol pembuka. Beri petunjuk tindakan saat data kosong, tampilkan status saat memuat, jelaskan cara memulihkan kegagalan, dan tampilkan keberhasilan setelah tindakan tersimpan.

## Asumsi draf V1

- Gunakan Bahasa Indonesia, rupiah bulat, dan zona waktu `Asia/Jakarta`. Saldo awal dicatat sekali per dompet dan masuk ke kas tanpa dimasukkan ke total pemasukan. Transaksi memakai tanggal pencatatan. Pembatalan memakai tanggal pembatalan. Tanggal pada nota, bila terbaca, tampil sebagai referensi di draf.
- Istri mengganti kata sandi awal pada login pertama. Dompet yang baru dihubungkan ke target dimulai dari saldo nol. Saldo tabungan tetap masuk total kas keluarga. Aksi pembatalan tersedia untuk pencatat asli yang masih memiliki hak atas dompet asal, dengan validasi saldo di semua dompet yang terdampak.
- V1 memakai satu bot, satu tautan Telegram per akun web, kode sekali pakai yang berlaku 10 menit, dan draf yang berlaku 15 menit sejak siap ditinjau. Telegram menerima pemasukan dan pengeluaran lewat teks serta nota belanja rupiah yang dikirim sebagai foto privat. Transfer, tabungan, dan koreksi tersedia di web.
- Foto dipakai sementara untuk ekstraksi dan dilepas setelah pemrosesan. Aplikasi menyimpan hasil yang dikonfirmasi sebagai transaksi biasa. Arsip foto, unggahan nota PDF, chat suara, sinkronisasi bank atau e-wallet, dan pembayaran premium ditunda.

## Batas teknis

- Gunakan Laravel 13 dan MySQL. Laravel AI SDK menangani integrasi Groq. Laravel Boost menjadi dependensi pengembangan. Web dan Telegram memakai layanan transaksi Laravel yang sama dan menyimpan catatan ke MySQL. Transaksi yang dikonfirmasi di Telegram muncul ketika buku kas web dimuat ulang. Gunakan transaksi database untuk menjaga saldo dan buku kas konsisten saat permintaan gagal, diulang, atau berjalan bersamaan. [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk) · [Laravel Boost](https://laravel.com/docs/13.x/boost)
- Untuk MySQL lokal, gunakan `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_USERNAME=root`, dan `DB_PASSWORD=` di konfigurasi lingkungan Laravel. Pengujian memakai database terpisah dari database pengembangan. Staging dan produksi memakai akun aplikasi khusus dengan kata sandi dan hak akses sesuai kebutuhan.
- Gunakan Vite dengan plugin resmi Laravel untuk memuat dan memperbarui aset frontend saat pengembangan serta membangun aset CSS dan JavaScript untuk produksi. [Vite di Laravel 13](https://laravel.com/docs/13.x/vite)
- Gunakan Vibium untuk uji alur web ujung ke ujung dan audit fungsional di browser. Catat skenario, hasil, dan bukti browser. Gunakan pengujian Laravel dan MySQL untuk validasi backend, transaksi bersamaan, dan integrasi di luar browser. [Dokumentasi Vibium](https://vibium.com/docs/)
- Webhook HTTPS memverifikasi token rahasia Telegram. Untuk foto, verifikasi chat privat dan akun tertaut sebelum menjadwalkan pemrosesan. Worker mengambil foto melalui Telegram `getFile` dan mengirim gambar sebagai lampiran ke model vision Groq melalui Laravel AI SDK. Pilihan awal yang dapat dikonfigurasi adalah `qwen/qwen3.8-27b`. Verifikasi panggilan dengan foto di staging. Simpan token di konfigurasi lingkungan dan jauhkan URL unduhan yang memuat token dari pesan serta log. [Telegram Bot API](https://core.telegram.org/bots/api#getfile) · [Lampiran Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk#attachments) · [Groq Vision](https://console.groq.com/docs/vision)
- Hasil ekstraksi nota memuat status keterbacaan, total, nama toko dan tanggal jika terbaca, deskripsi ringkas, serta saran kategori. AI hanya menghasilkan draf. Server memvalidasi hasil, membatasi pilihan pada kategori keluarga dan dompet yang diizinkan, lalu memakai alur konfirmasi yang sama dengan chat teks. Periksa lagi identitas pengirim, hak akses, dan saldo pada saat konfirmasi.

## Keputusan yang masih terbuka

| ID | Keputusan | Penanggung jawab | Dibutuhkan sebelum |
|---|---|---|---|
| D-01 | Pilih hosting staging dan siapkan akses bot Telegram serta Groq. | Pemilik produk | Uji integrasi riil di staging. Pengembangan lokal dapat memakai integrasi tiruan. |
| D-02 | Tentukan paket premium, harga, dan aturan akses. | Pemilik produk | Spesifikasi versi berbayar. V1 memakai status `Gratis`. |

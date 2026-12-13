# Tugas Implementasi V1

Gunakan daftar ini sebagai backlog implementasi V1. Kriteria penerimaan ada di [SPEC.md](SPEC.md), dan layar serta komponen mengikuti [Acuan UI/UX V1](SPEC.md#acuan-uiux-v1). Verifikasi setiap tugas memakai [CHECKLIST.md](CHECKLIST.md). Penanggung jawab ditulis sebagai peran sampai anggota tim ditetapkan.

| ID | Tugas | Penanggung jawab | Dependensi | Hasil yang diserahkan | Kriteria atau uji |
|---|---|---|---|---|---|
| T-01 | Siapkan fondasi lokal dan komponen UI | Developer Laravel | — | Aplikasi Laravel 13, koneksi MySQL lokal sebagai `root` dengan kata sandi kosong, database uji terpisah, Laravel Boost, integrasi Vite, serta petunjuk menjalankan aplikasi dan tes. Siapkan token warna dan tipografi, format rupiah, tata letak responsif, serta komponen tombol, input, kartu, label, dan modal dari sistem desain. | U-00 |
| T-02 | Buat akun dan profil keluarga | Developer Laravel | T-01 | Registrasi, login, pembuatan satu akun istri, isolasi keluarga, profil, dan status Gratis | AC-01, AC-02, AC-11 |
| T-03 | Kelola dompet dan kategori | Developer Laravel | T-02 | Pisahkan tabel Dompet dengan pencarian dan filter kepemilikan dari daftar Kategori. Gunakan modal tambah dan edit, validasi duplikat, izin per rumah tangga dan kepemilikan, serta SweetAlert2 untuk ringkasan validasi dan umpan balik sementara. | AC-02, AC-03 |
| T-04 | Catat saldo awal dan transaksi web | Developer Laravel | T-03 | Modal pemasukan dan pengeluaran dengan kategori sesuai jenis, layanan pencatatan dengan validasi hak, nominal, dan saldo, serta umpan balik SweetAlert2 dengan pesan error per field tetap tersedia. | AC-02, AC-04 |
| T-05 | Tambahkan transfer | Developer Laravel | T-04 | Transfer atomik, dukungan dompet pasangan sebagai penerima, dan pencatatan biaya admin | AC-05 |
| T-06 | Tambahkan pembatalan | Developer Laravel | T-05 | Pembalikan saldo yang mempertahankan riwayat asli dan mencegah pembatalan ganda | AC-06 |
| T-07 | Buat tabungan impian | Developer Laravel | T-05 | Kartu target dan progres dari saldo dompet khusus, alur setoran dan penarikan, serta riwayat mutasi sesuai prototipe Tabungan Impian. | AC-07 |
| T-08 | Pasangkan akun Telegram | Developer Integrasi | T-02 | Webhook terverifikasi, kode sekali pakai, tautan per akun, dan pemutusan tautan | AC-08 |
| T-09 | Catat chat teks lewat Groq | Developer Integrasi | T-04, T-08 | Ekstraksi teks, draf, pemilihan dompet dan kategori, konfirmasi, serta pemulihan saat Groq gagal | AC-02, AC-09 |
| T-10 | Buat dashboard, buku kas, dan ekspor PDF | Developer Laravel | T-06, T-07 | Dashboard mengikuti Modern Redesign. Buku kas, modal pratinjau, dan unduhan PDF memakai nomor urut dan perhitungan bulan terpilih yang sama. | AC-02, AC-10 |
| T-11 | Ekstrak dan catat foto nota | Developer Integrasi | T-09 | Pemrosesan foto melalui Groq dan satu draf per nota. Gunakan urutan informasi dari kartu draf pada dashboard awal untuk menampilkan draf, koreksi, konfirmasi, dan pesan pemulihan di chat privat Telegram. | AC-02, AC-12, AC-13, AC-14 |
| T-12 | Uji dan audit alur web dengan Vibium | QA | T-10, T-11 | Hasil uji alur utama pada viewport desktop dan ponsel, bukti browser dengan rujukan ke prototipe, serta temuan yang dirujuk ke ID skenario. | U-15 |

## Backlog format Rupiah

| ID | Tugas lanjutan | Penanggung jawab | Dependensi | Hasil yang diserahkan | Kriteria atau uji |
|---|---|---|---|---|---|
| T-13 | Satukan komponen dan validasi Rupiah | Developer Laravel | T-01, T-04 | Komponen input dengan awalan Rp, formatter ribuan dan kursor, serta normalisasi server khusus field uang tanpa mengubah kontrak angka polos. | AC-15, AC-16, AC-17; U-16, U-17, U-18 |
| T-14 | Terapkan Rupiah di semua alur keuangan | Developer Laravel | T-13, T-05, T-07, T-10 | Input saldo awal, catatan kas, transfer/biaya, target/mutasi tabungan; pemulihan isian terisolasi per form; label web/PDF/Telegram konsisten. | AC-15, AC-16, AC-17; U-16, U-17, U-18 |
| T-15 | Verifikasi Rupiah dan regresi keuangan | QA | T-14, T-12 | Tes Laravel/MySQL, bukti Vibium desktop/ponsel, verifikasi build produksi serta saldo, izin, laporan dan Telegram. | AC-02, AC-04, AC-05, AC-07, AC-10, AC-15, AC-16, AC-17; U-16 sampai U-19 |

- T-13 dan T-14 selesai. T-15 selesai untuk cakupan lokal pada 5 Desember 2026: 18 tes Laravel/677 asersi, build produksi, Pint, dan Vibium desktop/ponsel lulus. Bukti serta batas verifikasi ada pada U-16 sampai U-19 di [CHECKLIST.md](CHECKLIST.md#pengujian-format-rupiah). Integrasi Telegram/Groq riil di staging tetap mengikuti D-01 dan skenario sebelumnya.

## Backlog Telegram SaaS

| ID | Tugas | Dependensi | Kriteria | Verifikasi |
|---|---|---|---|---|
| T-16 | Migrasi koneksi bot, kunci AI, dan scope per tenant | T-02 | AC-18–AC-21, AC-28 | Dua tenant, enkripsi, migrasi legacy |
| T-17 | Pengaturan suami, verifikasi bot, dan webhook | T-16 | AC-18, AC-19, AC-29 | Tes izin/rahasia/status dan browser |
| T-18 | Pairing mandiri dan pemutusan anggota | T-17 | AC-20, AC-28 | Kode salah bot, replay, kedua peran |
| T-19 | Klien bot dan provider AI per operasi | T-16 | AC-19, AC-21 | Worker A–B–A, foto dan PDF |
| T-20 | Satukan pengelolaan data dan PDF web/bot | T-03, T-10 | AC-23–AC-25 | Regresi web dan kesetaraan laporan |
| T-21 | Menu dan draf percakapan terversi | T-18, T-19 | AC-22, AC-27 | Pilihan ambigu, kedaluwarsa, retry |
| T-22 | Pencatatan, transfer, dan tabungan bot | T-20, T-21 | AC-23 | Saldo, izin dan biaya |
| T-23 | Dompet, kategori dan target bot | T-20, T-21 | AC-24 | Semua aksi dan konflik data |
| T-24 | Saldo, riwayat, ringkasan, dan PDF bot | T-20, T-21 | AC-25 | Periode/pagination dan bot tujuan |
| T-25 | Koreksi/pembatalan dan idempotensi | T-22, T-23 | AC-26, AC-27 | Konfirmasi ganda dan rollback |
| T-26 | Perintah operasi dan panduan tunnel lokal | T-17, T-19 | AC-29 | Pemeriksaan aman tanpa kredensial |
| T-27 | QA Telegram SaaS dan regresi lengkap | T-25, T-24, T-26 | AC-18–AC-29 | U-20–U-29 dan bukti browser |

T-16 sampai T-26 selesai secara lokal pada 5 Desember 2026. Migrasi mempertahankan buku kas dan saldo; web/bot memakai layanan keuangan serta laporan bersama. T-27 selesai untuk pengujian lokal dengan API tiruan, termasuk isolasi dua tenant, pairing kedua peran, retry/konfirmasi bersamaan pada MySQL, dan bukti Vibium desktop/ponsel. Rincian ada pada U-20 sampai U-29. Aktivasi dan evaluasi Telegram/Groq riil tetap terbuka pada D-01; tenant mengisi token bot serta kunci AI melalui web.

## Backlog ekspor dan asisten Telegram

Ditambahkan pada **6 Desember 2026** berdasarkan [AC-30 sampai AC-37](SPEC.md#ekspor-dan-asisten-telegram-ac-30ac-37). Seluruh tugas berikut **belum dikerjakan**. Pembaruan dokumen kebutuhan/desain/backlog/checklist tidak berarti fitur runtime atau pengujiannya sudah selesai. T-16 sampai T-27 tetap mencatat cakupan integrasi tenant sebelumnya.

| ID | Tugas dan hasil yang diserahkan | Penanggung jawab | Dependensi | Kriteria | Verifikasi | Status |
|---|---|---|---|---|---|---|
| T-28 | Perluas routing dan kontrak percakapan: intent bantuan/data/ekspor, `/laporan [YYYY-MM] [pdf\|png]`, `/tanya`, pilihan PNG/PDF/Batal, periode relatif, dan perlindungan draf aktif. `/ringkasan` tetap berupa teks. | Developer Integrasi | T-21, T-24 | AC-30, AC-36 | U-30, U-38; tes routing, format eksplisit, klarifikasi periode, dan draf aktif. | Belum dikerjakan |
| T-29 | Tambahkan migrasi metadata permintaan ekspor, snapshot laporan konsisten, identitas bot/pairing, TTL pilihan 15 menit, status, serta pemilihan format atomik. PDF menerima snapshot bersama, dan cache respons update merujuk permintaan yang sama. | Developer Laravel | T-28, T-20 | AC-30, AC-31, AC-35 | U-30, U-31, U-37; kesetaraan snapshot, perubahan ledger setelah snapshot, klik serentak, dan callback milik anggota lain. | Belum dikerjakan |
| T-30 | Buat renderer PNG GD/FreeType berhalaman dan generalisasikan klien lampiran untuk nama berkas/MIME PDF atau PNG. Seluruh baris, nominal, label, serta nomor halaman tetap terbaca dan dikirim sebagai file asli. | Developer Integrasi | T-29 | AC-31 | U-31, U-32; periksa seluruh halaman PNG, signature/MIME/nama berkas, laporan kosong, dan kesetaraan PDF. | Belum dikerjakan |
| T-31 | Buat katalog kemampuan yang dipakai menu, registrasi perintah, `/help`, `/bantuan`, dan konteks AI. Sediakan panduan bertopik dengan contoh/tombol, termasuk panduan umum sebelum pairing dan fallback tanpa AI. | Developer Integrasi | T-28 | AC-32, AC-33 | U-33, U-34; panduan tanpa kunci Groq, batas pengguna belum pairing, serta katalog sesuai fitur yang dirilis. | Belum dikerjakan |
| T-32 | Buat layanan baca keuangan terparameterisasi untuk transaksi/dompet/kategori/tabungan, filter gabungan, agregasi, saldo historis, pengelompokan, tren, dan perbandingan. Perhitungan mengikuti ledger; semua join/objek di-scope tenant. | Developer Laravel | T-20 | AC-34, AC-35 | U-35, U-36, U-37; fixture dua keluarga, seluruh agregat, pagination, pembalikan lintas bulan, dan penolakan permintaan di luar kontrak. | Belum dikerjakan |
| T-33 | Integrasikan klasifikasi/penjelasan AI panduan serta data melalui provider tenant; tambahkan konteks terenkripsi 15 menit per anggota/bot/versi dan klarifikasi lanjutan tanpa mengonsumsi isian draf. | Developer Integrasi | T-31, T-32 | AC-33, AC-34, AC-36 | U-34 sampai U-38; hasil referensi, pertanyaan lanjutan, isolasi konteks/provider A–B–A, output rusak, serta tidak ada mutasi dari pertanyaan. | Belum dikerjakan |
| T-34 | Pisahkan antrean pembuatan/pengiriman ekspor dari lock ledger, simpan progres per halaman, validasi ulang izin, tangani retry/rate limit/timeout tidak pasti, dan bersihkan berkas/snapshot privat setelah satu jam. | Developer Integrasi | T-29, T-30 | AC-35, AC-37 | U-37, U-39; pekerja bersamaan, kegagalan sebagian, `retry_after`, putus pairing/rotasi saat antre, dan scheduler pembersihan. | Belum dikerjakan |
| T-35 | Lengkapi tes backend/MySQL dan regresi browser, periksa bukti visual PNG/PDF, evaluasi AI/pengiriman riil di staging, serta perbarui panduan rilis/operasi sesuai hasil aktual. | QA dan Developer | T-33, T-34 | AC-30 sampai AC-37 | U-30 sampai U-39; jalankan suite Laravel, kedua suite Vibium, build produksi, Pint pada PHP yang diubah, dan pemeriksaan diff. Catat hasil lokal dan staging terpisah. | Belum dikerjakan |

Urutan pekerjaan: T-28 → T-29 → T-30; T-31 dapat dimulai setelah T-28 dan T-32 memakai layanan keuangan yang sudah ada; T-33 menyatukan bantuan/data, T-34 menyelesaikan pengiriman, dan T-35 menjadi verifikasi sebelum rilis. Tugas hanya ditutup setelah kriteria serta bukti pada [CHECKLIST](CHECKLIST.md#pengujian-ekspor-dan-asisten-telegram) terpenuhi.

Suite backend yang direncanakan: `TelegramExportTest` untuk kontrak/snapshot/berkas/antrean, `TelegramHelpTest` untuk panduan serta katalog, dan `TelegramDataQueryTest` untuk hasil baca/AI/otorisasi/konteks. Tambahkan skenario konkurensi ekspor ke pengujian MySQL dengan proses terpisah. Nama suite ini merupakan rencana implementasi, belum merupakan tes yang tersedia atau sudah dijalankan.

## Status implementasi sebelumnya

- T-01 sampai T-07 dan T-10 sudah tersedia secara lokal. Jalankan aplikasi mengikuti [README.md](README.md).
- T-08, T-09, dan T-11 sudah terhubung ke webhook, antrean, dan layanan transaksi. Verifikasi lokal memakai respons tiruan. Pengujian menyeluruh di staging menunggu hosting HTTPS, akses bot Telegram, dan kunci Groq (D-01).
- T-12 mempunyai pengujian dan bukti Vibium untuk alur web yang sudah dijalankan. Lihat [CHECKLIST.md](CHECKLIST.md) untuk cakupan serta skenario yang masih perlu dijalankan.

# Tugas Implementasi V1

Gunakan daftar ini sebagai backlog implementasi V1. Kriteria penerimaan ada di [SPEC.md](SPEC.md), dan layar serta komponen mengikuti [Acuan UI/UX V1](SPEC.md#acuan-uiux-v1). Verifikasi setiap tugas memakai [CHECKLIST.md](CHECKLIST.md). Penanggung jawab ditulis sebagai peran sampai anggota tim ditetapkan.

| ID | Tugas | Penanggung jawab | Dependensi | Hasil yang diserahkan | Kriteria atau uji |
|---|---|---|---|---|---|
| T-01 | Siapkan fondasi lokal dan komponen UI | Developer Laravel | — | Aplikasi Laravel 13, koneksi MySQL lokal sebagai `root` dengan kata sandi kosong, database uji terpisah, Laravel Boost, integrasi Vite, serta petunjuk menjalankan aplikasi dan tes. Siapkan token warna dan tipografi, format rupiah, tata letak responsif, serta komponen tombol, input, kartu, label, dan modal dari sistem desain. | U-00 |
| T-02 | Buat akun dan profil keluarga | Developer Laravel | T-01 | Registrasi, login, pembuatan satu akun istri, isolasi keluarga, profil, dan status Gratis | AC-01, AC-02, AC-11 |
| T-03 | Kelola dompet dan kategori | Developer Laravel | T-02 | Pisahkan tabel Dompet dengan pencarian dan filter kepemilikan dari daftar Kategori. Gunakan modal tambah dan edit, validasi duplikat, serta izin per rumah tangga dan kepemilikan. | AC-02, AC-03 |
| T-04 | Catat saldo awal dan transaksi web | Developer Laravel | T-03 | Modal pemasukan dan pengeluaran dengan kategori sesuai jenis, serta layanan pencatatan dengan validasi hak, nominal, dan saldo. | AC-02, AC-04 |
| T-05 | Tambahkan transfer | Developer Laravel | T-04 | Transfer atomik, dukungan dompet pasangan sebagai penerima, dan pencatatan biaya admin | AC-05 |
| T-06 | Tambahkan pembatalan | Developer Laravel | T-05 | Pembalikan saldo yang mempertahankan riwayat asli dan mencegah pembatalan ganda | AC-06 |
| T-07 | Buat tabungan impian | Developer Laravel | T-05 | Kartu target dan progres dari saldo dompet khusus, alur setoran dan penarikan, serta riwayat mutasi sesuai prototipe Tabungan Impian. | AC-07 |
| T-08 | Pasangkan akun Telegram | Developer Integrasi | T-02 | Webhook terverifikasi, kode sekali pakai, tautan per akun, dan pemutusan tautan | AC-08 |
| T-09 | Catat chat teks lewat Groq | Developer Integrasi | T-04, T-08 | Ekstraksi teks, draf, pemilihan dompet dan kategori, konfirmasi, serta pemulihan saat Groq gagal | AC-02, AC-09 |
| T-10 | Buat dashboard, buku kas, dan ekspor PDF | Developer Laravel | T-06, T-07 | Dashboard mengikuti Modern Redesign. Buku kas, modal pratinjau, dan unduhan PDF memakai nomor urut dan perhitungan bulan terpilih yang sama. | AC-02, AC-10 |
| T-11 | Ekstrak dan catat foto nota | Developer Integrasi | T-09 | Pemrosesan foto melalui Groq dan satu draf per nota. Gunakan urutan informasi dari kartu draf pada dashboard awal untuk menampilkan draf, koreksi, konfirmasi, dan pesan pemulihan di chat privat Telegram. | AC-02, AC-12, AC-13, AC-14 |
| T-12 | Uji dan audit alur web dengan Vibium | QA | T-10, T-11 | Hasil uji alur utama pada viewport desktop dan ponsel, bukti browser dengan rujukan ke prototipe, serta temuan yang dirujuk ke ID skenario. | U-15 |

## Status implementasi

- T-01 sampai T-07 dan T-10 sudah tersedia secara lokal. Jalankan aplikasi mengikuti [README.md](README.md).
- T-08, T-09, dan T-11 sudah terhubung ke webhook, antrean, dan layanan transaksi. Verifikasi lokal memakai respons tiruan. Pengujian menyeluruh di staging menunggu hosting HTTPS, akses bot Telegram, dan kunci Groq (D-01).
- T-12 mempunyai pengujian dan bukti Vibium untuk alur web yang sudah dijalankan. Lihat [CHECKLIST.md](CHECKLIST.md) untuk cakupan serta skenario yang masih perlu dijalankan.

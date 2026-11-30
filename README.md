# SIM Ekstrakurikuler SLB Negeri Pelambuan

Aplikasi web berbasis **PHP (PDO) + MySQL/MariaDB** untuk mengelola kegiatan ekstrakurikuler.
Dibuat berdasarkan proposal *Rancang Bangun Sistem Informasi Pengelolaan Kegiatan Ekstrakurikuler Berbasis Web*,
dengan 3 ekstrakurikuler sesuai laporan rekap sekolah: **Melukis**, **Pramuka**, dan **Tilawah**.

## Isi folder

```
ekskul-slb/
├── database/db_ekskul_slb.sql   <- FILE DATABASE (import ini di Laragon)
├── config/database.php          <- pengaturan koneksi database
├── config/app.php               <- fungsi inti: login, hak akses, CSRF, log, rekap
├── includes/header.php          <- tampilan menu & kerangka halaman
├── includes/footer.php
├── assets/css/style.css         <- tampilan (besar, kontras tinggi, responsif)
├── assets/js/app.js
├── index.php                    <- DASHBOARD
├── login.php / logout.php       <- login (admin, guru pembimbing, kepala sekolah)
├── siswa.php                    <- data siswa & jenis kekhususan
├── ekskul.php                   <- data ekstrakurikuler, jadwal, pembina, kuota
├── pendaftaran.php              <- pendaftaran siswa + cek kuota otomatis + antrean
├── pertemuan.php                <- agenda pertemuan per ekskul
├── presensi.php                 <- input presensi H / I / S / A per pertemuan
├── perkembangan.php             <- catatan perkembangan keterampilan (skor 1-4)
├── pengajuan.php                <- pengajuan peralatan, persetujuan kepala sekolah, realisasi
├── laporan.php                  <- 5 jenis laporan + cetak/simpan PDF
├── users.php                    <- kelola pengguna (khusus admin)
└── profil.php                   <- ubah kata sandi sendiri
```

## Cara pasang di Laragon

1. Salin folder `ekskul-slb` ke `C:\laragon\www\ekskul-slb`.
2. Jalankan Laragon, lalu klik **Start All** (Apache dan MySQL harus hijau).
3. Import database: buka **HeidiSQL** (Database > HeidiSQL) atau **phpMyAdmin**,
   lalu pilih **File > Run SQL file** / **Import** dan pilih `database/db_ekskul_slb.sql`.
   Atau di terminal Laragon: `mysql -u root < database/db_ekskul_slb.sql`.
4. Buka `http://localhost/ekskul-slb/` di browser. Anda akan diarahkan ke halaman login.

Pengaturan koneksi ada di `config/database.php` (default Laragon: user `root`, tanpa password).
Persyaratan: PHP 8.0 atau lebih baru (Laragon versi terbaru sudah memenuhi).

## Akun login awal

| Username  | Kata sandi | Peran                                   |
|-----------|------------|-----------------------------------------|
| `admin`   | `admin123` | Admin (Koordinator Kesiswaan)           |
| `erma`    | `guru123`  | Guru Pembimbing ekskul Melukis          |
| `titin`   | `guru123`  | Guru Pembimbing ekskul Pramuka          |
| `chafidz` | `guru123`  | Guru Pembimbing ekskul Tilawah          |
| `kepsek`  | `kepsek123`| Kepala Sekolah                          |

**Segera ganti kata sandi** lewat menu *Ubah Kata Sandi* (atau *Kelola Pengguna* untuk admin).

## Lupa kata sandi / login gagal

1. Pastikan **username** ditulis persis (contoh: `admin`, bukan `Admin admin` atau spasi di depan/belakang).
   Gunakan centang **Tampilkan kata sandi** di halaman login untuk memeriksa ketikan.
2. Pastikan **Caps Lock** tidak aktif, dan jangan memakai kata sandi tersimpan browser yang sudah lama.
3. Jika tetap tidak bisa masuk, kembalikan kata sandi awal lewat **HeidiSQL** (buka database `db_ekskul_slb`,
   lalu jalankan SQL berikut; hash di bawah sesuai kata sandi `admin123`):

```sql
UPDATE users
SET password = '$2y$10$dCe/NB2ec42bgXMmBrwGNejESRq3oRcPAmU7OI/n3PY8pjpzKtE9i', aktif = 1
WHERE username = 'admin';
```

Untuk guru pembimbing dan kepala sekolah dengan kata sandi awal (`guru123` / `kepsek123`), gunakan hash berikut:

- `guru123`: `$2y$10$zHRcTA1aBEoLf2KIIR5mxefcpUJAWdcNC6/jIlXg0DJUIyaL2bHC6`
- `kepsek123`: `$2y$10$Bk3pCe3L5z9EUKeIE3JJFO/.1/6YWIlsaUGwHSNt3akuixBgHjz2e`

Setelah masuk sebagai admin, kata sandi bisa diganti di menu **Kelola Pengguna** atau **Ubah Kata Sandi**.

## Hak akses

| Fitur                       | Admin | Guru Pembimbing                  | Kepala Sekolah        |
|-----------------------------|:-----:|:--------------------------------:|:---------------------:|
| Dashboard                   | Ya    | Ekskul yang dibina               | Ya                    |
| Data siswa                  | Ubah  | Lihat (siswa ekskul sendiri)     | Lihat                 |
| Data ekstrakurikuler        | Ubah  | Lihat                            | Lihat                 |
| Pendaftaran & kuota         | Ubah  | Lihat (ekskul sendiri)           | Lihat                 |
| Pertemuan & presensi        | Ya    | Isi (ekskul sendiri)             | Lihat                 |
| Catatan perkembangan        | Ya    | Isi (ekskul sendiri)             | Lihat                 |
| Pengajuan peralatan         | Ajukan, realisasi, hapus | Ajukan (ekskul sendiri) | Setujui / revisi / tolak |
| Laporan                     | Ya    | Terbatas pada ekskul sendiri     | Ya                    |
| Kelola pengguna             | Ya    | -                                | -                     |

Orang tua/wali tidak memiliki akun, sesuai permintaan (login hanya untuk tiga peran di atas).

## Fitur utama (mengacu Tabel 3.2 proposal)

- **F01 Login & pengguna** – login dengan kata sandi terenkripsi (bcrypt), akses dibatasi per peran.
- **F02 Data siswa** – tambah/ubah, jenis kekhususan, kebutuhan pendampingan, nonaktifkan siswa, pencarian.
- **F03 Pendaftaran** – cek kuota otomatis: jika kuota penuh siswa masuk **antrean**, dan otomatis naik
  saat ada peserta yang keluar.
- **F04 Presensi & agenda** – satu siswa satu presensi per pertemuan (H/I/S/A), tombol *Tandai semua Hadir*.
- **F05 Catatan perkembangan** – skor 1–4 dan catatan pembina per periode bulan.
- **F06 Pengajuan peralatan** – pengajuan barang beserta perkiraan biaya, status persetujuan, dan realisasi.
- **F07 Pemetaan siswa** – laporan siswa berdasarkan kekhususan dan ekskul yang diikuti.
- **F08 Laporan** – 5 jenis: (1) rekapitulasi kehadiran, (2) pemetaan siswa berdasarkan kekhususan,
  (3) catatan perkembangan, (4) realisasi anggaran dan peralatan, (5) rekap pendaftaran ekstrakurikuler.
  Setiap laporan bisa difilter periode dan ekstrakurikuler, lalu dicetak atau disimpan sebagai PDF.
  Cetak lewat tombol *Cetak / Simpan PDF* (pilih "Save as PDF" di peramban).

Setiap perubahan data dicatat di tabel `log_aktivitas` dan tampil di dashboard (jejak aktivitas, Tabel 3.4).

## Struktur database (sesuai kamus data Tabel 3.6)

`users`, `kekhususan`, `siswa`, `ekskul`, `pendaftaran`, `pertemuan`, `presensi`, `perkembangan`,
`pengajuan`, `log_aktivitas`. Relasi memakai foreign key dengan `ON DELETE CASCADE` di tabel turunan,
dan kombinasi unik (mis. `presensi`: pertemuan + siswa) mencegah data ganda.

## Catatan penting

- **Data siswa "Contoh Siswa 01–08" adalah data uji coba.** Ganti lewat menu *Data Siswa*, atau hapus
  dengan mengosongkan tabel `siswa` lalu mengisi data asli.
- **Hari dan jam ekskul** (Melukis Senin 08.00, Pramuka Jumat 07.30, Tilawah Sabtu 08.00) hanya contoh;
  ubah di menu *Ekstrakurikuler*. Kuota awal: Melukis 10, Pramuka 15, Tilawah 5.
- **Nama koordinator dan kepala sekolah** di akun masih placeholder (*Nama Koordinator Kesiswaan*,
  *Nama Kepala Sekolah*). Isi lewat *Kelola Pengguna*; nama ini tampil di tanda tangan laporan.
- **Logo**: kotak "LOGO" di kop laporan bisa diganti dengan logo sekolah. Cari `class="logo"` di `laporan.php`.
- **Rata-rata kehadiran** = jumlah status H dibagi seluruh presensi yang tercatat pada periode itu.
- Menu utama berisi 5 formulir input (Data Siswa, Pendaftaran Ekskul, Presensi & Agenda, Catatan Perkembangan,
  Pengajuan Peralatan) dan 5 laporan. Pengaturan Ekskul dan Pengaturan Pengguna khusus admin.
- Belum termasuk: ekspor Excel otomatis, cetak kartu peserta, dan akses orang tua/wali.

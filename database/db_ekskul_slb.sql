-- ============================================================
-- DATABASE: db_ekskul_slb
-- Sistem Informasi Pengelolaan Kegiatan Ekstrakurikuler
-- SLB Negeri Pelambuan Banjarmasin
--
-- CARA IMPORT (Laragon):
--   1. Jalankan Laragon, pastikan MySQL/MariaDB sudah START.
--   2. Buka HeidiSQL / phpMyAdmin (Laragon > Database), lalu pilih File > Run SQL file
--      atau Import, dan pilih file ini.
--      Atau dari terminal Laragon:  mysql -u root < db_ekskul_slb.sql
--   3. File ini membuat database dan mengisi data contoh secara otomatis.
--
-- AKUN LOGIN AWAL (segera ganti kata sandi setelah pertama kali masuk):
--   admin    / admin123    -> Admin (Koordinator Kesiswaan)
--   erma     / guru123     -> Guru Pembimbing Melukis
--   titin    / guru123     -> Guru Pembimbing Pramuka
--   chafidz  / guru123     -> Guru Pembimbing Tilawah
--   kepsek   / kepsek123   -> Kepala Sekolah
--
-- Data siswa (Contoh Siswa 01-08) adalah DATA CONTOH untuk uji coba.
-- Hapus/ganti dengan data asli dari menu Data Siswa.
-- ============================================================

CREATE DATABASE IF NOT EXISTS db_ekskul_slb
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_ekskul_slb;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS log_aktivitas;
DROP TABLE IF EXISTS pengajuan;
DROP TABLE IF EXISTS perkembangan;
DROP TABLE IF EXISTS presensi;
DROP TABLE IF EXISTS pertemuan;
DROP TABLE IF EXISTS pendaftaran;
DROP TABLE IF EXISTS ekskul;
DROP TABLE IF EXISTS siswa;
DROP TABLE IF EXISTS kekhususan;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------- TABEL PENGGUNA ----------
CREATE TABLE users (
    id_user      INT AUTO_INCREMENT PRIMARY KEY,
    nama         VARCHAR(100) NOT NULL,
    username     VARCHAR(50)  NOT NULL,
    password     VARCHAR(255) NOT NULL,                     -- kata sandi terenkripsi (bcrypt)
    role         ENUM('admin','pembina','kepsek') NOT NULL, -- admin=koordinator, pembina=guru pembimbing
    aktif        TINYINT(1) NOT NULL DEFAULT 1,
    dibuat_pada  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_username (username)
) ENGINE=InnoDB;

-- ---------- TABEL JENIS KEKHUSUSAN ----------
CREATE TABLE kekhususan (
    id_kekhususan INT AUTO_INCREMENT PRIMARY KEY,
    nama_jenis    VARCHAR(50) NOT NULL,
    kategori      VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

-- ---------- TABEL SISWA ----------
CREATE TABLE siswa (
    id_siswa                INT AUTO_INCREMENT PRIMARY KEY,
    kode_siswa              VARCHAR(10)  NOT NULL,
    nama                    VARCHAR(100) NOT NULL,
    kelas                   VARCHAR(10)  NOT NULL,
    tgl_lahir               DATE NULL,
    id_kekhususan           INT NOT NULL,
    kebutuhan_pendampingan  TEXT NULL,
    aktif                   TINYINT(1) NOT NULL DEFAULT 1,
    dibuat_pada             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_kode_siswa (kode_siswa),
    KEY idx_siswa_kekhususan (id_kekhususan),
    CONSTRAINT fk_siswa_kekhususan FOREIGN KEY (id_kekhususan) REFERENCES kekhususan (id_kekhususan)
) ENGINE=InnoDB;

-- ---------- TABEL EKSTRAKURIKULER ----------
CREATE TABLE ekskul (
    id_ekskul   INT AUTO_INCREMENT PRIMARY KEY,
    nama        VARCHAR(100) NOT NULL,
    hari        VARCHAR(10)  NOT NULL,
    jam         TIME NOT NULL,
    id_pembina  INT NOT NULL,
    kuota       INT NOT NULL DEFAULT 10,
    KEY idx_ekskul_pembina (id_pembina),
    CONSTRAINT fk_ekskul_pembina FOREIGN KEY (id_pembina) REFERENCES users (id_user)
) ENGINE=InnoDB;

-- ---------- TABEL PENDAFTARAN (siswa <-> ekskul) ----------
CREATE TABLE pendaftaran (
    id_daftar  INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa   INT NOT NULL,
    id_ekskul  INT NOT NULL,
    tanggal    DATE NOT NULL,
    status     ENUM('aktif','nonaktif','menunggu') NOT NULL DEFAULT 'aktif',
    UNIQUE KEY uk_daftar (id_siswa, id_ekskul),
    KEY idx_daftar_ekskul_status (id_ekskul, status),
    CONSTRAINT fk_daftar_siswa  FOREIGN KEY (id_siswa)  REFERENCES siswa (id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_daftar_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekskul (id_ekskul) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- TABEL PERTEMUAN (agenda harian) ----------
CREATE TABLE pertemuan (
    id_pertemuan  INT AUTO_INCREMENT PRIMARY KEY,
    id_ekskul     INT NOT NULL,
    tanggal       DATE NOT NULL,
    agenda        TEXT NOT NULL,
    dibuat_oleh   INT NULL,
    UNIQUE KEY uk_pertemuan (id_ekskul, tanggal),
    CONSTRAINT fk_pertemuan_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekskul (id_ekskul) ON DELETE CASCADE,
    CONSTRAINT fk_pertemuan_user   FOREIGN KEY (dibuat_oleh) REFERENCES users (id_user) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- TABEL PRESENSI (satu siswa satu presensi per pertemuan) ----------
CREATE TABLE presensi (
    id_presensi  INT AUTO_INCREMENT PRIMARY KEY,
    id_pertemuan INT NOT NULL,
    id_siswa     INT NOT NULL,
    status       ENUM('H','I','S','A') NOT NULL,   -- H=Hadir, I=Izin, S=Sakit, A=Alpa
    catatan      VARCHAR(255) NULL,
    UNIQUE KEY uk_presensi (id_pertemuan, id_siswa),
    KEY idx_presensi_siswa (id_siswa),
    CONSTRAINT fk_presensi_pertemuan FOREIGN KEY (id_pertemuan) REFERENCES pertemuan (id_pertemuan) ON DELETE CASCADE,
    CONSTRAINT fk_presensi_siswa     FOREIGN KEY (id_siswa)     REFERENCES siswa (id_siswa) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- TABEL CATATAN PERKEMBANGAN (per siswa, per ekskul, per periode) ----------
CREATE TABLE perkembangan (
    id_perkembangan INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa        INT NOT NULL,
    id_ekskul       INT NOT NULL,
    periode         CHAR(7) NOT NULL,               -- format YYYY-MM
    skor            TINYINT NOT NULL,               -- 1 s.d. 4
    catatan         TEXT NULL,
    id_penilai      INT NULL,
    diperbarui      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_perkembangan (id_siswa, id_ekskul, periode),
    CONSTRAINT fk_perkembangan_siswa  FOREIGN KEY (id_siswa)   REFERENCES siswa (id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_perkembangan_ekskul FOREIGN KEY (id_ekskul)  REFERENCES ekskul (id_ekskul) ON DELETE CASCADE,
    CONSTRAINT fk_perkembangan_user   FOREIGN KEY (id_penilai) REFERENCES users (id_user) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- TABEL PENGAJUAN PERALATAN ----------
CREATE TABLE pengajuan (
    id_ajuan         INT AUTO_INCREMENT PRIMARY KEY,
    id_ekskul        INT NOT NULL,
    id_user          INT NOT NULL,                  -- pengaju (guru pembimbing / admin)
    tanggal_ajuan    DATE NOT NULL,
    nama_barang      VARCHAR(100) NOT NULL,
    jumlah           INT NOT NULL DEFAULT 1,
    perkiraan_biaya  DECIMAL(12,2) NOT NULL DEFAULT 0,
    realisasi        DECIMAL(12,2) NULL,
    status           ENUM('diajukan','disetujui','revisi','ditolak') NOT NULL DEFAULT 'diajukan',
    catatan          TEXT NULL,
    KEY idx_ajuan_ekskul (id_ekskul),
    CONSTRAINT fk_ajuan_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekskul (id_ekskul) ON DELETE CASCADE,
    CONSTRAINT fk_ajuan_user   FOREIGN KEY (id_user)   REFERENCES users (id_user)
) ENGINE=InnoDB;

-- ---------- TABEL LOG AKTIVITAS (jejak aktivitas pengguna) ----------
CREATE TABLE log_aktivitas (
    id_log      INT AUTO_INCREMENT PRIMARY KEY,
    id_user     INT NULL,
    aksi        VARCHAR(50)  NOT NULL,
    keterangan  VARCHAR(255) NOT NULL,
    waktu       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_log_waktu (waktu),
    CONSTRAINT fk_log_user FOREIGN KEY (id_user) REFERENCES users (id_user) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- TABEL HARI LIBUR (tanggal merah & cuti bersama) ----------
CREATE TABLE hari_libur (
    tanggal  DATE PRIMARY KEY,
    nama     VARCHAR(100) NOT NULL,
    jenis    ENUM('libur nasional','cuti bersama') NOT NULL
) ENGINE=InnoDB;

-- ============================================================
-- DATA AWAL
-- ============================================================

INSERT INTO users (id_user, nama, username, password, role, aktif) VALUES
(1, 'Nama Koordinator Kesiswaan', 'admin',   '$2y$10$dCe/NB2ec42bgXMmBrwGNejESRq3oRcPAmU7OI/n3PY8pjpzKtE9i',  'admin',   1),
(2, 'Erma',                  'erma',    '$2y$10$zHRcTA1aBEoLf2KIIR5mxefcpUJAWdcNC6/jIlXg0DJUIyaL2bHC6',   'pembina', 1),
(3, 'Titin',                 'titin',   '$2y$10$zHRcTA1aBEoLf2KIIR5mxefcpUJAWdcNC6/jIlXg0DJUIyaL2bHC6',   'pembina', 1),
(4, 'Chafidz',               'chafidz', '$2y$10$zHRcTA1aBEoLf2KIIR5mxefcpUJAWdcNC6/jIlXg0DJUIyaL2bHC6',   'pembina', 1),
(5, 'Nama Kepala Sekolah', 'kepsek', '$2y$10$Bk3pCe3L5z9EUKeIE3JJFO/.1/6YWIlsaUGwHSNt3akuixBgHjz2e', 'kepsek', 1);

INSERT INTO kekhususan (id_kekhususan, nama_jenis, kategori) VALUES
(1, 'Tunarungu',   'Sensorik'),
(2, 'Tunanetra',   'Sensorik'),
(3, 'Tunagrahita', 'Intelektual'),
(4, 'Tunadaksa',   'Fisik'),
(5, 'Autisme',     'Perkembangan');

-- ---------- HARI LIBUR & CUTI BERSAMA 2026 ----------
-- Sumber: officeholidays.com (cek ulang dengan SKB 3 Menteri / Kalender Pemerintah sebelum dipakai resmi)
INSERT INTO hari_libur (tanggal, nama, jenis) VALUES
('2026-01-01', 'Tahun Baru Masehi', 'libur nasional'),
('2026-01-16', 'Isra Miraj Nabi Muhammad SAW', 'libur nasional'),
('2026-02-16', 'Cuti bersama Tahun Baru Imlek', 'cuti bersama'),
('2026-02-17', 'Tahun Baru Imlek 2577', 'libur nasional'),
('2026-03-18', 'Cuti bersama Hari Raya Nyepi', 'cuti bersama'),
('2026-03-19', 'Hari Raya Nyepi', 'libur nasional'),
('2026-03-20', 'Cuti bersama Idul Fitri', 'cuti bersama'),
('2026-03-21', 'Hari Raya Idul Fitri 1447 H', 'libur nasional'),
('2026-03-22', 'Hari Raya Idul Fitri 1447 H', 'libur nasional'),
('2026-03-23', 'Cuti bersama Idul Fitri', 'cuti bersama'),
('2026-03-24', 'Cuti bersama Idul Fitri', 'cuti bersama'),
('2026-04-03', 'Wafat Yesus Kristus (Jumat Agung)', 'libur nasional'),
('2026-04-05', 'Hari Paskah', 'libur nasional'),
('2026-05-01', 'Hari Buruh Internasional', 'libur nasional'),
('2026-05-14', 'Kenaikan Yesus Kristus', 'libur nasional'),
('2026-05-15', 'Cuti bersama Kenaikan Yesus Kristus', 'cuti bersama'),
('2026-05-27', 'Hari Raya Idul Adha 1447 H', 'libur nasional'),
('2026-05-28', 'Cuti bersama Idul Adha', 'cuti bersama'),
('2026-05-31', 'Hari Raya Waisak 2570 BE', 'libur nasional'),
('2026-06-01', 'Hari Lahir Pancasila', 'libur nasional'),
('2026-06-16', 'Tahun Baru Islam 1448 H', 'libur nasional'),
('2026-08-17', 'Hari Kemerdekaan Republik Indonesia', 'libur nasional'),
('2026-08-25', 'Maulid Nabi Muhammad SAW', 'libur nasional'),
('2026-12-24', 'Cuti bersama Natal', 'cuti bersama'),
('2026-12-25', 'Hari Raya Natal', 'libur nasional');

-- Ekstrakurikuler (3 kegiatan sesuai laporan sekolah). Hari & jam dapat diubah di menu Ekstrakurikuler.
INSERT INTO ekskul (id_ekskul, nama, hari, jam, id_pembina, kuota) VALUES
(1, 'Melukis', 'Senin',  '08:00:00', 2, 10),
(2, 'Pramuka', 'Jumat',  '07:30:00', 3, 15),
(3, 'Tilawah', 'Sabtu',  '08:00:00', 4, 5);

INSERT INTO siswa (id_siswa, kode_siswa, nama, kelas, tgl_lahir, id_kekhususan, kebutuhan_pendampingan, aktif) VALUES
(1, 'S001', 'Contoh Siswa 01', '4 SDLB',  '2016-03-12', 1, 'Membutuhkan media gambar dan bahasa isyarat', 1),
(2, 'S002', 'Contoh Siswa 02', '5 SDLB',  '2015-07-02', 2, 'Membutuhkan media rabaan dan instruksi suara', 1),
(3, 'S003', 'Contoh Siswa 03', '6 SDLB',  '2014-11-20', 3, 'Instruksi bertahap dan pendampingan langsung', 1),
(4, 'S004', 'Contoh Siswa 04', '7 SMPLB', '2013-05-08', 4, 'Akses ruang kegiatan lantai dasar', 1),
(5, 'S005', 'Contoh Siswa 05', '8 SMPLB', '2012-09-17', 5, 'Jadwal visual dan ruang yang tenang', 1),
(6, 'S006', 'Contoh Siswa 06', '9 SMPLB', '2011-01-25', 3, NULL, 1),
(7, 'S007', 'Contoh Siswa 07', '10 SMALB','2010-08-30', 1, 'Membutuhkan papan tulis visual', 1),
(8, 'S008', 'Contoh Siswa 08', '11 SMALB','2009-04-14', 4, 'Pendampingan saat berpindah ruang', 1);

-- Pendaftaran. Tilawah berkuota 5 sehingga satu siswa otomatis masuk antrean.
INSERT INTO pendaftaran (id_siswa, id_ekskul, tanggal, status) VALUES
(1, 1, '2026-08-03', 'aktif'), (2, 1, '2026-08-03', 'aktif'), (3, 1, '2026-08-04', 'aktif'),
(5, 1, '2026-08-05', 'aktif'), (7, 1, '2026-08-05', 'aktif'),
(1, 2, '2026-08-03', 'aktif'), (2, 2, '2026-08-04', 'aktif'), (4, 2, '2026-08-04', 'aktif'),
(6, 2, '2026-08-06', 'aktif'), (7, 2, '2026-08-06', 'aktif'), (8, 2, '2026-08-07', 'aktif'),
(3, 3, '2026-08-03', 'aktif'), (4, 3, '2026-08-03', 'aktif'), (5, 3, '2026-08-04', 'aktif'),
(6, 3, '2026-08-05', 'aktif'), (7, 3, '2026-08-05', 'aktif'), (8, 3, '2026-08-06', 'menunggu');

-- Pengajuan peralatan contoh
INSERT INTO pengajuan (id_ekskul, id_user, tanggal_ajuan, nama_barang, jumlah, perkiraan_biaya, realisasi, status, catatan) VALUES
(1, 2, '2026-09-02', 'Cat air 12 warna',        5, 350000.00,  NULL,       'diajukan',  NULL),
(2, 3, '2026-08-20', 'Tenda regu',              2, 1200000.00, 1150000.00, 'disetujui', 'Disetujui untuk kegiatan perkemahan'),
(3, 4, '2026-09-10', 'Speaker portable',        1, 2500000.00, NULL,       'revisi',    'Mohon lampirkan rincian spesifikasi dan harga pembanding');

-- ---------- PERTEMUAN (September 2026) ----------
INSERT INTO pertemuan (id_pertemuan, id_ekskul, tanggal, agenda, dibuat_oleh) VALUES
(1, 1, '2026-09-07', 'Mengenal warna primer dan sekunder', 2),
(2, 1, '2026-09-14', 'Latihan teknik mewarnai dengan cat air', 2),
(3, 1, '2026-09-21', 'Menggambar benda di sekitar kelas', 2),
(4, 1, '2026-09-28', 'Pameran kecil hasil karya', 2),
(5, 2, '2026-09-04', 'Latihan baris-berbaris dasar', 3),
(6, 2, '2026-09-11', 'Pengenalan simpul tali dasar', 3),
(7, 2, '2026-09-18', 'Permainan kerja sama tim', 3),
(8, 2, '2026-09-25', 'Evaluasi dan upacara sederhana', 3),
(9, 3, '2026-09-05', 'Pengenalan huruf hijaiyah', 4),
(10, 3, '2026-09-12', 'Latihan makharijul huruf dasar', 4),
(11, 3, '2026-09-19', 'Hafalan surat pendek', 4),
(12, 3, '2026-09-26', 'Latihan irama dan lagu tilawah', 4);

-- ---------- PRESENSI (contoh, status per siswa aktif) ----------
INSERT INTO presensi (id_pertemuan, id_siswa, status, catatan) VALUES
(1, 1, 'H', NULL),
(1, 2, 'H', NULL),
(1, 3, 'H', NULL),
(1, 5, 'H', NULL),
(1, 7, 'H', NULL),
(2, 1, 'A', 'Tanpa keterangan'),
(2, 2, 'H', NULL),
(2, 3, 'I', 'Izin keluarga'),
(2, 5, 'H', NULL),
(2, 7, 'H', NULL),
(3, 1, 'H', NULL),
(3, 2, 'H', NULL),
(3, 3, 'H', NULL),
(3, 5, 'S', 'Sakit (demam)'),
(3, 7, 'H', NULL),
(4, 1, 'H', NULL),
(4, 2, 'S', 'Sakit (demam)'),
(4, 3, 'H', NULL),
(4, 5, 'H', NULL),
(4, 7, 'A', 'Tanpa keterangan'),
(5, 1, 'H', NULL),
(5, 2, 'H', NULL),
(5, 4, 'A', 'Tanpa keterangan'),
(5, 6, 'I', 'Izin keluarga'),
(5, 7, 'H', NULL),
(5, 8, 'H', NULL),
(6, 1, 'A', 'Tanpa keterangan'),
(6, 2, 'H', NULL),
(6, 4, 'H', NULL),
(6, 6, 'H', NULL),
(6, 7, 'H', NULL),
(6, 8, 'S', 'Sakit (demam)'),
(7, 1, 'H', NULL),
(7, 2, 'H', NULL),
(7, 4, 'H', NULL),
(7, 6, 'H', NULL),
(7, 7, 'H', NULL),
(7, 8, 'H', NULL),
(8, 1, 'H', NULL),
(8, 2, 'S', 'Sakit (demam)'),
(8, 4, 'H', NULL),
(8, 6, 'H', NULL),
(8, 7, 'A', 'Tanpa keterangan'),
(8, 8, 'H', NULL),
(9, 3, 'H', NULL),
(9, 4, 'A', 'Tanpa keterangan'),
(9, 5, 'H', NULL),
(9, 6, 'I', 'Izin keluarga'),
(9, 7, 'H', NULL),
(10, 3, 'I', 'Izin keluarga'),
(10, 4, 'H', NULL),
(10, 5, 'H', NULL),
(10, 6, 'H', NULL),
(10, 7, 'H', NULL),
(11, 3, 'H', NULL),
(11, 4, 'H', NULL),
(11, 5, 'S', 'Sakit (demam)'),
(11, 6, 'H', NULL),
(11, 7, 'H', NULL),
(12, 3, 'H', NULL),
(12, 4, 'H', NULL),
(12, 5, 'H', NULL),
(12, 6, 'H', NULL),
(12, 7, 'A', 'Tanpa keterangan');

-- ---------- CATATAN PERKEMBANGAN (periode 2026-09) ----------
INSERT INTO perkembangan (id_siswa, id_ekskul, periode, skor, catatan, id_penilai) VALUES
(1, 1, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 2),
(2, 1, '2026-09', 2, 'Mulai aktif dan percaya diri saat berkegiatan.', 2),
(3, 1, '2026-09', 4, 'Perlu dorongan tambahan saat latihan mandiri.', 2),
(5, 1, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 2),
(7, 1, '2026-09', 2, 'Mulai aktif dan percaya diri saat berkegiatan.', 2),
(1, 2, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 3),
(2, 2, '2026-09', 4, 'Perlu dorongan tambahan saat latihan mandiri.', 3),
(4, 2, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 3),
(6, 2, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 3),
(7, 2, '2026-09', 2, 'Mulai aktif dan percaya diri saat berkegiatan.', 3),
(8, 2, '2026-09', 4, 'Perlu dorongan tambahan saat latihan mandiri.', 3),
(3, 3, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 4),
(4, 3, '2026-09', 2, 'Mulai aktif dan percaya diri saat berkegiatan.', 4),
(5, 3, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 4),
(6, 3, '2026-09', 4, 'Perlu dorongan tambahan saat latihan mandiri.', 4),
(7, 3, '2026-09', 3, 'Kerja sama dengan teman sudah baik.', 4);

-- ============================================================
-- Selesai. Periksa dengan: SELECT COUNT(*) FROM siswa;  (harus 8)
-- ============================================================

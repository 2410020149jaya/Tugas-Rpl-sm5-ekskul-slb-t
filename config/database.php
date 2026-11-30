<?php
/**
 * Konfigurasi koneksi database.
 * Pengaturan default Laragon: user root, tanpa password, port 3306.
 * Ubah nilai di bawah jika pengaturan MySQL Anda berbeda.
 */

const DB_HOST = 'localhost';
const DB_PORT = 3306;
const DB_NAME = 'db_ekskul_slb';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('Koneksi database gagal. Pastikan MySQL di Laragon sudah berjalan dan database '
                . 'db_ekskul_slb sudah diimport (file database/db_ekskul_slb.sql).');
        }
    }

    return $pdo;
}

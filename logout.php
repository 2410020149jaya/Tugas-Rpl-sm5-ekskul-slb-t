<?php
/** Keluar dari sistem dan menghapus sesi. */
require_once __DIR__ . '/config/app.php';

if (current_user()) {
    log_aktivitas('LOGOUT', 'Keluar dari sistem');
}
$_SESSION = [];
session_destroy();
session_start();
flash('sukses', 'Anda sudah keluar dari sistem.');
redirect('login.php');

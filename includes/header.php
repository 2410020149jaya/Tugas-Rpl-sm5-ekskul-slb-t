<?php
/** Kerangka halaman: sidebar sesuai peran, topbar, dan pesan notifikasi. Variabel: $judul, opsional $menuAktif */
$user = current_user();
$menuAktif = $menuAktif ?? basename($_SERVER['SCRIPT_NAME']);

$menu = [
    ['index.php',        'Dashboard',              ['admin', 'pembina', 'kepsek']],
    // 5 formulir input
    ['siswa.php',        'Data Siswa',             ['admin', 'pembina', 'kepsek']],
    ['pendaftaran.php',  'Pendaftaran Ekskul',     ['admin', 'pembina', 'kepsek']],
    ['pertemuan.php',    'Presensi & Agenda',      ['admin', 'pembina', 'kepsek']],
    ['perkembangan.php', 'Catatan Perkembangan',   ['admin', 'pembina', 'kepsek']],
    ['pengajuan.php',    'Pengajuan Peralatan',    ['admin', 'pembina', 'kepsek']],
    // 5 jenis laporan
    ['laporan.php',      'Laporan',                ['admin', 'pembina', 'kepsek']],
    // pengaturan (admin)
    ['ekskul.php',       'Pengaturan Ekskul',      ['admin']],
    ['users.php',        'Pengaturan Pengguna',    ['admin']],
    ['profil.php',       'Ubah Kata Sandi',        ['admin', 'pembina', 'kepsek']],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="brand">
            <?= e(APP_NAME) ?>
            <small><?= e(NAMA_SEKOLAH) ?></small>
        </div>
        <nav class="nav">
            <?php foreach ($menu as [$file, $label, $roles]): ?>
                <?php if (in_array($user['role'], $roles, true)): ?>
                    <a href="<?= e($file) ?>" class="<?= $menuAktif === $file ? 'active' : '' ?>"><?= e($label) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <a href="logout.php">Keluar</a>
        </nav>
        <div class="sidebar-user">
            Masuk sebagai<br>
            <strong><?= e($user['nama']) ?></strong><br>
            <?= e(ROLE_LABEL[$user['role']] ?? '') ?>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button class="btn btn-light menu-toggle" type="button">Menu</button>
            <h1><?= e($judul) ?></h1>
            <div class="user-chip"><?= e($user['nama']) ?></div>
        </header>

        <main class="content">
            <?php foreach (get_flash() as $f): ?>
                <div class="alert alert-<?= e($f['tipe']) ?>" role="alert"><?= e($f['pesan']) ?></div>
            <?php endforeach; ?>

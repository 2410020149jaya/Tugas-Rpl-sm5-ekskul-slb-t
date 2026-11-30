<?php
/** Halaman login: hanya untuk admin, guru pembimbing (pembina), dan kepala sekolah. */
require_once __DIR__ . '/config/app.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $st = db()->prepare("SELECT * FROM users
                         WHERE username = ? AND aktif = 1 AND role IN ('admin', 'pembina', 'kepsek')
                         LIMIT 1");
    $st->execute([$username]);
    $user = $st->fetch();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['user'] = [
            'id'       => (int)$user['id_user'],
            'nama'     => $user['nama'],
            'username' => $user['username'],
            'role'     => $user['role'],
        ];
        log_aktivitas('LOGIN', 'Masuk ke sistem');
        flash('sukses', 'Selamat datang, ' . $user['nama'] . '.');
        redirect('index.php');
    }

    $error = 'Username atau kata sandi salah, atau akun tidak aktif.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <h1><?= e(APP_NAME) ?></h1>
        <p class="sub"><?= e(NAMA_SEKOLAH) ?><br>Kegiatan Ekstrakurikuler</p>

        <?php foreach (get_flash() as $f): ?>
            <div class="alert alert-<?= e($f['tipe']) ?>"><?= e($f['pesan']) ?></div>
        <?php endforeach; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="login.php" autocomplete="on">
            <?= csrf_field() ?>
            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" required autofocus
                       autocomplete="username" autocapitalize="none" spellcheck="false"
                       value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="password">Kata sandi</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
                <label class="check-row" style="font-weight:600;font-size:.95rem">
                    <input type="checkbox" id="tampil-sandi" style="width:20px;height:20px;min-height:0"> Tampilkan kata sandi
                </label>
            </div>
            <button class="btn btn-primary" type="submit">Masuk</button>
        </form>
        <p class="muted" style="margin-top:16px;font-size:.9rem">
            Hanya untuk Admin, Guru Pembimbing, dan Kepala Sekolah.
            Lupa kata sandi? Minta Admin mereset di menu Kelola Pengguna.
        </p>
    </div>
</div>
<script>
document.getElementById('tampil-sandi').addEventListener('change', function () {
    document.getElementById('password').type = this.checked ? 'text' : 'password';
});
</script>
</body>
</html>

<?php
/** Ubah kata sandi akun yang sedang login. */
require_once __DIR__ . '/config/app.php';
require_login();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    $lama   = (string)($_POST['lama'] ?? '');
    $baru   = (string)($_POST['baru'] ?? '');
    $ulangi = (string)($_POST['ulangi'] ?? '');

    $st = db()->prepare('SELECT password FROM users WHERE id_user = ?');
    $st->execute([current_user()['id']]);
    $hash = (string)$st->fetchColumn();

    if (!password_verify($lama, $hash)) {
        flash('error', 'Kata sandi lama tidak sesuai.');
    } elseif (strlen($baru) < 6) {
        flash('error', 'Kata sandi baru minimal 6 karakter.');
    } elseif ($baru !== $ulangi) {
        flash('error', 'Konfirmasi kata sandi tidak sama.');
    } else {
        db()->prepare('UPDATE users SET password = ? WHERE id_user = ?')
            ->execute([password_hash($baru, PASSWORD_DEFAULT), current_user()['id']]);
        log_aktivitas('GANTI_SANDI', 'Mengubah kata sandi sendiri');
        flash('sukses', 'Kata sandi berhasil diubah.');
    }
    redirect('profil.php');
}

$judul = 'Ubah Kata Sandi';
require __DIR__ . '/includes/header.php';
?>

<div class="card" style="max-width:560px">
    <h2>Ubah kata sandi</h2>
    <form method="post" action="profil.php" class="grid" style="grid-template-columns:1fr">
        <?= csrf_field() ?>
        <div class="field">
            <label for="lama">Kata sandi lama</label>
            <input id="lama" name="lama" type="password" required autocomplete="current-password">
        </div>
        <div class="field">
            <label for="baru">Kata sandi baru</label>
            <input id="baru" name="baru" type="password" required minlength="6" autocomplete="new-password">
        </div>
        <div class="field">
            <label for="ulangi">Ulangi kata sandi baru</label>
            <input id="ulangi" name="ulangi" type="password" required minlength="6" autocomplete="new-password">
        </div>
        <div class="btn-row">
            <button class="btn btn-ok" type="submit">Simpan kata sandi</button>
        </div>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

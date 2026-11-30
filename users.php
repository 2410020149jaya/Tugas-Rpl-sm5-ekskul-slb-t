<?php
/** Kelola pengguna (khusus admin): tambah, ubah peran/nama, reset kata sandi, dan nonaktifkan akun. */
require_once __DIR__ . '/config/app.php';
require_role('admin');
$pdo = db();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan') {
        $id       = (int)($_POST['id_user'] ?? 0);
        $nama     = trim((string)($_POST['nama'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $role     = (string)($_POST['role'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $aktif    = isset($_POST['aktif']) ? 1 : 0;
        $kembali  = 'users.php' . ($id > 0 ? '?edit=' . $id : '?aksi=tambah');

        if ($id === (int)current_user()['id'] && !$aktif) {
            flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
            redirect($kembali);
        }
        if ($nama === '' || $username === '' || !array_key_exists($role, ROLE_LABEL)) {
            flash('error', 'Nama, username, dan peran wajib diisi.');
            redirect($kembali);
        }
        if (($id === 0 || $password !== '') && strlen($password) < 6) {
            flash('error', 'Kata sandi minimal 6 karakter.');
            redirect($kembali);
        }

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE users SET nama = ?, username = ?, role = ?, aktif = ? WHERE id_user = ?')
                    ->execute([$nama, $username, $role, $aktif, $id]);
                if ($password !== '') {
                    $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                }
                log_aktivitas('UBAH_USER', "Ubah pengguna $username");
            } else {
                $pdo->prepare('INSERT INTO users (nama, username, password, role, aktif) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$nama, $username, password_hash($password, PASSWORD_DEFAULT), $role, $aktif]);
                log_aktivitas('TAMBAH_USER', "Tambah pengguna $username");
            }
            flash('sukses', 'Data pengguna berhasil disimpan.');
            redirect('users.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Username sudah dipakai pengguna lain.');
                redirect($kembali);
            }
            throw $ex;
        }
    }
    redirect('users.php');
}

$editId = (int)($_GET['edit'] ?? 0);
$tambah = (($_GET['aksi'] ?? '') === 'tambah');
$form = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id_user = ?');
    $st->execute([$editId]);
    $form = $st->fetch() ?: null;
} elseif ($tambah) {
    $form = ['id_user' => 0, 'nama' => '', 'username' => '', 'role' => 'pembina', 'aktif' => 1];
}

$daftar = $pdo->query("SELECT u.*, GROUP_CONCAT(e.nama SEPARATOR ', ') AS ekskul_dibina
                       FROM users u LEFT JOIN ekskul e ON e.id_pembina = u.id_user
                       GROUP BY u.id_user ORDER BY u.role, u.nama")->fetchAll();

$judul = 'Kelola Pengguna';
require __DIR__ . '/includes/header.php';
?>

<?php if ($form !== null): ?>
<div class="card">
    <h2><?= (int)$form['id_user'] > 0 ? 'Ubah Pengguna' : 'Tambah Pengguna' ?></h2>
    <form method="post" action="users.php" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_user" value="<?= (int)$form['id_user'] ?>">
        <div class="field">
            <label for="nama">Nama lengkap</label>
            <input id="nama" name="nama" required maxlength="100" value="<?= e($form['nama']) ?>">
        </div>
        <div class="field">
            <label for="username">Username</label>
            <input id="username" name="username" required maxlength="50" value="<?= e($form['username']) ?>">
        </div>
        <div class="field">
            <label for="role">Peran</label>
            <select id="role" name="role" required>
                <?php foreach (ROLE_LABEL as $kode => $label): ?>
                    <option value="<?= e($kode) ?>" <?= $form['role'] === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="password"><?= (int)$form['id_user'] > 0 ? 'Kata sandi baru' : 'Kata sandi awal' ?></label>
            <input id="password" name="password" type="password" maxlength="100"
                   <?= (int)$form['id_user'] > 0 ? '' : 'required' ?> autocomplete="new-password">
            <span class="hint"><?= (int)$form['id_user'] > 0 ? 'Kosongkan jika tidak ingin mengganti kata sandi.' : 'Minimal 6 karakter.' ?></span>
        </div>
        <div class="field full check-row">
            <input id="aktif" type="checkbox" name="aktif" value="1" <?= (int)$form['aktif'] ? 'checked' : '' ?>>
            <label for="aktif" style="font-weight:600">Akun aktif (bisa login)</label>
        </div>
        <div class="field full btn-row">
            <button class="btn btn-ok" type="submit">Simpan</button>
            <a class="btn btn-light" href="users.php">Batal</a>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <h2>Daftar pengguna</h2>
        <a class="btn btn-primary" href="users.php?aksi=tambah">+ Tambah pengguna</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Nama</th><th>Username</th><th>Peran</th><th>Ekskul dibina</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody>
            <?php foreach ($daftar as $u): ?>
                <tr>
                    <td><strong><?= e($u['nama']) ?></strong></td>
                    <td><?= e($u['username']) ?></td>
                    <td><?= e(ROLE_LABEL[$u['role']] ?? $u['role']) ?></td>
                    <td><?= e($u['ekskul_dibina'] ?: '-') ?></td>
                    <td><span class="badge <?= $u['aktif'] ? 'b-ok' : 'b-err' ?>"><?= $u['aktif'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td><a class="btn btn-light btn-sm" href="users.php?edit=<?= (int)$u['id_user'] ?>">Ubah</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

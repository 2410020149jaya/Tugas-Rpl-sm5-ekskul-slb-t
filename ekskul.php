<?php
/** Data ekstrakurikuler: jadwal, pembina, dan kuota. Ubah hanya untuk admin. */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    require_role('admin');

    $id       = (int)($_POST['id_ekskul'] ?? 0);
    $nama     = trim((string)($_POST['nama'] ?? ''));
    $hari     = (string)($_POST['hari'] ?? '');
    $jam      = (string)($_POST['jam'] ?? '');
    $pembina  = (int)($_POST['id_pembina'] ?? 0);
    $kuota    = (int)($_POST['kuota'] ?? 0);
    $kembali  = 'ekskul.php' . ($id > 0 ? '?edit=' . $id : '?aksi=tambah');

    if ($nama === '' || !in_array($hari, HARI_EKSKUL, true) || !preg_match('/^\d{2}:\d{2}$/', $jam)
        || $pembina === 0 || $kuota < 1) {
        flash('error', 'Lengkapi nama, hari, jam, pembina, dan kuota (minimal 1).');
        redirect($kembali);
    }

    if ($id > 0) {
        $pdo->prepare('UPDATE ekskul SET nama = ?, hari = ?, jam = ?, id_pembina = ?, kuota = ? WHERE id_ekskul = ?')
            ->execute([$nama, $hari, $jam . ':00', $pembina, $kuota, $id]);
        log_aktivitas('UBAH_EKSKUL', "Ubah ekstrakurikuler $nama");
    } else {
        $pdo->prepare('INSERT INTO ekskul (nama, hari, jam, id_pembina, kuota) VALUES (?, ?, ?, ?, ?)')
            ->execute([$nama, $hari, $jam . ':00', $pembina, $kuota]);
        log_aktivitas('TAMBAH_EKSKUL', "Tambah ekstrakurikuler $nama");
    }
    flash('sukses', 'Data ekstrakurikuler berhasil disimpan.');
    redirect('ekskul.php');
}

$bisaUbah = is_admin();
$editId   = (int)($_GET['edit'] ?? 0);
$tambah   = (($_GET['aksi'] ?? '') === 'tambah');

$pembinaList = $pdo->query("SELECT id_user, nama FROM users WHERE role = 'pembina' AND aktif = 1 ORDER BY nama")->fetchAll();

$form = null;
if ($bisaUbah && $editId > 0) {
    $st = $pdo->prepare('SELECT * FROM ekskul WHERE id_ekskul = ?');
    $st->execute([$editId]);
    $form = $st->fetch() ?: null;
} elseif ($bisaUbah && $tambah) {
    $form = ['id_ekskul' => 0, 'nama' => '', 'hari' => 'Senin', 'jam' => '08:00:00', 'id_pembina' => 0, 'kuota' => 10];
}

$daftar = $pdo->query("SELECT e.*, u.nama AS pembina,
        (SELECT COUNT(*) FROM pendaftaran d WHERE d.id_ekskul = e.id_ekskul AND d.status = 'aktif') AS peserta,
        (SELECT COUNT(*) FROM pendaftaran d WHERE d.id_ekskul = e.id_ekskul AND d.status = 'menunggu') AS antre
        FROM ekskul e JOIN users u ON u.id_user = e.id_pembina
        ORDER BY e.nama")->fetchAll();

$judul = 'Ekstrakurikuler';
require __DIR__ . '/includes/header.php';
?>

<?php if ($form !== null): ?>
<div class="card">
    <h2><?= (int)$form['id_ekskul'] > 0 ? 'Ubah Ekstrakurikuler' : 'Tambah Ekstrakurikuler' ?></h2>
    <form method="post" action="ekskul.php" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="id_ekskul" value="<?= (int)$form['id_ekskul'] ?>">
        <div class="field">
            <label for="nama">Nama ekstrakurikuler</label>
            <input id="nama" name="nama" required maxlength="100" value="<?= e($form['nama']) ?>">
        </div>
        <div class="field">
            <label for="hari">Hari kegiatan</label>
            <select id="hari" name="hari" required>
                <?php foreach (HARI_EKSKUL as $h): ?>
                    <option <?= $form['hari'] === $h ? 'selected' : '' ?>><?= e($h) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="jam">Jam kegiatan</label>
            <input id="jam" name="jam" type="time" required value="<?= e(substr((string)$form['jam'], 0, 5)) ?>">
        </div>
        <div class="field">
            <label for="id_pembina">Guru pembimbing</label>
            <select id="id_pembina" name="id_pembina" required>
                <option value="">-- Pilih --</option>
                <?php foreach ($pembinaList as $p): ?>
                    <option value="<?= (int)$p['id_user'] ?>" <?= (int)$form['id_pembina'] === (int)$p['id_user'] ? 'selected' : '' ?>>
                        <?= e($p['nama']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="kuota">Kuota peserta</label>
            <input id="kuota" name="kuota" type="number" min="1" required value="<?= (int)$form['kuota'] ?>">
        </div>
        <div class="field full btn-row">
            <button class="btn btn-ok" type="submit">Simpan</button>
            <a class="btn btn-light" href="ekskul.php">Batal</a>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <h2>Daftar ekstrakurikuler</h2>
        <?php if ($bisaUbah): ?>
            <a class="btn btn-primary" href="ekskul.php?aksi=tambah">+ Tambah ekskul</a>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Pembina</th>
                    <th>Jadwal</th>
                    <th>Peserta / Kuota</th>
                    <th>Antre</th>
                    <?php if ($bisaUbah): ?><th>Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($daftar as $d): ?>
                <tr>
                    <td><strong><?= e($d['nama']) ?></strong></td>
                    <td><?= e($d['pembina']) ?></td>
                    <td><?= e($d['hari']) ?>, <?= e(substr((string)$d['jam'], 0, 5)) ?> WIB</td>
                    <td><?= (int)$d['peserta'] ?> / <?= (int)$d['kuota'] ?></td>
                    <td><?= (int)$d['antre'] ?></td>
                    <?php if ($bisaUbah): ?>
                        <td><a class="btn btn-light btn-sm" href="ekskul.php?edit=<?= (int)$d['id_ekskul'] ?>">Ubah</a></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

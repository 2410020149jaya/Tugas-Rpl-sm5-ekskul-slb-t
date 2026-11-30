<?php
/** Data siswa berkebutuhan khusus: daftar, pencarian, tambah/ubah, dan nonaktifkan. Ubah hanya untuk admin. */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

/* ---------- Proses simpan & ubah status (POST) ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    require_role('admin');
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan') {
        $id     = (int)($_POST['id_siswa'] ?? 0);
        $kode   = strtoupper(trim((string)($_POST['kode_siswa'] ?? '')));
        $nama   = trim((string)($_POST['nama'] ?? ''));
        $kelas  = trim((string)($_POST['kelas'] ?? ''));
        $tgl    = trim((string)($_POST['tgl_lahir'] ?? ''));
        $tgl    = ($tgl !== '' && strtotime($tgl) !== false) ? $tgl : null;
        $kek    = (int)($_POST['id_kekhususan'] ?? 0);
        $keb    = trim((string)($_POST['kebutuhan_pendampingan'] ?? ''));
        $kembali = 'siswa.php' . ($id > 0 ? '?edit=' . $id : '?aksi=tambah');

        if ($kode === '' || $nama === '' || $kelas === '' || $kek === 0) {
            flash('error', 'Kode siswa, nama, kelas, dan jenis kekhususan wajib diisi.');
            redirect($kembali);
        }

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE siswa SET kode_siswa = ?, nama = ?, kelas = ?, tgl_lahir = ?,
                               id_kekhususan = ?, kebutuhan_pendampingan = ? WHERE id_siswa = ?')
                    ->execute([$kode, $nama, $kelas, $tgl, $kek, $keb, $id]);
                log_aktivitas('UBAH_SISWA', "Ubah data siswa $kode - $nama");
            } else {
                $pdo->prepare('INSERT INTO siswa (kode_siswa, nama, kelas, tgl_lahir, id_kekhususan, kebutuhan_pendampingan)
                               VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$kode, $nama, $kelas, $tgl, $kek, $keb]);
                log_aktivitas('TAMBAH_SISWA', "Tambah siswa $kode - $nama");
            }
            flash('sukses', 'Data siswa berhasil disimpan.');
            redirect('siswa.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Kode siswa sudah dipakai siswa lain.');
                redirect($kembali);
            }
            throw $ex;
        }
    }

    if ($aksi === 'toggle') {
        $id = (int)($_POST['id_siswa'] ?? 0);
        $pdo->prepare('UPDATE siswa SET aktif = 1 - aktif WHERE id_siswa = ?')->execute([$id]);
        log_aktivitas('STATUS_SISWA', "Ubah status aktif siswa #$id");
        flash('sukses', 'Status siswa diperbarui.');
    }
    redirect('siswa.php');
}

/* ---------- Data untuk tampilan (GET) ---------- */
$q         = trim((string)($_GET['q'] ?? ''));
$filterKek = (int)($_GET['kekhususan'] ?? 0);
$editId    = (int)($_GET['edit'] ?? 0);
$tambah    = (($_GET['aksi'] ?? '') === 'tambah');
$bisaUbah  = is_admin();

$kekList = $pdo->query('SELECT * FROM kekhususan ORDER BY nama_jenis')->fetchAll();

$form = null;
if ($bisaUbah && $editId > 0) {
    $st = $pdo->prepare('SELECT * FROM siswa WHERE id_siswa = ?');
    $st->execute([$editId]);
    $form = $st->fetch() ?: null;
} elseif ($bisaUbah && $tambah) {
    $form = ['id_siswa' => 0, 'kode_siswa' => '', 'nama' => '', 'kelas' => '', 'tgl_lahir' => '',
             'id_kekhususan' => 0, 'kebutuhan_pendampingan' => ''];
}

// Guru pembimbing hanya melihat siswa dan ekskul binaannya (admin & kepala sekolah melihat semua).
$idPembinaList = is_pembina() ? array_map(fn($d) => (int)$d['id_ekskul'], ekskul_daftar()) : null;
$inEkskul = $idPembinaList ? implode(',', $idPembinaList) : '0';
$filterEkskul = $idPembinaList !== null ? "AND d.id_ekskul IN ($inEkskul)" : '';
$filterSiswa = $idPembinaList !== null
    ? "AND EXISTS (SELECT 1 FROM pendaftaran dx WHERE dx.id_siswa = s.id_siswa AND dx.id_ekskul IN ($inEkskul))"
    : '';
$sql = "SELECT s.*, k.nama_jenis, k.kategori,
        (SELECT GROUP_CONCAT(e.nama ORDER BY e.nama SEPARATOR ', ')
           FROM pendaftaran d JOIN ekskul e ON e.id_ekskul = d.id_ekskul
          WHERE d.id_siswa = s.id_siswa AND d.status = 'aktif' $filterEkskul) AS ekskul_diikuti
        FROM siswa s JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
        WHERE 1 = 1 $filterSiswa";
$params = [];
if ($q !== '') {
    $sql .= ' AND (s.nama LIKE ? OR s.kode_siswa LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($filterKek > 0) {
    $sql .= ' AND s.id_kekhususan = ?';
    $params[] = $filterKek;
}
$sql .= ' ORDER BY s.nama';
$st = $pdo->prepare($sql);
$st->execute($params);
$siswa = $st->fetchAll();

$judul = 'Data Siswa';
require __DIR__ . '/includes/header.php';
?>

<?php if ($form !== null): ?>
<div class="card">
    <h2><?= (int)$form['id_siswa'] > 0 ? 'Ubah Data Siswa' : 'Tambah Siswa Baru' ?></h2>
    <form method="post" action="siswa.php" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_siswa" value="<?= (int)$form['id_siswa'] ?>">

        <div class="field">
            <label for="kode_siswa">Kode siswa (NIS/NIK internal)</label>
            <input id="kode_siswa" name="kode_siswa" required maxlength="10" value="<?= e($form['kode_siswa']) ?>">
        </div>
        <div class="field">
            <label for="nama">Nama lengkap</label>
            <input id="nama" name="nama" required maxlength="100" value="<?= e($form['nama']) ?>">
        </div>
        <div class="field">
            <label for="kelas">Kelas</label>
            <input id="kelas" name="kelas" required maxlength="10" placeholder="contoh: 5 SDLB" value="<?= e($form['kelas']) ?>">
        </div>
        <div class="field">
            <label for="tgl_lahir">Tanggal lahir</label>
            <input id="tgl_lahir" name="tgl_lahir" type="date" value="<?= e($form['tgl_lahir']) ?>">
        </div>
        <div class="field">
            <label for="id_kekhususan">Jenis kekhususan</label>
            <select id="id_kekhususan" name="id_kekhususan" required>
                <option value="">-- Pilih --</option>
                <?php foreach ($kekList as $k): ?>
                    <option value="<?= (int)$k['id_kekhususan'] ?>" <?= (int)$form['id_kekhususan'] === (int)$k['id_kekhususan'] ? 'selected' : '' ?>>
                        <?= e($k['nama_jenis']) ?> (<?= e($k['kategori']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field full">
            <label for="kebutuhan_pendampingan">Kebutuhan pendampingan</label>
            <textarea id="kebutuhan_pendampingan" name="kebutuhan_pendampingan"
                      placeholder="contoh: butuh media gambar, pendampingan saat berpindah ruang"><?= e($form['kebutuhan_pendampingan']) ?></textarea>
        </div>
        <div class="field full btn-row">
            <button class="btn btn-ok" type="submit">Simpan</button>
            <a class="btn btn-light" href="siswa.php">Batal</a>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <h2>Daftar siswa (<?= count($siswa) ?>)</h2>
        <?php if ($bisaUbah): ?>
            <a class="btn btn-primary" href="siswa.php?aksi=tambah">+ Tambah siswa</a>
        <?php endif; ?>
    </div>

    <form method="get" class="toolbar">
        <div class="field">
            <label for="q">Cari nama / kode</label>
            <input id="q" name="q" value="<?= e($q) ?>" placeholder="ketik nama atau kode">
        </div>
        <div class="field">
            <label for="kekhususan">Jenis kekhususan</label>
            <select id="kekhususan" name="kekhususan">
                <option value="0">Semua</option>
                <?php foreach ($kekList as $k): ?>
                    <option value="<?= (int)$k['id_kekhususan'] ?>" <?= $filterKek === (int)$k['id_kekhususan'] ? 'selected' : '' ?>>
                        <?= e($k['nama_jenis']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Terapkan</button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Kelas</th>
                    <th>Kekhususan</th>
                    <th>Ekskul diikuti</th>
                    <th>Kebutuhan pendampingan</th>
                    <th>Status</th>
                    <?php if ($bisaUbah): ?><th>Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (!$siswa): ?>
                <tr><td colspan="8" class="empty">Data siswa tidak ditemukan.</td></tr>
            <?php endif; ?>
            <?php foreach ($siswa as $s): ?>
                <tr>
                    <td><?= e($s['kode_siswa']) ?></td>
                    <td><strong><?= e($s['nama']) ?></strong></td>
                    <td><?= e($s['kelas']) ?></td>
                    <td><?= e($s['nama_jenis']) ?></td>
                    <td><?= e($s['ekskul_diikuti'] ?: '-') ?></td>
                    <td><?= e(mb_strimwidth((string)$s['kebutuhan_pendampingan'], 0, 60, '...')) ?></td>
                    <td><span class="badge <?= $s['aktif'] ? 'b-ok' : 'b-err' ?>"><?= $s['aktif'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <?php if ($bisaUbah): ?>
                    <td>
                        <div class="btn-row">
                            <a class="btn btn-light btn-sm" href="siswa.php?edit=<?= (int)$s['id_siswa'] ?>">Ubah</a>
                            <form method="post" action="siswa.php" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="toggle">
                                <input type="hidden" name="id_siswa" value="<?= (int)$s['id_siswa'] ?>">
                                <button class="btn btn-sm <?= $s['aktif'] ? 'btn-danger' : 'btn-ok' ?>" type="submit"
                                        data-confirm="<?= $s['aktif'] ? 'Nonaktifkan siswa ini?' : 'Aktifkan kembali siswa ini?' ?>">
                                    <?= $s['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

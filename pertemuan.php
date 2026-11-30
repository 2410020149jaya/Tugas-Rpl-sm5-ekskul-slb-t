<?php
/** Daftar pertemuan (agenda kegiatan harian) per ekskul. Dari sini pembina membuka formulir presensi. */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'tambah') {
        $idEk    = (int)($_POST['id_ekskul'] ?? 0);
        $tanggal = (string)($_POST['tanggal'] ?? '');
        $agenda  = trim((string)($_POST['agenda'] ?? ''));

        if (!ekskul_boleh_kelola($idEk)) {
            flash('error', 'Anda tidak berwenang mengelola ekstrakurikuler tersebut.');
            redirect('pertemuan.php');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $agenda === '') {
            flash('error', 'Tanggal dan agenda kegiatan wajib diisi.');
            redirect('pertemuan.php?ekskul=' . $idEk);
        }
        try {
            $pdo->prepare('INSERT INTO pertemuan (id_ekskul, tanggal, agenda, dibuat_oleh) VALUES (?, ?, ?, ?)')
                ->execute([$idEk, $tanggal, $agenda, current_user()['id']]);
            log_aktivitas('TAMBAH_PERTEMUAN', "Tambah pertemuan ekskul #$idEk tanggal $tanggal");
            flash('sukses', 'Pertemuan berhasil ditambahkan. Silakan isi presensinya.');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            flash('error', 'Pertemuan pada tanggal tersebut sudah ada.');
        }
        redirect('pertemuan.php?ekskul=' . $idEk);
    }

    if ($aksi === 'hapus') {
        $idPert = (int)($_POST['id_pertemuan'] ?? 0);
        $st = $pdo->prepare('SELECT id_ekskul FROM pertemuan WHERE id_pertemuan = ?');
        $st->execute([$idPert]);
        $idEk = (int)$st->fetchColumn();

        if ($idEk && ekskul_boleh_kelola($idEk)) {
            $pdo->prepare('DELETE FROM pertemuan WHERE id_pertemuan = ?')->execute([$idPert]);
            log_aktivitas('HAPUS_PERTEMUAN', "Hapus pertemuan #$idPert");
            flash('sukses', 'Pertemuan dan presensinya dihapus.');
        } else {
            flash('error', 'Anda tidak berwenang menghapus pertemuan tersebut.');
        }
        redirect('pertemuan.php?ekskul=' . $idEk);
    }
    redirect('pertemuan.php');
}

$daftarEkskul = ekskul_daftar();
$ek = pilih_ekskul($daftarEkskul, (int)($_GET['ekskul'] ?? 0));
$idEk = $ek ? (int)$ek['id_ekskul'] : 0;
$bisaUbah = $ek !== null && ekskul_boleh_kelola($idEk);

$pertemuan = [];
if ($ek !== null) {
    $st = $pdo->prepare("SELECT p.id_pertemuan, p.tanggal, p.agenda,
            (SELECT COUNT(*) FROM presensi pr WHERE pr.id_pertemuan = p.id_pertemuan) AS tercatat,
            (SELECT COUNT(*) FROM presensi pr WHERE pr.id_pertemuan = p.id_pertemuan AND pr.status = 'H') AS hadir
            FROM pertemuan p WHERE p.id_ekskul = ? ORDER BY p.tanggal DESC");
    $st->execute([$idEk]);
    $pertemuan = $st->fetchAll();
}

$judul = 'Pertemuan & Presensi';
require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <form method="get" class="toolbar">
        <div class="field">
            <label for="ekskul">Ekstrakurikuler</label>
            <select id="ekskul" name="ekskul" onchange="this.form.submit()">
                <?php foreach ($daftarEkskul as $d): ?>
                    <option value="<?= (int)$d['id_ekskul'] ?>" <?= $idEk === (int)$d['id_ekskul'] ? 'selected' : '' ?>>
                        <?= e($d['nama']) ?> - <?= e($d['pembina']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <noscript><button class="btn btn-primary" type="submit">Tampilkan</button></noscript>
    </form>
</div>

<?php if ($ek === null): ?>
    <div class="card"><p class="empty">Belum ada ekstrakurikuler untuk akun ini.</p></div>
<?php else: ?>

<?php if ($bisaUbah): ?>
<div class="card">
    <h2>Tambah pertemuan - <?= e($ek['nama']) ?></h2>
    <form method="post" action="pertemuan.php" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tambah">
        <input type="hidden" name="id_ekskul" value="<?= $idEk ?>">
        <div class="field">
            <label for="tanggal">Tanggal kegiatan</label>
            <input id="tanggal" type="date" name="tanggal" required value="<?= e(date('Y-m-d')) ?>">
        </div>
        <div class="field full">
            <label for="agenda">Agenda kegiatan</label>
            <textarea id="agenda" name="agenda" required placeholder="contoh: latihan teknik mewarnai dengan cat air"></textarea>
        </div>
        <div class="field full btn-row">
            <button class="btn btn-ok" type="submit">Simpan pertemuan</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2>Daftar pertemuan - <?= e($ek['nama']) ?> (<?= count($pertemuan) ?>)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Agenda</th>
                    <th class="num">Presensi</th>
                    <th class="num">Hadir</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$pertemuan): ?>
                <tr><td colspan="5" class="empty">Belum ada pertemuan. Tambahkan pertemuan pertama di atas.</td></tr>
            <?php endif; ?>
            <?php foreach ($pertemuan as $p): ?>
                <tr>
                    <td><?= e(tgl_indo($p['tanggal'])) ?></td>
                    <td><?= e($p['agenda']) ?></td>
                    <td class="num"><?= (int)$p['tercatat'] > 0 ? 'Sudah diisi' : 'Belum' ?></td>
                    <td class="num"><?= (int)$p['hadir'] ?></td>
                    <td>
                        <div class="btn-row">
                            <a class="btn btn-primary btn-sm" href="presensi.php?id=<?= (int)$p['id_pertemuan'] ?>">
                                <?= $bisaUbah ? 'Isi presensi' : 'Lihat presensi' ?>
                            </a>
                            <?php if ($bisaUbah): ?>
                            <form method="post" action="pertemuan.php" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id_pertemuan" value="<?= (int)$p['id_pertemuan'] ?>">
                                <button class="btn btn-danger btn-sm" type="submit"
                                        data-confirm="Hapus pertemuan ini beserta seluruh presensinya?">Hapus</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

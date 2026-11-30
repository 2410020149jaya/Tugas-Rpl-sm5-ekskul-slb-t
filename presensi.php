<?php
/** Formulir presensi satu pertemuan: status H/I/S/A per siswa dan catatan singkat. */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

$idPert = (int)($_GET['id'] ?? $_POST['id_pertemuan'] ?? 0);

$st = $pdo->prepare('SELECT p.id_pertemuan, p.id_ekskul, p.tanggal, p.agenda, e.nama AS ekskul, u.nama AS pembina
                     FROM pertemuan p
                     JOIN ekskul e ON e.id_ekskul = p.id_ekskul
                     JOIN users u ON u.id_user = e.id_pembina
                     WHERE p.id_pertemuan = ?');
$st->execute([$idPert]);
$pert = $st->fetch();

if (!$pert) {
    flash('error', 'Pertemuan tidak ditemukan.');
    redirect('pertemuan.php');
}

$bisaUbah = ekskul_boleh_kelola((int)$pert['id_ekskul']);
if (!$bisaUbah && !is_kepsek()) {
    flash('error', 'Anda tidak berwenang membuka presensi ekstrakurikuler tersebut.');
    redirect('pertemuan.php');
}

/* Siswa aktif pada ekskul ini beserta presensi yang sudah tercatat */
$st = $pdo->prepare("SELECT s.id_siswa, s.kode_siswa, s.nama, s.kelas, k.nama_jenis,
                            pr.status, pr.catatan
                     FROM pendaftaran d
                     JOIN siswa s ON s.id_siswa = d.id_siswa
                     JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
                     LEFT JOIN presensi pr ON pr.id_pertemuan = ? AND pr.id_siswa = s.id_siswa
                     WHERE d.id_ekskul = ? AND d.status = 'aktif'
                     ORDER BY s.nama");
$st->execute([$idPert, $pert['id_ekskul']]);
$siswa = $st->fetchAll();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    if (!$bisaUbah) {
        flash('error', 'Anda hanya dapat melihat presensi ini.');
        redirect('presensi.php?id=' . $idPert);
    }

    $status  = (array)($_POST['status'] ?? []);
    $catatan = (array)($_POST['catatan'] ?? []);

    $simpan = $pdo->prepare('INSERT INTO presensi (id_pertemuan, id_siswa, status, catatan) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE status = VALUES(status), catatan = VALUES(catatan)');
    $pdo->beginTransaction();
    foreach ($siswa as $s) {
        $sid  = (int)$s['id_siswa'];
        $kode = (string)($status[$sid] ?? 'H');
        if (!array_key_exists($kode, LABEL_HADIR)) {
            $kode = 'H';
        }
        $teks = mb_substr(trim((string)($catatan[$sid] ?? '')), 0, 255);
        $simpan->execute([$idPert, $sid, $kode, $teks !== '' ? $teks : null]);
    }
    $pdo->commit();

    log_aktivitas('PRESENSI', "Simpan presensi {$pert['ekskul']} tanggal {$pert['tanggal']}");
    flash('sukses', 'Presensi berhasil disimpan.');
    redirect('presensi.php?id=' . $idPert);
}

$menuAktif = 'pertemuan.php';
$judul = 'Presensi';
require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-head">
        <div>
            <h2 style="margin:0"><?= e($pert['ekskul']) ?></h2>
            <p class="muted" style="margin:4px 0 0">
                <?= e(tgl_indo($pert['tanggal'])) ?> &middot; Pembina: <?= e($pert['pembina']) ?>
            </p>
            <p style="margin:6px 0 0"><strong>Agenda:</strong> <?= e($pert['agenda']) ?></p>
        </div>
        <a class="btn btn-light btn-sm" href="pertemuan.php?ekskul=<?= (int)$pert['id_ekskul'] ?>">&larr; Kembali ke pertemuan</a>
    </div>
</div>

<div class="card">
    <?php if (!$siswa): ?>
        <p class="empty">Belum ada siswa aktif yang terdaftar di ekstrakurikuler ini.</p>
    <?php elseif ($bisaUbah): ?>
    <form method="post" action="presensi.php?id=<?= $idPert ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id_pertemuan" value="<?= $idPert ?>">
        <div class="btn-row" style="margin-bottom:14px">
            <button type="button" class="btn btn-light" data-semua-hadir>Tandai semua Hadir</button>
            <span class="muted">H = Hadir, I = Izin, S = Sakit, A = Alpa</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama siswa</th>
                        <th>Kekhususan</th>
                        <th>Status kehadiran</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                <?php $no = 0; foreach ($siswa as $s): $no++;
                    $terpilih = $s['status'] ?? 'H';
                    $sid = (int)$s['id_siswa'];
                ?>
                    <tr>
                        <td><?= $no ?></td>
                        <td><strong><?= e($s['nama']) ?></strong><br><span class="muted"><?= e($s['kode_siswa']) ?> &middot; <?= e($s['kelas']) ?></span></td>
                        <td><?= e($s['nama_jenis']) ?></td>
                        <td>
                            <div class="pills" role="radiogroup" aria-label="Status <?= e($s['nama']) ?>">
                                <?php foreach (LABEL_HADIR as $kode => $label): ?>
                                    <span class="pill-opt">
                                        <input type="radio" id="st-<?= $sid ?>-<?= $kode ?>"
                                               name="status[<?= $sid ?>]" value="<?= $kode ?>"
                                               <?= $terpilih === $kode ? 'checked' : '' ?>>
                                        <label for="st-<?= $sid ?>-<?= $kode ?>"><?= e($kode) ?> - <?= e($label) ?></label>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td>
                            <input name="catatan[<?= $sid ?>]" maxlength="255" value="<?= e($s['catatan']) ?>"
                                   placeholder="opsional" aria-label="Catatan <?= e($s['nama']) ?>">
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="btn-row" style="margin-top:18px">
            <button class="btn btn-ok" type="submit">Simpan presensi</button>
        </div>
    </form>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Nama siswa</th><th>Kekhususan</th><th>Status</th><th>Catatan</th></tr></thead>
                <tbody>
                <?php $no = 0; foreach ($siswa as $s): $no++; ?>
                    <tr>
                        <td><?= $no ?></td>
                        <td><strong><?= e($s['nama']) ?></strong></td>
                        <td><?= e($s['nama_jenis']) ?></td>
                        <td><?= e($s['status'] ? LABEL_HADIR[$s['status']] : 'Belum diisi') ?></td>
                        <td><?= e($s['catatan']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

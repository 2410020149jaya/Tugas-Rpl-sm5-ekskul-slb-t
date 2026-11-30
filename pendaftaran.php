<?php
/** Pendaftaran siswa ke ekstrakurikuler dengan pengecekan kuota otomatis (sisa kuota = aktif, selebihnya antre). */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

/** Jumlah peserta berstatus aktif pada satu ekskul. */
function kuota_terisi(PDO $pdo, int $idEkskul): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM pendaftaran WHERE id_ekskul = ? AND status = 'aktif'");
    $st->execute([$idEkskul]);
    return (int)$st->fetchColumn();
}

/** Jika ada kursi kosong, siswa pertama dalam antrean langsung diaktifkan. */
function promosikan_antrean(PDO $pdo, int $idEkskul): void
{
    $st = $pdo->prepare('SELECT kuota FROM ekskul WHERE id_ekskul = ?');
    $st->execute([$idEkskul]);
    $kuota = (int)$st->fetchColumn();

    if (kuota_terisi($pdo, $idEkskul) < $kuota) {
        $pdo->prepare("UPDATE pendaftaran SET status = 'aktif' WHERE id_daftar = (
                           SELECT id_daftar FROM (
                               SELECT id_daftar FROM pendaftaran
                               WHERE id_ekskul = ? AND status = 'menunggu'
                               ORDER BY tanggal, id_daftar LIMIT 1) AS antre)")
            ->execute([$idEkskul]);
    }
}

/* ---------- Proses (POST, hanya admin) ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    require_role('admin');

    $aksi    = (string)($_POST['aksi'] ?? '');
    $idEk    = (int)($_POST['id_ekskul'] ?? 0);
    $kembali = 'pendaftaran.php?ekskul=' . $idEk;

    if ($aksi === 'tambah') {
        $idSiswa = (int)($_POST['id_siswa'] ?? 0);
        $st = $pdo->prepare('SELECT kuota FROM ekskul WHERE id_ekskul = ?');
        $st->execute([$idEk]);
        $kuota = (int)$st->fetchColumn();

        if ($idSiswa === 0 || $kuota === 0) {
            flash('error', 'Pilih siswa dan ekstrakurikuler yang valid.');
            redirect($kembali);
        }

        $status = kuota_terisi($pdo, $idEk) < $kuota ? 'aktif' : 'menunggu';
        try {
            $pdo->prepare('INSERT INTO pendaftaran (id_siswa, id_ekskul, tanggal, status) VALUES (?, ?, CURDATE(), ?)')
                ->execute([$idSiswa, $idEk, $status]);
            log_aktivitas('DAFTAR_EKSKUL', "Daftarkan siswa #$idSiswa ke ekskul #$idEk (status: $status)");
            flash($status === 'aktif' ? 'sukses' : 'info',
                  $status === 'aktif' ? 'Siswa berhasil didaftarkan.'
                                      : 'Kuota penuh. Siswa masuk daftar antrean.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Siswa tersebut sudah terdaftar di ekstrakurikuler ini.');
            } else {
                throw $ex;
            }
        }
        redirect($kembali);
    }

    if ($aksi === 'status') {
        $idDaftar  = (int)($_POST['id_daftar'] ?? 0);
        $statusBaru = (string)($_POST['status'] ?? '');
        if (!array_key_exists($statusBaru, LABEL_STATUS_DAFTAR)) {
            flash('error', 'Status tidak valid.');
            redirect($kembali);
        }

        $st = $pdo->prepare('SELECT d.status, e.kuota FROM pendaftaran d JOIN ekskul e ON e.id_ekskul = d.id_ekskul
                             WHERE d.id_daftar = ?');
        $st->execute([$idDaftar]);
        $cur = $st->fetch();
        if (!$cur) {
            flash('error', 'Data pendaftaran tidak ditemukan.');
            redirect($kembali);
        }

        if ($statusBaru === 'aktif' && $cur['status'] !== 'aktif' && kuota_terisi($pdo, $idEk) >= (int)$cur['kuota']) {
            flash('error', 'Kuota sudah penuh. Keluarkan peserta lain atau pilih status Antre.');
            redirect($kembali);
        }

        $pdo->prepare('UPDATE pendaftaran SET status = ? WHERE id_daftar = ?')->execute([$statusBaru, $idDaftar]);
        if ($cur['status'] === 'aktif' && $statusBaru !== 'aktif') {
            promosikan_antrean($pdo, $idEk);
        }
        log_aktivitas('STATUS_DAFTAR', "Ubah status pendaftaran #$idDaftar menjadi $statusBaru");
        flash('sukses', 'Status pendaftaran diperbarui.');
        redirect($kembali);
    }

    if ($aksi === 'hapus') {
        $idDaftar = (int)($_POST['id_daftar'] ?? 0);
        $st = $pdo->prepare('SELECT status FROM pendaftaran WHERE id_daftar = ?');
        $st->execute([$idDaftar]);
        $wasAktif = $st->fetchColumn() === 'aktif';

        $pdo->prepare('DELETE FROM pendaftaran WHERE id_daftar = ?')->execute([$idDaftar]);
        if ($wasAktif) {
            promosikan_antrean($pdo, $idEk);
        }
        log_aktivitas('HAPUS_DAFTAR', "Hapus pendaftaran #$idDaftar");
        flash('sukses', 'Pendaftaran dihapus.');
        redirect($kembali);
    }
    redirect($kembali);
}

/* ---------- Tampilan (GET) ---------- */
$daftarEkskul = ekskul_daftar();
$ek = pilih_ekskul($daftarEkskul, (int)($_GET['ekskul'] ?? 0));
if ($ek === null) {
    $judul = 'Pendaftaran';
    require __DIR__ . '/includes/header.php';
    echo '<div class="card"><p class="empty">Belum ada ekstrakurikuler yang bisa ditampilkan.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$idEk   = (int)$ek['id_ekskul'];
$kuota  = (int)$ek['kuota'];
$bisaUbah = is_admin();

$st = $pdo->prepare("SELECT d.id_daftar, d.status, d.tanggal, s.kode_siswa, s.nama, s.kelas, k.nama_jenis
                     FROM pendaftaran d
                     JOIN siswa s ON s.id_siswa = d.id_siswa
                     JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
                     WHERE d.id_ekskul = ?
                     ORDER BY FIELD(d.status, 'aktif', 'menunggu', 'nonaktif'), d.tanggal, s.nama");
$st->execute([$idEk]);
$peserta = $st->fetchAll();

$terisi = kuota_terisi($pdo, $idEk);
$persen = $kuota > 0 ? min(100, round($terisi / $kuota * 100)) : 0;

$calon = [];
if ($bisaUbah) {
    $st = $pdo->prepare("SELECT s.id_siswa, s.kode_siswa, s.nama, s.kelas FROM siswa s
                         WHERE s.aktif = 1 AND s.id_siswa NOT IN (SELECT id_siswa FROM pendaftaran WHERE id_ekskul = ?)
                         ORDER BY s.nama");
    $st->execute([$idEk]);
    $calon = $st->fetchAll();
}

$judul = 'Pendaftaran Ekstrakurikuler';
require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <form method="get" class="toolbar">
        <div class="field">
            <label for="ekskul">Pilih ekstrakurikuler</label>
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

    <h2 style="margin:0 0 6px"><?= e($ek['nama']) ?></h2>
    <p class="muted" style="margin:0 0 12px">
        Pembina: <strong><?= e($ek['pembina']) ?></strong> &middot;
        <?= e($ek['hari']) ?>, <?= e(substr((string)$ek['jam'], 0, 5)) ?> WIB
    </p>
    <p style="margin:0 0 6px"><strong>Kuota terisi: <?= $terisi ?> dari <?= $kuota ?></strong>
        <?= $terisi >= $kuota ? '<span class="badge b-err">Penuh</span>' : '<span class="badge b-ok">Tersedia ' . ($kuota - $terisi) . ' kursi</span>' ?>
    </p>
    <div class="progress" aria-hidden="true"><span style="width:<?= $persen ?>%"></span></div>
</div>

<?php if ($bisaUbah): ?>
<div class="card">
    <h2>Daftarkan siswa baru</h2>
    <?php if (!$calon): ?>
        <p class="muted">Semua siswa aktif sudah terdaftar di ekstrakurikuler ini.</p>
    <?php else: ?>
    <form method="post" action="pendaftaran.php" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tambah">
        <input type="hidden" name="id_ekskul" value="<?= $idEk ?>">
        <div class="field">
            <label for="id_siswa">Siswa</label>
            <select id="id_siswa" name="id_siswa" required>
                <option value="">-- Pilih siswa --</option>
                <?php foreach ($calon as $c): ?>
                    <option value="<?= (int)$c['id_siswa'] ?>"><?= e($c['nama']) ?> (<?= e($c['kode_siswa']) ?>, <?= e($c['kelas']) ?>)</option>
                <?php endforeach; ?>
            </select>
            <span class="hint">Jika kuota penuh, siswa otomatis masuk antrean.</span>
        </div>
        <div class="field" style="justify-content:flex-end">
            <button class="btn btn-ok" type="submit">Daftarkan</button>
        </div>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <h2>Daftar peserta (<?= count($peserta) ?>)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama siswa</th>
                    <th>Kode</th>
                    <th>Kelas</th>
                    <th>Kekhususan</th>
                    <th>Tgl daftar</th>
                    <th>Status</th>
                    <?php if ($bisaUbah): ?><th>Ubah status / hapus</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (!$peserta): ?>
                <tr><td colspan="8" class="empty">Belum ada siswa yang terdaftar.</td></tr>
            <?php endif; ?>
            <?php $no = 0; foreach ($peserta as $p): $no++;
                $badge = match ($p['status']) { 'aktif' => 'b-ok', 'menunggu' => 'b-warn', default => 'b-err' };
            ?>
                <tr>
                    <td><?= $no ?></td>
                    <td><strong><?= e($p['nama']) ?></strong></td>
                    <td><?= e($p['kode_siswa']) ?></td>
                    <td><?= e($p['kelas']) ?></td>
                    <td><?= e($p['nama_jenis']) ?></td>
                    <td><?= e(tgl_pendek($p['tanggal'])) ?></td>
                    <td><span class="badge <?= $badge ?>"><?= e(LABEL_STATUS_DAFTAR[$p['status']]) ?></span></td>
                    <?php if ($bisaUbah): ?>
                    <td>
                        <div class="btn-row">
                            <form method="post" action="pendaftaran.php" class="btn-row" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="status">
                                <input type="hidden" name="id_ekskul" value="<?= $idEk ?>">
                                <input type="hidden" name="id_daftar" value="<?= (int)$p['id_daftar'] ?>">
                                <select name="status" aria-label="Status baru" style="width:auto;min-height:38px">
                                    <?php foreach (LABEL_STATUS_DAFTAR as $kode => $label): ?>
                                        <option value="<?= e($kode) ?>" <?= $p['status'] === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-light btn-sm" type="submit">Simpan</button>
                            </form>
                            <form method="post" action="pendaftaran.php" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id_ekskul" value="<?= $idEk ?>">
                                <input type="hidden" name="id_daftar" value="<?= (int)$p['id_daftar'] ?>">
                                <button class="btn btn-danger btn-sm" type="submit"
                                        data-confirm="Hapus pendaftaran siswa ini?">Hapus</button>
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

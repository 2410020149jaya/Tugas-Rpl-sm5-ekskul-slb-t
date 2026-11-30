<?php
/**
 * Pengajuan peralatan/kegiatan:
 * - Admin & guru pembimbing membuat pengajuan (sesuai ekskul yang dibina).
 * - Kepala sekolah menyetujui, merevisi, atau menolak.
 * - Admin mencatat realisasi biaya setelah disetujui.
 */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'tambah') {
        require_role('admin', 'pembina');
        $idEk    = (int)($_POST['id_ekskul'] ?? 0);
        $barang  = trim((string)($_POST['nama_barang'] ?? ''));
        $jumlah  = (int)($_POST['jumlah'] ?? 0);
        $biaya   = (float)str_replace(['.', ','], ['', '.'], (string)($_POST['perkiraan_biaya'] ?? '0'));
        $catatan = trim((string)($_POST['catatan'] ?? ''));

        if (!ekskul_boleh_kelola($idEk) || $barang === '' || $jumlah < 1 || $biaya < 0) {
            flash('error', 'Lengkapi nama barang, jumlah (minimal 1), dan perkiraan biaya dengan benar.');
            redirect('pengajuan.php');
        }
        $pdo->prepare("INSERT INTO pengajuan (id_ekskul, id_user, tanggal_ajuan, nama_barang, jumlah,
                       perkiraan_biaya, status, catatan) VALUES (?, ?, CURDATE(), ?, ?, ?, 'diajukan', ?)")
            ->execute([$idEk, current_user()['id'], $barang, $jumlah, $biaya, $catatan ?: null]);
        log_aktivitas('AJUAN', "Ajukan $barang ($jumlah) untuk ekskul #$idEk");
        flash('sukses', 'Pengajuan berhasil dikirim ke Kepala Sekolah.');
        redirect('pengajuan.php');
    }

    if ($aksi === 'status') {
        require_role('kepsek');
        $idAjuan = (int)($_POST['id_ajuan'] ?? 0);
        $status  = (string)($_POST['status'] ?? '');
        $catatan = trim((string)($_POST['catatan'] ?? ''));
        if (!in_array($status, ['disetujui', 'revisi', 'ditolak'], true)) {
            flash('error', 'Status persetujuan tidak valid.');
            redirect('pengajuan.php');
        }
        $pdo->prepare('UPDATE pengajuan SET status = ?, catatan = ? WHERE id_ajuan = ?')
            ->execute([$status, $catatan ?: null, $idAjuan]);
        log_aktivitas('STATUS_AJUAN', "Ajuan #$idAjuan menjadi $status");
        flash('sukses', 'Status pengajuan diperbarui.');
        redirect('pengajuan.php');
    }

    if ($aksi === 'realisasi') {
        require_role('admin');
        $idAjuan   = (int)($_POST['id_ajuan'] ?? 0);
        $realisasi = (float)str_replace(['.', ','], ['', '.'], (string)($_POST['realisasi'] ?? '0'));
        $pdo->prepare("UPDATE pengajuan SET realisasi = ? WHERE id_ajuan = ? AND status = 'disetujui'")
            ->execute([$realisasi, $idAjuan]);
        log_aktivitas('REALISASI_AJUAN', "Catat realisasi ajuan #$idAjuan");
        flash('sukses', 'Realisasi biaya dicatat.');
        redirect('pengajuan.php');
    }

    if ($aksi === 'hapus') {
        require_role('admin');
        $pdo->prepare('DELETE FROM pengajuan WHERE id_ajuan = ?')->execute([(int)($_POST['id_ajuan'] ?? 0)]);
        log_aktivitas('HAPUS_AJUAN', 'Hapus pengajuan #' . (int)($_POST['id_ajuan'] ?? 0));
        flash('sukses', 'Pengajuan dihapus.');
        redirect('pengajuan.php');
    }
    redirect('pengajuan.php');
}

/* ---------- Tampilan ---------- */
$daftarEkskul = ekskul_daftar();
$bisaAjukan   = is_admin() || is_pembina();
$bisaSetujui  = is_kepsek();
$bisaRealisasi = is_admin();

$filterStatus = (string)($_GET['status'] ?? '');
$params = [];
$sql = "SELECT a.*, e.nama AS ekskul, u.nama AS pengaju
        FROM pengajuan a
        JOIN ekskul e ON e.id_ekskul = a.id_ekskul
        JOIN users u ON u.id_user = a.id_user
        WHERE 1 = 1";
if (is_pembina()) {
    $sql .= ' AND e.id_pembina = ?';
    $params[] = current_user()['id'];
}
if (array_key_exists($filterStatus, LABEL_STATUS_AJUAN)) {
    $sql .= ' AND a.status = ?';
    $params[] = $filterStatus;
}
$sql .= " ORDER BY FIELD(a.status, 'diajukan', 'revisi', 'disetujui', 'ditolak'), a.tanggal_ajuan DESC, a.id_ajuan DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$ajuan = $st->fetchAll();

$judul = 'Pengajuan Peralatan';
require __DIR__ . '/includes/header.php';
?>

<?php if ($bisaAjukan && $daftarEkskul): ?>
<div class="card">
    <h2>Buat pengajuan baru</h2>
    <form method="post" action="pengajuan.php" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tambah">
        <div class="field">
            <label for="id_ekskul">Untuk ekstrakurikuler</label>
            <select id="id_ekskul" name="id_ekskul" required>
                <?php foreach ($daftarEkskul as $d): ?>
                    <option value="<?= (int)$d['id_ekskul'] ?>"><?= e($d['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="nama_barang">Nama barang / kegiatan</label>
            <input id="nama_barang" name="nama_barang" required maxlength="100" placeholder="contoh: cat air 12 warna">
        </div>
        <div class="field">
            <label for="jumlah">Jumlah</label>
            <input id="jumlah" name="jumlah" type="number" min="1" required value="1">
        </div>
        <div class="field">
            <label for="perkiraan_biaya">Perkiraan biaya (Rp)</label>
            <input id="perkiraan_biaya" name="perkiraan_biaya" inputmode="numeric" required value="0">
        </div>
        <div class="field full">
            <label for="catatan">Keterangan (opsional)</label>
            <textarea id="catatan" name="catatan" placeholder="alasan atau rincian kebutuhan"></textarea>
        </div>
        <div class="field full btn-row">
            <button class="btn btn-ok" type="submit">Kirim pengajuan</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <form method="get" class="toolbar">
        <div class="field">
            <label for="status">Filter status</label>
            <select id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach (LABEL_STATUS_AJUAN as $kode => $label): ?>
                    <option value="<?= e($kode) ?>" <?= $filterStatus === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Terapkan</button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Ekskul</th>
                    <th>Barang / kegiatan</th>
                    <th class="num">Jml</th>
                    <th class="num">Perkiraan</th>
                    <th class="num">Realisasi</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                    <th>Tindakan</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$ajuan): ?>
                <tr><td colspan="9" class="empty">Belum ada pengajuan.</td></tr>
            <?php endif; ?>
            <?php foreach ($ajuan as $a):
                $badge = match ($a['status']) { 'disetujui' => 'b-ok', 'diajukan' => 'b-warn', default => 'b-err' };
            ?>
                <tr>
                    <td><?= e(tgl_pendek($a['tanggal_ajuan'])) ?><br><span class="muted"><?= e($a['pengaju']) ?></span></td>
                    <td><?= e($a['ekskul']) ?></td>
                    <td><strong><?= e($a['nama_barang']) ?></strong></td>
                    <td class="num"><?= (int)$a['jumlah'] ?></td>
                    <td class="num"><?= e(rupiah($a['perkiraan_biaya'])) ?></td>
                    <td class="num"><?= $a['realisasi'] !== null ? e(rupiah($a['realisasi'])) : '-' ?></td>
                    <td><span class="badge <?= $badge ?>"><?= e(LABEL_STATUS_AJUAN[$a['status']]) ?></span></td>
                    <td><?= e($a['catatan'] ?: '-') ?></td>
                    <td>
                        <?php if ($bisaSetujui): ?>
                        <form method="post" action="pengajuan.php" class="grid" style="gap:6px;min-width:200px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="status">
                            <input type="hidden" name="id_ajuan" value="<?= (int)$a['id_ajuan'] ?>">
                            <select name="status" aria-label="Keputusan">
                                <option value="disetujui" <?= $a['status'] === 'disetujui' ? 'selected' : '' ?>>Setujui</option>
                                <option value="revisi" <?= $a['status'] === 'revisi' ? 'selected' : '' ?>>Minta revisi</option>
                                <option value="ditolak" <?= $a['status'] === 'ditolak' ? 'selected' : '' ?>>Tolak</option>
                            </select>
                            <input name="catatan" maxlength="255" placeholder="catatan (opsional)" aria-label="Catatan keputusan">
                            <button class="btn btn-primary btn-sm" type="submit">Simpan keputusan</button>
                        </form>
                        <?php endif; ?>

                        <?php if ($bisaRealisasi && $a['status'] === 'disetujui'): ?>
                        <form method="post" action="pengajuan.php" class="btn-row" style="margin-top:6px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="realisasi">
                            <input type="hidden" name="id_ajuan" value="<?= (int)$a['id_ajuan'] ?>">
                            <input name="realisasi" inputmode="numeric" placeholder="realisasi Rp" style="width:150px;min-height:38px"
                                   value="<?= $a['realisasi'] !== null ? (int)$a['realisasi'] : '' ?>" aria-label="Realisasi biaya">
                            <button class="btn btn-light btn-sm" type="submit">Catat</button>
                        </form>
                        <?php endif; ?>

                        <?php if ($bisaRealisasi): ?>
                        <form method="post" action="pengajuan.php" style="margin-top:6px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_ajuan" value="<?= (int)$a['id_ajuan'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit" data-confirm="Hapus pengajuan ini?">Hapus</button>
                        </form>
                        <?php endif; ?>

                        <?php if (!$bisaSetujui && !$bisaRealisasi): ?>
                            <span class="muted">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

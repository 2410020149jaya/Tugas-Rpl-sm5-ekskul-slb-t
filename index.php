<?php
/** Dashboard: ringkasan kegiatan ekstrakurikuler per periode. */
require_once __DIR__ . '/config/app.php';
require_login();

$periode = (string)($_GET['periode'] ?? '');
if (!periode_valid($periode)) {
    $periode = periode_default();
}

$idPembina = is_pembina() ? (int)current_user()['id'] : null;
$rekap = rekap_kehadiran($periode, $idPembina);

$totPeserta = $totPertemuan = $totHadir = $totTercatat = 0;
foreach ($rekap as $r) {
    $totPeserta   += $r['peserta'];
    $totPertemuan += $r['pertemuan'];
    $totHadir     += $r['hadir'];
    $totTercatat  += $r['tercatat'];
}
$rataTotal = $totTercatat > 0 ? round($totHadir / $totTercatat * 100, 1) : null;

$paramPembina = $idPembina !== null ? [$idPembina] : [];
$siswaAktif   = is_pembina() ? $totPeserta : hitung("SELECT COUNT(*) FROM siswa WHERE aktif = 1");
$ajuanMenunggu = hitung("SELECT COUNT(*) FROM pengajuan p JOIN ekskul e ON e.id_ekskul = p.id_ekskul
                         WHERE p.status = 'diajukan'" . ($idPembina !== null ? ' AND e.id_pembina = ?' : ''), $paramPembina);
$antre = hitung("SELECT COUNT(*) FROM pendaftaran d JOIN ekskul e ON e.id_ekskul = d.id_ekskul
                 WHERE d.status = 'menunggu'" . ($idPembina !== null ? ' AND e.id_pembina = ?' : ''), $paramPembina);

$logs = db()->query("SELECT l.waktu, l.aksi, l.keterangan, u.nama
                     FROM log_aktivitas l LEFT JOIN users u ON u.id_user = l.id_user
                     ORDER BY l.id_log DESC LIMIT 8")->fetchAll();

$judul = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="card-head">
    <div>
        <h2 style="margin:0;font-size:1.5rem">Selamat datang, <?= e(current_user()['nama']) ?></h2>
        <p class="muted" style="margin:4px 0 0">Ringkasan kegiatan periode <strong><?= e(periode_label($periode)) ?></strong></p>
    </div>
    <form method="get" class="btn-row no-print">
        <label for="periode">Periode</label>
        <input id="periode" type="month" name="periode" value="<?= e($periode) ?>" style="width:auto">
        <button class="btn btn-primary btn-sm" type="submit">Tampilkan</button>
    </form>
</div>

<div class="stat-grid" style="margin-top:18px">
    <div class="stat">
        <div class="angka"><?= number_format($siswaAktif) ?></div>
        <div class="label"><?= is_pembina() ? 'Peserta di ekskul saya' : 'Siswa aktif' ?></div>
    </div>
    <div class="stat">
        <div class="angka"><?= count($rekap) ?></div>
        <div class="label">Ekstrakurikuler</div>
    </div>
    <div class="stat">
        <div class="angka"><?= $totPertemuan ?></div>
        <div class="label">Pertemuan pada periode</div>
    </div>
    <div class="stat">
        <div class="angka"><?= $rataTotal === null ? '-' : number_format($rataTotal, 1, ',', '.') . '%' ?></div>
        <div class="label">Rata-rata kehadiran</div>
    </div>
    <div class="stat">
        <div class="angka"><?= $ajuanMenunggu ?></div>
        <div class="label">Pengajuan menunggu</div>
    </div>
    <div class="stat">
        <div class="angka"><?= $antre ?></div>
        <div class="label">Siswa dalam antrean</div>
    </div>
</div>

<div class="card">
    <h2>Menu cepat</h2>
    <div class="quick-grid">
        <?php if (is_admin()): ?>
            <a href="siswa.php?aksi=tambah">+ Tambah Siswa</a>
            <a href="pendaftaran.php">Pendaftaran Ekskul</a>
        <?php endif; ?>
        <?php if (is_admin() || is_pembina()): ?>
            <a href="pertemuan.php">Input Presensi</a>
            <a href="perkembangan.php">Catatan Perkembangan</a>
            <a href="pengajuan.php">Ajukan Peralatan</a>
        <?php endif; ?>
        <?php if (is_kepsek()): ?>
            <a href="pengajuan.php">Setujui Pengajuan</a>
        <?php endif; ?>
        <a href="laporan.php?jenis=kehadiran&amp;periode=<?= e($periode) ?>">Laporan Kehadiran</a>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>Rekap kegiatan per ekstrakurikuler</h2>
        <a class="btn btn-light btn-sm" href="laporan.php?jenis=kehadiran&amp;periode=<?= e($periode) ?>">Lihat laporan lengkap</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Ekskul</th>
                    <th>Pembina</th>
                    <th>Jadwal</th>
                    <th>Peserta / Kuota</th>
                    <th class="num">Pertemuan</th>
                    <th class="num">Rata-rata hadir</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rekap): ?>
                <tr><td colspan="7" class="empty">Belum ada data ekstrakurikuler untuk akun ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($rekap as $r):
                $persen = $r['kuota'] > 0 ? min(100, round($r['peserta'] / $r['kuota'] * 100)) : 0;
                $kelasBadge = match (true) {
                    $r['keterangan'] === 'Sangat baik' => 'b-ok',
                    $r['keterangan'] === 'Perlu perhatian' => 'b-err',
                    $r['keterangan'] === 'Baik' => 'b-ok',
                    default => 'b-warn',
                };
            ?>
                <tr>
                    <td><strong><?= e($r['ekskul']) ?></strong></td>
                    <td><?= e($r['pembina']) ?></td>
                    <td><?= e($r['hari']) ?>, <?= e(substr((string)$r['jam'], 0, 5)) ?></td>
                    <td>
                        <?= $r['peserta'] ?> / <?= (int)$r['kuota'] ?>
                        <div class="progress" aria-hidden="true"><span style="width:<?= $persen ?>%"></span></div>
                    </td>
                    <td class="num"><?= $r['pertemuan'] ?></td>
                    <td class="num"><?= $r['rata'] === null ? '-' : number_format((float)$r['rata'], 1, ',', '.') . '%' ?></td>
                    <td><span class="badge <?= $kelasBadge ?>"><?= e($r['keterangan']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Aktivitas terbaru</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th></tr></thead>
            <tbody>
            <?php if (!$logs): ?>
                <tr><td colspan="3" class="empty">Belum ada aktivitas.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td><?= e(date('d/m/Y H:i', strtotime($l['waktu']))) ?></td>
                    <td><?= e($l['nama'] ?? 'Sistem') ?></td>
                    <td><?= e($l['keterangan']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

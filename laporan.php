<?php
/**
 * Laporan (5 jenis). Dapat dicetak / disimpan sebagai PDF dari peramban:
 *  1. kehadiran     : rekapitulasi kehadiran siswa per ekstrakurikuler
 *  2. pemetaan      : pemetaan siswa berdasarkan jenis kekhususan
 *  3. perkembangan  : catatan perkembangan keterampilan siswa per periode
 *  4. realisasi     : realisasi anggaran dan peralatan (pengajuan) per periode
 *  5. pendaftaran   : rekap pendaftaran ekstrakurikuler
 */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

$jenisList = [
    'kehadiran'   => '1. Rekapitulasi kehadiran per ekstrakurikuler',
    'pemetaan'    => '2. Pemetaan siswa berdasarkan kekhususan',
    'perkembangan' => '3. Catatan perkembangan keterampilan siswa',
    'realisasi'   => '4. Realisasi anggaran dan peralatan',
    'pendaftaran' => '5. Rekap pendaftaran ekstrakurikuler',
];
$jenis = (string)($_GET['jenis'] ?? 'kehadiran');
if (!array_key_exists($jenis, $jenisList)) {
    $jenis = 'kehadiran';
}
$periode = (string)($_GET['periode'] ?? '');
if (!periode_valid($periode)) {
    $periode = periode_default();
}

/* Ekstrakurikuler yang boleh dilihat user; 0 = semua */
$daftarEkskul = ekskul_daftar();
$ekId  = (int)($_GET['ekskul'] ?? 0);
$idsSemua = array_map(fn($d) => (int)$d['id_ekskul'], $daftarEkskul);
$ids = ($ekId > 0 && in_array($ekId, $idsSemua, true)) ? [$ekId] : $idsSemua;
$idPembina = is_pembina() ? (int)current_user()['id'] : null;

$kepala = $pdo->query("SELECT nama FROM users WHERE role = 'kepsek' AND aktif = 1 ORDER BY id_user LIMIT 1")->fetchColumn() ?: '........................';
$koordinator = $pdo->query("SELECT nama FROM users WHERE role = 'admin' AND aktif = 1 ORDER BY id_user LIMIT 1")->fetchColumn() ?: '........................';

/** Placeholder IN (...) untuk daftar id ekskul. */
function in_ids(array $ids): string { return $ids ? implode(',', array_fill(0, count($ids), '?')) : 'NULL'; }

/* ---------- Ambil data sesuai jenis laporan ---------- */
$baris = [];
$total = [];
if (!$ids) {
    $baris = [];
} elseif ($jenis === 'kehadiran') {
    $baris = array_values(array_filter(rekap_kehadiran($periode, $idPembina), fn($r) => in_array((int)$r['id_ekskul'], $ids, true)));
} elseif ($jenis === 'pemetaan') {
    $sql = "SELECT s.kode_siswa, s.nama, s.kelas, k.nama_jenis, k.kategori, s.kebutuhan_pendampingan,
                   (SELECT GROUP_CONCAT(e.nama ORDER BY e.nama SEPARATOR ', ')
                      FROM pendaftaran d JOIN ekskul e ON e.id_ekskul = d.id_ekskul
                     WHERE d.id_siswa = s.id_siswa AND d.status = 'aktif'
                       AND d.id_ekskul IN (" . in_ids($ids) . ")) AS ekskul
            FROM siswa s JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
            WHERE s.aktif = 1 AND EXISTS (SELECT 1 FROM pendaftaran d2
                    WHERE d2.id_siswa = s.id_siswa AND d2.status = 'aktif' AND d2.id_ekskul IN (" . in_ids($ids) . "))
            ORDER BY k.kategori, k.nama_jenis, s.nama";
    $st = $pdo->prepare($sql);
    $st->execute(array_merge($ids, $ids));
    $baris = $st->fetchAll();
} elseif ($jenis === 'perkembangan') {
    $st = $pdo->prepare("SELECT e.nama AS ekskul, s.nama, s.kelas, k.nama_jenis, pk.skor, pk.catatan
                         FROM perkembangan pk
                         JOIN siswa s ON s.id_siswa = pk.id_siswa
                         JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
                         JOIN ekskul e ON e.id_ekskul = pk.id_ekskul
                         WHERE pk.periode = ? AND pk.id_ekskul IN (" . in_ids($ids) . ")
                         ORDER BY e.nama, s.nama");
    $st->execute(array_merge([$periode], $ids));
    $baris = $st->fetchAll();
} elseif ($jenis === 'realisasi') {
    $st = $pdo->prepare("SELECT a.tanggal_ajuan, e.nama AS ekskul, a.nama_barang, a.jumlah,
                                a.perkiraan_biaya, a.realisasi, a.status, u.nama AS pengaju
                         FROM pengajuan a
                         JOIN ekskul e ON e.id_ekskul = a.id_ekskul
                         JOIN users u ON u.id_user = a.id_user
                         WHERE DATE_FORMAT(a.tanggal_ajuan, '%Y-%m') = ? AND a.id_ekskul IN (" . in_ids($ids) . ")
                         ORDER BY a.tanggal_ajuan, e.nama");
    $st->execute(array_merge([$periode], $ids));
    $baris = $st->fetchAll();
    $total = ['perkiraan' => 0.0, 'realisasi' => 0.0];
    foreach ($baris as $r) {
        $total['perkiraan'] += (float)$r['perkiraan_biaya'];
        $total['realisasi'] += (float)($r['realisasi'] ?? 0);
    }
} elseif ($jenis === 'pendaftaran') {
    $st = $pdo->prepare("SELECT e.nama AS ekskul, d.tanggal, d.status, s.kode_siswa, s.nama, s.kelas, k.nama_jenis
                         FROM pendaftaran d
                         JOIN ekskul e ON e.id_ekskul = d.id_ekskul
                         JOIN siswa s ON s.id_siswa = d.id_siswa
                         JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
                         WHERE d.id_ekskul IN (" . in_ids($ids) . ")
                         ORDER BY e.nama, FIELD(d.status, 'aktif', 'menunggu', 'nonaktif'), s.nama");
    $st->execute($ids);
    $baris = $st->fetchAll();
}

$judulLaporan = [
    'kehadiran'    => 'REKAPITULASI KEHADIRAN SISWA PER EKSTRAKURIKULER',
    'pemetaan'     => 'PEMETAAN SISWA BERDASARKAN JENIS KEKHUSUSAN',
    'perkembangan' => 'CATATAN PERKEMBANGAN KETERAMPILAN SISWA',
    'realisasi'    => 'REALISASI ANGGARAN DAN PERALATAN EKSTRAKURIKULER',
    'pendaftaran'  => 'REKAP PENDAFTARAN EKSTRAKURIKULER',
][$jenis];
$tglTtd = (string)($_GET['tgl_ttd'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglTtd)) {
    $tglTtd = '2026-09-28';
}
$pakaiPeriode = in_array($jenis, ['kehadiran', 'perkembangan', 'realisasi'], true);

$judul = 'Laporan';
require __DIR__ . '/includes/header.php';
?>

<div class="card no-print">
    <form method="get" class="toolbar">
        <div class="field" style="flex:2">
            <label for="jenis">Jenis laporan</label>
            <select id="jenis" name="jenis">
                <?php foreach ($jenisList as $kode => $label): ?>
                    <option value="<?= e($kode) ?>" <?= $jenis === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="periode">Periode</label>
            <input id="periode" type="month" name="periode" value="<?= e($periode) ?>">
        </div>
        <div class="field">
            <label for="ekskul">Ekstrakurikuler</label>
            <select id="ekskul" name="ekskul">
                <option value="0">Semua ekstrakurikuler</option>
                <?php foreach ($daftarEkskul as $d): ?>
                    <option value="<?= (int)$d['id_ekskul'] ?>" <?= $ekId === (int)$d['id_ekskul'] ? 'selected' : '' ?>><?= e($d['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="tgl_ttd">Tanggal tanda tangan</label>
            <input id="tgl_ttd" type="date" name="tgl_ttd" value="<?= e($tglTtd) ?>">
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Tampilkan</button>
            <button class="btn btn-ok" type="button" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </form>
    <p class="muted" style="margin:0">Periode berlaku untuk laporan 1, 3, dan 4. Ekstrakurikuler berlaku untuk semua laporan.</p>
</div>

<div class="card">
<div class="paper">
    <!-- Kop surat -->
    <div class="kop">
        <img class="logo-img" src="assets/img/logo-kalsel.png" alt="Logo Provinsi Kalimantan Selatan">
        <div class="teks">
            PEMERINTAH PROVINSI KALIMANTAN SELATAN<br>
            DINAS PENDIDIKAN DAN KEBUDAYAAN<br>
            <span class="nama-sekolah"><?= e(strtoupper(NAMA_SEKOLAH)) ?></span>
            <small>Alamat: Jl. Barito Hulu No. 33 RT 51 RW 03 Banjarmasin &middot; HP. 0852-4857-7773</small>
            <small>Laman: slbnpelambuanbanjarmasin.sch.id &middot; Pos-el: slbnpelambuan@gmail.com</small>
        </div>
        <img class="logo-img" src="assets/img/logo-slb.png" alt="Logo SLB Negeri Pelambuan">
    </div>

    <div class="judul-laporan"><?= e($judulLaporan) ?></div>
    <?php if ($pakaiPeriode): ?>
        <div class="meta-laporan">PERIODE : <?= e(periode_label($periode)) ?></div>
    <?php endif; ?>

<?php if ($jenis === 'kehadiran'): ?>
    <div class="table-wrap" style="border:none">
        <table>
            <thead>
                <tr>
                    <th>Eskul</th><th>Pembina</th>
                    <th class="num">Jumlah Pertemuan</th><th class="num">Jumlah Peserta</th>
                    <th class="num">Rata-Rata Kehadiran</th><th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$baris): ?><tr><td colspan="6" class="empty">Belum ada data.</td></tr><?php endif; ?>
            <?php foreach ($baris as $r): ?>
                <tr>
                    <td><?= e($r['ekskul']) ?></td>
                    <td><?= e($r['pembina']) ?></td>
                    <td class="num"><?= $r['pertemuan'] ?></td>
                    <td class="num"><?= $r['peserta'] ?></td>
                    <td class="num"><?= $r['rata'] === null ? '-' : number_format((float)$r['rata'], 1, ',', '.') . '%' ?></td>
                    <td><?= e($r['keterangan']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted" style="font-size:.85rem;margin-top:8px">
        Rata-rata kehadiran = jumlah status Hadir dibagi seluruh presensi yang tercatat pada periode tersebut.
    </p>

<?php elseif ($jenis === 'pemetaan'): ?>
    <div class="table-wrap" style="border:none">
        <table>
            <thead><tr>
                <th>No</th><th>Kode</th><th>Nama siswa</th><th>Kelas</th><th>Kekhususan</th>
                <th>Kategori</th><th>Ekskul diikuti</th><th>Kebutuhan pendampingan</th>
            </tr></thead>
            <tbody>
            <?php if (!$baris): ?><tr><td colspan="8" class="empty">Belum ada data.</td></tr><?php endif; ?>
            <?php $no = 0; foreach ($baris as $r): $no++; ?>
                <tr>
                    <td><?= $no ?></td><td><?= e($r['kode_siswa']) ?></td><td><?= e($r['nama']) ?></td>
                    <td><?= e($r['kelas']) ?></td><td><?= e($r['nama_jenis']) ?></td><td><?= e($r['kategori']) ?></td>
                    <td><?= e($r['ekskul'] ?: '-') ?></td><td><?= e($r['kebutuhan_pendampingan']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($jenis === 'perkembangan'): ?>
    <div class="table-wrap" style="border:none">
        <table>
            <thead><tr>
                <th>No</th><th>Ekstrakurikuler</th><th>Nama siswa</th><th>Kelas</th><th>Kekhususan</th>
                <th>Skor</th><th>Catatan pembina</th>
            </tr></thead>
            <tbody>
            <?php if (!$baris): ?><tr><td colspan="7" class="empty">Belum ada catatan perkembangan pada periode ini.</td></tr><?php endif; ?>
            <?php $no = 0; foreach ($baris as $r): $no++; ?>
                <tr>
                    <td><?= $no ?></td><td><?= e($r['ekskul']) ?></td><td><?= e($r['nama']) ?></td>
                    <td><?= e($r['kelas']) ?></td><td><?= e($r['nama_jenis']) ?></td>
                    <td><?= e(LABEL_SKOR[(int)$r['skor']] ?? '-') ?></td><td><?= e($r['catatan'] ?: '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($jenis === 'realisasi'): ?>
    <div class="table-wrap" style="border:none">
        <table>
            <thead><tr>
                <th>Tanggal</th><th>Ekskul</th><th>Barang / kegiatan</th><th class="num">Jml</th>
                <th class="num">Perkiraan</th><th class="num">Realisasi</th><th>Status</th><th>Pengaju</th>
            </tr></thead>
            <tbody>
            <?php if (!$baris): ?><tr><td colspan="8" class="empty">Belum ada pengajuan pada periode ini.</td></tr><?php endif; ?>
            <?php foreach ($baris as $r): ?>
                <tr>
                    <td><?= e(tgl_pendek($r['tanggal_ajuan'])) ?></td><td><?= e($r['ekskul']) ?></td>
                    <td><?= e($r['nama_barang']) ?></td><td class="num"><?= (int)$r['jumlah'] ?></td>
                    <td class="num"><?= e(rupiah($r['perkiraan_biaya'])) ?></td>
                    <td class="num"><?= $r['realisasi'] !== null ? e(rupiah($r['realisasi'])) : '-' ?></td>
                    <td><?= e(LABEL_STATUS_AJUAN[$r['status']]) ?></td><td><?= e($r['pengaju']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($baris): ?>
                <tr>
                    <th colspan="4" class="num">Total</th>
                    <th class="num"><?= e(rupiah($total['perkiraan'])) ?></th>
                    <th class="num"><?= e(rupiah($total['realisasi'])) ?></th>
                    <th colspan="2"></th>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php else: /* pendaftaran */ ?>
    <div class="table-wrap" style="border:none">
        <table>
            <thead><tr>
                <th>No</th><th>Ekstrakurikuler</th><th>Kode</th><th>Nama siswa</th><th>Kelas</th>
                <th>Kekhususan</th><th>Tgl daftar</th><th>Status</th>
            </tr></thead>
            <tbody>
            <?php if (!$baris): ?><tr><td colspan="8" class="empty">Belum ada pendaftaran.</td></tr><?php endif; ?>
            <?php $no = 0; foreach ($baris as $r): $no++; ?>
                <tr>
                    <td><?= $no ?></td><td><?= e($r['ekskul']) ?></td><td><?= e($r['kode_siswa']) ?></td>
                    <td><?= e($r['nama']) ?></td><td><?= e($r['kelas']) ?></td><td><?= e($r['nama_jenis']) ?></td>
                    <td><?= e(tgl_pendek($r['tanggal'])) ?></td><td><?= e(LABEL_STATUS_DAFTAR[$r['status']]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

    <!-- Tanda tangan -->
    <div class="ttd">
        <div class="blok">
            Koordinator Kesiswaan
            <div class="garis"><?= e($koordinator) ?></div>
        </div>
        <div class="blok">
            Banjarmasin, <?= e((int)date('j', strtotime($tglTtd)) . ' ' . NAMA_BULAN[(int)date('n', strtotime($tglTtd))] . ' ' . date('Y', strtotime($tglTtd))) ?><br>
            Kepala <?= e(NAMA_SEKOLAH) ?>
            <div class="garis"><?= e($kepala) ?></div>
        </div>
    </div>
</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

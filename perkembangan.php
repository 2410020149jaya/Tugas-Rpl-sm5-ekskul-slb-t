<?php
/** Catatan perkembangan keterampilan siswa per periode (skor 1-4 dan catatan pembina). */
require_once __DIR__ . '/config/app.php';
require_login();
$pdo = db();

$daftarEkskul = ekskul_daftar();
$periode = (string)($_REQUEST['periode'] ?? '');
if (!periode_valid($periode)) {
    $periode = periode_default();
}
$ek = pilih_ekskul($daftarEkskul, (int)($_REQUEST['ekskul'] ?? 0));
$idEk = $ek ? (int)$ek['id_ekskul'] : 0;
$bisaUbah = $ek !== null && ekskul_boleh_kelola($idEk);
$kembali = 'perkembangan.php?ekskul=' . $idEk . '&periode=' . $periode;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_post();
    if (!$bisaUbah) {
        flash('error', 'Anda tidak berwenang mengisi catatan perkembangan ekskul ini.');
        redirect($kembali);
    }

    $skorInput = (array)($_POST['skor'] ?? []);
    $catatanIn = (array)($_POST['catatan'] ?? []);

    $simpan = $pdo->prepare('INSERT INTO perkembangan (id_siswa, id_ekskul, periode, skor, catatan, id_penilai)
                             VALUES (?, ?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE skor = VALUES(skor), catatan = VALUES(catatan),
                                                     id_penilai = VALUES(id_penilai)');
    $pdo->beginTransaction();
    foreach ($skorInput as $sid => $skor) {
        $skor = (int)$skor;
        if (!array_key_exists($skor, LABEL_SKOR)) {
            continue; // lewati siswa yang belum dinilai
        }
        $teks = mb_substr(trim((string)($catatanIn[$sid] ?? '')), 0, 2000);
        $simpan->execute([(int)$sid, $idEk, $periode, $skor, $teks !== '' ? $teks : null, current_user()['id']]);
    }
    $pdo->commit();

    log_aktivitas('PERKEMBANGAN', "Simpan catatan perkembangan ekskul #$idEk periode $periode");
    flash('sukses', 'Catatan perkembangan berhasil disimpan.');
    redirect($kembali);
}

$siswa = [];
if ($ek !== null) {
    $st = $pdo->prepare("SELECT s.id_siswa, s.nama, s.kelas, k.nama_jenis,
                                pk.skor, pk.catatan
                         FROM pendaftaran d
                         JOIN siswa s ON s.id_siswa = d.id_siswa
                         JOIN kekhususan k ON k.id_kekhususan = s.id_kekhususan
                         LEFT JOIN perkembangan pk ON pk.id_siswa = s.id_siswa
                                AND pk.id_ekskul = d.id_ekskul AND pk.periode = ?
                         WHERE d.id_ekskul = ? AND d.status = 'aktif'
                         ORDER BY s.nama");
    $st->execute([$periode, $idEk]);
    $siswa = $st->fetchAll();
}

$judul = 'Catatan Perkembangan';
require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <form method="get" class="toolbar">
        <div class="field">
            <label for="ekskul">Ekstrakurikuler</label>
            <select id="ekskul" name="ekskul">
                <?php foreach ($daftarEkskul as $d): ?>
                    <option value="<?= (int)$d['id_ekskul'] ?>" <?= $idEk === (int)$d['id_ekskul'] ? 'selected' : '' ?>>
                        <?= e($d['nama']) ?> - <?= e($d['pembina']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="periode">Periode penilaian</label>
            <input id="periode" type="month" name="periode" value="<?= e($periode) ?>">
        </div>
        <button class="btn btn-primary" type="submit">Tampilkan</button>
    </form>
</div>

<?php if ($ek === null): ?>
    <div class="card"><p class="empty">Belum ada ekstrakurikuler untuk akun ini.</p></div>
<?php else: ?>
<div class="card">
    <h2><?= e($ek['nama']) ?> &middot; <?= e(periode_label($periode)) ?></h2>
    <p class="muted" style="margin-top:0">
        Skor: 1 = belum tampak, 2 = mulai tampak, 3 = berkembang baik, 4 = sangat baik.
        Penilaian keterampilan dilakukan per periode bulan.
    </p>

    <?php if (!$siswa): ?>
        <p class="empty">Belum ada siswa aktif di ekstrakurikuler ini.</p>
    <?php elseif ($bisaUbah): ?>
    <form method="post" action="perkembangan.php">
        <?= csrf_field() ?>
        <input type="hidden" name="ekskul" value="<?= $idEk ?>">
        <input type="hidden" name="periode" value="<?= e($periode) ?>">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Nama siswa</th>
                        <th>Kekhususan</th>
                        <th>Skor keterampilan</th>
                        <th>Catatan pembina</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($siswa as $s): $sid = (int)$s['id_siswa']; ?>
                    <tr>
                        <td><strong><?= e($s['nama']) ?></strong><br><span class="muted"><?= e($s['kelas']) ?></span></td>
                        <td><?= e($s['nama_jenis']) ?></td>
                        <td>
                            <select name="skor[<?= $sid ?>]" aria-label="Skor <?= e($s['nama']) ?>" style="min-width:230px">
                                <option value="">-- belum dinilai --</option>
                                <?php foreach (LABEL_SKOR as $nilai => $label): ?>
                                    <option value="<?= $nilai ?>" <?= (int)$s['skor'] === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <textarea name="catatan[<?= $sid ?>]" style="min-height:60px" aria-label="Catatan <?= e($s['nama']) ?>"><?= e($s['catatan']) ?></textarea>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="btn-row" style="margin-top:18px">
            <button class="btn btn-ok" type="submit">Simpan catatan</button>
        </div>
    </form>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Nama siswa</th><th>Kekhususan</th><th>Skor</th><th>Catatan</th></tr></thead>
                <tbody>
                <?php foreach ($siswa as $s): ?>
                    <tr>
                        <td><strong><?= e($s['nama']) ?></strong></td>
                        <td><?= e($s['nama_jenis']) ?></td>
                        <td><?= $s['skor'] ? e(LABEL_SKOR[(int)$s['skor']]) : 'Belum dinilai' ?></td>
                        <td><?= e($s['catatan']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

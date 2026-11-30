<?php
/**
 * Fungsi-fungsi inti: sesi, keamanan (CSRF), hak akses, log aktivitas,
 * format tanggal/angka, dan perhitungan rekap kehadiran.
 */

require_once __DIR__ . '/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Makassar');

const APP_NAME     = 'SIM Ekstrakurikuler';
const NAMA_SEKOLAH = 'SLB Negeri Pelambuan';

const ROLE_LABEL = [
    'admin'   => 'Admin (Koordinator Kesiswaan)',
    'pembina' => 'Guru Pembimbing',
    'kepsek'  => 'Kepala Sekolah',
];
const LABEL_HADIR        = ['H' => 'Hadir', 'I' => 'Izin', 'S' => 'Sakit', 'A' => 'Alpa'];
const LABEL_SKOR         = [1 => '1 - Belum tampak', 2 => '2 - Mulai tampak', 3 => '3 - Berkembang baik', 4 => '4 - Sangat baik'];
const LABEL_STATUS_DAFTAR = ['aktif' => 'Aktif', 'menunggu' => 'Antre', 'nonaktif' => 'Nonaktif'];
const LABEL_STATUS_AJUAN  = ['diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'revisi' => 'Perlu revisi', 'ditolak' => 'Ditolak'];
const HARI_EKSKUL = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
const NAMA_BULAN  = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
                     7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
const NAMA_HARI   = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

/* ---------- Utilitas tampilan ---------- */

function e(mixed $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function rupiah(mixed $angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function tgl_indo(string $tanggal): string
{
    $t = strtotime($tanggal);
    return NAMA_HARI[(int)date('N', $t)] . ', ' . (int)date('j', $t) . ' '
        . NAMA_BULAN[(int)date('n', $t)] . ' ' . date('Y', $t);
}

function tgl_pendek(string $tanggal): string
{
    return date('d/m/Y', strtotime($tanggal));
}

function periode_valid(?string $p): bool
{
    return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$p);
}

/** Periode default: bulan dari pertemuan terakhir yang tercatat, jika belum ada pakai bulan ini. */
function periode_default(): string
{
    $p = db()->query("SELECT DATE_FORMAT(MAX(tanggal), '%Y-%m') FROM pertemuan")->fetchColumn();
    return $p ?: date('Y-m');
}

function periode_label(string $periode): string
{
    [$tahun, $bulan] = explode('-', $periode);
    return strtoupper(NAMA_BULAN[(int)$bulan] . ' ' . $tahun);
}

/* ---------- Keamanan & sesi ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    return isset($_POST['_csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['_csrf']);
}

/** Tolak permintaan POST yang tidak membawa token CSRF yang benar. */
function verify_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !csrf_valid()) {
        flash('error', 'Sesi formulir sudah berakhir. Silakan ulangi pengisian.');
        redirect($_SERVER['REQUEST_URI'] ?? 'index.php');
    }
}

function flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'][] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function get_flash(): array
{
    $pesan = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $pesan;
}

/* ---------- Autentikasi & hak akses ---------- */

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function user_role(): string
{
    return current_user()['role'] ?? '';
}

function is_admin(): bool
{
    return user_role() === 'admin';
}

function is_pembina(): bool
{
    return user_role() === 'pembina';
}

function is_kepsek(): bool
{
    return user_role() === 'kepsek';
}

function require_login(): void
{
    if (!current_user()) {
        flash('error', 'Silakan login terlebih dahulu.');
        redirect('login.php');
    }
}

function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(user_role(), $roles, true)) {
        flash('error', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        redirect('index.php');
    }
}

/** Admin boleh mengelola semua ekskul; guru pembimbing hanya ekskul yang dibinanya. */
function ekskul_boleh_kelola(int $idEkskul): bool
{
    if (is_admin()) {
        return true;
    }
    if (!is_pembina()) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM ekskul WHERE id_ekskul = ? AND id_pembina = ?');
    $st->execute([$idEkskul, current_user()['id']]);
    return (bool)$st->fetchColumn();
}

/** Daftar ekskul yang boleh dilihat user (pembina hanya miliknya). */
function ekskul_daftar(): array
{
    $sql = 'SELECT e.*, u.nama AS pembina FROM ekskul e JOIN users u ON u.id_user = e.id_pembina';
    $params = [];
    if (is_pembina()) {
        $sql .= ' WHERE e.id_pembina = ?';
        $params[] = current_user()['id'];
    }
    $sql .= ' ORDER BY e.nama';
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Pilih ekskul sesuai permintaan; jika tidak ada/tidak berhak, pakai ekskul pertama. */
function pilih_ekskul(array $daftar, int $idDiminta): ?array
{
    foreach ($daftar as $ekskul) {
        if ((int)$ekskul['id_ekskul'] === $idDiminta) {
            return $ekskul;
        }
    }
    return $daftar[0] ?? null;
}

/* ---------- Database helper ---------- */

function hitung(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn();
}

function log_aktivitas(string $aksi, string $keterangan): void
{
    db()->prepare('INSERT INTO log_aktivitas (id_user, aksi, keterangan) VALUES (?, ?, ?)')
        ->execute([current_user()['id'] ?? null, $aksi, mb_substr($keterangan, 0, 255)]);
}

/* ---------- Rekap kehadiran (dipakai dashboard & laporan) ---------- */

function keterangan_kehadiran(int $pertemuan, ?float $rata): string
{
    if ($pertemuan === 0) {
        return 'Belum ada pertemuan';
    }
    if ($rata === null) {
        return 'Presensi belum diisi';
    }
    if ($rata >= 85) {
        return 'Sangat baik';
    }
    if ($rata >= 70) {
        return 'Baik';
    }
    return 'Perlu perhatian';
}

/**
 * Rekap per ekskul untuk satu periode (YYYY-MM).
 * Rata-rata kehadiran = jumlah status H / total presensi yang tercatat x 100.
 */
function rekap_kehadiran(string $periode, ?int $idPembina = null): array
{
    $sql = "SELECT e.id_ekskul, e.nama AS ekskul, e.hari, e.jam, e.kuota, u.nama AS pembina,
            (SELECT COUNT(*) FROM pendaftaran d WHERE d.id_ekskul = e.id_ekskul AND d.status = 'aktif') AS peserta,
            (SELECT COUNT(*) FROM pertemuan p WHERE p.id_ekskul = e.id_ekskul
                AND DATE_FORMAT(p.tanggal, '%Y-%m') = :p1) AS pertemuan,
            (SELECT COUNT(*) FROM presensi pr JOIN pertemuan p ON p.id_pertemuan = pr.id_pertemuan
                WHERE p.id_ekskul = e.id_ekskul AND DATE_FORMAT(p.tanggal, '%Y-%m') = :p2
                AND pr.status = 'H') AS hadir,
            (SELECT COUNT(*) FROM presensi pr JOIN pertemuan p ON p.id_pertemuan = pr.id_pertemuan
                WHERE p.id_ekskul = e.id_ekskul AND DATE_FORMAT(p.tanggal, '%Y-%m') = :p3) AS tercatat
            FROM ekskul e JOIN users u ON u.id_user = e.id_pembina";
    $params = [':p1' => $periode, ':p2' => $periode, ':p3' => $periode];

    if ($idPembina !== null) {
        $sql .= ' WHERE e.id_pembina = :uid';
        $params[':uid'] = $idPembina;
    }
    $sql .= ' ORDER BY e.nama';

    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['pertemuan'] = (int)$r['pertemuan'];
        $r['peserta']   = (int)$r['peserta'];
        $r['hadir']     = (int)$r['hadir'];
        $r['tercatat']  = (int)$r['tercatat'];
        $r['rata']      = $r['tercatat'] > 0 ? round($r['hadir'] / $r['tercatat'] * 100, 1) : null;
        $r['keterangan'] = keterangan_kehadiran($r['pertemuan'], $r['rata']);
    }
    unset($r);

    return $rows;
}

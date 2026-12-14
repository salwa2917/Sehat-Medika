<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'riwayat-kunjungan';
$extraCss   = BASE_URL . '/assets/css/admin/janji-temu.css';
$baseUrl    = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID riwayat kunjungan tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$sql = "
    SELECT
        j.id,
        j.pasien_id,
        j.dokter_id,
        j.jadwal_id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.keluhan,
        j.status,
        j.catatan_admin,
        p.nik,
        p.no_hp AS hp_pasien,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        jd.hari,
        jd.jam_mulai,
        jd.jam_selesai
    FROM janji_temu j
    INNER JOIN pasien p ON j.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    LEFT JOIN jadwal_dokter jd ON j.jadwal_id = jd.id
    WHERE j.id = ?
      AND j.status IN ('selesai', 'ditolak', 'dibatalkan', 'tidak_hadir')
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat mengambil detail riwayat kunjungan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$riwayat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$riwayat) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data riwayat kunjungan tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$namaSp = $riwayat['nama_spesialisasi'] ?? 'Umum';
$spId   = !empty($riwayat['spesialisasi_id']) ? (int) $riwayat['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi')
    ? ikonSpesialisasi($namaSp)
    : 'bi-hospital';
$kodeAntrean = function_exists('formatKodeAntrean')
    ? formatKodeAntrean(
        $conn,
        (string) $riwayat['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) $riwayat['dokter_id'],
        (string) $riwayat['jam_kunjungan'],
        (int) $riwayat['id']
    )
    : 'A-' . str_pad((string) $riwayat['id'], 2, '0', STR_PAD_LEFT);

$status = strtolower(trim((string) ($riwayat['status'] ?? 'selesai')));
$statusLabelMap = [
    'selesai'     => 'Selesai',
    'ditolak'     => 'Ditolak',
    'dibatalkan'  => 'Dibatalkan',
    'tidak_hadir' => 'Tidak Hadir',
];
$labelStatus = $statusLabelMap[$status] ?? ucwords(str_replace('_', ' ', $status));

$statusPillStyle = 'background:#FDECEC;color:#D64550;';
$statusIconClass = 'bi-x-circle-fill';
if ($status === 'selesai') {
    $statusPillStyle = 'background:#E6F7EE;color:#1E8E5A;';
    $statusIconClass = 'bi-check-circle-fill';
} elseif ($status === 'tidak_hadir') {
    $statusPillStyle = 'background:#FFF4E5;color:#C87D12;';
    $statusIconClass = 'bi-exclamation-circle-fill';
}

$tglKunjungan = !empty($riwayat['tanggal_kunjungan'])
    ? date('d-m-Y', strtotime($riwayat['tanggal_kunjungan']))
    : '-';
$jamKunjungan = !empty($riwayat['jam_kunjungan'])
    ? date('H:i', strtotime($riwayat['jam_kunjungan'])) . ' WIB'
    : '-';

$jamPraktik = '-';
if (!empty($riwayat['jam_mulai']) && !empty($riwayat['jam_selesai'])) {
    $jamPraktik = substr((string) $riwayat['jam_mulai'], 0, 5) . ' - ' . substr((string) $riwayat['jam_selesai'], 0, 5) . ' WIB';
}
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <a href="index.php" class="btn-outline-custom d-inline-flex mb-2">
                    <i class="bi bi-arrow-left"></i>
                    Kembali
                </a>

                <span class="heading-label d-block">INFORMASI RIWAYAT KUNJUNGAN</span>
                <h2>Detail Riwayat Kunjungan #<?= (int) $riwayat['id']; ?></h2>
                <p>Arsip rincian kunjungan pasien, jadwal, keluhan, dan catatan admin.</p>
            </div>
        </div>

        <div class="detail-card fade-up">

            <div class="detail-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="detail-avatar">
                        <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                    </div>

                    <div>
                        <h5 class="mb-1"><?= htmlspecialchars($riwayat['nama_pasien']); ?></h5>
                        <p class="mb-0"><?= htmlspecialchars($riwayat['nama_dokter']); ?></p>
                    </div>
                </div>

                <div>
                    <span
                        class="d-inline-flex align-items-center gap-1 px-3 py-2 fw-semibold"
                        style="border-radius:999px;font-size:12.5px;<?= $statusPillStyle; ?>"
                    >
                        <i class="bi <?= htmlspecialchars($statusIconClass); ?>"></i>
                        <?= htmlspecialchars($labelStatus); ?>
                    </span>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Nomor Antrean</label>
                    <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Spesialisasi</label>
                    <strong><?= htmlspecialchars($namaSp); ?></strong>
                </div>

                <div class="detail-item">
                    <label>NIK Pasien</label>
                    <strong><?= htmlspecialchars($riwayat['nik'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Nomor HP Pasien</label>
                    <strong><?= htmlspecialchars($riwayat['hp_pasien'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Email Pasien</label>
                    <strong><?= htmlspecialchars($riwayat['email_pasien'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Hari Praktik</label>
                    <strong><?= htmlspecialchars($riwayat['hari'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal Kunjungan</label>
                    <strong><?= htmlspecialchars($tglKunjungan); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Jam Kunjungan</label>
                    <strong><?= htmlspecialchars($jamKunjungan); ?></strong>
                </div>

                <div class="detail-item full-width">
                    <label>Jam Praktik Dokter</label>
                    <strong><?= htmlspecialchars($jamPraktik); ?></strong>
                </div>

                <div class="detail-item full-width">
                    <label>Keluhan Pasien</label>
                    <strong>
                        <?= !empty($riwayat['keluhan'])
                            ? nl2br(htmlspecialchars($riwayat['keluhan']))
                            : 'Tidak ada keluhan yang dicatat.'; ?>
                    </strong>
                </div>

                <div class="detail-item full-width">
                    <label>Catatan Admin</label>
                    <strong>
                        <?= !empty($riwayat['catatan_admin'])
                            ? nl2br(htmlspecialchars($riwayat['catatan_admin']))
                            : 'Belum ada catatan admin.'; ?>
                    </strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
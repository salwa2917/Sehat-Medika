<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'janji-temu';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID janji temu tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$query = "
    SELECT
        j.*,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        p.no_hp AS hp_pasien,
        d.nama_dokter,
        d.no_hp AS hp_dokter,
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
";

$stmt = mysqli_prepare($conn, $query);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat mengambil data janji temu.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$janji = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$janji) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data janji temu tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$namaSp = $janji['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($janji['spesialisasi_id']) ? (int) $janji['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi')
    ? ikonSpesialisasi($namaSp)
    : 'bi-hospital';
$kodeAntrean = function_exists('formatKodeAntrean')
    ? formatKodeAntrean(
        $conn,
        (string) $janji['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) $janji['dokter_id'],
        (string) $janji['jam_kunjungan'],
        (int) $janji['id']
    )
    : 'A-' . str_pad((string) $janji['id'], 2, '0', STR_PAD_LEFT);

// NOTIFIKASI BELUM DIBACA
$userId = (int) ($_SESSION['user_id'] ?? 0);
$totalNotifikasi = 0;

$stmtNotif = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ? AND status = 'belum_dibaca'"
);
if ($stmtNotif) {
    mysqli_stmt_bind_param($stmtNotif, "i", $userId);
    mysqli_stmt_execute($stmtNotif);
    $dataNotif = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtNotif));
    $totalNotifikasi = (int) ($dataNotif['total'] ?? 0);
    mysqli_stmt_close($stmtNotif);
}

$status = $janji['status'] ?? 'menunggu';
$statusClassMap = [
    'menunggu'   => 'status-menunggu',
    'disetujui'  => 'status-disetujui',
    'selesai'    => 'status-selesai',
    'ditolak'    => 'status-ditolak',
    'dibatalkan' => 'status-dibatalkan',
];
$statusBadgeClass = $statusClassMap[$status] ?? 'status-dibatalkan';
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

                <span class="heading-label d-block">INFORMASI JANJI TEMU</span>
                <h2>Detail Janji Temu #<?= (int) $janji['id']; ?></h2>
                <p>Rincian jadwal, nomor antrean, data pasien, dokter, dan status kunjungan.</p>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="edit.php?id=<?= (int) $janji['id']; ?>" class="btn-primary-custom">
                    <i class="bi bi-pencil-square"></i>
                    Kelola / Edit
                </a>
            </div>
        </div>

        <div class="detail-card fade-up">

            <div class="detail-header">
                <div class="detail-avatar">
                    <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                </div>

                <div>
                    <h5><?= htmlspecialchars($janji['nama_pasien']); ?> &rarr; <?= htmlspecialchars($janji['nama_dokter']); ?></h5>
                    <p>
                        No. Antrean: <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                        &bull;
                        Status:
                        <span class="status <?= htmlspecialchars($statusBadgeClass); ?>">
                            <?= htmlspecialchars(ucfirst($status)); ?>
                        </span>
                    </p>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Nomor Antrean</label>
                    <strong>
                        <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                        <?= htmlspecialchars($kodeAntrean); ?>
                    </strong>
                </div>

                <div class="detail-item">
                    <label>Nama Pasien</label>
                    <strong><?= htmlspecialchars($janji['nama_pasien']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Kontak Pasien</label>
                    <strong>
                        <?= htmlspecialchars($janji['email_pasien'] ?: '-'); ?>
                        <?= !empty($janji['hp_pasien']) ? ' &bull; ' . htmlspecialchars($janji['hp_pasien']) : ''; ?>
                    </strong>
                </div>

                <div class="detail-item">
                    <label>Dokter</label>
                    <strong><?= htmlspecialchars($janji['nama_dokter']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Spesialisasi</label>
                    <strong>
                        <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                        <?= htmlspecialchars($namaSp); ?>
                    </strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal &amp; Jam Kunjungan</label>
                    <strong>
                        <?= date('d-m-Y', strtotime($janji['tanggal_kunjungan'])); ?>
                        &bull;
                        <?= date('H:i', strtotime($janji['jam_kunjungan'])); ?> WIB
                    </strong>
                </div>

                <div class="detail-item">
                    <label>Jadwal Praktik Terkait</label>
                    <strong>
                        <?php if (!empty($janji['hari'])): ?>
                            <?= htmlspecialchars($janji['hari']); ?>
                            (<?= htmlspecialchars(substr((string) $janji['jam_mulai'], 0, 5) . ' - ' . substr((string) $janji['jam_selesai'], 0, 5)); ?>)
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </strong>
                </div>

                <div class="detail-item full-width">
                    <label>Keluhan Pasien</label>
                    <strong>
                        <?= !empty($janji['keluhan'])
                            ? nl2br(htmlspecialchars($janji['keluhan']))
                            : 'Tidak ada keluhan yang dicatat.'; ?>
                    </strong>
                </div>

                <div class="detail-item full-width">
                    <label>Catatan Admin</label>
                    <strong>
                        <?= !empty($janji['catatan_admin'])
                            ? nl2br(htmlspecialchars($janji['catatan_admin']))
                            : 'Belum ada catatan admin.'; ?>
                    </strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
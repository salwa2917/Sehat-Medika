<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'jadwal';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        j.*,
        d.nama_dokter,
        s.nama_spesialisasi
     FROM jadwal_dokter j
     JOIN dokter d ON j.dokter_id = d.id
     LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
     WHERE j.id = ?"
);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$jadwal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$jadwal) {
    header("Location: index.php");
    exit;
}

$tanggalAcuan = date('Y-m-d');
$terpakaiHariIni = 0;

$stmtTerpakai = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS terpakai
     FROM janji_temu
     WHERE jadwal_id = ?
       AND tanggal_kunjungan = ?
       AND status NOT IN ('ditolak', 'dibatalkan')"
);
if ($stmtTerpakai) {
    mysqli_stmt_bind_param($stmtTerpakai, "is", $id, $tanggalAcuan);
    mysqli_stmt_execute($stmtTerpakai);
    $rowTerpakai = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtTerpakai));
    $terpakaiHariIni = (int) ($rowTerpakai['terpakai'] ?? 0);
    mysqli_stmt_close($stmtTerpakai);
}

$kuotaAwal = (int) ($jadwal['kuota'] ?? 0);
$sisaHariIni = max(0, $kuotaAwal - $terpakaiHariIni);

$jamMulai = date('H:i', strtotime($jadwal['jam_mulai']));
$jamSelesai = date('H:i', strtotime($jadwal['jam_selesai']));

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

                <span class="heading-label d-block">INFORMASI JADWAL</span>
                <h2><?= htmlspecialchars($jadwal['nama_dokter']); ?></h2>
                <p>Detail jadwal praktik dokter dan pantauan sisa kuota harian.</p>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="edit.php?id=<?= (int) $jadwal['id']; ?>" class="btn-primary-custom">
                    <i class="bi bi-pencil-square"></i>
                    Edit Jadwal
                </a>
            </div>
        </div>

        <div class="detail-card fade-up">
            <div class="detail-header">
                <div class="detail-avatar">
                    <i class="bi bi-calendar-week-fill"></i>
                </div>

                <div>
                    <h5><?= htmlspecialchars($jadwal['nama_dokter']); ?></h5>
                    <p><?= htmlspecialchars($jadwal['nama_spesialisasi'] ?? 'Belum ada spesialisasi'); ?> &bull; <?= htmlspecialchars($jadwal['hari']); ?></p>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Dokter</label>
                    <strong><?= htmlspecialchars($jadwal['nama_dokter']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Hari Praktik</label>
                    <strong><?= htmlspecialchars($jadwal['hari']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Jam Praktik</label>
                    <strong><?= htmlspecialchars($jamMulai); ?> - <?= htmlspecialchars($jamSelesai); ?> WIB</strong>
                </div>

                <div class="detail-item">
                    <label>Status Jadwal</label>
                    <div>
                        <?php if ($jadwal['status'] === 'tersedia'): ?>
                            <span class="status-badge success">
                                <i class="bi bi-check-circle-fill"></i>
                                Tersedia
                            </span>
                        <?php else: ?>
                            <span class="status-badge danger">
                                <i class="bi bi-x-circle-fill"></i>
                                Tidak Tersedia
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="detail-item">
                    <label>Kuota Awal per Tanggal</label>
                    <strong><?= number_format($kuotaAwal, 0, ',', '.'); ?> pasien</strong>
                </div>

                <div class="detail-item">
                    <label>Sisa Kuota Hari Ini (<?= date('d-m-Y', strtotime($tanggalAcuan)); ?>)</label>
                    <strong>
                        <?= number_format($sisaHariIni, 0, ',', '.'); ?> pasien
                        <small class="text-muted fw-normal">(Terpakai: <?= number_format($terpakaiHariIni, 0, ',', '.'); ?>)</small>
                    </strong>
                </div>
            </div>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
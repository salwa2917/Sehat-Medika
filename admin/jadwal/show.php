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

$tanggalAcuan = date('Y-m-d');

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        j.*,
        d.nama_dokter,
        s.nama_spesialisasi,
        COALESCE((
            SELECT COUNT(*)
            FROM janji_temu jt
            WHERE jt.jadwal_id = j.id
              AND jt.tanggal_kunjungan = ?
              AND jt.status NOT IN ('ditolak', 'dibatalkan')
        ), 0) AS terpakai_hari_ini
     FROM jadwal_dokter j
     JOIN dokter d ON j.dokter_id = d.id
     LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
     WHERE j.id = ?
     LIMIT 1"
);
if (!$stmt) {
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "si", $tanggalAcuan, $id);
mysqli_stmt_execute($stmt);
$jadwal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$jadwal) {
    header("Location: index.php");
    exit;
}

$kuotaAwal = (int) ($jadwal['kuota'] ?? 0);
$terpakaiHariIni = (int) ($jadwal['terpakai_hari_ini'] ?? 0);
$sisaHariIni = max(0, $kuotaAwal - $terpakaiHariIni);

$jamMulai = date('H:i', strtotime($jadwal['jam_mulai']));
$jamSelesai = date('H:i', strtotime($jadwal['jam_selesai']));
$spesialisasiLabel = $jadwal['nama_spesialisasi'] ?: 'Belum ada spesialisasi';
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
                <h2>Detail Jadwal Praktik</h2>
                <p>Informasi jadwal praktik dan pengecekan sisa kuota harian.</p>
            </div>
        </div>

        <div class="detail-card fade-up">
            <div class="detail-header">
                <div class="detail-avatar">
                    <i class="bi bi-calendar-week-fill"></i>
                </div>

                <div>
                    <h5><?= htmlspecialchars($jadwal['nama_dokter']); ?></h5>
                    <p><?= htmlspecialchars($spesialisasiLabel); ?></p>
                </div>
            </div>

            <div class="detail-grid">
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

                <div class="detail-item full-width">
                    <label>Sisa Kuota Hari Ini (<?= htmlspecialchars(date('d-m-Y', strtotime($tanggalAcuan))); ?>)</label>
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
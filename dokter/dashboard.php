<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('dokter');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

unset($_SESSION['tampilkan_loader']);

$dokterId = (int) ($_SESSION['dokter_id'] ?? 0);
$namaDokterLogin = trim((string) ($_SESSION['nama'] ?? ''));

if ($dokterId < 1 && $namaDokterLogin !== '') {
    $stmtDokter = mysqli_prepare(
        $conn,
        "SELECT id, nama_dokter
         FROM dokter
         WHERE nama_dokter = ?
         LIMIT 1"
    );

    if ($stmtDokter) {
        mysqli_stmt_bind_param($stmtDokter, "s", $namaDokterLogin);
        mysqli_stmt_execute($stmtDokter);
        $resDokter = mysqli_stmt_get_result($stmtDokter);
        if ($resDokter && ($rowDokter = mysqli_fetch_assoc($resDokter))) {
            $dokterId = (int) $rowDokter['id'];
            $_SESSION['dokter_id'] = $dokterId;
        }
        mysqli_stmt_close($stmtDokter);
    }
}

$loginSukses = (string) ($_SESSION['login_sukses'] ?? '');
unset($_SESSION['login_sukses']);

$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$activeMenu = 'dashboard';
$extraCss = $baseUrl . '/assets/css/admin/dashboard.css';

$labelStatusMap = [
    'menunggu'             => 'Menunggu',
    'disetujui'            => 'Disetujui',
    'ditolak'              => 'Ditolak',
    'dibatalkan'           => 'Dibatalkan',
    'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
    'sedang_diperiksa'     => 'Sedang Diperiksa',
    'menunggu_obat'        => 'Menunggu Obat',
    'menunggu_pembayaran'  => 'Menunggu Pembayaran',
    'selesai'              => 'Selesai',
    'tidak_hadir'          => 'Tidak Hadir',
];

$warnaStatusMap = [
    'selesai'              => 'status-badge success',
    'disetujui'            => 'status-badge success',
    'menunggu'             => 'status-badge warning',
    'menunggu_pemeriksaan' => 'status-badge warning',
    'sedang_diperiksa'     => 'status-badge warning',
    'menunggu_obat'        => 'status-badge warning',
    'menunggu_pembayaran'  => 'status-badge warning',
    'ditolak'              => 'status-badge danger',
    'dibatalkan'           => 'status-badge danger',
    'tidak_hadir'          => 'status-badge danger',
];

$totalPasien = 0;
$menungguPemeriksaan = 0;
$pemeriksaanSelesai = 0;
$totalJadwalPraktik = 0;
$daftarPasienPeriksa = [];

if ($dokterId > 0) {
    $stmtPasien = mysqli_prepare(
        $conn,
        "SELECT COUNT(DISTINCT pasien_id) AS total
         FROM janji_temu
         WHERE dokter_id = ?"
    );
    if ($stmtPasien) {
        mysqli_stmt_bind_param($stmtPasien, "i", $dokterId);
        mysqli_stmt_execute($stmtPasien);
        $rowPasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
        $totalPasien = (int) ($rowPasien['total'] ?? 0);
        mysqli_stmt_close($stmtPasien);
    }

    $stmtMenunggu = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total
         FROM janji_temu
         WHERE dokter_id = ?
           AND status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa', 'menunggu_obat', 'menunggu_pembayaran')"
    );
    if ($stmtMenunggu) {
        mysqli_stmt_bind_param($stmtMenunggu, "i", $dokterId);
        mysqli_stmt_execute($stmtMenunggu);
        $rowMenunggu = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtMenunggu));
        $menungguPemeriksaan = (int) ($rowMenunggu['total'] ?? 0);
        mysqli_stmt_close($stmtMenunggu);
    }

    $stmtSelesai = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total
         FROM janji_temu
         WHERE dokter_id = ?
           AND status = 'selesai'"
    );
    if ($stmtSelesai) {
        mysqli_stmt_bind_param($stmtSelesai, "i", $dokterId);
        mysqli_stmt_execute($stmtSelesai);
        $rowSelesai = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtSelesai));
        $pemeriksaanSelesai = (int) ($rowSelesai['total'] ?? 0);
        mysqli_stmt_close($stmtSelesai);
    }

    $stmtJadwal = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total
         FROM jadwal_dokter
         WHERE dokter_id = ?"
    );
    if ($stmtJadwal) {
        mysqli_stmt_bind_param($stmtJadwal, "i", $dokterId);
        mysqli_stmt_execute($stmtJadwal);
        $rowJadwal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtJadwal));
        $totalJadwalPraktik = (int) ($rowJadwal['total'] ?? 0);
        mysqli_stmt_close($stmtJadwal);
    }

    $stmtDaftar = mysqli_prepare(
        $conn,
        "SELECT
            jt.id,
            jt.status,
            u.nama AS nama_pasien
         FROM janji_temu jt
         INNER JOIN pasien p ON jt.pasien_id = p.id
         INNER JOIN users u ON p.user_id = u.id
         WHERE jt.dokter_id = ?
         ORDER BY jt.tanggal_kunjungan DESC, jt.jam_kunjungan DESC, jt.id DESC
         LIMIT 10"
    );
    if ($stmtDaftar) {
        mysqli_stmt_bind_param($stmtDaftar, "i", $dokterId);
        mysqli_stmt_execute($stmtDaftar);
        $resDaftar = mysqli_stmt_get_result($stmtDaftar);
        while ($resDaftar && ($rowDaftar = mysqli_fetch_assoc($resDaftar))) {
            $daftarPasienPeriksa[] = $rowDaftar;
        }
        mysqli_stmt_close($stmtDaftar);
    }
}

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

$namaDokterTampil = (string) ($_SESSION['nama'] ?? 'Dokter');

?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <section class="welcome-card fade-up">
            <div class="welcome-content">
                <span class="welcome-label">
                    DOKTER
                </span>
                <h3>
                    Halo, <?= htmlspecialchars($namaDokterTampil, ENT_QUOTES, 'UTF-8'); ?>!
                </h3>
                <p>
                    Selamat datang di dashboard Sehat Medika.
                    Pantau daftar pasien, antrean pemeriksaan, dan jadwal praktik Anda dengan lebih mudah.
                </p>
            </div>

            <div class="welcome-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </div>
        </section>

        <div class="row g-3 g-lg-4 mb-4">

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-people-fill"></i>
                        </div>
                        <span class="stat-label">Pasien</span>
                    </div>
                    <div class="stat-number" data-target="<?= $totalPasien; ?>">0</div>
                    <div class="stat-name">Total Pasien</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <span class="stat-label">Antrean</span>
                    </div>
                    <div class="stat-number" data-target="<?= $menungguPemeriksaan; ?>">0</div>
                    <div class="stat-name">Menunggu Pemeriksaan</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                        <span class="stat-label">Tuntas</span>
                    </div>
                    <div class="stat-number" data-target="<?= $pemeriksaanSelesai; ?>">0</div>
                    <div class="stat-name">Pemeriksaan Selesai</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-calendar-week-fill"></i>
                        </div>
                        <span class="stat-label">Jadwal</span>
                    </div>
                    <div class="stat-number" data-target="<?= $totalJadwalPraktik; ?>">0</div>
                    <div class="stat-name">Jadwal Praktik</div>
                </div>
            </div>

        </div>

        <div class="content-card mb-4 fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Pasien yang perlu diperiksa</h5>
                    <p>Daftar pasien beserta status pemeriksaan terkini.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th>Pasien</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($daftarPasienPeriksa)): ?>
                            <?php foreach ($daftarPasienPeriksa as $item): ?>
                                <?php
                                $statusDb = strtolower(trim((string) ($item['status'] ?? 'menunggu')));
                                $teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
                                $kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge warning';
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($item['nama_pasien'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </td>
                                    <td>
                                        <span class="<?= htmlspecialchars($kelasBadge, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($teksStatus, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="2" class="text-center py-3">Belum ada data pasien yang perlu diperiksa.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>

        <div class="dashboard-footer">
            &copy; <?= date('Y'); ?> Sehat Medika. All Rights Reserved.
        </div>

    </section>

</main>

<div
    id="dashboardFlash"
    data-login-sukses="<?= htmlspecialchars($loginSukses, ENT_QUOTES, 'UTF-8'); ?>"
></div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
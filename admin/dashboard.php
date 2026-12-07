<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];

wajibRole('admin');

// ========================================
// NOTIFIKASI LOGIN SUKSES
// ========================================

$loginSukses = $_SESSION['login_sukses'] ?? '';
unset($_SESSION['login_sukses']);
unset($_SESSION['tampilkan_loader']);

// ========================================
// PENGATURAN HALAMAN
// ========================================

$activeMenu = 'dashboard';

$extraCss = BASE_URL . '/assets/css/admin/dashboard.css';

// ========================================
// FUNGSI HITUNG DATA
// ========================================

function hitungData($conn, $query)
{
    $result = mysqli_query($conn, $query);

    if (!$result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);

    return (int) ($data['total'] ?? 0);
}

// ========================================
// STATISTIK UTAMA
// ========================================

$totalPasien = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM users
     WHERE role = 'pasien'"
);

$totalDokter = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM dokter
     WHERE status = 'aktif'"
);

$totalApoteker = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM users
     WHERE role = 'apoteker'"
);

$totalJanji = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM janji_temu"
);

// ========================================
// STATISTIK STATUS JANJI TEMU
// ========================================

$statusJanji = [
    'menunggu' => 0,
    'disetujui' => 0,
    'ditolak' => 0,
    'dibatalkan' => 0,
    'menunggu_pemeriksaan' => 0,
    'sedang_diperiksa' => 0,
    'menunggu_obat' => 0,
    'menunggu_pembayaran' => 0,
    'selesai' => 0,
    'tidak_hadir' => 0
];

$queryStatus = mysqli_query(
    $conn,
    "SELECT status, COUNT(*) AS total
     FROM janji_temu
     GROUP BY status"
);

if ($queryStatus) {
    while ($row = mysqli_fetch_assoc($queryStatus)) {
        if (array_key_exists($row['status'], $statusJanji)) {
            $statusJanji[$row['status']] = (int) $row['total'];
        }
    }
}

$totalMenunggu = $statusJanji['menunggu'];
$totalDisetujui = $statusJanji['disetujui'];
$totalSelesai = $statusJanji['selesai'];

// ========================================
// JANJI TEMU TERBARU
// ========================================

$queryJanji = "
    SELECT
        jt.id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.status,
        u.nama AS nama_pasien,
        d.nama_dokter
    FROM janji_temu jt
    JOIN pasien p ON jt.pasien_id = p.id
    JOIN users u ON p.user_id = u.id
    JOIN dokter d ON jt.dokter_id = d.id
    ORDER BY jt.created_at DESC
    LIMIT 6
";

$resultJanji = mysqli_query($conn, $queryJanji);

// ========================================
// GRAFIK JANJI TEMU PER BULAN
// ========================================

$bulanLabels = [];
$dataJanji = [];

for ($i = 1; $i <= 12; $i++) {
    $bulanLabels[] = date('M', mktime(0, 0, 0, $i, 1));
    $dataJanji[] = 0;
}

$tahun = (int) date('Y');

$stmtGrafik = mysqli_prepare(
    $conn,
    "SELECT
        MONTH(tanggal_kunjungan) AS bulan,
        COUNT(*) AS total
     FROM janji_temu
     WHERE YEAR(tanggal_kunjungan) = ?
     GROUP BY MONTH(tanggal_kunjungan)"
);

if ($stmtGrafik) {
    mysqli_stmt_bind_param($stmtGrafik, "i", $tahun);
    mysqli_stmt_execute($stmtGrafik);
    $resultGrafik = mysqli_stmt_get_result($stmtGrafik);

    if ($resultGrafik) {
        while ($row = mysqli_fetch_assoc($resultGrafik)) {
            $index = (int) $row['bulan'] - 1;
            if ($index >= 0 && $index < 12) {
                $dataJanji[$index] = (int) $row['total'];
            }
        }
    }
    mysqli_stmt_close($stmtGrafik);
}

$dataStatusGrafik = [
    $statusJanji['menunggu'],
    $statusJanji['disetujui'],
    $statusJanji['ditolak'],
    $statusJanji['dibatalkan'],
    $statusJanji['menunggu_pemeriksaan'],
    $statusJanji['sedang_diperiksa'],
    $statusJanji['menunggu_obat'],
    $statusJanji['menunggu_pembayaran'],
    $statusJanji['selesai'],
    $statusJanji['tidak_hadir']
];

// ========================================
// NAMA ADMIN
// ========================================

$namaAdmin = $_SESSION['nama'] ?? 'Administrator';
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';

?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>

<!-- ========================================
     SIDEBAR
========================================= -->

<?php require_once __DIR__ . '/../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<!-- ========================================
     MAIN CONTENT
========================================= -->

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <!-- ========================================
             WELCOME CARD
        ========================================= -->

        <section class="welcome-card fade-up">

            <div class="welcome-content">

                <span class="welcome-label">
                    ADMINISTRATOR
                </span>

                <h3>
                    Halo, <?= htmlspecialchars($namaAdmin, ENT_QUOTES, 'UTF-8'); ?>!
                </h3>

                <p>
                    Selamat datang di dashboard Sehat Medika.
                    Pantau aktivitas klinik dan kelola pelayanan
                    pasien dengan lebih mudah.
                </p>

            </div>

            <div class="welcome-icon">
                <i class="bi bi-hospital"></i>
            </div>

        </section>

        <!-- ========================================
             STATISTIK UTAMA
        ========================================= -->

        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">

            <div>
                <h5>Ringkasan Klinik</h5>
                <p>Informasi singkat aktivitas klinik</p>
            </div>

            <span class="date-label">
                <i class="bi bi-calendar3"></i>
                <?= date('d M Y'); ?>
            </span>

        </div>

        <div class="row g-3 g-lg-4 mb-4">

            <!-- PASIEN -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon blue">
                            <i class="bi bi-people-fill"></i>
                        </div>

                        <span class="stat-label">
                            Pasien
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalPasien; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Total Pasien Terdaftar
                    </div>

                </div>

            </div>

            <!-- DOKTER -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon purple">
                            <i class="bi bi-person-badge-fill"></i>
                        </div>

                        <span class="stat-label">
                            Dokter
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalDokter; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Dokter Aktif
                    </div>

                </div>

            </div>

            <!-- APOTEKER -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon green">
                            <i class="bi bi-capsule"></i>
                        </div>

                        <span class="stat-label">
                            Apoteker
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalApoteker; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Total Apoteker
                    </div>

                </div>

            </div>

            <!-- JANJI TEMU -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon orange">
                            <i class="bi bi-calendar-check-fill"></i>
                        </div>

                        <span class="stat-label">
                            Janji Temu
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalJanji; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Total Janji Temu
                    </div>

                </div>

            </div>

        </div>

        <!-- ========================================
             STATUS JANJI TEMU
        ========================================= -->

        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">

            <div>
                <h5>Aktivitas Pelayanan</h5>
                <p>Ringkasan proses pelayanan pasien</p>
            </div>

        </div>

        <div class="row g-3 g-lg-4 mb-4">

            <!-- MENUNGGU PERSETUJUAN -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon orange">
                            <i class="bi bi-clock-history"></i>
                        </div>

                        <span class="stat-label">
                            Antrean
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalMenunggu; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Menunggu Persetujuan
                    </div>

                </div>

            </div>

            <!-- DISETUJUI -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-check"></i>
                        </div>

                        <span class="stat-label">
                            Jadwal
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalDisetujui; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Disetujui
                    </div>

                </div>

            </div>

            <!-- SEDANG DIPERIKSA -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon purple">
                            <i class="bi bi-activity"></i>
                        </div>

                        <span class="stat-label">
                            Proses
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $statusJanji['sedang_diperiksa']; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Sedang Diperiksa
                    </div>

                </div>

            </div>

            <!-- SELESAI -->

            <div class="col-6 col-xl-3 fade-up">

                <div class="stat-card h-100">

                    <div class="stat-top">

                        <div class="stat-icon green">
                            <i class="bi bi-check-circle"></i>
                        </div>

                        <span class="stat-label">
                            Tuntas
                        </span>

                    </div>

                    <div
                        class="stat-number"
                        data-target="<?= $totalSelesai; ?>"
                    >
                        0
                    </div>

                    <div class="stat-name">
                        Selesai
                    </div>

                </div>

            </div>

        </div>

        <!-- ========================================
             GRAFIK
        ========================================= -->

        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">

            <div>
                <h5>Statistik Janji Temu</h5>
                <p>Pantau perkembangan kunjungan pasien</p>
            </div>

        </div>

        <div class="row g-3 g-lg-4 mb-4">

            <!-- GRAFIK BULANAN -->

            <div class="col-lg-8 fade-up">

                <div class="content-card h-100">

                    <div class="card-heading">

                        <div>
                            <h5>Janji Temu Bulanan</h5>
                            <span>
                                Data tahun <?= $tahun; ?>
                            </span>
                        </div>

                        <span class="chart-badge">
                            <i class="bi bi-graph-up-arrow"></i>
                            Tahunan
                        </span>

                    </div>

                    <div class="chart-container">
                        <canvas
                            id="appointmentChart"
                            data-labels='<?= htmlspecialchars(json_encode($bulanLabels, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                            data-values='<?= htmlspecialchars(json_encode($dataJanji, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                        ></canvas>
                    </div>

                </div>

            </div>

            <!-- GRAFIK STATUS -->

            <div class="col-lg-4 fade-up">

                <div class="content-card h-100">

                    <div class="card-heading">

                        <div>
                            <h5>Status Janji Temu</h5>
                            <span>Seluruh proses pelayanan</span>
                        </div>

                    </div>

                    <div class="chart-container">
                        <canvas
                            id="statusChart"
                            data-values='<?= htmlspecialchars(json_encode($dataStatusGrafik, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                        ></canvas>
                    </div>

                </div>

            </div>

        </div>

        <!-- ========================================
             JANJI TEMU TERBARU
        ========================================= -->

        <div class="content-card mb-4 fade-up">

            <div class="card-heading">

                <div>
                    <h5>Janji Temu Terbaru</h5>
                    <span>Daftar kunjungan pasien terbaru</span>
                </div>

                <a
                    href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/admin/janji-temu/index.php"
                    class="btn-view"
                >
                    Lihat Semua
                    <i class="bi bi-arrow-right"></i>
                </a>

            </div>

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>

                        <tr>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Tanggal</th>
                            <th>Jam</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($resultJanji && mysqli_num_rows($resultJanji) > 0): ?>

                            <?php while ($janji = mysqli_fetch_assoc($resultJanji)): ?>

                                <?php

                                $statusLabel = [
                                    'menunggu' => 'Menunggu',
                                    'disetujui' => 'Disetujui',
                                    'ditolak' => 'Ditolak',
                                    'dibatalkan' => 'Dibatalkan',
                                    'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
                                    'sedang_diperiksa' => 'Sedang Diperiksa',
                                    'menunggu_obat' => 'Menunggu Obat',
                                    'menunggu_pembayaran' => 'Menunggu Pembayaran',
                                    'selesai' => 'Selesai',
                                    'tidak_hadir' => 'Tidak Hadir'
                                ];

                                $statusClass = [
                                    'menunggu' => 'status-menunggu',
                                    'disetujui' => 'status-disetujui',
                                    'ditolak' => 'status-ditolak',
                                    'dibatalkan' => 'status-dibatalkan',
                                    'menunggu_pemeriksaan' => 'status-menunggu',
                                    'sedang_diperiksa' => 'status-disetujui',
                                    'menunggu_obat' => 'status-menunggu',
                                    'menunggu_pembayaran' => 'status-menunggu',
                                    'selesai' => 'status-selesai',
                                    'tidak_hadir' => 'status-ditolak'
                                ];

                                $status = $janji['status'];

                                $class = $statusClass[$status] ?? 'status-default';

                                ?>

                                <tr>

                                    <td>
                                        <div class="patient-name">
                                            <?= htmlspecialchars($janji['nama_pasien'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="doctor-name">
                                            <?= htmlspecialchars($janji['nama_dokter'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd M Y',
                                            strtotime($janji['tanggal_kunjungan'])
                                        ); ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'H:i',
                                            strtotime($janji['jam_kunjungan'])
                                        ); ?>
                                    </td>

                                    <td>
                                        <span class="status <?= $class; ?>">
                                            <?= htmlspecialchars(
                                                $statusLabel[$status] ?? $status,
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" class="empty-data">
                                    <i class="bi bi-calendar-x"></i>
                                    <p>Belum ada data janji temu.</p>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- ========================================
             FOOTER DASHBOARD
        ========================================= -->

        <div class="dashboard-footer">
            &copy; <?= date('Y'); ?> Sehat Medika. All Rights Reserved.
        </div>

    </section>

</main>

<!-- ========================================
     FLASH DATA
========================================= -->

<div
    id="dashboardFlash"
    data-login-sukses="<?= htmlspecialchars($loginSukses, ENT_QUOTES, 'UTF-8'); ?>"
></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
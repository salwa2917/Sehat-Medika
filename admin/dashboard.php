<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];

wajibRole('admin');

// Notifikasi login sukses & akses ditolak
$loginSukses = $_SESSION['login_sukses'] ?? '';
$flashError  = $_SESSION['flash_error'] ?? '';
unset($_SESSION['login_sukses'], $_SESSION['flash_error'], $_SESSION['tampilkan_loader']);

// Pengaturan menu aktif
$activeMenu = 'dashboard';
$extraJs  = BASE_URL . '/assets/js/lihat-semua.js';

// Fungsi hitung jumlah data dari query
/**
 * @param \mysqli $conn
 * @param string $query
 * @return int
 */
function hitungData($conn, $query)
{
    $result = mysqli_query($conn, $query);

    if (! $result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);

    return (int) ($data['total'] ?? 0);
}

// Card Ringkasan Klinik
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
     FROM janji_temu jt
     INNER JOIN pasien p ON jt.pasien_id = p.id
     INNER JOIN users u ON p.user_id = u.id
     INNER JOIN dokter d ON jt.dokter_id = d.id"
);

// Aktivitas Pelayanan
$statusJanji = [
    'menunggu'             => 0,
    'disetujui'            => 0,
    'ditolak'              => 0,
    'dibatalkan'           => 0,
    'menunggu_pemeriksaan' => 0,
    'sedang_diperiksa'     => 0,
    'menunggu_obat'        => 0,
    'menunggu_pembayaran'  => 0,
    'selesai'              => 0,
    'tidak_hadir'          => 0,
];

$queryStatus = mysqli_query(
    $conn,
    "SELECT jt.status, COUNT(*) AS total
     FROM janji_temu jt
     INNER JOIN pasien p ON jt.pasien_id = p.id
     INNER JOIN users u ON p.user_id = u.id
     INNER JOIN dokter d ON jt.dokter_id = d.id
     GROUP BY jt.status"
);

if ($queryStatus) {
    while ($row = mysqli_fetch_assoc($queryStatus)) {
        if (array_key_exists($row['status'], $statusJanji)) {
            $statusJanji[$row['status']] = (int) $row['total'];
        }
    }
}

$totalMenunggu  = $statusJanji['menunggu'];
$totalDisetujui = $statusJanji['disetujui'];
$totalSelesai   = $statusJanji['selesai'];

// Janji temu terbaru (khusus 'menunggu' dan 'disetujui')
$tampilkanSemuaJanji = isset($_GET['semua']) && $_GET['semua'] === '1';

$queryJanji = "
    SELECT
        jt.id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.status,
        u.nama AS nama_pasien,
        d.nama_dokter
    FROM janji_temu jt
    INNER JOIN pasien p ON jt.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON jt.dokter_id = d.id
    WHERE jt.status IN ('menunggu', 'disetujui')
    ORDER BY jt.created_at DESC, jt.id DESC
    LIMIT 30
";

$resultJanji        = mysqli_query($conn, $queryJanji);
$daftarJanjiTerbaru = [];

if ($resultJanji) {
    while ($rowJanji = mysqli_fetch_assoc($resultJanji)) {
        $daftarJanjiTerbaru[] = $rowJanji;
    }
}

$jumlahJanjiTampil = count($daftarJanjiTerbaru);

// Grafik janji temu bulanan
$bulanLabels = [];
$dataJanji   = [];

for ($i = 1; $i <= 12; $i++) {
    $bulanLabels[] = date('M', mktime(0, 0, 0, $i, 1));
    $dataJanji[]   = 0;
}

$tahun = (int) date('Y');

$stmtGrafik = mysqli_prepare(
    $conn,
    "SELECT
        MONTH(jt.tanggal_kunjungan) AS bulan,
        COUNT(*) AS total
     FROM janji_temu jt
     INNER JOIN pasien p ON jt.pasien_id = p.id
     INNER JOIN users u ON p.user_id = u.id
     INNER JOIN dokter d ON jt.dokter_id = d.id
     WHERE YEAR(jt.tanggal_kunjungan) = ?
     GROUP BY MONTH(jt.tanggal_kunjungan)"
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
    $statusJanji['tidak_hadir'],
];

// Nama admin
$namaAdmin = $_SESSION['nama'] ?? 'Administrator';
$baseUrl   = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';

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
                    ADMIN
                </span>

                <h3>
                    Halo, <?php echo htmlspecialchars($namaAdmin, ENT_QUOTES, 'UTF-8'); ?>!
                </h3>

                <p>
                    Selamat datang di Sehat Medika. Cek kondisi klinik hari ini dan atur pelayanan pasien lebih praktis.
                </p>

            </div>

            <div class="welcome-icon">
                <i class="bi bi-hospital"></i>
            </div>

        </section>
        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">

            <div>
                <h5>Ringkasan Klinik</h5>
                <p>Informasi singkat aktivitas klinik</p>
            </div>

            <span class="date-label">
                <i class="bi bi-calendar3"></i>
                <?php echo date('d M Y'); ?>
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

                    <div class="stat-number" data-target="<?php echo $totalPasien; ?>">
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

                    <div class="stat-number" data-target="<?php echo $totalDokter; ?>">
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

                    <div class="stat-number" data-target="<?php echo $totalApoteker; ?>">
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

                    <div class="stat-number" data-target="<?php echo $totalJanji; ?>">
                        0
                    </div>

                    <div class="stat-name">
                        Total Janji Temu
                    </div>
                </div>
            </div>
        </div>

        <!-- Status Janji Temu -->
        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">
            <div>
                <h5>Aktivitas Pelayanan</h5>
                <p>Ringkasan proses pelayanan pasien</p>
            </div>
        </div>

        <div class="row g-3 g-lg-4 mb-4">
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

                    <div class="stat-number" data-target="<?php echo $totalMenunggu; ?>">
                        0
                    </div>

                    <div class="stat-name">
                        Menunggu Persetujuan
                    </div>

                </div>

            </div>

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

                    <div class="stat-number" data-target="<?php echo $totalDisetujui; ?>">
                        0
                    </div>

                    <div class="stat-name">
                        Disetujui
                    </div>
                </div>
            </div>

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

                    <div class="stat-number" data-target="<?php echo $statusJanji['sedang_diperiksa']; ?>">
                        0
                    </div>

                    <div class="stat-name">
                        Sedang Diperiksa
                    </div>

                </div>
            </div>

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
                    <div class="stat-number" data-target="<?php echo $totalSelesai; ?>">
                        0
                    </div>

                    <div class="stat-name">
                        Selesai
                    </div>
                </div>
            </div>
        </div>

        <!-- Grafik -->
        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">
            <div>
                <h5>Statistik Janji Temu</h5>
                <p>Pantau perkembangan kunjungan pasien</p>
            </div>
        </div>

        <div class="row g-3 g-lg-4 mb-4">
            <!-- Grafik bulanan -->
            <div class="col-lg-8 fade-up">
                <div class="content-card h-100">
                    <div class="card-heading">
                        <div>
                            <h5>Janji Temu Bulanan</h5>
                            <span>
                                Data tahun <?php echo $tahun; ?>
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
                            data-labels='<?php echo htmlspecialchars(json_encode($bulanLabels, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                            data-values='<?php echo htmlspecialchars(json_encode($dataJanji, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'></canvas>
                    </div>
                </div>
            </div>

            <!-- Grafik Status -->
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
                            data-values='<?php echo htmlspecialchars(json_encode($dataStatusGrafik, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Janji Temu Terbaru (Menunggu & Disetujui) -->
        <div class="content-card mb-4 fade-up" id="cardJanjiTerbaru">
            <div class="card-heading">
                <div>
                    <h5>Janji Temu Terbaru</h5>
                    <span id="subJanjiTerbaru" data-total="<?php echo $jumlahJanjiTampil; ?>">
                        <?php if ($jumlahJanjiTampil > 6 && ! $tampilkanSemuaJanji): ?>
                            Menampilkan 6 dari <?php echo $jumlahJanjiTampil; ?> janji temu (menunggu &amp; disetujui)
                        <?php elseif ($jumlahJanjiTampil > 0): ?>
                            Menampilkan semua (<?php echo $jumlahJanjiTampil; ?>) janji temu (menunggu &amp; disetujui)
                        <?php else: ?>
                            Belum ada janji temu berstatus menunggu atau disetujui
                        <?php endif; ?>
                    </span>
                </div>

                <?php if ($jumlahJanjiTampil > 6): ?>
                    <a
                        href="<?php echo $tampilkanSemuaJanji ? 'dashboard.php#cardJanjiTerbaru' : 'dashboard.php?semua=1#cardJanjiTerbaru'; ?>"
                        id="btnLihatSemuaJanji"
                        class="btn-view"
                        data-expanded="<?php echo $tampilkanSemuaJanji ? '1' : '0'; ?>"
                        data-teks-semua="Menampilkan semua ({total}) janji temu (menunggu &amp; disetujui)"
                        data-teks-ringkas="Menampilkan 6 dari {total} janji temu (menunggu &amp; disetujui)">
                        <?php if ($tampilkanSemuaJanji): ?>
                            Tampilkan Ringkas
                            <i class="bi bi-chevron-up"></i>
                        <?php else: ?>
                            Lihat Semua
                            <i class="bi bi-arrow-right"></i>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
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
                        <?php if (! empty($daftarJanjiTerbaru)): ?>
                            <?php
                            $statusLabel = [
                                'menunggu'  => 'Menunggu',
                                'disetujui' => 'Disetujui',
                            ];

                            $statusClass = [
                                'menunggu'  => 'status-menunggu',
                                'disetujui' => 'status-disetujui',
                            ];
                            ?>

                            <?php foreach ($daftarJanjiTerbaru as $idx => $janji): ?>
                                <?php
                                $status     = $janji['status'];
                                $class      = $statusClass[$status] ?? 'status-default';
                                $isExtraRow = ($idx >= 6);
                                $rowClass   = $isExtraRow
                                    ? ('janji-extra-row' . ($tampilkanSemuaJanji ? '' : ' d-none'))
                                    : '';
                                ?>
                                <tr<?php echo $rowClass !== '' ? ' class="' . $rowClass . '"' : ''; ?>>
                                    <td>
                                        <div class="patient-name">
                                            <?php echo htmlspecialchars($janji['nama_pasien'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="doctor-name">
                                            <?php echo htmlspecialchars($janji['nama_dokter'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo date('d M Y', strtotime($janji['tanggal_kunjungan'])); ?>
                                    </td>
                                    <td>
                                        <?php echo date('H:i', strtotime($janji['jam_kunjungan'])); ?>
                                    </td>
                                    <td>
                                        <span class="status <?php echo $class; ?>">
                                            <?php echo htmlspecialchars($statusLabel[$status] ?? ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="empty-data">
                                    <i class="bi bi-calendar-x"></i>
                                    <p>Belum ada janji temu berstatus menunggu atau disetujui.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Footer -->
        <div class="dashboard-footer">
            &copy; <?php echo date('Y'); ?> Sehat Medika. All Rights Reserved.
        </div>

    </section>

</main>

<!-- Flash data -->
<div
    id="dashboardFlash"
    data-login-sukses="<?php echo htmlspecialchars($loginSukses, ENT_QUOTES, 'UTF-8'); ?>"
    data-flash-error="<?php echo htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8'); ?>"></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
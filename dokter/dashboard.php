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
$flashError  = (string) ($_SESSION['flash_error'] ?? '');
unset($_SESSION['login_sukses'], $_SESSION['flash_error']);

$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$activeMenu = 'dashboard';
$extraJs  = $baseUrl . '/assets/js/lihat-semua.js';

$tanggalHariIni = date('Y-m-d');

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
           AND tanggal_kunjungan = ?
           AND status IN ('disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa')"
    );
    if ($stmtMenunggu) {
        mysqli_stmt_bind_param($stmtMenunggu, "is", $dokterId, $tanggalHariIni);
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

    // Tanggal kunjungan sesuai hari ini, status 'disetujui' / 'menunggu_pemeriksaan' / 'sedang_diperiksa'
    // Prioritas utama (0): sudah ada pemeriksaan_awal (paling atas), lalu status 'disetujui' (1)
    $stmtDaftar = mysqli_prepare(
        $conn,
        "SELECT
            jt.id,
            jt.status,
            jt.tanggal_kunjungan,
            jt.jam_kunjungan,
            u.nama AS nama_pasien,
            pa.id AS pemeriksaan_awal_id,
            pa.tekanan_darah,
            pa.suhu_tubuh,
            pa.berat_badan,
            CASE
                WHEN pa.id IS NOT NULL THEN 0
                ELSE 1
            END AS prioritas_awal
         FROM janji_temu jt
         LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
         INNER JOIN pasien p ON jt.pasien_id = p.id
         INNER JOIN users u ON p.user_id = u.id
         WHERE jt.dokter_id = ?
           AND jt.tanggal_kunjungan = ?
           AND jt.status IN ('disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa')
         ORDER BY prioritas_awal ASC, jt.jam_kunjungan ASC, jt.id ASC
         LIMIT 15"
    );
    if ($stmtDaftar) {
        mysqli_stmt_bind_param($stmtDaftar, "is", $dokterId, $tanggalHariIni);
        mysqli_stmt_execute($stmtDaftar);
        $resDaftar = mysqli_stmt_get_result($stmtDaftar);
        while ($resDaftar && ($rowDaftar = mysqli_fetch_assoc($resDaftar))) {
            $daftarPasienPeriksa[] = $rowDaftar;
        }
        mysqli_stmt_close($stmtDaftar);
    }
}

$namaDokterTampil = (string) ($_SESSION['nama'] ?? 'Dokter');
$batasAwal = 5;
$totalDataPeriksa = count($daftarPasienPeriksa);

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

            <div class="content-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5>Pasien yang perlu diperiksa</h5>
                    <p id="subPasienPeriksa" data-total="<?= $totalDataPeriksa; ?>">
                        <?php if ($totalDataPeriksa > $batasAwal): ?>
                            Menampilkan <?= $batasAwal; ?> dari <?= $totalDataPeriksa; ?> pasien hari ini (<?= date('d-m-Y', strtotime($tanggalHariIni)); ?>)
                        <?php else: ?>
                            Jadwal hari ini (<?= date('d-m-Y', strtotime($tanggalHariIni)); ?>).
                        <?php endif; ?>
                    </p>
                </div>

                <?php if ($totalDataPeriksa > $batasAwal): ?>
                    <a
                        href="#"
                        id="btnLihatSemuaJanji"
                        class="btn-view"
                        data-toggle-rows="1"
                        data-target-rows=".janji-extra-row"
                        data-subjudul-id="subPasienPeriksa"
                        data-limit-awal="<?= $batasAwal; ?>"
                        data-total="<?= $totalDataPeriksa; ?>"
                        data-expanded="0"
                        data-teks-semua="Menampilkan semua ({total}) pasien hari ini (<?= date('d-m-Y', strtotime($tanggalHariIni)); ?>)"
                        data-teks-ringkas="Menampilkan <?= $batasAwal; ?> dari {total} pasien hari ini (<?= date('d-m-Y', strtotime($tanggalHariIni)); ?>)"
                    >
                        Lihat Semua
                        <i class="bi bi-arrow-right"></i>
                    </a>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th>Pasien</th>
                            <th>Pemeriksaan Awal</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($daftarPasienPeriksa)): ?>
                            <?php foreach ($daftarPasienPeriksa as $index => $item): ?>
                                <?php
                                $isExtra = $index >= $batasAwal;
                                $sudahAwal = !empty($item['pemeriksaan_awal_id']);
                                $statusDb = strtolower(trim((string) ($item['status'] ?? 'disetujui')));
                                $teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
                                $kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge warning';

                                $vitalParts = [];
                                if (!empty($item['tekanan_darah'])) {
                                    $vitalParts[] = 'TD: ' . $item['tekanan_darah'];
                                }
                                if (!empty($item['suhu_tubuh']) && (float) $item['suhu_tubuh'] > 0) {
                                    $vitalParts[] = 'Suhu: ' . $item['suhu_tubuh'] . ' °C';
                                }
                                if (!empty($item['berat_badan']) && (float) $item['berat_badan'] > 0) {
                                    $vitalParts[] = 'BB: ' . $item['berat_badan'] . ' kg';
                                }

                                if ($sudahAwal) {
                                    $infoAwal = !empty($vitalParts)
                                        ? 'Sudah diperiksa awal • ' . implode(' • ', $vitalParts)
                                        : 'Sudah diperiksa awal';
                                } else {
                                    $infoAwal = 'Belum pemeriksaan awal';
                                }
                                ?>
                                <tr class="<?= $isExtra ? 'd-none janji-extra-row' : ''; ?>">
                                    <td>
                                        <strong><?= htmlspecialchars($item['nama_pasien'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </td>
                                    <td>
                                        <span class="small <?= $sudahAwal ? 'text-dark fw-medium' : 'text-muted'; ?>">
                                            <?= htmlspecialchars($infoAwal, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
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
                                <td colspan="3" class="text-center py-3">Belum ada pasien yang perlu diperiksa untuk tanggal <?= date('d-m-Y', strtotime($tanggalHariIni)); ?>.</td>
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
    data-flash-error="<?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8'); ?>"
></div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('dokter');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

$activeMenu = 'jadwal';

// PENCARIAN
$keyword = trim($_GET['cari'] ?? '');

$jadwalList = [];
$totalJadwal = 0;
$totalTersedia = 0;
$totalTidakTersedia = 0;

if ($dokterId > 0) {
    $sql = "
        SELECT
            j.id,
            j.dokter_id,
            j.hari,
            j.jam_mulai,
            j.jam_selesai,
            j.kuota,
            j.status,
            d.nama_dokter,
            s.nama_spesialisasi
        FROM jadwal_dokter j
        JOIN dokter d ON j.dokter_id = d.id
        LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
        WHERE j.dokter_id = ?
    ";

    if ($keyword !== '') {
        $sql .= "
            AND (
                j.hari LIKE ?
                OR j.status LIKE ?
                OR s.nama_spesialisasi LIKE ?
            )
        ";
    }

    $sql .= "
        ORDER BY
            FIELD(j.hari,
                'Senin',
                'Selasa',
                'Rabu',
                'Kamis',
                'Jumat',
                'Sabtu',
                'Minggu'
            ),
            j.jam_mulai ASC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        if ($keyword !== '') {
            $cari = "%{$keyword}%";
            mysqli_stmt_bind_param($stmt, "isss", $dokterId, $cari, $cari, $cari);
        } else {
            mysqli_stmt_bind_param($stmt, "i", $dokterId);
        }

        mysqli_stmt_execute($stmt);
        $resJadwal = mysqli_stmt_get_result($stmt);
        while ($resJadwal && ($row = mysqli_fetch_assoc($resJadwal))) {
            $jadwalList[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    // STATISTIK JADWAL DOKTER INI
    $stmtStat = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_jadwal,
            SUM(CASE WHEN status = 'tersedia' THEN 1 ELSE 0 END) AS total_tersedia,
            SUM(CASE WHEN status = 'tidak_tersedia' THEN 1 ELSE 0 END) AS total_tidak_tersedia
         FROM jadwal_dokter
         WHERE dokter_id = ?"
    );
    if ($stmtStat) {
        mysqli_stmt_bind_param($stmtStat, "i", $dokterId);
        mysqli_stmt_execute($stmtStat);
        $rowStat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStat));
        $totalJadwal = (int) ($rowStat['total_jadwal'] ?? 0);
        $totalTersedia = (int) ($rowStat['total_tersedia'] ?? 0);
        $totalTidakTersedia = (int) ($rowStat['total_tidak_tersedia'] ?? 0);
        mysqli_stmt_close($stmtStat);
    }
}

$jumlahTampil = count($jadwalList);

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
?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">JADWAL PRAKTIK</span>
                <h2>Jadwal Praktik Dokter</h2>
                <p>Daftar hari, jam praktik, dan kuota pasien untuk akun dokter kamu.</p>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-week"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalJadwal, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Jadwal</div>
                </div>
            </div>

            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalTersedia, 0, ',', '.'); ?></div>
                    <div class="stat-name">Jadwal Tersedia</div>
                </div>
            </div>

            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-calendar-x"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalTidakTersedia, 0, ',', '.'); ?></div>
                    <div class="stat-name">Tidak Tersedia</div>
                </div>
            </div>
        </div>

        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Jadwal Praktik Saya</h5>
                    <p>Informasi hari dan jam praktik yang terdaftar.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" class="search-form">
                <div class="search-box">
                    <i class="bi bi-search"></i>

                    <input
                        type="text"
                        name="cari"
                        placeholder="Cari hari, spesialisasi, atau status..."
                        value="<?= htmlspecialchars($keyword); ?>"
                    >

                    <?php if ($keyword !== ''): ?>
                        <a href="jadwal.php" class="clear-search" title="Hapus pencarian">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-search">
                    <i class="bi bi-search me-1"></i>
                    Cari
                </button>
            </form>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="6%">No</th>
                            <th>Dokter</th>
                            <th>Hari</th>
                            <th>Jam Praktik</th>
                            <th>Kuota</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php foreach ($jadwalList as $jadwal): ?>
                                <?php
                                $jamMulai = date('H:i', strtotime($jadwal['jam_mulai']));
                                $jamSelesai = date('H:i', strtotime($jadwal['jam_selesai']));
                                ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-badge-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($jadwal['nama_dokter']); ?></strong>
                                                <span><?= htmlspecialchars($jadwal['nama_spesialisasi'] ?? 'Belum ada spesialisasi'); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="gender-badge male">
                                            <i class="bi bi-calendar-event"></i>
                                            <?= htmlspecialchars($jadwal['hari']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <i class="bi bi-clock me-1 text-muted"></i>
                                        <?= htmlspecialchars($jamMulai); ?> - <?= htmlspecialchars($jamSelesai); ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $jadwal['kuota'], 0, ',', '.'); ?> pasien
                                    </td>

                                    <td>
                                        <?php if (($jadwal['status'] ?? '') === 'tersedia'): ?>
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
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-calendar-x"></i>
                                        </div>

                                        <h6>Jadwal praktik belum tersedia</h6>
                                        <p>
                                            <?php if ($keyword !== ''): ?>
                                                Tidak ada jadwal praktik yang cocok dengan pencarian kamu.
                                            <?php else: ?>
                                                Belum ada jadwal praktik yang terdaftar untuk dokter ini.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== ''): ?>
                                            <a href="jadwal.php" class="btn-outline-custom">
                                                Reset Pencarian
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan <?= $jumlahTampil; ?> data jadwal praktik</span>

                <?php if ($keyword !== ''): ?>
                    <a href="jadwal.php" class="btn-outline-custom py-1 px-2">
                        <i class="bi bi-x-circle me-1"></i>
                        Hapus Pencarian
                    </a>
                <?php else: ?>
                    <span>Sehat Medika &copy; <?= date('Y'); ?></span>
                <?php endif; ?>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
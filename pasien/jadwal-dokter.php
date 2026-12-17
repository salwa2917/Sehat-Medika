<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('pasien');

$conn       = $GLOBALS['conn'];
$pageTitle  = 'Jadwal Dokter';
$breadcrumb = 'Lihat hari praktik, jam pelayanan, kuota, dan ketersediaan jadwal dokter.';
$activeMenu = 'jadwal';
$userId     = (int) ($_SESSION['user_id'] ?? 0);

// Ambil pasien_id & daftar dokter yang masih punya booking aktif oleh pasien login
$pasienId           = 0;
$dokterDibookingIds = [];
if ($userId > 0) {
    $stmtPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE user_id = ? LIMIT 1");
    if ($stmtPasien) {
        mysqli_stmt_bind_param($stmtPasien, "i", $userId);
        mysqli_stmt_execute($stmtPasien);
        $dataPasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
        $pasienId   = (int) ($dataPasien['id'] ?? 0);
        mysqli_stmt_close($stmtPasien);
    }

    if ($pasienId > 0) {
        $stmtBooked = mysqli_prepare(
            $conn,
            "SELECT DISTINCT dokter_id
             FROM janji_temu
             WHERE pasien_id = ?
               AND status NOT IN ('selesai', 'dibatalkan', 'ditolak', 'tidak_hadir')"
        );
        if ($stmtBooked) {
            mysqli_stmt_bind_param($stmtBooked, "i", $pasienId);
            mysqli_stmt_execute($stmtBooked);
            $resBooked = mysqli_stmt_get_result($stmtBooked);
            while ($resBooked && ($rBooked = mysqli_fetch_assoc($resBooked))) {
                $dokterDibookingIds[] = (int) $rBooked['dokter_id'];
            }
            mysqli_stmt_close($stmtBooked);
        }
    }
}

$daftarHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

$search       = trim($_GET['search'] ?? '');
$hariFilter   = trim($_GET['hari'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

if (!in_array($hariFilter, $daftarHari, true)) {
    $hariFilter = '';
}
if (!in_array($statusFilter, ['tersedia', 'tidak_tersedia'], true)) {
    $statusFilter = '';
}

$isFiltered = ($search !== '' || $hariFilter !== '' || $statusFilter !== '');

$where  = [];
$params = [];
$types  = '';

if ($search !== '') {
    $where[]  = "(d.nama_dokter LIKE ? OR s.nama_spesialisasi LIKE ?)";
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ss';
}

if ($hariFilter !== '') {
    $where[]  = "jd.hari = ?";
    $params[] = $hariFilter;
    $types   .= 's';
}

if ($statusFilter !== '') {
    $where[]  = "jd.status = ?";
    $params[] = $statusFilter;
    $types   .= 's';
}

$sql = "
    SELECT
        jd.id,
        jd.dokter_id,
        jd.hari,
        jd.jam_mulai,
        jd.jam_selesai,
        jd.kuota,
        jd.status,
        d.nama_dokter,
        s.nama_spesialisasi
    FROM jadwal_dokter jd
    INNER JOIN dokter d ON jd.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= "
    ORDER BY
        FIELD(jd.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
        jd.jam_mulai ASC,
        d.nama_dokter ASC
";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = false;
}

$jumlahTampil = $result ? mysqli_num_rows($result) : 0;

$totalJadwal   = 0;
$totalTersedia = 0;
$qStatJd = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_jadwal,
        SUM(CASE WHEN status = 'tersedia' THEN 1 ELSE 0 END) AS total_tersedia
     FROM jadwal_dokter"
);
if ($qStatJd && ($rowStatJd = mysqli_fetch_assoc($qStatJd))) {
    $totalJadwal   = (int) ($rowStatJd['total_jadwal'] ?? 0);
    $totalTersedia = (int) ($rowStatJd['total_tersedia'] ?? 0);
}

$totalDokter = 0;
$qDokter = mysqli_query($conn, "SELECT COUNT(*) AS total FROM dokter");
if ($qDokter) {
    $totalDokter = (int) (mysqli_fetch_assoc($qDokter)['total'] ?? 0);
}

$baseUrl          = rtrim((string) BASE_URL, '/');
$bookingCreateUrl = $baseUrl . '/pasien/booking/create.php';
?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <!-- HEADER -->
        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">LAYANAN PASIEN</span>
                <h2>Jadwal Dokter</h2>
                <p>Lihat hari praktik, jam pelayanan, kuota, dan ketersediaan jadwal dokter.</p>
            </div>

            <a href="<?= htmlspecialchars($bookingCreateUrl); ?>" class="btn-primary-custom">
                <i class="bi bi-calendar-plus"></i>
                Buat Booking
            </a>
        </div>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-week-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalJadwal, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Jadwal Praktik</div>
                </div>
            </div>

            <div class="col-6 col-xl-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalTersedia, 0, ',', '.'); ?></div>
                    <div class="stat-name">Jadwal Tersedia</div>
                </div>
            </div>

            <div class="col-12 col-xl-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-person-badge-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDokter, 0, ',', '.'); ?></div>
                    <div class="stat-name">Dokter Terdaftar</div>
                </div>
            </div>
        </div>

        <!-- DAFTAR JADWAL + FILTER DALAM SATU KARTU -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Jadwal Praktik Dokter</h5>
                    <p>Pilih jadwal yang berstatus tersedia untuk langsung mengajukan booking kunjungan.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" action="jadwal-dokter.php" class="mb-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label class="form-label">Cari Dokter / Spesialisasi</label>
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                name="search"
                                placeholder="Nama dokter atau spesialisasi..."
                                value="<?= htmlspecialchars($search); ?>"
                            >
                        </div>
                    </div>

                    <div class="col-lg-3">
                        <label class="form-label">Hari Praktik</label>
                        <select name="hari" class="form-select">
                            <option value="">Semua Hari</option>
                            <?php foreach ($daftarHari as $hr): ?>
                                <option value="<?= htmlspecialchars($hr); ?>" <?= $hariFilter === $hr ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($hr); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Semua Status</option>
                            <option value="tersedia" <?= $statusFilter === 'tersedia' ? 'selected' : ''; ?>>Tersedia</option>
                            <option value="tidak_tersedia" <?= $statusFilter === 'tidak_tersedia' ? 'selected' : ''; ?>>Tidak Tersedia</option>
                        </select>
                    </div>

                    <div class="col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn-search">
                            <i class="bi bi-search"></i>
                            Cari
                        </button>

                        <a href="jadwal-dokter.php" class="btn-outline-custom py-2 px-3" title="Reset Filter">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    </div>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Hari</th>
                            <th>Jam Praktik</th>
                            <th>Kuota</th>
                            <th>Status</th>
                            <th width="16%" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $statusJd       = (string) ($row['status'] ?? 'tersedia');
                                $tersedia       = ($statusJd === 'tersedia');
                                $sudahDibooking = in_array((int) $row['dokter_id'], $dokterDibookingIds, true);
                                $namaSp         = $row['nama_spesialisasi'] ?? 'Umum';
                                $ikonSp         = function_exists('ikonSpesialisasi')
                                    ? ikonSpesialisasi($namaSp)
                                    : 'bi-hospital';
                                $jamMulai       = substr((string) ($row['jam_mulai'] ?? ''), 0, 5);
                                $jamSelesai     = substr((string) ($row['jam_selesai'] ?? ''), 0, 5);
                                $linkBooking    = $bookingCreateUrl
                                    . '?dokter_id=' . (int) $row['dokter_id']
                                    . '&jadwal_id=' . (int) $row['id']
                                    . '&jam=' . urlencode($jamMulai);
                                ?>
                                <tr>
                                    <td><span class="number-cell"><?= $no++; ?></span></td>
                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-badge-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($row['nama_dokter']); ?></strong>
                                                <span>
                                                    <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                                                    <?= htmlspecialchars($namaSp); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td><strong><?= htmlspecialchars($row['hari'] ?? '-'); ?></strong></td>
                                    <td><?= htmlspecialchars($jamMulai . ' - ' . $jamSelesai); ?> WIB</td>
                                    <td><?= (int) ($row['kuota'] ?? 0); ?> Pasien</td>
                                    <td>
                                        <?php if ($tersedia): ?>
                                            <span class="status status-selesai">Tersedia</span>
                                        <?php else: ?>
                                            <span class="status status-dibatalkan">Tidak Tersedia</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($sudahDibooking): ?>
                                            <span class="badge bg-light text-secondary border px-2 py-2" style="font-size: 11px;">
                                                <i class="bi bi-check2-circle me-1"></i>
                                                Sudah Dibooking
                                            </span>
                                        <?php elseif ($tersedia): ?>
                                            <a href="<?= htmlspecialchars($linkBooking); ?>" class="btn-primary-custom py-1 px-3" style="font-size: 12px;">
                                                <i class="bi bi-calendar-check me-1"></i>
                                                Booking
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-calendar-x"></i>
                                        </div>
                                        <h6><?= $isFiltered ? 'Jadwal Tidak Ditemukan' : 'Belum Ada Jadwal Dokter'; ?></h6>
                                        <p>
                                            <?= $isFiltered
                                                ? 'Tidak ada jadwal praktik dokter yang sesuai dengan filter saat ini.'
                                                : 'Data jadwal praktik dokter belum tersedia di sistem.'; ?>
                                        </p>
                                        <?php if ($isFiltered): ?>
                                            <a href="jadwal-dokter.php" class="btn-outline-custom">Reset Filter</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan <?= number_format($jumlahTampil, 0, ',', '.'); ?> jadwal dokter</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<?php
if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    mysqli_stmt_close($stmt);
}
require_once __DIR__ . '/../layouts/footer.php';
?>
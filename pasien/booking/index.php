<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('pasien');

$conn = $GLOBALS['conn'];

if (empty($_SESSION['csrf_booking_pasien'])) {
    $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
}

$pageTitle  = 'Booking Dokter';
$breadcrumb = 'Ajukan dan pantau kunjungan aktif Anda ke dokter sebelum pemeriksaan.';
$activeMenu = 'booking';

$userId = (int) ($_SESSION['user_id'] ?? 0);

// AMBIL PROFIL PASIEN LOGIN
$pasienId   = 0;
$namaPasien = (string) ($_SESSION['nama'] ?? 'Pasien');
$stmtPasien = mysqli_prepare(
    $conn,
    "SELECT p.id, u.nama
     FROM pasien p
     INNER JOIN users u ON p.user_id = u.id
     WHERE p.user_id = ?
     LIMIT 1"
);
if ($stmtPasien) {
    mysqli_stmt_bind_param($stmtPasien, "i", $userId);
    mysqli_stmt_execute($stmtPasien);
    $pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
    if ($pasien) {
        $pasienId   = (int) ($pasien['id'] ?? 0);
        $namaPasien = (string) ($pasien['nama'] ?? $namaPasien);
    }
    mysqli_stmt_close($stmtPasien);
}

// Hanya status kunjungan aktif sebelum diperiksa yang tampil di halaman Booking
$allowedStatus = [
    'menunggu',
    'disetujui',
    'menunggu_pemeriksaan',
    'sedang_diperiksa',
];

$activeStatusesSql = "'menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa'";

$search        = trim($_GET['search'] ?? '');
$statusFilter  = trim($_GET['status'] ?? '');
$tanggalFilter = trim($_GET['tanggal'] ?? '');

if (!in_array($statusFilter, $allowedStatus, true)) {
    $statusFilter = '';
}

if ($tanggalFilter !== '') {
    $dtFilter = DateTime::createFromFormat('Y-m-d', $tanggalFilter);
    if (!$dtFilter || $dtFilter->format('Y-m-d') !== $tanggalFilter) {
        $tanggalFilter = '';
    }
}

$isFiltered = ($search !== '' || $statusFilter !== '' || $tanggalFilter !== '');

$totalBooking   = 0;
$totalMenunggu  = 0;
$totalDisetujui = 0;
$totalDiproses  = 0;

if ($pasienId > 0) {
    $stmtStat = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_aktif,
            SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS total_menunggu,
            SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS total_disetujui,
            SUM(CASE WHEN status IN ('menunggu_pemeriksaan', 'sedang_diperiksa') THEN 1 ELSE 0 END) AS total_diproses
         FROM janji_temu
         WHERE pasien_id = ?
           AND status IN ({$activeStatusesSql})"
    );
    if ($stmtStat) {
        mysqli_stmt_bind_param($stmtStat, "i", $pasienId);
        mysqli_stmt_execute($stmtStat);
        $rowStat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStat));
        if ($rowStat) {
            $totalBooking   = (int) ($rowStat['total_aktif'] ?? 0);
            $totalMenunggu  = (int) ($rowStat['total_menunggu'] ?? 0);
            $totalDisetujui = (int) ($rowStat['total_disetujui'] ?? 0);
            $totalDiproses  = (int) ($rowStat['total_diproses'] ?? 0);
        }
        mysqli_stmt_close($stmtStat);
    }
}

$where  = ["j.pasien_id = ?", "j.status IN ({$activeStatusesSql})"];
$params = [$pasienId];
$types  = 'i';

if ($search !== '') {
    $where[]     = "(d.nama_dokter LIKE ? OR s.nama_spesialisasi LIKE ? OR COALESCE(j.keluhan, '') LIKE ?)";
    $searchValue = '%' . $search . '%';
    $params[]    = $searchValue;
    $params[]    = $searchValue;
    $params[]    = $searchValue;
    $types      .= 'sss';
}

if ($statusFilter !== '') {
    $where[]  = "j.status = ?";
    $params[] = $statusFilter;
    $types   .= 's';
}

if ($tanggalFilter !== '') {
    $where[]  = "j.tanggal_kunjungan = ?";
    $params[] = $tanggalFilter;
    $types   .= 's';
}

$sql = "
    SELECT
        j.id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.keluhan,
        j.status,
        d.id AS dokter_id,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi
    FROM janji_temu j
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY
        j.tanggal_kunjungan ASC,
        j.jam_kunjungan ASC,
        j.id ASC
";

$result = false;
$stmt   = null;
if ($pasienId > 0) {
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
    }
}

$jumlahTampil = $result ? mysqli_num_rows($result) : 0;

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];

$statusClassMap = [
    'menunggu'             => 'status-menunggu',
    'disetujui'            => 'status-disetujui',
    'menunggu_pemeriksaan' => 'status-menunggu',
    'sedang_diperiksa'     => 'status-disetujui',
];

$statusLabelMap = [
    'menunggu'             => 'Menunggu',
    'disetujui'            => 'Disetujui',
    'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
    'sedang_diperiksa'     => 'Sedang Diperiksa',
];
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <!-- HEADER -->
        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">LAYANAN PASIEN</span>
                <h2>Booking Dokter</h2>
                <p>Ajukan dan pantau kunjungan aktif Anda ke dokter sebelum pemeriksaan.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Buat Booking
            </a>
        </div>

        <?php if ($pasienId < 1): ?>
            <div class="alert alert-warning fade-up mb-4">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Profil pasien Anda belum terdaftar pada sistem. Silakan lengkapi profil atau hubungi admin.
            </div>
        <?php endif; ?>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-check-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalBooking, 0, ',', '.'); ?></div>
                    <div class="stat-name">Booking Aktif</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalMenunggu, 0, ',', '.'); ?></div>
                    <div class="stat-name">Menunggu Konfirmasi</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDisetujui, 0, ',', '.'); ?></div>
                    <div class="stat-name">Disetujui</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-clipboard2-pulse-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDiproses, 0, ',', '.'); ?></div>
                    <div class="stat-name">Antrean / Diperiksa</div>
                </div>
            </div>
        </div>

        <!-- DAFTAR BOOKING AKTIF + FILTER & PENCARIAN DALAM SATU KARTU -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Booking Aktif Saya</h5>
                    <p>Diurutkan dari jadwal kunjungan terdekat.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" action="index.php" class="mb-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label class="form-label">Cari Booking</label>
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                name="search"
                                placeholder="Nama dokter, spesialisasi, atau keluhan..."
                                value="<?= htmlspecialchars($search); ?>"
                            >
                        </div>
                    </div>

                    <div class="col-lg-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Semua Status Aktif</option>
                            <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                            <option value="disetujui" <?= $statusFilter === 'disetujui' ? 'selected' : ''; ?>>Disetujui</option>
                            <option value="menunggu_pemeriksaan" <?= $statusFilter === 'menunggu_pemeriksaan' ? 'selected' : ''; ?>>Menunggu Pemeriksaan</option>
                            <option value="sedang_diperiksa" <?= $statusFilter === 'sedang_diperiksa' ? 'selected' : ''; ?>>Sedang Diperiksa</option>
                        </select>
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label">Tanggal</label>
                        <input
                            type="date"
                            name="tanggal"
                            class="form-control"
                            value="<?= htmlspecialchars($tanggalFilter); ?>"
                        >
                    </div>

                    <div class="col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn-search">
                            <i class="bi bi-search"></i>
                            Cari
                        </button>

                        <a href="index.php" class="btn-outline-custom py-2 px-3" title="Reset Filter">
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
                            <th>No. Antrean</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Tanggal &amp; Jam</th>
                            <th>Keluhan</th>
                            <th>Status</th>
                            <th width="16%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($result && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $status      = $row['status'] ?? 'menunggu';
                                $statusClass = $statusClassMap[$status] ?? 'status-menunggu';
                                $statusLabel = $statusLabelMap[$status] ?? ucwords(str_replace('_', ' ', $status));

                                $tglFormatted = !empty($row['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime($row['tanggal_kunjungan']))
                                    : '-';

                                $jamFormatted = !empty($row['jam_kunjungan'])
                                    ? date('H:i', strtotime($row['jam_kunjungan']))
                                    : '-';

                                $namaSp = $row['nama_spesialisasi'] ?? 'Umum';
                                $spId   = !empty($row['spesialisasi_id']) ? (int) $row['spesialisasi_id'] : null;
                                $ikonSp = function_exists('ikonSpesialisasi')
                                    ? ikonSpesialisasi($namaSp)
                                    : 'bi-hospital';
                                $kodeAntrean = function_exists('formatKodeAntrean')
                                    ? formatKodeAntrean(
                                        $conn,
                                        (string) $row['tanggal_kunjungan'],
                                        $spId,
                                        $namaSp,
                                        (int) $row['dokter_id'],
                                        (string) $row['jam_kunjungan'],
                                        (int) $row['id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'A-' . str_pad((string) $row['id'], 2, '0', STR_PAD_LEFT);

                                $infoBooking   = $namaPasien . ' - ' . $row['nama_dokter'];
                                $jadwalBooking = $tglFormatted . ' (' . $jamFormatted . ' WIB)';
                                $bisaUbah      = in_array($status, ['menunggu', 'disetujui'], true);
                                ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-2 d-inline-flex align-items-center gap-1">
                                            <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                                            <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                                        </span>
                                    </td>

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

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglFormatted); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamFormatted); ?> WIB</small>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($row['keluhan'] ?: '-'); ?>
                                    </td>

                                    <td>
                                        <span class="status <?= htmlspecialchars($statusClass); ?>">
                                            <?= htmlspecialchars($statusLabel); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="action-buttons d-flex justify-content-center align-items-center gap-1">
                                            <a
                                                href="show.php?id=<?= (int) $row['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <?php if ($bisaUbah): ?>
                                                <a
                                                    href="edit.php?id=<?= (int) $row['id']; ?>"
                                                    class="action-btn edit-btn"
                                                    title="Edit"
                                                >
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>

                                                <button
                                                    type="button"
                                                    class="action-btn delete-btn border-0"
                                                    title="Batalkan Booking"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalBatalBookingPasien"
                                                    data-id="<?= (int) $row['id']; ?>"
                                                    data-info="<?= htmlspecialchars($infoBooking, ENT_QUOTES); ?>"
                                                    data-jadwal="<?= htmlspecialchars($jadwalBooking, ENT_QUOTES); ?>"
                                                >
                                                    <i class="bi bi-x-circle"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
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

                                        <h6>Belum Ada Booking Aktif</h6>
                                        <p>
                                            <?php if ($isFiltered): ?>
                                                Tidak ada data booking aktif yang cocok dengan filter.
                                            <?php else: ?>
                                                Ajukan jadwal kunjungan Anda ke dokter melalui tombol di bawah ini.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($isFiltered): ?>
                                            <a href="index.php" class="btn-outline-custom">Reset Filter</a>
                                        <?php else: ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Buat Booking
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
                <span>
                    Menampilkan <?= number_format($jumlahTampil, 0, ',', '.'); ?> dari <?= number_format($totalBooking, 0, ',', '.'); ?> booking aktif
                </span>

                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<!-- MODAL KONFIRMASI BATALKAN BOOKING -->
<div class="modal fade" id="modalBatalBookingPasien" tabindex="-1" aria-labelledby="modalBatalBookingPasienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FFF4E5;color:#D97706;font-size:30px;">
                    <i class="bi bi-x-circle"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalBatalBookingPasienLabel">Batalkan Booking</h5>
                <p class="text-muted small mb-4">
                    Apakah Anda yakin ingin membatalkan booking berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Pasien &amp; Dokter</label>
                    <strong id="batalInfoBooking">-</strong>

                    <hr class="my-2">

                    <label>Jadwal Kunjungan</label>
                    <strong id="batalJadwalBooking">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-info-circle me-1"></i>
                    Status booking akan diubah menjadi <strong>Dibatalkan</strong> dan tetap tercatat di Riwayat Pemeriksaan.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">
                    <input type="hidden" name="id" id="batalIdBooking" value="">

                    <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">
                        Kembali
                    </button>

                    <button type="submit" class="btn btn-warning rounded-3 px-4 py-2 fw-bold text-dark" style="font-size:12px;">
                        <i class="bi bi-x-circle me-1"></i> Ya, Batalkan
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>

<?php
if ($stmt instanceof mysqli_stmt) {
    mysqli_stmt_close($stmt);
}
require_once __DIR__ . '/../../layouts/footer.php';
?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// PENGATURAN HALAMAN
$activeMenu = 'riwayat-kunjungan';
$extraCss   = BASE_URL . '/assets/css/admin/janji-temu.css';
$extraJs    = BASE_URL . '/assets/js/lihat-semua.js';
$baseUrl    = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';

$riwayatStatuses    = ['selesai', 'ditolak', 'dibatalkan', 'tidak_hadir'];
$tampilkanSemuaData = isset($_GET['semua']) && $_GET['semua'] === '1';

$search        = trim($_GET['search'] ?? '');
$statusFilter  = trim($_GET['status'] ?? '');
$tanggalFilter = trim($_GET['tanggal'] ?? '');

if (!in_array($statusFilter, $riwayatStatuses, true)) {
    $statusFilter = '';
}

$syaratRiwayat = "j.status IN ('selesai', 'ditolak', 'dibatalkan', 'tidak_hadir')";

// STATISTIK RIWAYAT KUNJUNGAN
$totalRiwayat    = 0;
$totalSelesai    = 0;
$totalDitolak    = 0;
$totalDibatalkan = 0;

$sqlStatistik = "
    SELECT
        COUNT(*) AS total_semua,
        COALESCE(SUM(CASE WHEN j.status = 'selesai' THEN 1 ELSE 0 END), 0) AS total_selesai,
        COALESCE(SUM(CASE WHEN j.status = 'ditolak' THEN 1 ELSE 0 END), 0) AS total_ditolak,
        COALESCE(SUM(CASE WHEN j.status IN ('dibatalkan', 'tidak_hadir') THEN 1 ELSE 0 END), 0) AS total_batal_absen
    FROM janji_temu j
    INNER JOIN pasien p ON j.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    INNER JOIN jadwal_dokter jd ON j.jadwal_id = jd.id
    WHERE {$syaratRiwayat}
";

$resStatistik = mysqli_query($conn, $sqlStatistik);
if ($resStatistik && ($rowStat = mysqli_fetch_assoc($resStatistik))) {
    $totalRiwayat    = (int) ($rowStat['total_semua'] ?? 0);
    $totalSelesai    = (int) ($rowStat['total_selesai'] ?? 0);
    $totalDitolak    = (int) ($rowStat['total_ditolak'] ?? 0);
    $totalDibatalkan = (int) ($rowStat['total_batal_absen'] ?? 0);
}

// QUERY DATA RIWAYAT KUNJUNGAN
$where  = [$syaratRiwayat];
$params = [];
$types  = '';

if ($search !== '') {
    $where[]     = "(u.nama LIKE ? OR u.email LIKE ? OR d.nama_dokter LIKE ? OR s.nama_spesialisasi LIKE ?)";
    $searchValue = '%' . $search . '%';
    $params[]    = $searchValue;
    $params[]    = $searchValue;
    $params[]    = $searchValue;
    $params[]    = $searchValue;
    $types      .= 'ssss';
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
        j.catatan_admin,
        p.id AS pasien_id,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.id AS dokter_id,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi
    FROM janji_temu j
    INNER JOIN pasien p ON j.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    INNER JOIN jadwal_dokter jd ON j.jadwal_id = jd.id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY
        j.tanggal_kunjungan DESC,
        j.jam_kunjungan DESC,
        j.id DESC
";

$stmt = mysqli_prepare($conn, $sql);
$rows = [];

if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
}

$jumlahTampil = count($rows);

$statusClassMap = [
    'selesai'     => 'status-selesai',
    'ditolak'     => 'status-ditolak',
    'dibatalkan'  => 'status-dibatalkan',
    'tidak_hadir' => 'status-menunggu',
];

$statusLabelMap = [
    'selesai'     => 'Selesai',
    'ditolak'     => 'Ditolak',
    'dibatalkan'  => 'Dibatalkan',
    'tidak_hadir' => 'Tidak Hadir',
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
                <span class="heading-label">LAINNYA</span>
                <h2>Riwayat Kunjungan</h2>
                <p>Rekap kunjungan pasien yang telah selesai, ditolak, dibatalkan, atau tidak hadir.</p>
            </div>

            <a href="<?= htmlspecialchars($baseUrl); ?>/admin/janji-temu/index.php" class="btn-outline-custom">
                <i class="bi bi-calendar-check"></i>
                Janji Temu Aktif
            </a>
        </div>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-clock-history"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalRiwayat, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Riwayat</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalSelesai, 0, ',', '.'); ?></div>
                    <div class="stat-name">Selesai</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-x-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDitolak, 0, ',', '.'); ?></div>
                    <div class="stat-name">Ditolak</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-slash-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDibatalkan, 0, ',', '.'); ?></div>
                    <div class="stat-name">Dibatalkan / Absen</div>
                </div>
            </div>
        </div>

        <!-- DAFTAR RIWAYAT + FILTER & PENCARIAN -->
        <div class="content-card fade-up" id="cardRiwayatKunjungan">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Riwayat Kunjungan</h5>
                    <p id="subJanjiTerbaru" data-total="<?= $jumlahTampil; ?>">
                        <?php if ($jumlahTampil > 6 && !$tampilkanSemuaData): ?>
                            Menampilkan 6 dari <?= number_format($jumlahTampil, 0, ',', '.'); ?> riwayat kunjungan
                        <?php elseif ($jumlahTampil > 0): ?>
                            Menampilkan semua (<?= number_format($jumlahTampil, 0, ',', '.'); ?>) riwayat kunjungan
                        <?php else: ?>
                            Arsip kunjungan yang sudah berakhir atau dibatalkan.
                        <?php endif; ?>
                    </p>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <?php if ($jumlahTampil > 6): ?>
                        <a
                            href="<?= $tampilkanSemuaData ? 'index.php#cardRiwayatKunjungan' : 'index.php?semua=1#cardRiwayatKunjungan'; ?>"
                            id="btnLihatSemuaJanji"
                            class="btn-view"
                            data-expanded="<?= $tampilkanSemuaData ? '1' : '0'; ?>"
                            data-teks-semua="Menampilkan semua ({total}) riwayat kunjungan"
                            data-teks-ringkas="Menampilkan 6 dari {total} riwayat kunjungan"
                        >
                            <?php if ($tampilkanSemuaData): ?>
                                Tampilkan Ringkas
                                <i class="bi bi-chevron-up ms-1"></i>
                            <?php else: ?>
                                Lihat Semua
                                <i class="bi bi-arrow-right ms-1"></i>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>

                    <span class="data-count">
                        <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                    </span>
                </div>
            </div>

            <form method="GET" class="pb-4 mb-4 border-bottom">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label class="form-label">Cari Riwayat Kunjungan</label>
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                name="search"
                                placeholder="Nama pasien, dokter, atau spesialisasi..."
                                value="<?= htmlspecialchars($search); ?>"
                            >
                        </div>
                    </div>

                    <div class="col-lg-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Semua Status Riwayat</option>
                            <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                            <option value="ditolak" <?= $statusFilter === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                            <option value="dibatalkan" <?= $statusFilter === 'dibatalkan' ? 'selected' : ''; ?>>Dibatalkan</option>
                            <option value="tidak_hadir" <?= $statusFilter === 'tidak_hadir' ? 'selected' : ''; ?>>Tidak Hadir</option>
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
                            <th>Pasien</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Tanggal &amp; Jam</th>
                            <th>Keluhan &amp; Catatan</th>
                            <th>Status</th>
                            <th width="10%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!empty($rows)): ?>
                            <?php foreach ($rows as $idx => $row): ?>
                                <?php
                                $status      = $row['status'] ?? '';
                                $statusClass = $statusClassMap[$status] ?? 'status-dibatalkan';
                                $statusLabel = $statusLabelMap[$status] ?? ucfirst((string) $status);

                                $tglFormatted = !empty($row['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime($row['tanggal_kunjungan']))
                                    : '-';

                                $jamFormatted = !empty($row['jam_kunjungan'])
                                    ? date('H:i', strtotime($row['jam_kunjungan']))
                                    : '-';

                                $namaSp     = $row['nama_spesialisasi'] ?? 'Umum';
                                $ikonSp     = function_exists('ikonSpesialisasi')
                                    ? ikonSpesialisasi($namaSp)
                                    : 'bi-hospital';
                                $isExtraRow = ($idx >= 6);
                                $rowClass   = $isExtraRow
                                    ? ('janji-extra-row' . ($tampilkanSemuaData ? '' : ' d-none'))
                                    : '';
                                ?>
                                <tr<?= $rowClass !== '' ? ' class="' . $rowClass . '"' : ''; ?>>
                                    <td>
                                        <span class="number-cell"><?= $idx + 1; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($row['nama_pasien']); ?></strong>
                                                <span><?= htmlspecialchars($row['email_pasien']); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <div>
                                            <strong class="d-block"><?= htmlspecialchars($row['nama_dokter']); ?></strong>
                                            <small class="text-muted">
                                                <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                                                <?= htmlspecialchars($namaSp); ?>
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglFormatted); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamFormatted); ?> WIB</small>
                                    </td>

                                    <td>
                                        <div class="small"><?= htmlspecialchars($row['keluhan'] ?? '-'); ?></div>
                                        <?php if (!empty($row['catatan_admin'])): ?>
                                            <small class="text-muted fst-italic d-block mt-1">
                                                Catatan: <?= htmlspecialchars($row['catatan_admin']); ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="status <?= htmlspecialchars($statusClass); ?>">
                                            <?= htmlspecialchars($statusLabel); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $row['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-clock-history"></i>
                                        </div>

                                        <h6>Belum Ada Riwayat Kunjungan</h6>
                                        <p>
                                            <?php if ($search !== '' || $statusFilter !== '' || $tanggalFilter !== ''): ?>
                                                Tidak ada data riwayat kunjungan yang cocok dengan filter.
                                            <?php else: ?>
                                                Kunjungan yang selesai, ditolak, dibatalkan, atau tidak hadir akan tampil di sini.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($search !== '' || $statusFilter !== '' || $tanggalFilter !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">Reset Filter</a>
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
                    Menampilkan <?= number_format($jumlahTampil, 0, ',', '.'); ?> dari <?= number_format($totalRiwayat, 0, ',', '.'); ?> riwayat kunjungan
                </span>

                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
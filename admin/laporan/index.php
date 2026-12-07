<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'laporan';

$keyword        = trim($_GET['keyword'] ?? '');
$tanggalMulai   = trim($_GET['tanggal_mulai'] ?? '');
$tanggalSelesai = trim($_GET['tanggal_selesai'] ?? '');
$statusFilter   = trim($_GET['status'] ?? '');

$hasDateFilter = ($tanggalMulai !== '' && $tanggalSelesai !== '');
$allowedStatus = ['menunggu', 'dikonfirmasi', 'selesai', 'batal', 'ditolak'];

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function ambilJumlahPrepared(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return 0;
    }
    if ($types !== '' && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    return (int) ($row['total'] ?? 0);
}

function kelasBadgeStatus(?string $status): string
{
    $key = strtolower(trim((string) $status));
    $hijau  = ['selesai', 'dikonfirmasi', 'disetujui', 'lunas'];
    $kuning = ['menunggu', 'pending', 'diproses'];
    $merah  = ['batal', 'dibatalkan', 'ditolak', 'belum_bayar'];

    if (in_array($key, $hijau, true)) {
        return 'status-badge success';
    }
    if (in_array($key, $kuning, true)) {
        return 'status-badge warning';
    }
    if (in_array($key, $merah, true)) {
        return 'status-badge danger';
    }

    return 'status-badge secondary';
}

// 1. RINGKASAN DATA MASTER
$totalPasien = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM pasien");
$totalDokter = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM dokter");
$totalObat   = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM obat");
$totalResep  = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM resep_obat");

// 2. PEMERIKSAAN AWAL
if ($hasDateFilter) {
    $totalPemeriksaan = ambilJumlahPrepared(
        $conn,
        "SELECT COUNT(*) AS total
         FROM pemeriksaan_awal pa
         INNER JOIN janji_temu j ON pa.janji_temu_id = j.id
         WHERE DATE(j.tanggal_kunjungan) BETWEEN ? AND ?",
        "ss",
        [$tanggalMulai, $tanggalSelesai]
    );
} else {
    $totalPemeriksaan = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM pemeriksaan_awal");
}

// 3. KEUANGAN (biaya_pemeriksaan & biaya_obat dari pembayaran)
$sqlKeuangan = "
    SELECT
        COALESCE(SUM(pb.biaya_pemeriksaan), 0) AS pemeriksaan,
        COALESCE(SUM(pb.biaya_obat), 0) AS obat
    FROM pembayaran pb
";
$paramsKeuangan = [];
$typesKeuangan  = '';

if ($hasDateFilter) {
    $sqlKeuangan .= "
        INNER JOIN janji_temu j ON pb.janji_temu_id = j.id
        WHERE DATE(j.tanggal_kunjungan) BETWEEN ? AND ?
    ";
    $paramsKeuangan = [$tanggalMulai, $tanggalSelesai];
    $typesKeuangan  = 'ss';
}

$stmtKeuangan = mysqli_prepare($conn, $sqlKeuangan);
$totalBiayaPemeriksaan = 0.0;
$totalBiayaObat        = 0.0;
if ($stmtKeuangan) {
    if ($typesKeuangan !== '') {
        mysqli_stmt_bind_param($stmtKeuangan, $typesKeuangan, ...$paramsKeuangan);
    }
    mysqli_stmt_execute($stmtKeuangan);
    $resKeuangan = mysqli_stmt_get_result($stmtKeuangan);
    if ($resKeuangan && ($dk = mysqli_fetch_assoc($resKeuangan))) {
        $totalBiayaPemeriksaan = (float) ($dk['pemeriksaan'] ?? 0);
        $totalBiayaObat        = (float) ($dk['obat'] ?? 0);
    }
    mysqli_stmt_close($stmtKeuangan);
}
$totalPendapatan = $totalBiayaPemeriksaan + $totalBiayaObat;

// 4. DATA REKAP AKTIVITAS KUNJUNGAN (JANJI TEMU)
$queryRekap = "
    SELECT
        j.id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.status,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        pb.biaya_pemeriksaan,
        pb.biaya_obat,
        (COALESCE(pb.biaya_pemeriksaan, 0) + COALESCE(pb.biaya_obat, 0)) AS total_biaya
    FROM janji_temu j
    INNER JOIN pasien ps ON j.pasien_id = ps.id
    INNER JOIN users u ON ps.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN pembayaran pb ON pb.janji_temu_id = j.id
    WHERE 1=1
";

$paramsRekap = [];
$typesRekap  = '';

if ($keyword !== '') {
    $queryRekap .= " AND (u.nama LIKE ? OR d.nama_dokter LIKE ?)";
    $cari = '%' . $keyword . '%';
    $paramsRekap[] = $cari;
    $paramsRekap[] = $cari;
    $typesRekap .= 'ss';
}

if ($hasDateFilter) {
    $queryRekap .= " AND DATE(j.tanggal_kunjungan) BETWEEN ? AND ?";
    $paramsRekap[] = $tanggalMulai;
    $paramsRekap[] = $tanggalSelesai;
    $typesRekap .= 'ss';
} elseif ($tanggalMulai !== '') {
    $queryRekap .= " AND DATE(j.tanggal_kunjungan) >= ?";
    $paramsRekap[] = $tanggalMulai;
    $typesRekap .= 's';
} elseif ($tanggalSelesai !== '') {
    $queryRekap .= " AND DATE(j.tanggal_kunjungan) <= ?";
    $paramsRekap[] = $tanggalSelesai;
    $typesRekap .= 's';
}

if ($statusFilter !== '' && in_array($statusFilter, $allowedStatus, true)) {
    $queryRekap .= " AND j.status = ?";
    $paramsRekap[] = $statusFilter;
    $typesRekap .= 's';
}

$queryRekap .= " ORDER BY j.tanggal_kunjungan DESC, j.jam_kunjungan DESC, j.id DESC";

$stmtRekap = mysqli_prepare($conn, $queryRekap);
$rekapRows = [];
if ($stmtRekap) {
    if ($typesRekap !== '') {
        mysqli_stmt_bind_param($stmtRekap, $typesRekap, ...$paramsRekap);
    }
    mysqli_stmt_execute($stmtRekap);
    $resRekap = mysqli_stmt_get_result($stmtRekap);
    while ($resRekap && ($r = mysqli_fetch_assoc($resRekap))) {
        $rekapRows[] = $r;
    }
    mysqli_stmt_close($stmtRekap);
}

$jumlahTampil = count($rekapRows);
$totalJanji   = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM janji_temu");

// 5. REKAP STATUS JANJI TEMU
$sqlStatus = "
    SELECT j.status, COUNT(*) AS total
    FROM janji_temu j
    WHERE 1=1
";
$paramsStatus = [];
$typesStatus  = '';

if ($hasDateFilter) {
    $sqlStatus .= " AND DATE(j.tanggal_kunjungan) BETWEEN ? AND ?";
    $paramsStatus[] = $tanggalMulai;
    $paramsStatus[] = $tanggalSelesai;
    $typesStatus .= 'ss';
}

$sqlStatus .= " GROUP BY j.status ORDER BY total DESC";

$stmtStatus = mysqli_prepare($conn, $sqlStatus);
$statusRows = [];
if ($stmtStatus) {
    if ($typesStatus !== '') {
        mysqli_stmt_bind_param($stmtStatus, $typesStatus, ...$paramsStatus);
    }
    mysqli_stmt_execute($stmtStatus);
    $resStatus = mysqli_stmt_get_result($stmtStatus);
    while ($resStatus && ($st = mysqli_fetch_assoc($resStatus))) {
        $statusRows[] = $st;
    }
    mysqli_stmt_close($stmtStatus);
}

// 6. NOTIFIKASI BELUM DIBACA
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

$queryCetak = http_build_query([
    'keyword'         => $keyword,
    'tanggal_mulai'   => $tanggalMulai,
    'tanggal_selesai' => $tanggalSelesai,
    'status'          => $statusFilter,
]);

require_once __DIR__ . '/../../layouts/header.php';
require_once __DIR__ . '/../../layouts/sidebar.php';
?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">LAPORAN KLINIK</span>
                <h2>Laporan Keseluruhan</h2>
                <p>Rekap keseluruhan aktivitas, data master, dan keuangan Klinik Sehat Medika.</p>
            </div>

            <a
                href="cetak.php<?= $queryCetak !== '' ? '?' . htmlspecialchars($queryCetak) : ''; ?>"
                target="_blank"
                class="btn-primary-custom"
            >
                <i class="bi bi-printer"></i>
                Cetak Laporan
            </a>
        </div>

        <!-- STATISTIK UTAMA -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalPasien, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Pasien</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-person-badge-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDokter, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Dokter</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-calendar-check-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($jumlahTampil, 0, ',', '.'); ?></div>
                    <div class="stat-name">Kunjungan Tampil</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-wallet2"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= htmlspecialchars(rupiah($totalPendapatan)); ?></div>
                    <div class="stat-name">Total Pendapatan</div>
                </div>
            </div>
        </div>

        <!-- STATISTIK TAMBAHAN & KEUANGAN -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-clipboard2-pulse-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalPemeriksaan, 0, ',', '.'); ?></div>
                    <div class="stat-name">Pemeriksaan Awal</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-capsule"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalObat, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Jenis Obat</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-prescription2"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalResep, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Resep</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-cash-stack"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= htmlspecialchars(rupiah($totalBiayaPemeriksaan + $totalBiayaObat)); ?></div>
                    <div class="stat-name">Periksa + Obat</div>
                </div>
            </div>
        </div>

        <!-- FILTER -->
        <div class="content-card mb-4 fade-up">
            <div class="content-card-header mb-3">
                <div>
                    <h5>Filter &amp; Pencarian</h5>
                    <p>Saring laporan berdasarkan nama pasien, dokter, tanggal kunjungan, atau status.</p>
                </div>
            </div>

            <form method="GET">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3">
                        <label class="form-label">Cari Pasien / Dokter</label>
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                name="keyword"
                                placeholder="Nama pasien atau dokter..."
                                value="<?= htmlspecialchars($keyword); ?>"
                            >
                        </div>
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label">Tanggal Mulai</label>
                        <input
                            type="date"
                            name="tanggal_mulai"
                            class="form-control"
                            value="<?= htmlspecialchars($tanggalMulai); ?>"
                        >
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label">Tanggal Selesai</label>
                        <input
                            type="date"
                            name="tanggal_selesai"
                            class="form-control"
                            value="<?= htmlspecialchars($tanggalSelesai); ?>"
                        >
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Semua Status</option>
                            <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                            <option value="dikonfirmasi" <?= $statusFilter === 'dikonfirmasi' ? 'selected' : ''; ?>>Dikonfirmasi</option>
                            <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                            <option value="batal" <?= $statusFilter === 'batal' ? 'selected' : ''; ?>>Batal</option>
                            <option value="ditolak" <?= $statusFilter === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                        </select>
                    </div>

                    <div class="col-lg-3 d-flex gap-2">
                        <button type="submit" class="btn-search">
                            <i class="bi bi-search"></i>
                            Terapkan
                        </button>

                        <a href="index.php" class="btn-outline-custom py-2 px-3" title="Reset Filter">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- RINGKASAN KEUANGAN -->
        <div class="content-card mb-4 fade-up">
            <div class="content-card-header mb-3">
                <div>
                    <h5>Ringkasan Keuangan</h5>
                    <p>Akumulasi biaya pemeriksaan dan biaya obat dari data pembayaran.</p>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <div class="p-3 border rounded-3">
                        <small class="text-muted d-block mb-1">Biaya Pemeriksaan</small>
                        <strong class="fs-5"><?= htmlspecialchars(rupiah($totalBiayaPemeriksaan)); ?></strong>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="p-3 border rounded-3">
                        <small class="text-muted d-block mb-1">Biaya Obat</small>
                        <strong class="fs-5"><?= htmlspecialchars(rupiah($totalBiayaObat)); ?></strong>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="p-3 border rounded-3">
                        <small class="text-muted d-block mb-1">Total Keseluruhan</small>
                        <strong class="fs-5 text-success"><?= htmlspecialchars(rupiah($totalPendapatan)); ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- REKAP STATUS JANJI TEMU -->
        <div class="content-card mb-4 fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Rekap Status Janji Temu</h5>
                    <p>Jumlah kunjungan berdasarkan status janji temu.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th>Status</th>
                            <th>Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($statusRows)): ?>
                            <?php $noSt = 1; ?>
                            <?php foreach ($statusRows as $st): ?>
                                <?php $namaStatusRekap = $st['status'] ?? '-'; ?>
                                <tr>
                                    <td><span class="number-cell"><?= $noSt++; ?></span></td>
                                    <td>
                                        <span class="<?= htmlspecialchars(kelasBadgeStatus($namaStatusRekap)); ?>">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $namaStatusRekap))); ?>
                                        </span>
                                    </td>
                                    <td><strong><?= number_format((int) ($st['total'] ?? 0), 0, ',', '.'); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" class="text-center py-3">Belum ada data status janji temu.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TABEL REKAP AKTIVITAS KUNJUNGAN -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Rekap Aktivitas Kunjungan</h5>
                    <p>Data kunjungan pasien, dokter, jadwal, dan rincian biaya.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Jadwal Kunjungan</th>
                            <th>Rincian Biaya</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php foreach ($rekapRows as $row): ?>
                                <?php
                                $statusKunjungan = $row['status'] ?? 'menunggu';
                                $badgeClass = kelasBadgeStatus($statusKunjungan);

                                $tglKunjungan = !empty($row['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime($row['tanggal_kunjungan']))
                                    : '-';

                                $jamKunjungan = !empty($row['jam_kunjungan'])
                                    ? substr((string) $row['jam_kunjungan'], 0, 5)
                                    : '-';

                                $biayaPeriksa = (float) ($row['biaya_pemeriksaan'] ?? 0);
                                $biayaObat    = (float) ($row['biaya_obat'] ?? 0);
                                $totalBiaya   = (float) ($row['total_biaya'] ?? 0);
                                ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($row['nama_pasien'] ?? '-'); ?></strong>
                                                <span><?= htmlspecialchars($row['email_pasien'] ?? ('Janji #' . (int) $row['id'])); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($row['nama_dokter'] ?? '-'); ?></strong>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglKunjungan); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamKunjungan); ?> WIB</small>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars(rupiah($totalBiaya)); ?></strong>
                                        <small class="text-muted d-block">
                                            Periksa: <?= htmlspecialchars(rupiah($biayaPeriksa)); ?>
                                        </small>
                                        <small class="text-muted d-block">
                                            Obat: <?= htmlspecialchars(rupiah($biayaObat)); ?>
                                        </small>
                                    </td>

                                    <td>
                                        <span class="<?= htmlspecialchars($badgeClass); ?>">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $statusKunjungan))); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-clipboard-x"></i>
                                        </div>

                                        <h6>Belum ada data laporan</h6>
                                        <p>
                                            <?php if ($keyword !== '' || $tanggalMulai !== '' || $tanggalSelesai !== '' || $statusFilter !== ''): ?>
                                                Tidak ada data yang cocok dengan filter yang dipilih.
                                            <?php else: ?>
                                                Belum ada data kunjungan pasien yang tercatat.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== '' || $tanggalMulai !== '' || $tanggalSelesai !== '' || $statusFilter !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Reset Filter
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
                <span>Menampilkan <?= $jumlahTampil; ?> dari <?= number_format($totalJanji, 0, ',', '.'); ?> total janji temu</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>

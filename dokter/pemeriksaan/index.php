<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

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

$activeMenu = 'pemeriksaan';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

$statusAktifList = [
    'menunggu',
    'disetujui',
    'menunggu_pemeriksaan',
    'sedang_diperiksa',
];

$labelStatusMap = [
    'menunggu'             => 'Menunggu',
    'disetujui'            => 'Disetujui',
    'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
    'sedang_diperiksa'     => 'Sedang Diperiksa',
];

$warnaStatusMap = [
    'disetujui'            => 'status-badge success',
    'menunggu'             => 'status-badge warning',
    'menunggu_pemeriksaan' => 'status-badge warning',
    'sedang_diperiksa'     => 'status-badge warning',
];

$keyword = trim($_GET['cari'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$daftarAntrean = [];
$totalAntrean = 0;
$totalMenungguPeriksa = 0;
$totalSedangDiperiksa = 0;
$totalRiwayat = 0;

if ($dokterId > 0) {
    $sql = "
        SELECT
            jt.id,
            jt.dokter_id,
            jt.tanggal_kunjungan,
            jt.jam_kunjungan,
            jt.status,
            p.NIK,
            u.nama AS nama_pasien,
            d.spesialisasi_id,
            s.nama_spesialisasi,
            jd.hari,
            pa.tekanan_darah,
            pa.berat_badan,
            pa.suhu_tubuh,
            pa.catatan AS catatan_awal
        FROM janji_temu jt
        INNER JOIN pasien p ON jt.pasien_id = p.id
        INNER JOIN users u ON p.user_id = u.id
        LEFT JOIN dokter d ON jt.dokter_id = d.id
        LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
        LEFT JOIN jadwal_dokter jd ON jt.jadwal_id = jd.id
        LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
        WHERE jt.dokter_id = ?
          AND jt.status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa')
    ";

    $types = "i";
    $params = [$dokterId];

    if ($filterStatus !== '' && in_array($filterStatus, $statusAktifList, true)) {
        $sql .= " AND jt.status = ?";
        $types .= "s";
        $params[] = $filterStatus;
    }

    if ($keyword !== '') {
        $sql .= "
            AND (
                u.nama LIKE ?
                OR p.NIK LIKE ?
                OR jt.status LIKE ?
                OR pa.catatan LIKE ?
                OR s.nama_spesialisasi LIKE ?
            )
        ";
        $cari = "%{$keyword}%";
        $types .= "sssss";
        $params[] = $cari;
        $params[] = $cari;
        $params[] = $cari;
        $params[] = $cari;
        $params[] = $cari;
    }

    $sql .= " ORDER BY jt.tanggal_kunjungan ASC, jt.jam_kunjungan ASC, jt.id ASC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $resData = mysqli_stmt_get_result($stmt);
        while ($resData && ($row = mysqli_fetch_assoc($resData))) {
            $daftarAntrean[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    $stmtStat = mysqli_prepare(
        $conn,
        "SELECT
            SUM(CASE WHEN status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa') THEN 1 ELSE 0 END) AS total_aktif,
            SUM(CASE WHEN status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan') THEN 1 ELSE 0 END) AS total_menunggu,
            SUM(CASE WHEN status = 'sedang_diperiksa' THEN 1 ELSE 0 END) AS total_diperiksa,
            SUM(CASE WHEN status IN ('menunggu_obat', 'menunggu_pembayaran', 'selesai', 'tidak_hadir') THEN 1 ELSE 0 END) AS total_riwayat
         FROM janji_temu
         WHERE dokter_id = ?"
    );
    if ($stmtStat) {
        mysqli_stmt_bind_param($stmtStat, "i", $dokterId);
        mysqli_stmt_execute($stmtStat);
        $rowStat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStat));
        $totalAntrean = (int) ($rowStat['total_aktif'] ?? 0);
        $totalMenungguPeriksa = (int) ($rowStat['total_menunggu'] ?? 0);
        $totalSedangDiperiksa = (int) ($rowStat['total_diperiksa'] ?? 0);
        $totalRiwayat = (int) ($rowStat['total_riwayat'] ?? 0);
        mysqli_stmt_close($stmtStat);
    }
}

$jumlahTampil = count($daftarAntrean);

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="pemeriksaan-page">

            <div class="page-heading fade-up">
                <div>
                    <span class="heading-label">PELAYANAN MEDIS</span>
                    <h2>Pemeriksaan Pasien</h2>
                    <p>Daftar antrean pasien yang belum diperiksa. Setelah disimpan, pasien otomatis pindah ke Riwayat Pemeriksaan.</p>
                </div>

                <a href="<?= BASE_URL; ?>/dokter/riwayat.php" class="btn-outline-custom">
                    <i class="bi bi-clock-history"></i>
                    Riwayat Pemeriksaan
                </a>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon blue">
                                <i class="bi bi-people-fill"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalAntrean, 0, ',', '.'); ?></div>
                        <div class="stat-name">Antrean Aktif</div>
                    </div>
                </div>

                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon orange">
                                <i class="bi bi-clock-history"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalMenungguPeriksa, 0, ',', '.'); ?></div>
                        <div class="stat-name">Menunggu Diperiksa</div>
                    </div>
                </div>

                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon purple">
                                <i class="bi bi-activity"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalSedangDiperiksa, 0, ',', '.'); ?></div>
                        <div class="stat-name">Sedang Diperiksa</div>
                    </div>
                </div>

                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon green">
                                <i class="bi bi-journal-check"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalRiwayat, 0, ',', '.'); ?></div>
                        <div class="stat-name">Sudah Diperiksa</div>
                    </div>
                </div>
            </div>

            <div class="content-card fade-up">

                <div class="content-card-header">
                    <div>
                        <h5>Antrean Pemeriksaan Pasien</h5>
                        <p>Klik Periksa untuk mencatat pemeriksaan, resep obat, dan memindahkan pasien ke Riwayat Pemeriksaan.</p>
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
                            placeholder="Cari nama pasien, NIK, catatan, atau spesialisasi..."
                            value="<?= htmlspecialchars($keyword); ?>"
                        >
                        <?php if ($keyword !== '' || $filterStatus !== ''): ?>
                            <a href="index.php" class="clear-search" title="Reset filter">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>

                    <select name="status" class="form-select" style="max-width: 220px;">
                        <option value="">Semua Status Antrean</option>
                        <?php foreach ($labelStatusMap as $kodeSt => $labelSt): ?>
                            <option value="<?= htmlspecialchars($kodeSt); ?>" <?= ($filterStatus === $kodeSt) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($labelSt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn-search">
                        <i class="bi bi-search me-1"></i>
                        Filter
                    </button>
                </form>

                <div class="table-responsive">
                    <table class="table patient-table align-middle">
                        <thead>
                            <tr>
                                <th width="5%">No</th>
                                <th>No. Antrean</th>
                                <th>Pasien &amp; Jadwal</th>
                                <th>Pemeriksaan Awal</th>
                                <th>Catatan</th>
                                <th>Status</th>
                                <th width="14%" class="text-center">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if ($jumlahTampil > 0): ?>
                                <?php $no = 1; ?>
                                <?php foreach ($daftarAntrean as $row): ?>
                                    <?php
                                    $statusDb = strtolower(trim((string) ($row['status'] ?? 'menunggu')));
                                    $teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
                                    $kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge warning';

                                    $tglFmt = !empty($row['tanggal_kunjungan']) ? date('d M Y', strtotime($row['tanggal_kunjungan'])) : '-';
                                    $jamFmt = !empty($row['jam_kunjungan']) ? date('H:i', strtotime($row['jam_kunjungan'])) : '-';

                                    $namaSp = $row['nama_spesialisasi'] ?? 'Umum';
                                    $spId = !empty($row['spesialisasi_id']) ? (int) $row['spesialisasi_id'] : null;
                                    $ikonSp = function_exists('ikonSpesialisasi')
                                        ? ikonSpesialisasi($namaSp)
                                        : 'bi-hospital';
                                    $kodeAntrean = function_exists('formatKodeAntrean')
                                        ? formatKodeAntrean(
                                            $conn,
                                            (string) $row['tanggal_kunjungan'],
                                            $spId,
                                            $namaSp,
                                            (int) ($row['dokter_id'] ?? $dokterId),
                                            (string) $row['jam_kunjungan'],
                                            (int) $row['id'],
                                            $petaKodeSpesialisasi
                                        )
                                        : 'A-' . str_pad((string) $row['id'], 2, '0', STR_PAD_LEFT);

                                    $tensi = trim((string) ($row['tekanan_darah'] ?? ''));
                                    $bb = trim((string) ($row['berat_badan'] ?? ''));
                                    $suhu = trim((string) ($row['suhu_tubuh'] ?? ''));
                                    $catatanAwal = trim((string) ($row['catatan_awal'] ?? ''));
                                    ?>
                                    <tr>
                                        <td><span class="number-cell"><?= $no++; ?></span></td>

                                        <td>
                                            <span class="badge bg-light text-dark border px-2 py-2 d-inline-flex align-items-center gap-1">
                                                <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                                                <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="patient-name">
                                                <div class="patient-avatar">
                                                    <i class="bi bi-person-fill"></i>
                                                </div>
                                                <div>
                                                    <strong><?= htmlspecialchars($row['nama_pasien'] ?? '-'); ?></strong>
                                                    <span>
                                                        NIK: <?= htmlspecialchars($row['NIK'] ?? '-'); ?> &middot;
                                                        <?= htmlspecialchars($tglFmt); ?> (<?= htmlspecialchars($jamFmt); ?>)
                                                    </span>
                                                </div>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="small">
                                                <div><strong>TD:</strong> <?= htmlspecialchars($tensi !== '' ? $tensi : '-'); ?></div>
                                                <div><strong>BB:</strong> <?= htmlspecialchars(($bb !== '' && (float) $bb > 0) ? $bb . ' kg' : '-'); ?></div>
                                                <div><strong>Suhu:</strong> <?= htmlspecialchars(($suhu !== '' && (float) $suhu > 0) ? $suhu . ' °C' : '-'); ?></div>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="small">
                                                <?= htmlspecialchars($catatanAwal !== '' ? $catatanAwal : '-'); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="<?= htmlspecialchars($kelasBadge); ?>">
                                                <?= htmlspecialchars($teksStatus); ?>
                                            </span>
                                        </td>

                                        <td class="text-center">
                                            <a
                                                href="create.php?id=<?= (int) $row['id']; ?>"
                                                class="btn-primary-custom py-2 px-3"
                                            >
                                                <i class="bi bi-clipboard-plus"></i>
                                                Periksa
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <div class="empty-icon">
                                                <i class="bi bi-clipboard2-x"></i>
                                            </div>
                                            <h6>Tidak ada pasien pada antrean pemeriksaan</h6>
                                            <p>
                                                <?php if ($keyword !== '' || $filterStatus !== ''): ?>
                                                    Tidak ada data yang sesuai dengan filter pencarian kamu.
                                                <?php else: ?>
                                                    Pasien yang sudah diperiksa dapat dilihat di menu Riwayat Pemeriksaan.
                                                <?php endif; ?>
                                            </p>
                                            <?php if ($keyword !== '' || $filterStatus !== ''): ?>
                                                <a href="index.php" class="btn-outline-custom">Reset Filter</a>
                                            <?php else: ?>
                                                <a href="<?= BASE_URL; ?>/dokter/riwayat.php" class="btn-outline-custom">
                                                    <i class="bi bi-clock-history"></i>
                                                    Buka Riwayat Pemeriksaan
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
                    <span>Menampilkan <?= $jumlahTampil; ?> antrean pemeriksaan pasien</span>
                    <span>Sehat Medika &copy; <?= date('Y'); ?></span>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
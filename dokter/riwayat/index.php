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

$activeMenu = 'riwayat';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

$statusRiwayatList = [
    'menunggu_obat',
    'menunggu_pembayaran',
    'selesai',
    'tidak_hadir',
];

$labelStatusMap = [
    'menunggu_obat'       => 'Menunggu Obat',
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
    'selesai'             => 'Selesai',
    'tidak_hadir'         => 'Tidak Hadir',
];

$warnaStatusMap = [
    'selesai'             => 'status-badge success',
    'menunggu_obat'       => 'status-badge warning',
    'menunggu_pembayaran' => 'status-badge warning',
    'tidak_hadir'         => 'status-badge danger',
];

$keyword = trim($_GET['cari'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$daftarRiwayat = [];
$totalRiwayat = 0;
$totalSelesai = 0;
$totalMenungguObat = 0;
$totalMenungguBayar = 0;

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
            pa.tekanan_darah,
            pa.berat_badan,
            pa.suhu_tubuh,
            pa.catatan AS catatan_pemeriksaan,
            (
                SELECT GROUP_CONCAT(DISTINCT dr.nama_obat ORDER BY dr.id ASC SEPARATOR ', ')
                FROM resep_obat ro
                INNER JOIN detail_resep dr ON dr.resep_id = ro.id
                WHERE ro.janji_temu_id = jt.id
            ) AS daftar_obat
        FROM janji_temu jt
        INNER JOIN pasien p ON jt.pasien_id = p.id
        INNER JOIN users u ON p.user_id = u.id
        LEFT JOIN dokter d ON jt.dokter_id = d.id
        LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
        LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
        WHERE jt.dokter_id = ?
          AND jt.status IN ('menunggu_obat', 'menunggu_pembayaran', 'selesai', 'tidak_hadir')
    ";

    $types = "i";
    $params = [$dokterId];

    if ($filterStatus !== '' && in_array($filterStatus, $statusRiwayatList, true)) {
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

    $sql .= " ORDER BY jt.tanggal_kunjungan DESC, jt.jam_kunjungan DESC, jt.id DESC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $resData = mysqli_stmt_get_result($stmt);
        while ($resData && ($row = mysqli_fetch_assoc($resData))) {
            $daftarRiwayat[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    $stmtStat = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_riwayat,
            SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) AS total_selesai,
            SUM(CASE WHEN status = 'menunggu_obat' THEN 1 ELSE 0 END) AS total_obat,
            SUM(CASE WHEN status = 'menunggu_pembayaran' THEN 1 ELSE 0 END) AS total_bayar
         FROM janji_temu
         WHERE dokter_id = ?
           AND status IN ('menunggu_obat', 'menunggu_pembayaran', 'selesai', 'tidak_hadir')"
    );
    if ($stmtStat) {
        mysqli_stmt_bind_param($stmtStat, "i", $dokterId);
        mysqli_stmt_execute($stmtStat);
        $rowStat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStat));
        $totalRiwayat = (int) ($rowStat['total_riwayat'] ?? 0);
        $totalSelesai = (int) ($rowStat['total_selesai'] ?? 0);
        $totalMenungguObat = (int) ($rowStat['total_obat'] ?? 0);
        $totalMenungguBayar = (int) ($rowStat['total_bayar'] ?? 0);
        mysqli_stmt_close($stmtStat);
    }
}

$jumlahTampil = count($daftarRiwayat);

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<style>
    .btn-reset-filter {
        width: 48px;
        height: 48px;
        min-width: 48px;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        background-color: #ffffff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition: all 0.2s ease;
        flex-shrink: 0;
    }

    .btn-reset-filter:hover {
        background-color: #f8fafc;
        border-color: #cbd5e1;
        color: #0f172a;
    }

    .btn-reset-filter i {
        font-size: 1.05rem;
        line-height: 1;
    }
</style>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">PELAYANAN MEDIS</span>
                <h2>Riwayat Pemeriksaan</h2>
                <p>Daftar pasien yang sudah diperiksa atau diproses dokter beserta nomor antrean, catatan, dan resep obat.</p>
            </div>

            <a href="<?= BASE_URL; ?>/dokter/pemeriksaan/index.php" class="btn-outline-custom">
                <i class="bi bi-clipboard2-pulse"></i>
                Antrean Pemeriksaan
            </a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-journal-check"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalRiwayat, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Riwayat</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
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
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-capsule-pill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalMenungguObat, 0, ',', '.'); ?></div>
                    <div class="stat-name">Menunggu Obat</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-wallet2"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalMenungguBayar, 0, ',', '.'); ?></div>
                    <div class="stat-name">Menunggu Pembayaran</div>
                </div>
            </div>
        </div>

        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Daftar Riwayat Pemeriksaan Pasien</h5>
                    <p>Pasien yang telah selesai diperiksa oleh dokter.</p>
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
                    <option value="">Semua Status Riwayat</option>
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

                <a href="index.php" class="btn-reset-filter" title="Reset Filter" aria-label="Reset Filter">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            </form>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th>No. Antrean</th>
                            <th>Pasien &amp; Jadwal</th>
                            <th>Pemeriksaan &amp; Resep</th>
                            <th>Catatan</th>
                            <th>Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php foreach ($daftarRiwayat as $rw): ?>
                                <?php
                                $statusDb = strtolower(trim((string) ($rw['status'] ?? 'selesai')));
                                $teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
                                $kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge success';

                                $tglFmt = !empty($rw['tanggal_kunjungan']) ? date('d M Y', strtotime($rw['tanggal_kunjungan'])) : '-';
                                $jamFmt = !empty($rw['jam_kunjungan']) ? date('H:i', strtotime($rw['jam_kunjungan'])) : '-';

                                $namaSp = $rw['nama_spesialisasi'] ?? 'Umum';
                                $spId = !empty($rw['spesialisasi_id']) ? (int) $rw['spesialisasi_id'] : null;
                                $ikonSp = function_exists('ikonSpesialisasi')
                                    ? ikonSpesialisasi($namaSp)
                                    : 'bi-hospital';
                                $kodeAntrean = function_exists('formatKodeAntrean')
                                    ? formatKodeAntrean(
                                        $conn,
                                        (string) $rw['tanggal_kunjungan'],
                                        $spId,
                                        $namaSp,
                                        (int) ($rw['dokter_id'] ?? $dokterId),
                                        (string) $rw['jam_kunjungan'],
                                        (int) $rw['id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'A-' . str_pad((string) $rw['id'], 2, '0', STR_PAD_LEFT);

                                $tensi = trim((string) ($rw['tekanan_darah'] ?? ''));
                                $bb = trim((string) ($rw['berat_badan'] ?? ''));
                                $suhu = trim((string) ($rw['suhu_tubuh'] ?? ''));
                                $obatRw = trim((string) ($rw['daftar_obat'] ?? ''));
                                $catatanRw = trim((string) ($rw['catatan_pemeriksaan'] ?? ''));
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
                                                <i class="bi bi-person-check-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($rw['nama_pasien'] ?? '-'); ?></strong>
                                                <span>
                                                    NIK: <?= htmlspecialchars($rw['NIK'] ?? '-'); ?> &middot;
                                                    <?= htmlspecialchars($tglFmt); ?> (<?= htmlspecialchars($jamFmt); ?>)
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="small">
                                            <div><strong>TD:</strong> <?= htmlspecialchars($tensi !== '' ? $tensi : '-'); ?></div>
                                            <div><strong>BB / Suhu:</strong> <?= htmlspecialchars(($bb !== '' && (float) $bb > 0) ? $bb . ' kg' : '-'); ?> &bull; <?= htmlspecialchars(($suhu !== '' && (float) $suhu > 0) ? $suhu . ' °C' : '-'); ?></div>
                                            <div><strong>Resep:</strong> <?= htmlspecialchars($obatRw !== '' ? $obatRw : '-'); ?></div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="small">
                                            <?= htmlspecialchars($catatanRw !== '' ? $catatanRw : '-'); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="<?= htmlspecialchars($kelasBadge); ?>">
                                            <?= htmlspecialchars($teksStatus); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $rw['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Lihat Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $rw['id']; ?>"
                                                class="action-btn edit-btn"
                                                title="Edit Data"
                                            >
                                                <i class="bi bi-pencil-square"></i>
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
                                        <h6>Belum ada riwayat pemeriksaan</h6>
                                        <p>Pasien yang sudah diperiksa di menu Pemeriksaan Pasien akan muncul di sini.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan <?= $jumlahTampil; ?> riwayat pemeriksaan pasien</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('apoteker');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'resep-obat';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

$keyword = trim($_GET['cari'] ?? '');
$whereSearch = '';
$params = [];
$types = '';

if ($keyword !== '') {
    $whereSearch = "
        AND (
            u.nama LIKE ?
            OR p.NIK LIKE ?
            OR d.nama_dokter LIKE ?
            OR s.nama_spesialisasi LIKE ?
        )
    ";
    $cari = "%{$keyword}%";
    $params[] = $cari;
    $params[] = $cari;
    $params[] = $cari;
    $params[] = $cari;
    $types = 'ssss';
}

// 1. RESEP PERLU DIPROSES APOTEKER
$sqlProses = "
    SELECT
        ro.id AS resep_id,
        ro.janji_temu_id,
        ro.catatan AS catatan_resep,
        ro.tanggal_resep,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.dokter_id,
        jt.status AS status_janji,
        p.NIK,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        (
            SELECT GROUP_CONCAT(
                CONCAT(
                    dr.nama_obat,
                    ' (', dr.jumlah, ') - ',
                    CASE
                        WHEN dr.aturan_pakai IS NULL
                          OR TRIM(dr.aturan_pakai) = ''
                          OR TRIM(dr.aturan_pakai) = '-'
                          OR LOWER(TRIM(dr.aturan_pakai)) = 'menunggu apoteker'
                        THEN 'Belum diisi'
                        ELSE dr.aturan_pakai
                    END
                )
                ORDER BY dr.id ASC
                SEPARATOR ' | '
            )
            FROM detail_resep dr
            WHERE dr.resep_id = ro.id
        ) AS ringkasan_obat
    FROM resep_obat ro
    INNER JOIN janji_temu jt ON jt.id = ro.janji_temu_id
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = COALESCE(ro.dokter_id, jt.dokter_id)
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    WHERE LOWER(TRIM(COALESCE(jt.status, ''))) = 'menunggu_obat'
    $whereSearch
    ORDER BY ro.tanggal_resep ASC, ro.id ASC
";

$stmt = $conn->prepare($sqlProses);
if (!$stmt) {
    die("Query resep masuk gagal: " . $conn->error);
}
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$resultProses = $stmt->get_result();
$totalProses = $resultProses ? $resultProses->num_rows : 0;

// 2. RIWAYAT RESEP SELESAI
$sqlRiwayat = "
    SELECT
        ro.id AS resep_id,
        ro.janji_temu_id,
        ro.tanggal_resep,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.dokter_id,
        jt.status AS status_janji,
        p.NIK,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        (
            SELECT GROUP_CONCAT(dr.nama_obat ORDER BY dr.id ASC SEPARATOR ', ')
            FROM detail_resep dr
            WHERE dr.resep_id = ro.id
        ) AS daftar_obat
    FROM resep_obat ro
    INNER JOIN janji_temu jt ON jt.id = ro.janji_temu_id
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = COALESCE(ro.dokter_id, jt.dokter_id)
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    WHERE LOWER(TRIM(COALESCE(jt.status, ''))) IN ('menunggu_pembayaran', 'selesai')
    ORDER BY ro.tanggal_resep DESC, ro.id DESC
    LIMIT 5
";
$resultRiwayat = $conn->query($sqlRiwayat);

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];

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

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">PELAYANAN FARMASI</span>
                <h2>Manajemen Resep Obat</h2>
                <p>Proses resep pasien dari dokter, lengkapi aturan pakai obat, dan pantau riwayat resep selesai.</p>
            </div>
        </div>

        <!-- CARD 1: RESEP PERLU DIPROSES -->
        <div class="content-card mb-4 fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Resep Perlu Diproses</h5>
                    <p>Daftar resep yang masuk dan menunggu penyiapan obat serta pengisian aturan pakai oleh apoteker.</p>
                </div>

                <span class="data-count">
                    <?= number_format($totalProses, 0, ',', '.'); ?> Resep
                </span>
            </div>

            <form method="GET" class="search-form">
                <div class="search-box">
                    <i class="bi bi-search"></i>
                    <input
                        type="text"
                        name="cari"
                        value="<?= htmlspecialchars($keyword); ?>"
                        placeholder="Cari nama pasien, NIK, dokter, atau spesialisasi..."
                    >
                    <?php if ($keyword !== ''): ?>
                        <a href="index.php" class="clear-search" title="Hapus pencarian">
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
                            <th width="55">No</th>
                            <th>No. Antrean</th>
                            <th>Pasien</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Obat &amp; Aturan Pakai</th>
                            <th>Status</th>
                            <th width="130" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($totalProses > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = $resultProses->fetch_assoc()): ?>
                                <?php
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
                                        (int) ($row['dokter_id'] ?? 0),
                                        (string) $row['jam_kunjungan'],
                                        (int) $row['janji_temu_id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'R-' . str_pad((string) $row['resep_id'], 2, '0', STR_PAD_LEFT);

                                $stDb = strtolower(trim((string) ($row['status_janji'] ?? 'menunggu_obat')));
                                $stLabel = ucwords(str_replace('_', ' ', $stDb));
                                $stClass = 'status-badge warning';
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
                                                <strong><?= htmlspecialchars($row['nama_pasien']); ?></strong>
                                                <span>NIK: <?= htmlspecialchars($row['NIK'] ?? '-'); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <div>
                                            <span class="doctor-name d-block">
                                                <?= htmlspecialchars($row['nama_dokter'] ?? '-'); ?>
                                            </span>
                                            <small class="text-muted">
                                                <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                                                <?= htmlspecialchars($namaSp); ?>
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="small">
                                            <?= htmlspecialchars($row['ringkasan_obat'] ?: 'Belum ada item obat'); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="<?= htmlspecialchars($stClass); ?>">
                                            <?= htmlspecialchars($stLabel); ?>
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        <a
                                            href="create.php?id=<?= (int) $row['resep_id']; ?>"
                                            class="btn-primary-custom py-2 px-3"
                                            title="Proses Resep"
                                        >
                                            <i class="bi bi-capsule-pill"></i>
                                            Resep
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-capsule-pill"></i>
                                        </div>
                                        <h6>
                                            <?= $keyword !== '' ? 'Resep Tidak Ditemukan' : 'Belum Ada Resep Menunggu'; ?>
                                        </h6>
                                        <p>
                                            <?= $keyword !== ''
                                                ? 'Coba gunakan kata kunci pencarian lainnya.'
                                                : 'Resep dari dokter yang perlu diproses apoteker akan muncul di sini.'; ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan <?= number_format($totalProses, 0, ',', '.'); ?> resep perlu diproses</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

        <!-- CARD 2: RIWAYAT RESEP SELESAI -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Riwayat Resep Selesai</h5>
                    <p>Lima resep terakhir yang telah selesai diproses oleh apoteker.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="55">No</th>
                            <th>No. Antrean</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Daftar Obat</th>
                            <th>Waktu Resep</th>
                            <th>Status</th>
                            <th width="120" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($resultRiwayat && $resultRiwayat->num_rows > 0): ?>
                            <?php $noRiwayat = 1; ?>
                            <?php while ($riwayat = $resultRiwayat->fetch_assoc()): ?>
                                <?php
                                $namaSpRw = $riwayat['nama_spesialisasi'] ?? 'Umum';
                                $spIdRw = !empty($riwayat['spesialisasi_id']) ? (int) $riwayat['spesialisasi_id'] : null;
                                $ikonSpRw = function_exists('ikonSpesialisasi')
                                    ? ikonSpesialisasi($namaSpRw)
                                    : 'bi-hospital';
                                $kodeAntreanRw = function_exists('formatKodeAntrean')
                                    ? formatKodeAntrean(
                                        $conn,
                                        (string) $riwayat['tanggal_kunjungan'],
                                        $spIdRw,
                                        $namaSpRw,
                                        (int) ($riwayat['dokter_id'] ?? 0),
                                        (string) $riwayat['jam_kunjungan'],
                                        (int) $riwayat['janji_temu_id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'R-' . str_pad((string) $riwayat['resep_id'], 2, '0', STR_PAD_LEFT);

                                $stRw = strtolower(trim((string) ($riwayat['status_janji'] ?? 'menunggu_pembayaran')));
                                $labelStatusRw = [
                                    'menunggu_pembayaran' => 'Menunggu Pembayaran',
                                    'selesai' => 'Selesai',
                                ];
                                $kelasStatusRw = [
                                    'menunggu_pembayaran' => 'status-badge warning',
                                    'selesai' => 'status-badge success',
                                ];
                                $teksStatusRw = $labelStatusRw[$stRw] ?? ucwords(str_replace('_', ' ', $stRw));
                                $badgeStatusRw = $kelasStatusRw[$stRw] ?? 'status-badge warning';
                                ?>
                                <tr>
                                    <td><span class="number-cell"><?= $noRiwayat++; ?></span></td>

                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-2 d-inline-flex align-items-center gap-1">
                                            <i class="bi <?= htmlspecialchars($ikonSpRw); ?>"></i>
                                            <strong><?= htmlspecialchars($kodeAntreanRw); ?></strong>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($riwayat['nama_pasien']); ?></strong>
                                                <span>NIK: <?= htmlspecialchars($riwayat['NIK'] ?? '-'); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td><?= htmlspecialchars($riwayat['nama_dokter'] ?? '-'); ?></td>
                                    <td><span class="small"><?= htmlspecialchars($riwayat['daftar_obat'] ?: '-'); ?></span></td>
                                    <td>
                                        <?= !empty($riwayat['tanggal_resep'])
                                            ? date('d-m-Y H:i', strtotime($riwayat['tanggal_resep'])) . ' WIB'
                                            : '-'; ?>
                                    </td>

                                    <td>
                                        <span class="<?= htmlspecialchars($badgeStatusRw); ?>">
                                            <?= htmlspecialchars($teksStatusRw); ?>
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a
                                                href="edit.php?id=<?= (int) $riwayat['resep_id']; ?>"
                                                class="action-btn edit-btn"
                                                title="Edit Resep"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>
                                            <a
                                                href="show.php?id=<?= (int) $riwayat['resep_id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Lihat Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-clock-history"></i>
                                        </div>
                                        <h6>Belum Ada Riwayat Resep</h6>
                                        <p>Resep yang sudah selesai diproses akan muncul di sini.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan maksimal 5 riwayat resep terakhir</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<?php
if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    $stmt->close();
}
require_once __DIR__ . '/../../layouts/footer.php';
?>
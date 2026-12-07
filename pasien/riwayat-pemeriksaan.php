<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('pasien');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'riwayat-pemeriksaan';
$userId     = (int) ($_SESSION['user_id'] ?? 0);

// AMBIL PROFIL PASIEN LOGIN
$pasienId   = 0;
$namaPasien = $_SESSION['nama'] ?? 'Pasien';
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
    $dataPasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
    if ($dataPasien) {
        $pasienId   = (int) ($dataPasien['id'] ?? 0);
        $namaPasien = $dataPasien['nama'] ?? $namaPasien;
    }
    mysqli_stmt_close($stmtPasien);
}

// NOTIFIKASI BELUM DIBACA
$totalNotifikasi = 0;
$stmtNotif = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ?
     AND status = 'belum_dibaca'"
);
if ($stmtNotif) {
    mysqli_stmt_bind_param($stmtNotif, "i", $userId);
    mysqli_stmt_execute($stmtNotif);
    $dataNotif       = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtNotif));
    $totalNotifikasi = (int) ($dataNotif['total'] ?? 0);
    mysqli_stmt_close($stmtNotif);
}

function cekTabelAda(mysqli $conn, string $namaTabel): bool
{
    $namaAman = mysqli_real_escape_string($conn, $namaTabel);
    $res = mysqli_query($conn, "SHOW TABLES LIKE '{$namaAman}'");
    if (!$res) {
        return false;
    }
    $ada = mysqli_num_rows($res) > 0;
    mysqli_free_result($res);
    return $ada;
}

function resolveStatusProsesRiwayat(string $statusJanji, ?string $statusBayar): array
{
    $stJ = strtolower(trim($statusJanji));
    $stB = strtolower(trim((string) $statusBayar));

    if ($stJ === 'selesai' || in_array($stB, ['lunas', 'selesai', 'dibayar'], true)) {
        return [
            'label' => 'Selesai',
            'class' => 'status-selesai',
            'bayar' => $stB !== '' ? ucwords(str_replace('_', ' ', $stB)) : 'Lunas',
        ];
    }

    if ($stJ === 'menunggu_pembayaran') {
        return [
            'label' => 'Menunggu Pembayaran',
            'class' => 'status-menunggu',
            'bayar' => $stB !== '' ? ucwords(str_replace('_', ' ', $stB)) : 'Belum Bayar',
        ];
    }

    if ($stJ === 'menunggu_obat') {
        return [
            'label' => 'Menunggu Obat',
            'class' => 'status-disetujui',
            'bayar' => $stB !== '' ? ucwords(str_replace('_', ' ', $stB)) : 'Menunggu Proses Resep',
        ];
    }

    if ($stJ === 'ditolak') {
        return [
            'label' => 'Ditolak',
            'class' => 'status-ditolak',
            'bayar' => '-',
        ];
    }

    if ($stJ === 'dibatalkan') {
        return [
            'label' => 'Dibatalkan',
            'class' => 'status-dibatalkan',
            'bayar' => '-',
        ];
    }

    return [
        'label' => ucwords(str_replace('_', ' ', $stJ ?: 'selesai')),
        'class' => 'status-disetujui',
        'bayar' => $stB !== '' ? ucwords(str_replace('_', ' ', $stB)) : '-',
    ];
}

$adaPembayaran = cekTabelAda($conn, 'pembayaran');

$allowedStatus = [
    'menunggu_obat',
    'menunggu_pembayaran',
    'selesai',
    'ditolak',
    'dibatalkan',
];

$search        = trim($_GET['search'] ?? '');
$statusFilter  = trim($_GET['status'] ?? '');
$tanggalFilter = trim($_GET['tanggal'] ?? '');

if (!in_array($statusFilter, $allowedStatus, true)) {
    $statusFilter = '';
}

function hitungRiwayatPasien(mysqli $conn, int $pasienId, string $extraWhere = ''): int
{
    if ($pasienId < 1) {
        return 0;
    }
    $sql = "SELECT COUNT(*) AS total
            FROM janji_temu
            WHERE pasien_id = " . (int) $pasienId . "
              AND status IN ('menunggu_obat', 'menunggu_pembayaran', 'selesai', 'ditolak', 'dibatalkan')";
    if ($extraWhere !== '') {
        $sql .= " AND " . $extraWhere;
    }
    $res = mysqli_query($conn, $sql);
    if (!$res) {
        return 0;
    }
    $data = mysqli_fetch_assoc($res);
    return (int) ($data['total'] ?? 0);
}

$totalRiwayat       = hitungRiwayatPasien($conn, $pasienId);
$totalMenungguObat  = hitungRiwayatPasien($conn, $pasienId, "status = 'menunggu_obat'");
$totalMenungguBayar = hitungRiwayatPasien($conn, $pasienId, "status = 'menunggu_pembayaran'");
$totalSelesaiBayar  = hitungRiwayatPasien($conn, $pasienId, "status = 'selesai'");

$selectBayar = $adaPembayaran
    ? "COALESCE(pb.jumlah, 0) AS jumlah_bayar,
        COALESCE(pb.biaya_pemeriksaan, 0) AS biaya_pemeriksaan,
        COALESCE(pb.biaya_obat, 0) AS biaya_obat,
        pb.metode_pembayaran,
        pb.status AS status_pembayaran,
        pb.tanggal_pembayaran"
    : "0 AS jumlah_bayar,
        0 AS biaya_pemeriksaan,
        0 AS biaya_obat,
        NULL AS metode_pembayaran,
        NULL AS status_pembayaran,
        NULL AS tanggal_pembayaran";

$joinBayar = $adaPembayaran
    ? "LEFT JOIN pembayaran pb ON pb.janji_temu_id = j.id"
    : "";

$riwayatStatusesSql = "'menunggu_obat', 'menunggu_pembayaran', 'selesai', 'ditolak', 'dibatalkan'";

$where  = ["j.pasien_id = ?", "j.status IN ({$riwayatStatusesSql})"];
$params = [$pasienId];
$types  = 'i';

if ($search !== '') {
    $where[]  = "(d.nama_dokter LIKE ? OR s.nama_spesialisasi LIKE ? OR COALESCE(j.keluhan, '') LIKE ?)";
    $valLike  = '%' . $search . '%';
    $params[] = $valLike;
    $params[] = $valLike;
    $params[] = $valLike;
    $types   .= 'sss';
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
        j.dokter_id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.keluhan,
        j.status,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        {$selectBayar}
    FROM janji_temu j
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    {$joinBayar}
    WHERE " . implode(" AND ", $where) . "
    ORDER BY
        j.tanggal_kunjungan DESC,
        j.jam_kunjungan DESC,
        j.id DESC
";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt && $pasienId > 0) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = false;
}

$jumlahTampil = $result ? mysqli_num_rows($result) : 0;

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];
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
                <h2>Riwayat Pemeriksaan</h2>
                <p>Riwayat kunjungan, keluhan, proses resep/pembayaran, hingga status selesai.</p>
            </div>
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
                        <div class="stat-icon purple">
                            <i class="bi bi-capsule"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalMenungguObat, 0, ',', '.'); ?></div>
                    <div class="stat-name">Menunggu Obat</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-wallet2"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalMenungguBayar, 0, ',', '.'); ?></div>
                    <div class="stat-name">Menunggu Pembayaran</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalSelesaiBayar, 0, ',', '.'); ?></div>
                    <div class="stat-name">Selesai</div>
                </div>
            </div>
        </div>

        <!-- RIWAYAT + FILTER DALAM SATU KARTU -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Riwayat Pemeriksaan &amp; Pembayaran</h5>
                    <p>Menampilkan riwayat kunjungan, keluhan, rincian pembayaran, dan status sesuai tahap proses.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" class="mb-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label class="form-label">Cari Riwayat</label>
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
                        <label class="form-label">Status Proses</label>
                        <select name="status" class="form-select">
                            <option value="">Semua Status Riwayat</option>
                            <option value="menunggu_obat" <?= $statusFilter === 'menunggu_obat' ? 'selected' : ''; ?>>Menunggu Obat</option>
                            <option value="menunggu_pembayaran" <?= $statusFilter === 'menunggu_pembayaran' ? 'selected' : ''; ?>>Menunggu Pembayaran</option>
                            <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                            <option value="ditolak" <?= $statusFilter === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                            <option value="dibatalkan" <?= $statusFilter === 'dibatalkan' ? 'selected' : ''; ?>>Dibatalkan</option>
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

                        <a href="?" class="btn-outline-custom py-2 px-3" title="Reset Filter">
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
                            <th>Pembayaran</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $infoStatus = resolveStatusProsesRiwayat(
                                    (string) ($row['status'] ?? ''),
                                    $row['status_pembayaran'] ?? null
                                );

                                $tglFmt = !empty($row['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime((string) $row['tanggal_kunjungan']))
                                    : '-';
                                $jamFmt = !empty($row['jam_kunjungan'])
                                    ? date('H:i', strtotime((string) $row['jam_kunjungan']))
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

                                $jumlahBayar = (float) ($row['jumlah_bayar'] ?? 0);
                                $biayaPeriksa = (float) ($row['biaya_pemeriksaan'] ?? 0);
                                $biayaObat = (float) ($row['biaya_obat'] ?? 0);
                                $metodeBayar = trim((string) ($row['metode_pembayaran'] ?? ''));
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
                                                <i class="bi bi-person-badge-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($row['nama_dokter'] ?? '-'); ?></strong>
                                                <span>
                                                    <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                                                    <?= htmlspecialchars($namaSp); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglFmt); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamFmt); ?> WIB</small>
                                    </td>
                                    <td><?= htmlspecialchars($row['keluhan'] ?: '-'); ?></td>
                                    <td>
                                        <?php if ($jumlahBayar > 0 || $biayaPeriksa > 0 || $biayaObat > 0): ?>
                                            <strong class="d-block">Rp <?= number_format($jumlahBayar, 0, ',', '.'); ?></strong>
                                            <small class="text-muted d-block">
                                                <?= htmlspecialchars($infoStatus['bayar']); ?>
                                                <?= $metodeBayar !== '' ? ' &bull; ' . htmlspecialchars($metodeBayar) : ''; ?>
                                            </small>
                                            <small class="text-muted">
                                                Periksa: Rp <?= number_format($biayaPeriksa, 0, ',', '.'); ?> |
                                                Obat: Rp <?= number_format($biayaObat, 0, ',', '.'); ?>
                                            </small>
                                        <?php else: ?>
                                            <span class="text-muted small d-block">-</span>
                                            <small class="text-muted"><?= htmlspecialchars($infoStatus['bayar']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status <?= htmlspecialchars($infoStatus['class']); ?>">
                                            <?= htmlspecialchars($infoStatus['label']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-clipboard2-x"></i>
                                        </div>
                                        <h6>Belum Ada Riwayat Pemeriksaan</h6>
                                        <p>Data riwayat kunjungan, keluhan, pembayaran, dan status selesai akan muncul di sini.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan <?= number_format($jumlahTampil, 0, ',', '.'); ?> dari <?= number_format($totalRiwayat, 0, ',', '.'); ?> riwayat</span>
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
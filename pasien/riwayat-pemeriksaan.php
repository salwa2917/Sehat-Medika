<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('pasien');

$conn       = $GLOBALS['conn'];
$baseUrl    = rtrim((string) BASE_URL, '/');
$pageTitle  = 'Riwayat Pemeriksaan';
$breadcrumb = 'Riwayat kunjungan, keluhan, hasil pemeriksaan, resep obat, dan pembayaran.';
$activeMenu = 'riwayat-pemeriksaan';
$userId     = (int) ($_SESSION['user_id'] ?? 0);

// AMBIL ID PASIEN LOGIN
$pasienId   = 0;
$stmtPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE user_id = ? LIMIT 1");
if ($stmtPasien) {
    mysqli_stmt_bind_param($stmtPasien, "i", $userId);
    mysqli_stmt_execute($stmtPasien);
    $dataPasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
    $pasienId   = (int) ($dataPasien['id'] ?? 0);
    mysqli_stmt_close($stmtPasien);
}

function resolveStatusProsesRiwayat(string $statusJanji, ?string $statusBayar): array
{
    $stJ        = strtolower(trim($statusJanji));
    $stB        = strtolower(trim((string) $statusBayar));
    $labelBayar = $stB !== '' ? ucwords(str_replace('_', ' ', $stB)) : '-';

    if ($stJ === 'selesai') {
        return [
            'label' => 'Selesai',
            'class' => 'status-selesai',
            'bayar' => $stB !== '' ? $labelBayar : 'Lunas',
        ];
    }

    if ($stJ === 'menunggu_pembayaran') {
        return [
            'label' => 'Menunggu Pembayaran',
            'class' => 'status-menunggu',
            'bayar' => $stB !== '' ? $labelBayar : 'Belum Bayar',
        ];
    }

    if ($stJ === 'menunggu_obat') {
        return [
            'label' => 'Menunggu Obat',
            'class' => 'status-disetujui',
            'bayar' => $stB !== '' ? $labelBayar : 'Menunggu Proses Resep',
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

    if ($stJ === 'tidak_hadir') {
        return [
            'label' => 'Tidak Hadir',
            'class' => 'status-ditolak',
            'bayar' => '-',
        ];
    }

    return [
        'label' => ucwords(str_replace('_', ' ', $stJ ?: 'selesai')),
        'class' => 'status-disetujui',
        'bayar' => $labelBayar,
    ];
}

$allowedStatus = [
    'menunggu_obat',
    'menunggu_pembayaran',
    'selesai',
    'ditolak',
    'dibatalkan',
    'tidak_hadir',
];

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

$totalRiwayat       = 0;
$totalMenungguObat  = 0;
$totalMenungguBayar = 0;
$totalSelesaiBayar  = 0;

if ($pasienId > 0) {
    $stmtStat = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_riwayat,
            SUM(CASE WHEN status = 'menunggu_obat' THEN 1 ELSE 0 END) AS total_obat,
            SUM(CASE WHEN status = 'menunggu_pembayaran' THEN 1 ELSE 0 END) AS total_bayar,
            SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
         FROM janji_temu
         WHERE pasien_id = ?
           AND status IN ('menunggu_obat', 'menunggu_pembayaran', 'selesai', 'ditolak', 'dibatalkan', 'tidak_hadir')"
    );
    if ($stmtStat) {
        mysqli_stmt_bind_param($stmtStat, "i", $pasienId);
        mysqli_stmt_execute($stmtStat);
        $rowStat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStat));
        if ($rowStat) {
            $totalRiwayat       = (int) ($rowStat['total_riwayat'] ?? 0);
            $totalMenungguObat  = (int) ($rowStat['total_obat'] ?? 0);
            $totalMenungguBayar = (int) ($rowStat['total_bayar'] ?? 0);
            $totalSelesaiBayar  = (int) ($rowStat['total_selesai'] ?? 0);
        }
        mysqli_stmt_close($stmtStat);
    }
}

$riwayatStatusesSql = "'menunggu_obat', 'menunggu_pembayaran', 'selesai', 'ditolak', 'dibatalkan', 'tidak_hadir'";

$where  = ["j.pasien_id = ?", "j.status IN ({$riwayatStatusesSql})"];
$params = [$pasienId];
$types  = 'i';

if ($search !== '') {
    $where[]  = "(d.nama_dokter LIKE ? OR s.nama_spesialisasi LIKE ? OR COALESCE(j.keluhan, '') LIKE ? OR COALESCE(pa.catatan, '') LIKE ?)";
    $valLike  = '%' . $search . '%';
    $params[] = $valLike;
    $params[] = $valLike;
    $params[] = $valLike;
    $params[] = $valLike;
    $types   .= 'ssss';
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
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        pa.catatan AS catatan_pemeriksaan,
        (
            SELECT GROUP_CONCAT(DISTINCT dr.nama_obat ORDER BY dr.nama_obat ASC SEPARATOR ', ')
            FROM resep_obat ro
            INNER JOIN detail_resep dr ON dr.resep_id = ro.id
            WHERE ro.janji_temu_id = j.id
        ) AS daftar_obat,
        COALESCE(pb.jumlah, 0) AS jumlah_bayar,
        COALESCE(pb.biaya_pemeriksaan, 0) AS biaya_pemeriksaan,
        COALESCE(pb.biaya_obat, 0) AS biaya_obat,
        pb.metode_pembayaran,
        pb.status AS status_pembayaran
    FROM janji_temu j
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = j.id
    LEFT JOIN pembayaran pb ON pb.janji_temu_id = j.id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY
        j.tanggal_kunjungan DESC,
        j.jam_kunjungan DESC,
        j.id DESC
";

$daftarRiwayat = [];
if ($pasienId > 0) {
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
}

$jumlahTampil = count($daftarRiwayat);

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
                <p>Riwayat kunjungan, keluhan, hasil pemeriksaan, resep obat, dan pembayaran.</p>
            </div>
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
                    <p>Menampilkan riwayat kunjungan, hasil pemeriksaan, resep obat, rincian pembayaran, dan status.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" action="riwayat-pemeriksaan.php" class="mb-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label class="form-label">Cari Riwayat</label>
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                name="search"
                                placeholder="Nama dokter, spesialisasi, keluhan, atau catatan..."
                                value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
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
                            <option value="tidak_hadir" <?= $statusFilter === 'tidak_hadir' ? 'selected' : ''; ?>>Tidak Hadir</option>
                        </select>
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label">Tanggal</label>
                        <input
                            type="date"
                            name="tanggal"
                            class="form-control"
                            value="<?= htmlspecialchars($tanggalFilter, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>

                    <div class="col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn-search">
                            <i class="bi bi-search"></i>
                            Cari
                        </button>

                        <a href="riwayat-pemeriksaan.php" class="btn-outline-custom py-2 px-3" title="Reset Filter">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    </div>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="4%">No</th>
                            <th>No. Antrean</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Tanggal &amp; Jam</th>
                            <th>Keluhan</th>
                            <th>Pemeriksaan &amp; Resep</th>
                            <th>Pembayaran</th>
                            <th>Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php foreach ($daftarRiwayat as $row): ?>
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

                                $tensi      = trim((string) ($row['tekanan_darah'] ?? ''));
                                $bb         = trim((string) ($row['berat_badan'] ?? ''));
                                $suhu       = trim((string) ($row['suhu_tubuh'] ?? ''));
                                $obatRw     = trim((string) ($row['daftar_obat'] ?? ''));
                                $catatanRw  = trim((string) ($row['catatan_pemeriksaan'] ?? ''));

                                $jumlahBayar  = (float) ($row['jumlah_bayar'] ?? 0);
                                $biayaPeriksa = (float) ($row['biaya_pemeriksaan'] ?? 0);
                                $biayaObat    = (float) ($row['biaya_obat'] ?? 0);
                                $metodeBayar  = trim((string) ($row['metode_pembayaran'] ?? ''));
                                ?>
                                <tr>
                                    <td><span class="number-cell"><?= $no++; ?></span></td>
                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-2 d-inline-flex align-items-center gap-1">
                                            <i class="bi <?= htmlspecialchars($ikonSp, ENT_QUOTES, 'UTF-8'); ?>"></i>
                                            <strong><?= htmlspecialchars($kodeAntrean, ENT_QUOTES, 'UTF-8'); ?></strong>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-badge-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($row['nama_dokter'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span>
                                                    <i class="bi <?= htmlspecialchars($ikonSp, ENT_QUOTES, 'UTF-8'); ?> me-1"></i>
                                                    <?= htmlspecialchars($namaSp, ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglFmt, ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamFmt, ENT_QUOTES, 'UTF-8'); ?> WIB</small>
                                    </td>
                                    <td><?= htmlspecialchars($row['keluhan'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <div class="small">
                                            <div><strong>TD:</strong> <?= htmlspecialchars($tensi !== '' ? $tensi : '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div>
                                                <strong>BB / Suhu:</strong>
                                                <?= htmlspecialchars(($bb !== '' && (float) $bb > 0) ? $bb . ' kg' : '-', ENT_QUOTES, 'UTF-8'); ?>
                                                &bull;
                                                <?= htmlspecialchars(($suhu !== '' && (float) $suhu > 0) ? $suhu . ' °C' : '-', ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div><strong>Resep:</strong> <?= htmlspecialchars($obatRw !== '' ? $obatRw : '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                            <?php if ($catatanRw !== ''): ?>
                                                <div><strong>Catatan:</strong> <?= htmlspecialchars($catatanRw, ENT_QUOTES, 'UTF-8'); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($jumlahBayar > 0 || $biayaPeriksa > 0 || $biayaObat > 0): ?>
                                            <strong class="d-block">Rp <?= number_format($jumlahBayar, 0, ',', '.'); ?></strong>
                                            <small class="text-muted d-block">
                                                <?= htmlspecialchars($infoStatus['bayar'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?= $metodeBayar !== '' ? ' &bull; ' . htmlspecialchars($metodeBayar, ENT_QUOTES, 'UTF-8') : ''; ?>
                                            </small>
                                            <small class="text-muted">
                                                Periksa: Rp <?= number_format($biayaPeriksa, 0, ',', '.'); ?> |
                                                Obat: Rp <?= number_format($biayaObat, 0, ',', '.'); ?>
                                            </small>
                                        <?php else: ?>
                                            <span class="text-muted small d-block">-</span>
                                            <small class="text-muted"><?= htmlspecialchars($infoStatus['bayar'], ENT_QUOTES, 'UTF-8'); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status <?= htmlspecialchars($infoStatus['class'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($infoStatus['label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="action-buttons d-flex justify-content-center align-items-center gap-1">
                                            <a
                                                href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/booking/show.php?id=<?= (int) $row['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Lihat Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-clipboard2-x"></i>
                                        </div>
                                        <h6><?= $isFiltered ? 'Riwayat Tidak Ditemukan' : 'Belum Ada Riwayat Pemeriksaan'; ?></h6>
                                        <p>
                                            <?= $isFiltered
                                                ? 'Tidak ada data riwayat pemeriksaan yang cocok dengan filter saat ini.'
                                                : 'Data riwayat kunjungan, pemeriksaan, resep obat, dan pembayaran akan muncul di sini.'; ?>
                                        </p>
                                        <?php if ($isFiltered): ?>
                                            <a href="riwayat-pemeriksaan.php" class="btn-outline-custom">Reset Filter</a>
                                        <?php endif; ?>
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

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
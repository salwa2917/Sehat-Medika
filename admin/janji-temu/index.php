<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_janji_temu'])) {
    $_SESSION['csrf_janji_temu'] = bin2hex(random_bytes(32));
}

// PENGATURAN HALAMAN
$activeMenu = 'janji-temu';
$extraCss = BASE_URL . '/assets/css/admin/janji-temu.css';

// AUTO-BATALKAN JANJI TEMU DISETUJUI YANG SUDAH LEWAT HARI H & BELUM ADA PEMERIKSAAN AWAL
mysqli_query(
    $conn,
    "UPDATE janji_temu jt
     SET jt.status = 'dibatalkan',
         jt.catatan_admin = CASE
             WHEN jt.catatan_admin IS NULL OR TRIM(jt.catatan_admin) = ''
             THEN 'Otomatis dibatalkan karena pemeriksaan awal belum dilakukan hingga tanggal kunjungan terlewati.'
             ELSE jt.catatan_admin
         END
     WHERE jt.status = 'disetujui'
       AND jt.tanggal_kunjungan < CURDATE()
       AND NOT EXISTS (
           SELECT 1
           FROM pemeriksaan_awal pa
           WHERE pa.janji_temu_id = jt.id
       )"
);

// KONVERSI QUERY ?pesan=... LAMA KE $_SESSION['swal'] (JIKA ADA)
$pesan = $_GET['pesan'] ?? '';
$daftarPesan = [
    'ditambah'     => ['Berhasil!', 'Janji temu baru berhasil ditambahkan.', 'success'],
    'diubah'       => ['Berhasil!', 'Data janji temu berhasil diperbarui.', 'success'],
    'dihapus'      => ['Terhapus!', 'Janji temu berhasil dihapus.', 'success'],
    'csrf_invalid' => ['Akses Ditolak', 'Token keamanan tidak valid. Silakan coba lagi.', 'error'],
    'gagal'        => ['Gagal Memproses', 'Terjadi kesalahan saat memproses data janji temu.', 'error'],
];

if ($pesan !== '' && isset($daftarPesan[$pesan])) {
    $_SESSION['swal'] = [
        'title' => $daftarPesan[$pesan][0],
        'text'  => $daftarPesan[$pesan][1],
        'icon'  => $daftarPesan[$pesan][2],
    ];
    header("Location: index.php");
    exit;
}

// STATUS JANJI TEMU UNTUK ADMIN
$allowedStatus = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dibatalkan',
];

// SEARCH & FILTER
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$tanggalFilter = trim($_GET['tanggal'] ?? '');

if (!in_array($statusFilter, $allowedStatus, true)) {
    $statusFilter = '';
}

$syaratAktifJanji = "(
    (
        j.status IN ('menunggu', 'ditolak', 'dibatalkan')
        OR (j.status = 'disetujui' AND j.tanggal_kunjungan > CURDATE())
    )
    AND NOT EXISTS (
        SELECT 1
        FROM pemeriksaan_awal pa
        WHERE pa.janji_temu_id = j.id
    )
)";

// HITUNG STATISTIK DARI DATASET AKTIF YANG SAMA DENGAN TABEL
$totalJanji = 0;
$totalMenunggu = 0;
$totalDisetujui = 0;
$totalDitolakDibatalkan = 0;

$sqlStatistik = "
    SELECT
        COUNT(*) AS total_semua,
        COALESCE(SUM(CASE WHEN j.status = 'menunggu' THEN 1 ELSE 0 END), 0) AS total_menunggu,
        COALESCE(SUM(CASE WHEN j.status = 'disetujui' THEN 1 ELSE 0 END), 0) AS total_disetujui,
        COALESCE(SUM(CASE WHEN j.status IN ('ditolak', 'dibatalkan') THEN 1 ELSE 0 END), 0) AS total_ditolak_dibatalkan
    FROM janji_temu j
    INNER JOIN pasien p ON j.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    INNER JOIN jadwal_dokter jd ON j.jadwal_id = jd.id
    WHERE {$syaratAktifJanji}
";

$resStatistik = mysqli_query($conn, $sqlStatistik);
if ($resStatistik && ($rowStat = mysqli_fetch_assoc($resStatistik))) {
    $totalJanji = (int) ($rowStat['total_semua'] ?? 0);
    $totalMenunggu = (int) ($rowStat['total_menunggu'] ?? 0);
    $totalDisetujui = (int) ($rowStat['total_disetujui'] ?? 0);
    $totalDitolakDibatalkan = (int) ($rowStat['total_ditolak_dibatalkan'] ?? 0);
}

// QUERY DATA JANJI TEMU
$where = [$syaratAktifJanji];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(u.nama LIKE ? OR u.email LIKE ? OR d.nama_dokter LIKE ? OR s.nama_spesialisasi LIKE ?)";
    $searchValue = '%' . $search . '%';
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $types .= 'ssss';
}

if ($statusFilter !== '') {
    if ($statusFilter === 'disetujui') {
        $where[] = "(j.status = 'disetujui' AND j.tanggal_kunjungan > CURDATE())";
    } else {
        $where[] = "j.status = ?";
        $params[] = $statusFilter;
        $types .= 's';
    }
}

if ($tanggalFilter !== '') {
    $where[] = "j.tanggal_kunjungan = ?";
    $params[] = $tanggalFilter;
    $types .= 's';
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
        s.nama_spesialisasi,
        jd.hari,
        jd.jam_mulai,
        jd.jam_selesai,
        jd.kuota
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
if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = false;
}

$jumlahTampil = $result ? mysqli_num_rows($result) : 0;

// PETA KODE ANTREAN PER SPESIALISASI (DINAMIS DARI TABEL SPESIALISASI)
$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];

// NOTIFIKASI BELUM DIBACA
$userId = (int) ($_SESSION['user_id'] ?? 0);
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
    $dataNotif = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtNotif));
    $totalNotifikasi = (int) ($dataNotif['total'] ?? 0);
    mysqli_stmt_close($stmtNotif);
}

$statusClassMap = [
    'menunggu'   => 'status-menunggu',
    'disetujui'  => 'status-disetujui',
    'ditolak'    => 'status-ditolak',
    'dibatalkan' => 'status-dibatalkan',
];

$statusLabelMap = [
    'menunggu'   => 'Menunggu',
    'disetujui'  => 'Disetujui',
    'ditolak'    => 'Ditolak',
    'dibatalkan' => 'Dibatalkan',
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
                <span class="heading-label">MANAJEMEN DATA</span>
                <h2>Janji Temu</h2>
                <p>Kelola seluruh jadwal kunjungan pasien ke dokter.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Janji Temu
            </a>
        </div>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-check-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalJanji, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Janji Temu</div>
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
                    <div class="stat-name">Menunggu Persetujuan</div>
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
                            <i class="bi bi-x-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDitolakDibatalkan, 0, ',', '.'); ?></div>
                    <div class="stat-name">Ditolak / Dibatalkan</div>
                </div>
            </div>
        </div>

        <!-- DAFTAR JANJI TEMU + FILTER & PENCARIAN -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Janji Temu</h5>
                    <p>Permohonan booking dan nomor antrean yang dikelola oleh admin.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" class="pb-4 mb-4 border-bottom">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label class="form-label">Cari Janji Temu</label>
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
                            <option value="">Semua Status</option>
                            <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                            <option value="disetujui" <?= $statusFilter === 'disetujui' ? 'selected' : ''; ?>>Disetujui</option>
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
                            <th>Pasien</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Tanggal &amp; Jam</th>
                            <th>Status</th>
                            <th width="15%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($result && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $status = $row['status'] ?? '';
                                $statusClass = $statusClassMap[$status] ?? 'status-menunggu';
                                $statusLabel = $statusLabelMap[$status] ?? $status;

                                $tglFormatted = !empty($row['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime($row['tanggal_kunjungan']))
                                    : '-';

                                $jamFormatted = !empty($row['jam_kunjungan'])
                                    ? date('H:i', strtotime($row['jam_kunjungan']))
                                    : '-';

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
                                        (int) $row['dokter_id'],
                                        (string) $row['jam_kunjungan'],
                                        (int) $row['id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'A-' . str_pad((string) $row['id'], 2, '0', STR_PAD_LEFT);

                                $infoHapus = $row['nama_pasien'] . ' - ' . $row['nama_dokter'];
                                $jadwalHapus = $tglFormatted . ' (' . $jamFormatted . ' WIB)';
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

                                            <?php if (in_array($status, ['menunggu', 'disetujui'], true)): ?>
                                                <a
                                                    href="edit.php?id=<?= (int) $row['id']; ?>"
                                                    class="action-btn edit-btn"
                                                    title="Edit"
                                                >
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>
                                            <?php endif; ?>

                                            <button
                                                type="button"
                                                class="action-btn delete-btn border-0"
                                                title="Hapus"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalHapusJanji"
                                                data-id="<?= (int) $row['id']; ?>"
                                                data-info="<?= htmlspecialchars($infoHapus, ENT_QUOTES); ?>"
                                                data-jadwal="<?= htmlspecialchars($jadwalHapus, ENT_QUOTES); ?>"
                                            >
                                                <i class="bi bi-trash3"></i>
                                            </button>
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

                                        <h6>Belum Ada Janji Temu</h6>
                                        <p>
                                            <?php if ($search !== '' || $statusFilter !== '' || $tanggalFilter !== ''): ?>
                                                Tidak ada data janji temu yang cocok dengan filter.
                                            <?php else: ?>
                                                Data booking pasien akan muncul di halaman ini.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($search !== '' || $statusFilter !== '' || $tanggalFilter !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">Reset Filter</a>
                                        <?php else: ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Janji Temu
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
                    Menampilkan <?= number_format($jumlahTampil, 0, ',', '.'); ?> dari <?= number_format($totalJanji, 0, ',', '.'); ?> data janji temu
                </span>

                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<?php
if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    mysqli_stmt_close($stmt);
}
require_once __DIR__ . '/hapus.php';
require_once __DIR__ . '/../../layouts/footer.php';
?>
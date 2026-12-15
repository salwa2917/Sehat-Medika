<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/antrean.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pemeriksaan_awal'])) {
    $_SESSION['csrf_pemeriksaan_awal'] = bin2hex(random_bytes(32));
}

$activeMenu = 'pemeriksaan-awal';
$jamBatasOperasional = defined('JAM_TUTUP_OPERASIONAL') ? JAM_TUTUP_OPERASIONAL : '17:00:00';

// OTOMATIS TANDAI 'tidak_hadir' JIKA MELEWATI JAM OPERASIONAL / TANGGAL KUNJUNGAN & BELUM ADA PEMERIKSAAN AWAL
$stmtAutoTidakHadir = $conn->prepare(
    "UPDATE janji_temu jt
     SET jt.status = 'tidak_hadir',
         jt.catatan_admin = CASE
             WHEN jt.catatan_admin IS NULL OR TRIM(jt.catatan_admin) = ''
             THEN 'Otomatis ditandai tidak hadir karena melewati jam operasional sebelum pemeriksaan awal.'
             ELSE jt.catatan_admin
         END
     WHERE LOWER(TRIM(COALESCE(jt.status, ''))) IN ('disetujui', 'menunggu_pemeriksaan')
       AND (
           jt.tanggal_kunjungan < CURDATE()
           OR (jt.tanggal_kunjungan = CURDATE() AND CURTIME() > ?)
       )
       AND NOT EXISTS (
           SELECT 1
           FROM pemeriksaan_awal pa
           WHERE pa.janji_temu_id = jt.id
       )"
);
if ($stmtAutoTidakHadir) {
    $stmtAutoTidakHadir->bind_param("s", $jamBatasOperasional);
    $stmtAutoTidakHadir->execute();
    $stmtAutoTidakHadir->close();
}

if (!empty($_SESSION['flash_success'])) {
    $_SESSION['swal'] = [
        'title' => 'Berhasil!',
        'text'  => (string) $_SESSION['flash_success'],
        'icon'  => 'success',
    ];
    unset($_SESSION['flash_success']);
}

if (!empty($_SESSION['flash_error'])) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memproses',
        'text'  => (string) $_SESSION['flash_error'],
        'icon'  => 'error',
    ];
    unset($_SESSION['flash_error']);
}

$keyword = trim($_GET['keyword'] ?? '');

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
    $search = "%{$keyword}%";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $types = 'ssss';
}

// KARTU 1: MENUNGGU PEMERIKSAAN (SINKRON DENGAN TABEL DAFTAR PASIEN)
$queryMenunggu = "
    SELECT COUNT(*) AS total
    FROM janji_temu jt
    INNER JOIN pasien p
        ON p.id = jt.pasien_id
    INNER JOIN users u
        ON u.id = p.user_id
    LEFT JOIN pemeriksaan_awal pa
        ON pa.janji_temu_id = jt.id
    WHERE LOWER(TRIM(COALESCE(jt.status, ''))) IN ('disetujui', 'menunggu_pemeriksaan')
      AND jt.tanggal_kunjungan <= CURDATE()
      AND pa.id IS NULL
";
$resultMenunggu = $conn->query($queryMenunggu);
$totalMenunggu = (int) ($resultMenunggu->fetch_assoc()['total'] ?? 0);

// SYARAT RIWAYAT AKTIF (PEMERIKSAAN AWAL SELESAI & BELUM DIPERIKSA DOKTER)
$syaratRiwayatAktif = "
    LOWER(TRIM(COALESCE(jt.status, ''))) IN ('disetujui', 'menunggu_pemeriksaan')
    AND NOT EXISTS (
        SELECT 1
        FROM resep_obat ro
        WHERE ro.janji_temu_id = jt.id
    )
";

// KARTU 2: PEMERIKSAAN SELESAI (SINKRON DENGAN TABEL RIWAYAT PEMERIKSAAN)
$querySelesai = "
    SELECT COUNT(*) AS total
    FROM pemeriksaan_awal pa
    INNER JOIN janji_temu jt
        ON jt.id = pa.janji_temu_id
    INNER JOIN pasien p
        ON p.id = jt.pasien_id
    INNER JOIN users u
        ON u.id = p.user_id
    WHERE {$syaratRiwayatAktif}
";
$resultSelesai = $conn->query($querySelesai);
$totalSelesai = (int) ($resultSelesai->fetch_assoc()['total'] ?? 0);

// KARTU 3: PEMERIKSAAN HARI INI (DATA VALID)
$queryHariIni = "
    SELECT COUNT(*) AS total
    FROM pemeriksaan_awal pa
    INNER JOIN janji_temu jt
        ON jt.id = pa.janji_temu_id
    INNER JOIN pasien p
        ON p.id = jt.pasien_id
    INNER JOIN users u
        ON u.id = p.user_id
    WHERE DATE(pa.created_at) = CURDATE()
";
$resultHariIni = $conn->query($queryHariIni);
$totalHariIni = (int) ($resultHariIni->fetch_assoc()['total'] ?? 0);

$sql = "
    SELECT
        jt.id AS janji_id,
        jt.dokter_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        p.id AS pasien_id,
        p.NIK,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi
    FROM janji_temu jt
    INNER JOIN pasien p
        ON p.id = jt.pasien_id
    INNER JOIN users u
        ON u.id = p.user_id
    LEFT JOIN dokter d
        ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s
        ON s.id = d.spesialisasi_id
    LEFT JOIN pemeriksaan_awal pa
        ON pa.janji_temu_id = jt.id
    WHERE LOWER(TRIM(COALESCE(jt.status, ''))) IN ('disetujui', 'menunggu_pemeriksaan')
      AND jt.tanggal_kunjungan <= CURDATE()
      AND pa.id IS NULL
    $whereSearch
    ORDER BY
        jt.tanggal_kunjungan ASC,
        jt.jam_kunjungan ASC,
        jt.id ASC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Query pemeriksaan awal gagal: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$resultPasien = $stmt->get_result();
$totalData = $resultPasien ? $resultPasien->num_rows : 0;

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];

$ikonPemeriksaan = function_exists('ikonPemeriksaanAwal')
    ? ikonPemeriksaanAwal()
    : 'bi-clipboard2-pulse';

$sqlRiwayat = "
    SELECT
        pa.id,
        pa.janji_temu_id,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        pa.created_at,
        jt.dokter_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        p.NIK,
        u.nama AS nama_pasien,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        ua.nama AS nama_admin
    FROM pemeriksaan_awal pa
    INNER JOIN janji_temu jt
        ON jt.id = pa.janji_temu_id
    INNER JOIN pasien p
        ON p.id = jt.pasien_id
    INNER JOIN users u
        ON u.id = p.user_id
    LEFT JOIN dokter d
        ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s
        ON s.id = d.spesialisasi_id
    LEFT JOIN users ua
        ON ua.id = pa.admin_id
    WHERE {$syaratRiwayatAktif}
    ORDER BY pa.created_at DESC
    LIMIT 5
";
$resultRiwayat = $conn->query($sqlRiwayat);
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">PELAYANAN PASIEN</span>
                <h2>Pemeriksaan Awal</h2>
                <p>Kelola dan catat hasil pemeriksaan awal pasien sebelum menjalani konsultasi dengan dokter.</p>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalMenunggu, 0, ',', '.'); ?></div>
                    <div class="stat-name">Menunggu Pemeriksaan</div>
                </div>
            </div>

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-clipboard-check"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalSelesai, 0, ',', '.'); ?></div>
                    <div class="stat-name">Pemeriksaan Selesai</div>
                </div>
            </div>

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalHariIni, 0, ',', '.'); ?></div>
                    <div class="stat-name">Pemeriksaan Hari Ini</div>
                </div>
            </div>
        </div>

        <div class="content-card mb-4 fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Pasien</h5>
                    <p>Pasien yang belum menjalani pemeriksaan awal.</p>
                </div>

                <span class="data-count">
                    <?= number_format($totalData, 0, ',', '.'); ?> Pasien
                </span>
            </div>

            <form method="GET" class="search-form">
                <div class="search-box">
                    <i class="bi bi-search"></i>
                    <input
                        type="text"
                        name="keyword"
                        value="<?= htmlspecialchars($keyword); ?>"
                        placeholder="Cari nama pasien, NIK, dokter, atau spesialisasi..."
                    >
                    <?php if ($keyword !== ''): ?>
                        <a href="index.php" class="clear-search" title="Hapus pencarian">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-search">
                    <i class="bi bi-search"></i>
                    Cari
                </button>

                <?php if ($keyword !== ''): ?>
                    <a href="index.php" class="btn-outline-custom">
                        Reset
                    </a>
                <?php endif; ?>
            </form>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="55">No</th>
                            <th>No. Antrean</th>
                            <th>Pasien</th>
                            <th>Dokter &amp; Spesialisasi</th>
                            <th>Tanggal Kunjungan</th>
                            <th>Jam</th>
                            <th>Status</th>
                            <th width="130" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($totalData > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = $resultPasien->fetch_assoc()): ?>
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
                                        (int) $row['janji_id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'A-' . str_pad((string) $row['janji_id'], 2, '0', STR_PAD_LEFT);
                                ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-2 d-inline-flex align-items-center gap-1">
                                            <i class="bi <?= htmlspecialchars($ikonPemeriksaan); ?>"></i>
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
                                                <span>NIK: <?= htmlspecialchars($row['NIK']); ?></span>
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
                                        <strong><?= date('d-m-Y', strtotime($row['tanggal_kunjungan'])); ?></strong>
                                    </td>

                                    <td>
                                        <span><?= htmlspecialchars(substr((string) $row['jam_kunjungan'], 0, 5)); ?> WIB</span>
                                    </td>

                                    <td>
                                        <span class="status status-menunggu">
                                            Menunggu
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        <a
                                            href="create.php?id=<?= (int) $row['janji_id']; ?>"
                                            class="btn-primary-custom py-2 px-3"
                                            title="Input Pemeriksaan"
                                        >
                                            <i class="bi bi-clipboard-plus"></i>
                                            Periksa
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-clipboard2-check"></i>
                                        </div>

                                        <h6>
                                            <?= $keyword !== ''
                                                ? 'Pasien Tidak Ditemukan'
                                                : 'Belum Ada Pasien Menunggu'; ?>
                                        </h6>

                                        <p>
                                            <?= $keyword !== ''
                                                ? 'Coba gunakan kata kunci pencarian lainnya.'
                                                : 'Belum ada janji temu yang sudah disetujui untuk hari ini dan membutuhkan pemeriksaan awal.'; ?>
                                        </p>

                                        <?php if ($keyword !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Tampilkan Semua Pasien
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
                <span>Menampilkan <?= number_format($totalData, 0, ',', '.'); ?> pasien menunggu pemeriksaan awal</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Riwayat Pemeriksaan</h5>
                    <p>Lima pemeriksaan awal terakhir yang belum diperiksa dokter.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="55">No</th>
                            <th>No. Antrean</th>
                            <th>Nama Pasien</th>
                            <th>Tekanan Darah</th>
                            <th>Berat Badan</th>
                            <th>Suhu Tubuh</th>
                            <th>Waktu Pemeriksaan</th>
                            <th width="150" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($resultRiwayat && $resultRiwayat->num_rows > 0): ?>
                            <?php $noRiwayat = 1; ?>
                            <?php while ($riwayat = $resultRiwayat->fetch_assoc()): ?>
                                <?php
                                $namaSpRiwayat = $riwayat['nama_spesialisasi'] ?? 'Umum';
                                $spIdRiwayat = !empty($riwayat['spesialisasi_id']) ? (int) $riwayat['spesialisasi_id'] : null;
                                $kodeAntreanRiwayat = function_exists('formatKodeAntrean')
                                    ? formatKodeAntrean(
                                        $conn,
                                        (string) $riwayat['tanggal_kunjungan'],
                                        $spIdRiwayat,
                                        $namaSpRiwayat,
                                        (int) ($riwayat['dokter_id'] ?? 0),
                                        (string) $riwayat['jam_kunjungan'],
                                        (int) $riwayat['janji_temu_id'],
                                        $petaKodeSpesialisasi
                                    )
                                    : 'A-' . str_pad((string) $riwayat['janji_temu_id'], 2, '0', STR_PAD_LEFT);

                                $vitalLabel = $riwayat['tekanan_darah'] . ' mmHg | '
                                    . $riwayat['berat_badan'] . ' kg | '
                                    . $riwayat['suhu_tubuh'] . ' °C';
                                ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $noRiwayat++; ?></span>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-2 d-inline-flex align-items-center gap-1">
                                            <i class="bi <?= htmlspecialchars($ikonPemeriksaan); ?>"></i>
                                            <strong><?= htmlspecialchars($kodeAntreanRiwayat); ?></strong>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($riwayat['nama_pasien']); ?></strong>
                                                <span>NIK: <?= htmlspecialchars($riwayat['NIK']); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td><?= htmlspecialchars($riwayat['tekanan_darah']); ?> mmHg</td>
                                    <td><?= htmlspecialchars($riwayat['berat_badan']); ?> kg</td>
                                    <td><?= htmlspecialchars($riwayat['suhu_tubuh']); ?> &deg;C</td>

                                    <td>
                                        <?= date('d-m-Y H:i', strtotime($riwayat['created_at'])); ?> WIB
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $riwayat['janji_temu_id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Lihat Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $riwayat['id']; ?>"
                                                class="action-btn edit-btn"
                                                title="Edit Pemeriksaan"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <button
                                                type="button"
                                                class="action-btn delete-btn border-0"
                                                title="Hapus"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalHapusPemeriksaan"
                                                data-id="<?= (int) $riwayat['id']; ?>"
                                                data-pasien="<?= htmlspecialchars($riwayat['nama_pasien'], ENT_QUOTES); ?>"
                                                data-vital="<?= htmlspecialchars($vitalLabel, ENT_QUOTES); ?>"
                                            >
                                                <i class="bi bi-trash3"></i>
                                            </button>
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
                                        <h6>Belum Ada Riwayat Pemeriksaan</h6>
                                        <p>Riwayat pemeriksaan awal yang belum diperiksa dokter akan muncul di sini.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan maksimal 5 riwayat pemeriksaan terakhir</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>
        </div>

    </section>

</main>

<?php
if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    $stmt->close();
}
require_once __DIR__ . '/hapus.php';
require_once __DIR__ . '/../../layouts/footer.php';
?>
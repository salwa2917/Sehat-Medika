<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('apoteker');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

unset($_SESSION['tampilkan_loader']);

$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$activeMenu = 'dashboard';

$namaApoteker = trim((string) ($_SESSION['nama'] ?? 'Apoteker'));
$userId = (int) ($_SESSION['user_id'] ?? 0);

// FLASH MESSAGE SWEETALERT (LOGIN SUKSES / AKSI LAIN)
$pesanSuksesLogin = '';
if (!empty($_SESSION['login_sukses'])) {
    $pesanSuksesLogin = (string) $_SESSION['login_sukses'];
    unset($_SESSION['login_sukses']);
}

$swalData = null;
if (!empty($_SESSION['swal']) && is_array($_SESSION['swal'])) {
    $swalData = $_SESSION['swal'];
    unset($_SESSION['swal']);
}

// STATISTIK RESEP OBAT (BERDASARKAN STATUS JANJI TEMU / RESEP)
$totalResep = 0;
$totalMenunggu = 0;
$totalDiproses = 0;
$totalSelesai = 0;

$resStatResep = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_resep,
        SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(jt.status, ro.status, ''))) IN ('menunggu', 'menunggu_obat')
                THEN 1 ELSE 0
            END
        ) AS total_menunggu,
        SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(jt.status, ro.status, ''))) IN ('diproses', 'siap', 'sedang_diperiksa')
                THEN 1 ELSE 0
            END
        ) AS total_diproses,
        SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(jt.status, ro.status, ''))) IN ('menunggu_pembayaran', 'selesai')
                THEN 1 ELSE 0
            END
        ) AS total_selesai
     FROM resep_obat ro
     LEFT JOIN janji_temu jt ON jt.id = ro.janji_temu_id"
);
if ($resStatResep && ($rowStat = mysqli_fetch_assoc($resStatResep))) {
    $totalResep = (int) ($rowStat['total_resep'] ?? 0);
    $totalMenunggu = (int) ($rowStat['total_menunggu'] ?? 0);
    $totalDiproses = (int) ($rowStat['total_diproses'] ?? 0);
    $totalSelesai = (int) ($rowStat['total_selesai'] ?? 0);
}

// STATISTIK DATA OBAT
$totalObat = 0;
$totalStokMenipis = 0;

$cekKolomStok = mysqli_query($conn, "SHOW COLUMNS FROM obat LIKE 'stok'");
$adaKolomStok = ($cekKolomStok && mysqli_num_rows($cekKolomStok) > 0);

if ($adaKolomStok) {
    $resStatObat = mysqli_query(
        $conn,
        "SELECT
            COUNT(*) AS total_obat,
            SUM(CASE WHEN COALESCE(stok, 0) <= 10 THEN 1 ELSE 0 END) AS stok_menipis
         FROM obat"
    );
    if ($resStatObat && ($rowObat = mysqli_fetch_assoc($resStatObat))) {
        $totalObat = (int) ($rowObat['total_obat'] ?? 0);
        $totalStokMenipis = (int) ($rowObat['stok_menipis'] ?? 0);
    }
} else {
    $resStatObat = mysqli_query($conn, "SELECT COUNT(*) AS total_obat FROM obat");
    if ($resStatObat && ($rowObat = mysqli_fetch_assoc($resStatObat))) {
        $totalObat = (int) ($rowObat['total_obat'] ?? 0);
    }
}

// ANTREAN RESEP AKTIF (YANG BELUM SELESAI / BELUM MASUK RIWAYAT SELESAI)
$antreanResep = [];
$sqlAntrean = "
    SELECT
        ro.id,
        ro.janji_temu_id,
        ro.dokter_id,
        COALESCE(NULLIF(TRIM(jt.status), ''), NULLIF(TRIM(ro.status), ''), 'menunggu_obat') AS status_efektif,
        ro.catatan,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        p.id AS pasien_id,
        p.NIK,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        (
            SELECT GROUP_CONCAT(
                CONCAT(
                    COALESCE(dr.nama_obat, '-'),
                    IF(dr.jumlah IS NOT NULL AND dr.jumlah > 0, CONCAT(' x', dr.jumlah), '')
                )
                ORDER BY dr.id ASC SEPARATOR ', '
            )
            FROM detail_resep dr
            WHERE dr.resep_id = ro.id
        ) AS ringkasan_obat,
        (
            SELECT GROUP_CONCAT(DISTINCT ao.nama_obat ORDER BY ao.id ASC SEPARATOR ', ')
            FROM alergi_obat ao
            WHERE ao.pasien_id = p.id
        ) AS daftar_alergi
    FROM resep_obat ro
    LEFT JOIN janji_temu jt ON jt.id = ro.janji_temu_id
    LEFT JOIN pasien p ON p.id = jt.pasien_id
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = COALESCE(ro.dokter_id, jt.dokter_id)
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    WHERE LOWER(TRIM(COALESCE(jt.status, ro.status, 'menunggu_obat'))) NOT IN (
        'menunggu_pembayaran',
        'selesai',
        'batal',
        'dibatalkan',
        'ditolak'
    )
    ORDER BY (
        LOWER(TRIM(COALESCE(jt.status, ro.status, 'menunggu_obat'))) IN ('menunggu', 'menunggu_obat')
    ) DESC, ro.id DESC
    LIMIT 6
";

$resAntrean = mysqli_query($conn, $sqlAntrean);
if ($resAntrean) {
    while ($rowAntrean = mysqli_fetch_assoc($resAntrean)) {
        $antreanResep[] = $rowAntrean;
    }
}

// DAFTAR STOK OBAT MENIPIS
$daftarStokMenipis = [];
if ($adaKolomStok) {
    $resTipis = mysqli_query(
        $conn,
        "SELECT id, nama_obat, stok
         FROM obat
         WHERE COALESCE(stok, 0) <= 10
         ORDER BY stok ASC, nama_obat ASC
         LIMIT 5"
    );
    if ($resTipis) {
        while ($rowTipis = mysqli_fetch_assoc($resTipis)) {
            $daftarStokMenipis[] = $rowTipis;
        }
    }
}

$labelStatusMap = [
    'menunggu'             => 'Menunggu',
    'menunggu_obat'        => 'Menunggu Obat',
    'diproses'             => 'Diproses',
    'siap'                 => 'Siap Diambil',
    'menunggu_pembayaran'  => 'Menunggu Pembayaran',
    'selesai'              => 'Selesai',
    'batal'                => 'Dibatalkan',
    'dibatalkan'           => 'Dibatalkan',
];

$warnaStatusMap = [
    'selesai'              => 'status-badge success',
    'siap'                 => 'status-badge success',
    'menunggu'             => 'status-badge warning',
    'menunggu_obat'        => 'status-badge warning',
    'diproses'             => 'status-badge warning',
    'menunggu_pembayaran'  => 'status-badge warning',
    'batal'                => 'status-badge danger',
    'dibatalkan'           => 'status-badge danger',
];

$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];

// NOTIFIKASI BELUM DIBACA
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

<?php require_once __DIR__ . '/../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <!-- WELCOME CARD -->
        <section class="welcome-card fade-up">
            <div class="welcome-content">
                <span class="welcome-label">
                    APOTEKER
                </span>
                <h3>
                    Halo, <?= htmlspecialchars($namaApoteker, ENT_QUOTES, 'UTF-8'); ?>!
                </h3>
                <p>
                    Selamat datang di dashboard Sehat Medika.
                    Pantau antrean resep obat pasien dan ketersediaan
                    stok obat dengan lebih mudah.
                </p>
            </div>

            <div class="welcome-icon">
                <i class="bi bi-capsule-pill"></i>
            </div>
        </section>

        <!-- SECTION HEADING & AKSI CEPAT -->
        <div class="section-heading d-flex flex-wrap align-items-center justify-content-between gap-2 fade-up">
            <div>
                <h5>Ringkasan Farmasi</h5>
                <p>Informasi singkat antrean resep dan ketersediaan stok obat</p>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/apoteker/resep/index.php" class="btn-primary-custom">
                    <i class="bi bi-prescription2"></i>
                    Resep Pasien
                </a>

                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/apoteker/obat/index.php" class="btn-outline-custom">
                    <i class="bi bi-capsule"></i>
                    Data Obat
                </a>
            </div>
        </div>

        <!-- RINGKASAN STATISTIK -->
        <div class="row g-3 g-lg-4 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                        <span class="stat-label">Antrean</span>
                    </div>
                    <div class="stat-number" data-target="<?= $totalMenunggu; ?>">0</div>
                    <div class="stat-name">Resep Menunggu</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check2-circle"></i>
                        </div>
                        <span class="stat-label">Tuntas</span>
                    </div>
                    <div class="stat-number" data-target="<?= $totalSelesai; ?>">0</div>
                    <div class="stat-name">Resep Selesai</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-capsule"></i>
                        </div>
                        <span class="stat-label">Katalog</span>
                    </div>
                    <div class="stat-number" data-target="<?= $totalObat; ?>">0</div>
                    <div class="stat-name">Total Jenis Obat</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-exclamation-diamond"></i>
                        </div>
                        <span class="stat-label">Peringatan</span>
                    </div>
                    <div class="stat-number" data-target="<?= $totalStokMenipis; ?>">0</div>
                    <div class="stat-name">Stok Obat Menipis</div>
                </div>
            </div>
        </div>

        <div class="row g-3 g-lg-4 mb-4">

            <!-- ANTREAN RESEP TERBARU -->
            <div class="col-lg-8 fade-up">
                <div class="content-card h-100">
                    <div class="card-heading">
                        <div>
                            <h5>Antrean Resep Pasien</h5>
                            <span>Resep terbaru dan yang menunggu penyiapan obat</span>
                        </div>

                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/apoteker/resep/index.php" class="btn-view">
                            Lihat Semua
                            <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>

                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>No. Antrean</th>
                                    <th>Pasien &amp; Dokter</th>
                                    <th>Obat</th>
                                    <th>Status</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($antreanResep)): ?>
                                    <?php foreach ($antreanResep as $rsp): ?>
                                        <?php
                                        $statusDb = strtolower(trim((string) ($rsp['status_efektif'] ?? 'menunggu_obat')));
                                        $teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
                                        $kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge warning';

                                        $namaSp = $rsp['nama_spesialisasi'] ?? 'Umum';
                                        $spId = !empty($rsp['spesialisasi_id']) ? (int) $rsp['spesialisasi_id'] : null;
                                        $ikonSp = function_exists('ikonSpesialisasi')
                                            ? ikonSpesialisasi($namaSp)
                                            : 'bi-hospital';
                                        $kodeAntrean = (!empty($rsp['janji_temu_id']) && function_exists('formatKodeAntrean'))
                                            ? formatKodeAntrean(
                                                $conn,
                                                (string) ($rsp['tanggal_kunjungan'] ?? ''),
                                                $spId,
                                                $namaSp,
                                                (int) ($rsp['dokter_id'] ?? 0),
                                                (string) ($rsp['jam_kunjungan'] ?? ''),
                                                (int) $rsp['janji_temu_id'],
                                                $petaKodeSpesialisasi
                                            )
                                            : 'R-' . str_pad((string) $rsp['id'], 2, '0', STR_PAD_LEFT);

                                        $obatRingkas = trim((string) ($rsp['ringkasan_obat'] ?? ''));
                                        $alergiPasien = trim((string) ($rsp['daftar_alergi'] ?? ''));
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="status-badge info">
                                                    <i class="bi <?= htmlspecialchars($ikonSp, ENT_QUOTES, 'UTF-8'); ?>"></i>
                                                    <?= htmlspecialchars($kodeAntrean, ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="patient-name">
                                                    <?= htmlspecialchars($rsp['nama_pasien'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                                <span class="doctor-name">
                                                    Dr. <?= htmlspecialchars($rsp['nama_dokter'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div><?= htmlspecialchars($obatRingkas !== '' ? $obatRingkas : '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                                <?php if ($alergiPasien !== ''): ?>
                                                    <div class="text-danger small mt-1">
                                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                                        Alergi: <?= htmlspecialchars($alergiPasien, ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="<?= htmlspecialchars($kelasBadge, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?= htmlspecialchars($teksStatus, ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <a
                                                        href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/apoteker/resep/show.php?id=<?= (int) $rsp['id']; ?>"
                                                        class="action-btn detail-btn"
                                                        title="Detail Resep"
                                                    >
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                    <a
                                                        href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/apoteker/resep/edit.php?id=<?= (int) $rsp['id']; ?>"
                                                        class="action-btn edit-btn"
                                                        title="Proses Resep"
                                                    >
                                                        <i class="bi bi-pencil-square"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="empty-data">
                                            <div class="empty-state">
                                                <div class="empty-icon">
                                                    <i class="bi bi-prescription2"></i>
                                                </div>
                                                <h6>Belum ada antrean resep</h6>
                                                <p>Resep obat yang perlu diproses akan muncul di sini.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- STOK OBAT MENIPIS -->
            <div class="col-lg-4 fade-up">
                <div class="content-card h-100">
                    <div class="card-heading">
                        <div>
                            <h5>Stok Obat Perlu Perhatian</h5>
                            <span>Obat dengan stok rendah (&le; 10)</span>
                        </div>

                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/apoteker/obat/index.php" class="btn-view">
                            Data Obat
                        </a>
                    </div>

                    <?php if (!empty($daftarStokMenipis)): ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($daftarStokMenipis as $ob): ?>
                                <?php $stokNilai = (int) ($ob['stok'] ?? 0); ?>
                                <div class="detail-item d-flex align-items-center justify-content-between gap-2">
                                    <div>
                                        <strong><?= htmlspecialchars($ob['nama_obat'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <label class="mb-0 mt-1">ID Obat: #<?= (int) $ob['id']; ?></label>
                                    </div>
                                    <span class="status-badge <?= $stokNilai <= 0 ? 'danger' : 'warning'; ?>">
                                        Stok: <?= $stokNilai; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-icon">
                                <i class="bi bi-capsule"></i>
                            </div>
                            <h6>Stok Obat Aman</h6>
                            <p>
                                <?= $adaKolomStok
                                    ? 'Tidak ada obat yang stoknya menipis saat ini.'
                                    : 'Kelola daftar obat pada menu Data Obat.'; ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- FOOTER DASHBOARD -->
        <div class="dashboard-footer">
            &copy; <?= date('Y'); ?> Sehat Medika. All Rights Reserved.
        </div>

    </section>

</main>

<div
    id="dashboardFlash"
    data-login-sukses="<?= htmlspecialchars($pesanSuksesLogin, ENT_QUOTES, 'UTF-8'); ?>"
    data-swal='<?= htmlspecialchars(json_encode($swalData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
></div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
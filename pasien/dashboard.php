<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

wajibRole('pasien');

$conn    = $GLOBALS['conn'] ?? null;
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$userId  = (int) ($_SESSION['user_id'] ?? 0);

$loginSukses = (string) ($_SESSION['login_sukses'] ?? '');
$flashError  = (string) ($_SESSION['flash_error'] ?? '');
unset($_SESSION['login_sukses'], $_SESSION['flash_error']);

$pageTitle  = 'Dashboard Pasien';
$breadcrumb = 'Ringkasan jadwal kunjungan dan status pelayanan Anda.';
$activeMenu = 'dashboard';
$extraJs    = $baseUrl . '/assets/js/lihat-semua.js';

$namaPasien     = (string) ($_SESSION['nama'] ?? 'Pasien');
$pasienId       = 0;
$totalJanji     = 0;
$totalAktif     = 0;
$totalSelesai   = 0;
$jadwalTerdekat = null;
$daftarJanji    = [];

function ambilKolomTabel(mysqli $conn, string $tabel): array
{
    $kolom = [];
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$tabel}`");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            if (!empty($row['Field'])) {
                $kolom[] = $row['Field'];
            }
        }
    }
    return $kolom;
}

if ($conn instanceof mysqli && $userId > 0) {
    $stmtUser = mysqli_prepare($conn, "SELECT nama FROM users WHERE id = ? LIMIT 1");
    if ($stmtUser) {
        mysqli_stmt_bind_param($stmtUser, "i", $userId);
        mysqli_stmt_execute($stmtUser);
        $resUser = mysqli_stmt_get_result($stmtUser);
        if ($resUser && ($rowUser = mysqli_fetch_assoc($resUser))) {
            if (!empty($rowUser['nama'])) {
                $namaPasien = (string) $rowUser['nama'];
            }
        }
        mysqli_stmt_close($stmtUser);
    }

    $kolomPasien = ambilKolomTabel($conn, 'pasien');
    if (in_array('user_id', $kolomPasien, true)) {
        $pkPasien = in_array('id', $kolomPasien, true) ? 'id' : (in_array('pasien_id', $kolomPasien, true) ? 'pasien_id' : '');
        $calonNama = array_intersect(['nama_lengkap', 'nama_pasien', 'nama'], $kolomPasien);

        $selectBagian = [];
        if ($pkPasien !== '') {
            $selectBagian[] = "`{$pkPasien}` AS pasien_id";
        }
        foreach ($calonNama as $cn) {
            $selectBagian[] = "`{$cn}`";
        }

        if (!empty($selectBagian)) {
            $sqlPasien = "SELECT " . implode(', ', $selectBagian) . " FROM pasien WHERE user_id = ? LIMIT 1";
            $stmtPasien = mysqli_prepare($conn, $sqlPasien);
            if ($stmtPasien) {
                mysqli_stmt_bind_param($stmtPasien, "i", $userId);
                mysqli_stmt_execute($stmtPasien);
                $resPasien = mysqli_stmt_get_result($stmtPasien);
                if ($resPasien && ($rowPasien = mysqli_fetch_assoc($resPasien))) {
                    $pasienId = (int) ($rowPasien['pasien_id'] ?? 0);
                    foreach ($calonNama as $cn) {
                        if (!empty($rowPasien[$cn])) {
                            $namaPasien = (string) $rowPasien[$cn];
                            break;
                        }
                    }
                }
                mysqli_stmt_close($stmtPasien);
            }
        }
    }

    if ($pasienId > 0) {
        $stmtStats = mysqli_prepare(
            $conn,
            "SELECT
                COUNT(*) AS total_janji,
                SUM(CASE WHEN status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa', 'menunggu_obat', 'menunggu_pembayaran') THEN 1 ELSE 0 END) AS total_aktif,
                SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
             FROM janji_temu
             WHERE pasien_id = ?"
        );
        if ($stmtStats) {
            mysqli_stmt_bind_param($stmtStats, "i", $pasienId);
            mysqli_stmt_execute($stmtStats);
            $resStats = mysqli_stmt_get_result($stmtStats);
            if ($resStats && ($rowStats = mysqli_fetch_assoc($resStats))) {
                $totalJanji   = (int) ($rowStats['total_janji'] ?? 0);
                $totalAktif   = (int) ($rowStats['total_aktif'] ?? 0);
                $totalSelesai = (int) ($rowStats['total_selesai'] ?? 0);
            }
            mysqli_stmt_close($stmtStats);
        }

        $kolomDokter = ambilKolomTabel($conn, 'dokter');
        $adaUserIdDokter = in_array('user_id', $kolomDokter, true);
        $calonDokter = array_intersect(['nama_dokter', 'nama'], $kolomDokter);

        $joinDokter = "LEFT JOIN dokter d ON jt.dokter_id = d.id\n             ";
        if ($adaUserIdDokter) {
            $joinDokter .= "LEFT JOIN users u ON d.user_id = u.id\n             ";
            $exprDokter = !empty($calonDokter)
                ? "COALESCE(" . implode(', ', array_map(fn($c) => "d.`{$c}`", $calonDokter)) . ", u.nama, 'Dokter')"
                : "COALESCE(u.nama, 'Dokter')";
        } else {
            $exprDokter = !empty($calonDokter)
                ? "COALESCE(" . implode(', ', array_map(fn($c) => "d.`{$c}`", $calonDokter)) . ", 'Dokter')"
                : "'Dokter'";
        }

        if (in_array('spesialisasi', $kolomDokter, true)) {
            $exprSpesial = "COALESCE(d.spesialisasi, '-')";
        } elseif (in_array('spesialisasi_id', $kolomDokter, true)) {
            $cekTabelSpes = mysqli_query($conn, "SHOW TABLES LIKE 'spesialisasi'");
            if ($cekTabelSpes && mysqli_num_rows($cekTabelSpes) > 0) {
                $joinDokter .= "LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id\n             ";
                $exprSpesial = "COALESCE(s.nama_spesialisasi, '-')";
            } else {
                $exprSpesial = "'-'";
            }
        } else {
            $exprSpesial = "'-'";
        }

        $stmtNext = mysqli_prepare(
            $conn,
            "SELECT
                jt.id,
                jt.tanggal_kunjungan,
                jt.jam_kunjungan,
                jt.status,
                jt.keluhan,
                {$exprDokter} AS nama_dokter,
                {$exprSpesial} AS spesialisasi
             FROM janji_temu jt
             {$joinDokter}WHERE jt.pasien_id = ?
               AND jt.status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa')
             ORDER BY jt.tanggal_kunjungan ASC, jt.jam_kunjungan ASC
             LIMIT 1"
        );
        if ($stmtNext) {
            mysqli_stmt_bind_param($stmtNext, "i", $pasienId);
            mysqli_stmt_execute($stmtNext);
            $resNext = mysqli_stmt_get_result($stmtNext);
            if ($resNext && ($rowNext = mysqli_fetch_assoc($resNext))) {
                $jadwalTerdekat = $rowNext;
            }
            mysqli_stmt_close($stmtNext);
        }

        // Hanya tampilkan janji temu aktif (mengecualikan 'selesai', 'ditolak', 'dibatalkan')
        $stmtList = mysqli_prepare(
            $conn,
            "SELECT
                jt.id,
                jt.tanggal_kunjungan,
                jt.jam_kunjungan,
                jt.status,
                {$exprDokter} AS nama_dokter,
                {$exprSpesial} AS spesialisasi
             FROM janji_temu jt
             {$joinDokter}WHERE jt.pasien_id = ?
               AND jt.status IN ('menunggu', 'disetujui', 'menunggu_pemeriksaan', 'sedang_diperiksa', 'menunggu_obat', 'menunggu_pembayaran')
             ORDER BY jt.tanggal_kunjungan DESC, jt.jam_kunjungan DESC
             LIMIT 15"
        );
        if ($stmtList) {
            mysqli_stmt_bind_param($stmtList, "i", $pasienId);
            mysqli_stmt_execute($stmtList);
            $resList = mysqli_stmt_get_result($stmtList);
            if ($resList) {
                while ($rowItem = mysqli_fetch_assoc($resList)) {
                    $daftarJanji[] = $rowItem;
                }
            }
            mysqli_stmt_close($stmtList);
        }
    }
}

$petaBadgeStatus = [
    'menunggu'             => ['label' => 'Menunggu', 'class' => 'status-menunggu'],
    'disetujui'            => ['label' => 'Disetujui', 'class' => 'status-disetujui'],
    'menunggu_pemeriksaan' => ['label' => 'Menunggu Pemeriksaan', 'class' => 'status-menunggu'],
    'sedang_diperiksa'     => ['label' => 'Sedang Diperiksa', 'class' => 'status-disetujui'],
    'menunggu_obat'        => ['label' => 'Menunggu Obat', 'class' => 'status-disetujui'],
    'menunggu_pembayaran'  => ['label' => 'Menunggu Pembayaran', 'class' => 'status-menunggu'],
    'selesai'              => ['label' => 'Selesai', 'class' => 'status-selesai'],
    'ditolak'              => ['label' => 'Ditolak', 'class' => 'status-ditolak'],
    'dibatalkan'           => ['label' => 'Dibatalkan', 'class' => 'status-dibatalkan'],
];

$batasAwal = 5;
$totalDaftarJanji = count($daftarJanji);

require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../layouts/sidebar.php';
?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <!-- WELCOME CARD -->
        <section class="welcome-card fade-up">
            <div class="welcome-content">
                <span class="welcome-label">
                    PASIEN
                </span>
                <h3>
                    Halo, <?= htmlspecialchars($namaPasien, ENT_QUOTES, 'UTF-8'); ?>!
                </h3>
                <p>
                    Kelola janji temu dokter, cek jadwal praktik, dan pantau status kunjungan Anda di Sehat Medika.
                </p>
            </div>
            <div class="welcome-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </div>
        </section>

        <!-- STATISTIK PASIEN -->
        <h5 class="section-title">Ringkasan Layanan Anda</h5>

        <div class="row g-3 g-lg-4 mb-4">
            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-event-fill"></i>
                        </div>
                        <span class="stat-label">Janji</span>
                    </div>
                    <div class="stat-number" data-target="<?= (int) $totalJanji; ?>">0</div>
                    <div class="stat-name">Total Janji Temu</div>
                </div>
            </div>

            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                        <span class="stat-label">Aktif</span>
                    </div>
                    <div class="stat-number" data-target="<?= (int) $totalAktif; ?>">0</div>
                    <div class="stat-name">Kunjungan Berjalan</div>
                </div>
            </div>

            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card h-100">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                        <span class="stat-label">Tuntas</span>
                    </div>
                    <div class="stat-number" data-target="<?= (int) $totalSelesai; ?>">0</div>
                    <div class="stat-name">Kunjungan Selesai</div>
                </div>
            </div>
        </div>

        <!-- JADWAL TERDEKAT & AKSI CEPAT -->
        <div class="row g-3 g-lg-4 mb-4">
            <div class="col-lg-8 fade-up">
                <div class="content-card h-100">
                    <div class="card-heading">
                        <div>
                            <h5>Jadwal Kunjungan Terdekat</h5>
                            <span>Informasi kunjungan aktif Anda berikutnya</span>
                        </div>
                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/booking/create.php" class="btn-view">
                            Booking Dokter
                            <i class="bi bi-plus-circle ms-1"></i>
                        </a>
                    </div>

                    <?php if ($jadwalTerdekat): ?>
                        <?php
                        $stNext = strtolower(trim((string) ($jadwalTerdekat['status'] ?? '')));
                        $badgeNext = $petaBadgeStatus[$stNext] ?? [
                            'label' => ucwords(str_replace('_', ' ', $stNext)),
                            'class' => 'status-disetujui',
                        ];
                        ?>
                        <div class="detail-item">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <strong><?= htmlspecialchars($jadwalTerdekat['nama_dokter'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <label class="mb-0 mt-1">
                                        Spesialisasi: <?= htmlspecialchars($jadwalTerdekat['spesialisasi'], ENT_QUOTES, 'UTF-8'); ?>
                                    </label>
                                </div>
                                <span class="status <?= htmlspecialchars($badgeNext['class'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?= htmlspecialchars($badgeNext['label'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-3 small text-muted mt-2">
                                <span>
                                    <i class="bi bi-calendar3 me-1"></i>
                                    <?= htmlspecialchars(date('d M Y', strtotime($jadwalTerdekat['tanggal_kunjungan'])), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span>
                                    <i class="bi bi-clock me-1"></i>
                                    <?= htmlspecialchars(substr((string) $jadwalTerdekat['jam_kunjungan'], 0, 5), ENT_QUOTES, 'UTF-8'); ?> WIB
                                </span>
                            </div>

                            <?php if (!empty($jadwalTerdekat['keluhan'])): ?>
                                <p class="small text-muted mb-0 mt-2">
                                    <strong>Keluhan:</strong> <?= htmlspecialchars($jadwalTerdekat['keluhan'], ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-data">
                            <i class="bi bi-calendar-x fs-3 d-block mb-2"></i>
                            <p class="mb-3">Belum ada jadwal kunjungan aktif saat ini.</p>
                            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/booking/create.php" class="btn-view">
                                <i class="bi bi-plus-circle me-1"></i>
                                Buat Janji Temu Baru
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-4 fade-up">
                <div class="content-card h-100">
                    <div class="card-heading">
                        <div>
                            <h5>Akses Cepat</h5>
                            <span>Pintasan menu utama pasien</span>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/booking/create.php" class="btn-outline-custom justify-content-between">
                            <span><i class="bi bi-calendar-plus me-2"></i>Booking Dokter</span>
                            <i class="bi bi-chevron-right"></i>
                        </a>

                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/jadwal-dokter.php" class="btn-outline-custom justify-content-between">
                            <span><i class="bi bi-calendar-week me-2"></i>Jadwal Dokter</span>
                            <i class="bi bi-chevron-right"></i>
                        </a>

                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/booking/index.php" class="btn-outline-custom justify-content-between">
                            <span><i class="bi bi-calendar-check me-2"></i>Daftar Booking Aktif</span>
                            <i class="bi bi-chevron-right"></i>
                        </a>

                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8'); ?>/pasien/riwayat-pemeriksaan.php" class="btn-outline-custom justify-content-between">
                            <span><i class="bi bi-clipboard2-pulse me-2"></i>Riwayat Pemeriksaan</span>
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- JANJI TEMU TERBARU -->
        <div class="content-card mb-4 fade-up">
            <div class="card-heading">
                <div>
                    <h5>Janji Temu Terbaru</h5>
                    <span id="subJanjiTerbaru" data-total="<?= $totalDaftarJanji; ?>">
                        <?php if ($totalDaftarJanji > $batasAwal): ?>
                            Menampilkan <?= $batasAwal; ?> dari <?= $totalDaftarJanji; ?> janji temu aktif
                        <?php else: ?>
                            Kunjungan aktif Anda
                        <?php endif; ?>
                    </span>
                </div>

                <?php if ($totalDaftarJanji > $batasAwal): ?>
                    <a
                        href="#"
                        id="btnLihatSemuaJanji"
                        class="btn-view"
                        data-toggle-rows="1"
                        data-target-rows=".janji-extra-row"
                        data-subjudul-id="subJanjiTerbaru"
                        data-limit-awal="<?= $batasAwal; ?>"
                        data-total="<?= $totalDaftarJanji; ?>"
                        data-expanded="0"
                        data-teks-semua="Menampilkan semua ({total}) janji temu aktif"
                        data-teks-ringkas="Menampilkan <?= $batasAwal; ?> dari {total} janji temu aktif"
                    >
                        Lihat Semua
                        <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Dokter</th>
                            <th>Spesialisasi</th>
                            <th>Tanggal</th>
                            <th>Jam</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($daftarJanji)): ?>
                            <?php foreach ($daftarJanji as $index => $item): ?>
                                <?php
                                $isExtra = $index >= $batasAwal;
                                $st = strtolower(trim((string) ($item['status'] ?? '')));
                                $badge = $petaBadgeStatus[$st] ?? [
                                    'label' => ucwords(str_replace('_', ' ', $st)),
                                    'class' => 'status-menunggu',
                                ];
                                ?>
                                <tr class="<?= $isExtra ? 'd-none janji-extra-row' : ''; ?>">
                                    <td>
                                        <span class="patient-name"><?= htmlspecialchars($item['nama_dokter'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td>
                                        <span class="doctor-name"><?= htmlspecialchars($item['spesialisasi'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td><?= htmlspecialchars(date('d M Y', strtotime($item['tanggal_kunjungan'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?= htmlspecialchars(substr((string) $item['jam_kunjungan'], 0, 5), ENT_QUOTES, 'UTF-8'); ?> WIB</td>
                                    <td>
                                        <span class="status <?= htmlspecialchars($badge['class'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($badge['label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="empty-data">
                                    <i class="bi bi-calendar-x fs-3 d-block mb-2"></i>
                                    Belum ada janji temu aktif.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- FOOTER -->
        <div class="dashboard-footer">
            &copy; <?= date('Y'); ?> Sehat Medika. All Rights Reserved.
        </div>

    </section>

</main>

<div
    id="dashboardFlash"
    data-login-sukses="<?= htmlspecialchars($loginSukses, ENT_QUOTES, 'UTF-8'); ?>"
    data-flash-error="<?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8'); ?>"
></div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('pasien');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_booking_pasien'])) {
    $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
}

$activeMenu = 'booking';
$userId = (int) ($_SESSION['user_id'] ?? 0);

// AMBIL PROFIL PASIEN LOGIN
$pasien = null;
$stmtPasien = mysqli_prepare(
    $conn,
    "SELECT p.id, p.no_hp, u.nama, u.email
     FROM pasien p
     INNER JOIN users u ON p.user_id = u.id
     WHERE p.user_id = ?
     LIMIT 1"
);
if ($stmtPasien) {
    mysqli_stmt_bind_param($stmtPasien, "i", $userId);
    mysqli_stmt_execute($stmtPasien);
    $pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
    mysqli_stmt_close($stmtPasien);
}
$pasienId = (int) ($pasien['id'] ?? 0);

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$bookingId || $bookingId < 1 || $pasienId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID booking tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$sql = "
    SELECT
        j.id,
        j.pasien_id,
        j.dokter_id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.keluhan,
        j.status,
        j.catatan_admin,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        p.no_hp,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        jd.hari,
        jd.jam_mulai,
        jd.jam_selesai
    FROM janji_temu j
    INNER JOIN pasien p ON j.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    LEFT JOIN jadwal_dokter jd ON j.jadwal_id = jd.id
    WHERE j.id = ? AND j.pasien_id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ii", $bookingId, $pasienId);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data booking tidak ditemukan atau bukan milik Anda.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$status = (string) ($data['status'] ?? 'menunggu');
$statusLabelMap = [
    'menunggu'             => 'Menunggu',
    'disetujui'            => 'Disetujui',
    'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
    'sedang_diperiksa'     => 'Sedang Diperiksa',
    'menunggu_obat'        => 'Menunggu Obat',
    'menunggu_pembayaran'  => 'Menunggu Pembayaran',
    'selesai'              => 'Selesai',
    'ditolak'              => 'Ditolak',
    'dibatalkan'           => 'Dibatalkan',
];
$statusClassMap = [
    'menunggu'             => 'status-menunggu',
    'disetujui'            => 'status-disetujui',
    'menunggu_pemeriksaan' => 'status-menunggu',
    'sedang_diperiksa'     => 'status-disetujui',
    'menunggu_obat'        => 'status-disetujui',
    'menunggu_pembayaran'  => 'status-menunggu',
    'selesai'              => 'status-selesai',
    'ditolak'              => 'status-ditolak',
    'dibatalkan'           => 'status-dibatalkan',
];

$statusLabel = $statusLabelMap[$status] ?? ucwords(str_replace('_', ' ', $status));
$statusClass = $statusClassMap[$status] ?? 'status-menunggu';

$namaSp = $data['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($data['spesialisasi_id']) ? (int) $data['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi') ? ikonSpesialisasi($namaSp) : 'bi-hospital';
$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi') ? bangunPetaKodeSpesialisasi($conn) : [];
$kodeAntrean = function_exists('formatKodeAntrean')
    ? formatKodeAntrean(
        $conn,
        (string) $data['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) $data['dokter_id'],
        (string) $data['jam_kunjungan'],
        (int) $data['id'],
        $petaKodeSpesialisasi
    )
    : 'A-' . str_pad((string) $data['id'], 2, '0', STR_PAD_LEFT);

$tanggalFormatted = !empty($data['tanggal_kunjungan'])
    ? date('d-m-Y', strtotime((string) $data['tanggal_kunjungan']))
    : '-';

$jamFormatted = !empty($data['jam_kunjungan'])
    ? date('H:i', strtotime((string) $data['jam_kunjungan'])) . ' WIB'
    : '-';

$hariPraktik = !empty($data['hari']) ? (string) $data['hari'] : '-';

$jamPraktik = (!empty($data['jam_mulai']) && !empty($data['jam_selesai']))
    ? substr((string) $data['jam_mulai'], 0, 5) . ' - ' . substr((string) $data['jam_selesai'], 0, 5) . ' WIB'
    : '-';

?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <a href="index.php" class="btn-outline-custom d-inline-flex mb-2">
                    <i class="bi bi-arrow-left"></i>
                    Kembali
                </a>
                <span class="heading-label d-block">DETAIL BOOKING DOKTER</span>
                <h2>Booking #<?= (int) $data['id']; ?></h2>
                <p>Rincian jadwal kunjungan, nomor antrean, dan keluhan pasien.</p>
            </div>

        </div>

        <div class="content-card fade-up">
            <div class="content-card-header mb-4">
                <div>
                    <h5>Informasi Booking</h5>
                    <p>Data tercatat sesuai pengajuan janji temu Anda.</p>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Nomor Antrean</label>
                        <strong>
                            <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                            <?= htmlspecialchars($kodeAntrean); ?>
                        </strong>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Status Kunjungan</label>
                        <div>
                            <span class="status <?= htmlspecialchars($statusClass); ?>">
                                <?= htmlspecialchars($statusLabel); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Dokter</label>
                        <strong><?= htmlspecialchars($data['nama_dokter']); ?></strong>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Spesialisasi</label>
                        <strong><?= htmlspecialchars($namaSp); ?></strong>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Hari Praktik</label>
                        <strong><?= htmlspecialchars($hariPraktik); ?></strong>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Jam Praktik Dokter</label>
                        <strong><?= htmlspecialchars($jamPraktik); ?></strong>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Tanggal Kunjungan</label>
                        <strong><?= htmlspecialchars($tanggalFormatted); ?></strong>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="detail-item">
                        <label>Jam Kunjungan</label>
                        <strong><?= htmlspecialchars($jamFormatted); ?></strong>
                    </div>
                </div>

                <div class="col-12">
                    <div class="detail-item">
                        <label>Keluhan Awal</label>
                        <strong><?= nl2br(htmlspecialchars($data['keluhan'] ?: '-')); ?></strong>
                    </div>
                </div>

                <?php if (!empty($data['catatan_admin'])): ?>
                    <div class="col-12">
                        <div class="detail-item">
                            <label>Catatan Admin</label>
                            <strong><?= nl2br(htmlspecialchars($data['catatan_admin'])); ?></strong>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
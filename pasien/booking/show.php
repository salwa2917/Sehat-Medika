<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('pasien');

$conn = $GLOBALS['conn'];

if (empty($_SESSION['csrf_booking_pasien'])) {
    $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
}

$pageTitle  = 'Detail Booking';
$breadcrumb = 'Rincian jadwal kunjungan, nomor antrean, keluhan, dan hasil pemeriksaan.';
$userId     = (int) ($_SESSION['user_id'] ?? 0);
$namaPasien = (string) ($_SESSION['nama'] ?? 'Pasien');

// AMBIL ID PASIEN LOGIN
$pasienId   = 0;
$stmtPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE user_id = ? LIMIT 1");
if ($stmtPasien) {
    mysqli_stmt_bind_param($stmtPasien, "i", $userId);
    mysqli_stmt_execute($stmtPasien);
    $pasien   = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
    $pasienId = (int) ($pasien['id'] ?? 0);
    mysqli_stmt_close($stmtPasien);
}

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
        j.dokter_id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.keluhan,
        j.status,
        j.catatan_admin,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        jd.hari,
        jd.jam_mulai,
        jd.jam_selesai,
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
        pb.jumlah AS jumlah_bayar,
        pb.biaya_pemeriksaan,
        pb.biaya_obat,
        pb.metode_pembayaran,
        pb.status AS status_pembayaran,
        pb.tanggal_pembayaran
    FROM janji_temu j
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    LEFT JOIN jadwal_dokter jd ON j.jadwal_id = jd.id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = j.id
    LEFT JOIN pembayaran pb ON pb.janji_temu_id = j.id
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

$statusRiwayatList = [
    'menunggu_obat',
    'menunggu_pembayaran',
    'selesai',
    'ditolak',
    'dibatalkan',
    'tidak_hadir',
];
$isRiwayat  = in_array($status, $statusRiwayatList, true);
$activeMenu = $isRiwayat ? 'riwayat-pemeriksaan' : 'booking';
$backUrl    = $isRiwayat ? '../riwayat-pemeriksaan.php' : 'index.php';
$bisaUbah   = in_array($status, ['menunggu', 'disetujui'], true);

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
    'tidak_hadir'          => 'Tidak Hadir',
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
    'tidak_hadir'          => 'status-ditolak',
];

$statusLabel = $statusLabelMap[$status] ?? ucwords(str_replace('_', ' ', $status));
$statusClass = $statusClassMap[$status] ?? 'status-menunggu';

$namaSp = $data['nama_spesialisasi'] ?? 'Umum';
$spId   = !empty($data['spesialisasi_id']) ? (int) $data['spesialisasi_id'] : null;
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

$tensi     = trim((string) ($data['tekanan_darah'] ?? ''));
$bb        = trim((string) ($data['berat_badan'] ?? ''));
$suhu      = trim((string) ($data['suhu_tubuh'] ?? ''));
$catatanPr = trim((string) ($data['catatan_pemeriksaan'] ?? ''));
$daftarObat = trim((string) ($data['daftar_obat'] ?? ''));
$adaPemeriksaan = ($tensi !== '' || ($bb !== '' && (float) $bb > 0) || ($suhu !== '' && (float) $suhu > 0) || $catatanPr !== '' || $daftarObat !== '');

$jumlahBayar   = (float) ($data['jumlah_bayar'] ?? 0);
$biayaPeriksa  = (float) ($data['biaya_pemeriksaan'] ?? 0);
$biayaObat     = (float) ($data['biaya_obat'] ?? 0);
$metodeBayar   = trim((string) ($data['metode_pembayaran'] ?? ''));
$statusBayar   = trim((string) ($data['status_pembayaran'] ?? ''));
$tglBayar      = !empty($data['tanggal_pembayaran']) ? date('d-m-Y H:i', strtotime((string) $data['tanggal_pembayaran'])) . ' WIB' : '-';
$adaPembayaran = ($jumlahBayar > 0 || $biayaPeriksa > 0 || $biayaObat > 0 || $statusBayar !== '');

$infoBooking   = $namaPasien . ' - ' . $data['nama_dokter'];
$jadwalBooking = $tanggalFormatted . ' (' . $jamFormatted . ')';
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <a href="<?= htmlspecialchars($backUrl); ?>" class="btn-outline-custom d-inline-flex mb-2">
                    <i class="bi bi-arrow-left"></i>
                    Kembali
                </a>
                <span class="heading-label d-block"><?= $isRiwayat ? 'DETAIL RIWAYAT KUNJUNGAN' : 'DETAIL BOOKING DOKTER'; ?></span>
                <h2>Kunjungan #<?= (int) $data['id']; ?></h2>
                <p>Rincian jadwal kunjungan, nomor antrean, keluhan, dan informasi pemeriksaan Anda.</p>
            </div>

            <?php if ($bisaUbah): ?>
                <div class="d-flex gap-2 align-items-start flex-wrap">
                    <a href="edit.php?id=<?= (int) $data['id']; ?>" class="btn-primary-custom">
                        <i class="bi bi-pencil-square"></i>
                        Edit Booking
                    </a>

                    <button
                        type="button"
                        class="btn-outline-custom text-danger border-danger"
                        data-bs-toggle="modal"
                        data-bs-target="#modalBatalBookingPasien"
                        data-id="<?= (int) $data['id']; ?>"
                        data-info="<?= htmlspecialchars($infoBooking, ENT_QUOTES); ?>"
                        data-jadwal="<?= htmlspecialchars($jadwalBooking, ENT_QUOTES); ?>"
                    >
                        <i class="bi bi-x-circle"></i>
                        Batalkan
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <div class="content-card mb-4 fade-up">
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

        <?php if ($adaPemeriksaan): ?>
            <div class="content-card mb-4 fade-up">
                <div class="content-card-header mb-4">
                    <div>
                        <h5>Hasil Pemeriksaan &amp; Resep</h5>
                        <p>Catatan pemeriksaan dokter serta daftar obat yang diresepkan.</p>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Tekanan Darah</label>
                            <strong><?= htmlspecialchars($tensi !== '' ? $tensi : '-'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Berat Badan</label>
                            <strong><?= htmlspecialchars(($bb !== '' && (float) $bb > 0) ? $bb . ' kg' : '-'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Suhu Tubuh</label>
                            <strong><?= htmlspecialchars(($suhu !== '' && (float) $suhu > 0) ? $suhu . ' °C' : '-'); ?></strong>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="detail-item">
                            <label>Resep Obat</label>
                            <strong><?= htmlspecialchars($daftarObat !== '' ? $daftarObat : '-'); ?></strong>
                        </div>
                    </div>

                    <?php if ($catatanPr !== ''): ?>
                        <div class="col-12">
                            <div class="detail-item">
                                <label>Catatan Pemeriksaan</label>
                                <strong><?= nl2br(htmlspecialchars($catatanPr)); ?></strong>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($adaPembayaran): ?>
            <div class="content-card fade-up">
                <div class="content-card-header mb-4">
                    <div>
                        <h5>Rincian Pembayaran</h5>
                        <p>Informasi biaya pemeriksaan, obat, metode, dan status pembayaran.</p>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Biaya Pemeriksaan</label>
                            <strong>Rp <?= number_format($biayaPeriksa, 0, ',', '.'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Biaya Obat</label>
                            <strong>Rp <?= number_format($biayaObat, 0, ',', '.'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Total Pembayaran</label>
                            <strong>Rp <?= number_format($jumlahBayar, 0, ',', '.'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Metode Pembayaran</label>
                            <strong><?= htmlspecialchars($metodeBayar !== '' ? $metodeBayar : '-'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Status Pembayaran</label>
                            <strong><?= htmlspecialchars($statusBayar !== '' ? ucwords(str_replace('_', ' ', $statusBayar)) : '-'); ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="detail-item">
                            <label>Tanggal Pembayaran</label>
                            <strong><?= htmlspecialchars($tglBayar); ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </section>

</main>

<?php if ($bisaUbah): ?>
    <!-- MODAL KONFIRMASI BATALKAN BOOKING -->
    <div class="modal fade" id="modalBatalBookingPasien" tabindex="-1" aria-labelledby="modalBatalBookingPasienLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                <div class="modal-body p-4 text-center">

                    <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                         style="width:68px;height:68px;border-radius:20px;background:#FFF4E5;color:#D97706;font-size:30px;">
                        <i class="bi bi-x-circle"></i>
                    </div>

                    <h5 class="fw-bold mb-1" id="modalBatalBookingPasienLabel">Batalkan Booking</h5>
                    <p class="text-muted small mb-4">
                        Apakah Anda yakin ingin membatalkan booking berikut?
                    </p>

                    <div class="detail-item text-start mb-3">
                        <label>Pasien &amp; Dokter</label>
                        <strong id="batalInfoBooking"><?= htmlspecialchars($infoBooking); ?></strong>

                        <hr class="my-2">

                        <label>Jadwal Kunjungan</label>
                        <strong id="batalJadwalBooking"><?= htmlspecialchars($jadwalBooking); ?></strong>
                    </div>

                    <div class="alert alert-warning text-start small mb-4">
                        <i class="bi bi-info-circle me-1"></i>
                        Status booking akan diubah menjadi <strong>Dibatalkan</strong> dan tetap tercatat di Riwayat Pemeriksaan.
                    </div>

                    <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">
                        <input type="hidden" name="id" id="batalIdBooking" value="<?= (int) $data['id']; ?>">

                        <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">
                            Kembali
                        </button>

                        <button type="submit" class="btn btn-warning rounded-3 px-4 py-2 fw-bold text-dark" style="font-size:12px;">
                            <i class="bi bi-x-circle me-1"></i> Ya, Batalkan
                        </button>
                    </form>

                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
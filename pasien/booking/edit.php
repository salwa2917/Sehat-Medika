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

$pageTitle  = 'Edit Booking';
$breadcrumb = 'Perbarui jadwal praktik, tanggal, jam kunjungan, atau keluhan Anda.';
$activeMenu = 'booking';
$userId     = (int) ($_SESSION['user_id'] ?? 0);

$tzWib       = new DateTimeZone('Asia/Jakarta');
$nowWib      = new DateTimeImmutable('now', $tzWib);
$hariIni     = $nowWib->format('Y-m-d');
$jamSekarang = $nowWib->format('H:i');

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

$stmtBooking = mysqli_prepare(
    $conn,
    "SELECT id, pasien_id, dokter_id, jadwal_id, tanggal_kunjungan, jam_kunjungan, keluhan, status
     FROM janji_temu
     WHERE id = ? AND pasien_id = ?
     LIMIT 1"
);
mysqli_stmt_bind_param($stmtBooking, "ii", $bookingId, $pasienId);
mysqli_stmt_execute($stmtBooking);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtBooking));
mysqli_stmt_close($stmtBooking);

if (!$booking) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Booking tidak ditemukan atau bukan milik Anda.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$statusSaatIni = (string) ($booking['status'] ?? '');
if (!in_array($statusSaatIni, ['menunggu', 'disetujui'], true)) {
    $_SESSION['swal'] = [
        'title' => 'Tidak Dapat Diedit',
        'text'  => 'Booking yang sudah diproses atau selesai tidak dapat diubah.',
        'icon'  => 'warning',
    ];
    header("Location: index.php");
    exit;
}

// DAFTAR DOKTER LAIN YANG MASIH MEMILIKI BOOKING AKTIF OLEH PASIEN INI (kecuali booking yang sedang diedit)
$dokterDibookingIds = [];
$stmtDokterBooked = mysqli_prepare(
    $conn,
    "SELECT DISTINCT dokter_id
     FROM janji_temu
     WHERE pasien_id = ?
       AND id != ?
       AND status NOT IN ('selesai', 'dibatalkan', 'ditolak', 'tidak_hadir')"
);
if ($stmtDokterBooked) {
    mysqli_stmt_bind_param($stmtDokterBooked, "ii", $pasienId, $bookingId);
    mysqli_stmt_execute($stmtDokterBooked);
    $resDokterBooked = mysqli_stmt_get_result($stmtDokterBooked);
    while ($resDokterBooked && ($rBooked = mysqli_fetch_assoc($resDokterBooked))) {
        $dokterDibookingIds[] = (int) $rBooked['dokter_id'];
    }
    mysqli_stmt_close($stmtDokterBooked);
}

// AMBIL DATA DOKTER & JADWAL
$dokterList = [];
$qDokter = mysqli_query(
    $conn,
    "SELECT d.id, d.nama_dokter, s.nama_spesialisasi
     FROM dokter d
     LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
     ORDER BY d.nama_dokter ASC"
);
if ($qDokter) {
    while ($row = mysqli_fetch_assoc($qDokter)) {
        $dokterList[] = $row;
    }
}

$jadwalList = [];
$qJadwal = mysqli_query(
    $conn,
    "SELECT jd.id, jd.dokter_id, jd.hari, jd.jam_mulai, jd.jam_selesai, jd.kuota, jd.status,
            d.nama_dokter
     FROM jadwal_dokter jd
     INNER JOIN dokter d ON jd.dokter_id = d.id
     ORDER BY d.nama_dokter ASC, FIELD(jd.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), jd.jam_mulai ASC"
);
if ($qJadwal) {
    while ($row = mysqli_fetch_assoc($qJadwal)) {
        $jadwalList[] = $row;
    }
}

// REKAP KUOTA TERPAKAI (mengecualikan booking yang sedang diedit)
$terpakaiPerJadwalTanggal = [];
$stmtRekapKuota = mysqli_prepare(
    $conn,
    "SELECT jadwal_id, tanggal_kunjungan, COUNT(*) AS terpakai
     FROM janji_temu
     WHERE tanggal_kunjungan >= ?
       AND id != ?
       AND status NOT IN ('ditolak', 'dibatalkan', 'tidak_hadir')
     GROUP BY jadwal_id, tanggal_kunjungan"
);
if ($stmtRekapKuota) {
    mysqli_stmt_bind_param($stmtRekapKuota, "si", $hariIni, $bookingId);
    mysqli_stmt_execute($stmtRekapKuota);
    $resRekapKuota = mysqli_stmt_get_result($stmtRekapKuota);
    while ($resRekapKuota && ($rKuota = mysqli_fetch_assoc($resRekapKuota))) {
        $jIdKey = (string) ((int) $rKuota['jadwal_id']);
        $tglKey = (string) $rKuota['tanggal_kunjungan'];
        if (!isset($terpakaiPerJadwalTanggal[$jIdKey])) {
            $terpakaiPerJadwalTanggal[$jIdKey] = [];
        }
        $terpakaiPerJadwalTanggal[$jIdKey][$tglKey] = (int) $rKuota['terpakai'];
    }
    mysqli_stmt_close($stmtRekapKuota);
}

$mapHari = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];

$dokterId         = (int) $booking['dokter_id'];
$jadwalId         = (int) $booking['jadwal_id'];
$tanggalKunjungan = (string) $booking['tanggal_kunjungan'];
$jamKunjungan     = substr((string) $booking['jam_kunjungan'], 0, 5);
$keluhan          = (string) ($booking['keluhan'] ?? '');
$error            = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token        = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_booking_pasien'] ?? '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $dokterId         = filter_input(INPUT_POST, 'dokter_id', FILTER_VALIDATE_INT) ?: 0;
        $jadwalId         = filter_input(INPUT_POST, 'jadwal_id', FILTER_VALIDATE_INT) ?: 0;
        $tanggalKunjungan = trim($_POST['tanggal_kunjungan'] ?? '');
        $jamInput         = substr(trim($_POST['jam_kunjungan'] ?? ''), 0, 5);
        $keluhan          = trim($_POST['keluhan'] ?? '');
        $jamKunjungan     = $jamInput;

        $jadwalDipilih = null;
        foreach ($jadwalList as $jd) {
            if ((int) $jd['id'] === $jadwalId) {
                $jadwalDipilih = $jd;
                break;
            }
        }

        $tglObj         = DateTime::createFromFormat('Y-m-d', $tanggalKunjungan);
        $tglValidFormat = $tglObj && $tglObj->format('Y-m-d') === $tanggalKunjungan;

        $jamObj         = DateTime::createFromFormat('H:i', $jamInput);
        $jamValidFormat = $jamObj && $jamObj->format('H:i') === $jamInput;

        $hariTanggal = $tglValidFormat ? ($mapHari[(int) $tglObj->format('N')] ?? '') : '';

        $jadwalSamaSepertiLama = (
            $jadwalId === (int) $booking['jadwal_id']
            && $tanggalKunjungan === (string) $booking['tanggal_kunjungan']
            && $jamInput === substr((string) $booking['jam_kunjungan'], 0, 5)
        );
        $jadwalBerubah         = (
            $dokterId !== (int) $booking['dokter_id']
            || $jadwalId !== (int) $booking['jadwal_id']
            || $tanggalKunjungan !== (string) $booking['tanggal_kunjungan']
            || $jamInput !== substr((string) $booking['jam_kunjungan'], 0, 5)
        );

        $jamMulaiNorm   = $jadwalDipilih ? substr((string) $jadwalDipilih['jam_mulai'], 0, 5) : '';
        $jamSelesaiNorm = $jadwalDipilih ? substr((string) $jadwalDipilih['jam_selesai'], 0, 5) : '';

        if ($dokterId < 1) {
            $error = 'Silakan pilih dokter terlebih dahulu.';
        } elseif ($jadwalId < 1 || !$jadwalDipilih) {
            $error = 'Silakan pilih jadwal praktik dokter yang valid.';
        } elseif ((int) $jadwalDipilih['dokter_id'] !== $dokterId) {
            $error = 'Jadwal praktik tidak sesuai dengan dokter yang dipilih.';
        } elseif (in_array($dokterId, $dokterDibookingIds, true)) {
            $error = 'Anda sudah memiliki booking aktif lain dengan dokter tersebut.';
        } elseif (($jadwalDipilih['status'] ?? '') !== 'tersedia' && !$jadwalSamaSepertiLama) {
            $error = 'Jadwal praktik dokter tersebut sedang tidak tersedia untuk perubahan tanggal atau jam. Silakan pilih jadwal lain yang tersedia.';
        } elseif ($tanggalKunjungan === '' || !$tglValidFormat) {
            $error = 'Tanggal kunjungan wajib diisi dengan format yang valid.';
        } elseif ($tanggalKunjungan < $hariIni) {
            $error = 'Tanggal kunjungan tidak boleh di masa lalu.';
        } elseif ($hariTanggal !== $jadwalDipilih['hari']) {
            $error = "Tanggal kunjungan jatuh pada hari {$hariTanggal}, tidak sesuai dengan jadwal hari {$jadwalDipilih['hari']}.";
        } elseif ($jamInput === '' || !$jamValidFormat) {
            $error = 'Jam kunjungan wajib diisi dengan format yang valid.';
        } elseif ($jamInput < $jamMulaiNorm || $jamInput > $jamSelesaiNorm) {
            $error = "Jam kunjungan harus berada di rentang jam praktik ({$jamMulaiNorm} - {$jamSelesaiNorm} WIB).";
        } elseif ($tanggalKunjungan === $hariIni && $jamInput < $jamSekarang) {
            $error = 'Jam kunjungan untuk hari ini tidak boleh kurang dari jam sekarang.';
        } elseif ($keluhan === '') {
            $error = 'Keluhan awal wajib diisi.';
        }

        if ($error === '') {
            $jamKunjunganDb = $jamInput . ':00';
            $statusBaru     = ($statusSaatIni === 'disetujui' && $jadwalBerubah) ? 'menunggu' : $statusSaatIni;

            mysqli_begin_transaction($conn);

            try {
                // Pastikan status booking masih bisa diedit
                $lockBooking = mysqli_prepare(
                    $conn,
                    "SELECT status FROM janji_temu WHERE id = ? AND pasien_id = ? FOR UPDATE"
                );
                if (!$lockBooking) {
                    throw new Exception('Gagal mengunci data booking.');
                }
                mysqli_stmt_bind_param($lockBooking, "ii", $bookingId, $pasienId);
                mysqli_stmt_execute($lockBooking);
                $rowLock = mysqli_fetch_assoc(mysqli_stmt_get_result($lockBooking));
                mysqli_stmt_close($lockBooking);

                if (!$rowLock || !in_array((string) $rowLock['status'], ['menunggu', 'disetujui'], true)) {
                    throw new Exception('STATUS_BERUBAH');
                }

                // Cek duplikasi dokter aktif lain
                $cekDokterBooked = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS aktif
                     FROM janji_temu
                     WHERE pasien_id = ?
                       AND dokter_id = ?
                       AND id != ?
                       AND status NOT IN ('selesai', 'dibatalkan', 'ditolak', 'tidak_hadir')"
                );
                if (!$cekDokterBooked) {
                    throw new Exception('Gagal memeriksa status booking dokter.');
                }
                mysqli_stmt_bind_param($cekDokterBooked, "iii", $pasienId, $dokterId, $bookingId);
                mysqli_stmt_execute($cekDokterBooked);
                $aktifDokter = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekDokterBooked))['aktif'] ?? 0);
                mysqli_stmt_close($cekDokterBooked);

                if ($aktifDokter > 0) {
                    throw new Exception('DOKTER_SUDAH_DIBOOKING');
                }

                // Kunci jadwal & cek status/kuota
                $lockJadwal = mysqli_prepare(
                    $conn,
                    "SELECT id, kuota, status FROM jadwal_dokter WHERE id = ? FOR UPDATE"
                );
                if (!$lockJadwal) {
                    throw new Exception('Gagal mengunci data jadwal.');
                }
                mysqli_stmt_bind_param($lockJadwal, "i", $jadwalId);
                mysqli_stmt_execute($lockJadwal);
                $jadwalTerkunci = mysqli_fetch_assoc(mysqli_stmt_get_result($lockJadwal));
                mysqli_stmt_close($lockJadwal);

                if (($jadwalTerkunci['status'] ?? '') !== 'tersedia' && !$jadwalSamaSepertiLama) {
                    throw new Exception('JADWAL_TIDAK_TERSEDIA');
                }

                $kuotaJadwal = (int) ($jadwalTerkunci['kuota'] ?? 0);
                if ($kuotaJadwal > 0) {
                    $stmtKuota = mysqli_prepare(
                        $conn,
                        "SELECT COUNT(*) AS terpakai
                         FROM janji_temu
                         WHERE jadwal_id = ?
                           AND tanggal_kunjungan = ?
                           AND id != ?
                           AND status NOT IN ('ditolak', 'dibatalkan', 'tidak_hadir')"
                    );
                    if (!$stmtKuota) {
                        throw new Exception('Gagal memeriksa kuota jadwal.');
                    }
                    mysqli_stmt_bind_param($stmtKuota, "isi", $jadwalId, $tanggalKunjungan, $bookingId);
                    mysqli_stmt_execute($stmtKuota);
                    $terpakai = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmtKuota))['terpakai'] ?? 0);
                    mysqli_stmt_close($stmtKuota);

                    if ($terpakai >= $kuotaJadwal) {
                        throw new Exception('KUOTA_PENUH');
                    }
                }

                $stmtUpdate = mysqli_prepare(
                    $conn,
                    "UPDATE janji_temu
                     SET dokter_id = ?,
                         jadwal_id = ?,
                         tanggal_kunjungan = ?,
                         jam_kunjungan = ?,
                         keluhan = ?,
                         status = ?
                     WHERE id = ?
                       AND pasien_id = ?
                       AND status IN ('menunggu', 'disetujui')"
                );
                if (!$stmtUpdate) {
                    throw new Exception('Gagal menyiapkan query pembaruan booking.');
                }

                mysqli_stmt_bind_param(
                    $stmtUpdate,
                    "iissssii",
                    $dokterId,
                    $jadwalId,
                    $tanggalKunjungan,
                    $jamKunjunganDb,
                    $keluhan,
                    $statusBaru,
                    $bookingId,
                    $pasienId
                );

                if (!mysqli_stmt_execute($stmtUpdate)) {
                    mysqli_stmt_close($stmtUpdate);
                    throw new Exception('Gagal memperbarui booking.');
                }
                mysqli_stmt_close($stmtUpdate);

                mysqli_commit($conn);

                $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
                $pesanSukses = ($statusSaatIni === 'disetujui' && $jadwalBerubah)
                    ? 'Perubahan jadwal disimpan. Status booking kembali menjadi Menunggu konfirmasi admin.'
                    : 'Perubahan jadwal dan keluhan booking Anda berhasil disimpan.';

                $_SESSION['swal'] = [
                    'title' => 'Booking Diperbarui',
                    'text'  => $pesanSukses,
                    'icon'  => 'success',
                ];
                header("Location: index.php");
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                if ($e->getMessage() === 'STATUS_BERUBAH') {
                    $error = 'Status booking sudah berubah dan tidak dapat diedit lagi.';
                } elseif ($e->getMessage() === 'DOKTER_SUDAH_DIBOOKING') {
                    $error = 'Anda sudah memiliki booking aktif lain dengan dokter tersebut.';
                } elseif ($e->getMessage() === 'JADWAL_TIDAK_TERSEDIA') {
                    $error = 'Jadwal praktik dokter tersebut sedang tidak tersedia.';
                } elseif ($e->getMessage() === 'KUOTA_PENUH') {
                    $error = 'Kuota pada jadwal dan tanggal kunjungan tersebut sudah penuh.';
                } else {
                    $error = 'Gagal memperbarui booking. Silakan coba lagi.';
                }
            }
        }
    }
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
                <a href="index.php" class="btn-outline-custom d-inline-flex mb-2">
                    <i class="bi bi-arrow-left"></i>
                    Kembali
                </a>
                <span class="heading-label d-block">LAYANAN PASIEN</span>
                <h2>Edit Booking #<?= (int) $bookingId; ?></h2>
                <p>Perbarui dokter, jadwal praktik, tanggal, jam kunjungan, atau keluhan Anda.</p>
            </div>
        </div>

        <?php if ($statusSaatIni === 'disetujui'): ?>
            <div class="alert alert-info fade-up mb-4">
                <i class="bi bi-info-circle me-1"></i>
                Jika Anda mengubah dokter, jadwal, tanggal, atau jam kunjungan, status booking akan kembali ke <strong>Menunggu</strong> untuk konfirmasi ulang admin. Mengubah keluhan saja tidak mengubah status.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger fade-up mb-4">
                <i class="bi bi-exclamation-circle me-1"></i>
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="content-card fade-up">
            <div class="content-card-header mb-4">
                <div>
                    <h5>Form Ubah Booking</h5>
                    <p>Pastikan tanggal kunjungan sesuai dengan hari praktik jadwal dokter yang dipilih.</p>
                </div>
            </div>

            <form method="POST" id="formBookingEdit">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Dokter <span class="text-danger">*</span></label>
                        <select name="dokter_id" id="selectDokter" class="form-select" required>
                            <option value="">-- Pilih Dokter --</option>
                            <?php foreach ($dokterList as $dk): ?>
                                <?php
                                $idDk           = (int) $dk['id'];
                                $sudahDibooking = in_array($idDk, $dokterDibookingIds, true);
                                ?>
                                <option
                                    value="<?= $idDk; ?>"
                                    <?= $sudahDibooking ? 'data-tidak-tersedia="1" disabled' : ''; ?>
                                    <?= (!$sudahDibooking && $dokterId === $idDk) ? 'selected' : ''; ?>
                                >
                                    <?= htmlspecialchars($dk['nama_dokter']); ?>
                                    (<?= htmlspecialchars($dk['nama_spesialisasi'] ?? 'Umum'); ?>)<?= $sudahDibooking ? ' [Sudah Dibooking]' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Jadwal Praktik <span class="text-danger">*</span></label>
                        <select
                            name="jadwal_id"
                            id="selectJadwal"
                            class="form-select"
                            data-terpakai='<?= htmlspecialchars(json_encode($terpakaiPerJadwalTanggal, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                            required
                        >
                            <option value="">-- Pilih Jadwal Praktik --</option>
                            <?php foreach ($jadwalList as $jd): ?>
                                <?php
                                $idJd            = (int) $jd['id'];
                                $jdDokterId      = (int) $jd['dokter_id'];
                                $sudahDibooking  = in_array($jdDokterId, $dokterDibookingIds, true);
                                $isJadwalLama    = ($idJd === (int) $booking['jadwal_id']);
                                $statusTersedia  = (($jd['status'] ?? '') === 'tersedia');
                                $tersedia        = ($statusTersedia || $isJadwalLama) && !$sudahDibooking;
                                $labelJdTambahan = $sudahDibooking
                                    ? ' [Sudah Dibooking]'
                                    : (!$statusTersedia ? ' [Tidak Tersedia]' : '');
                                ?>
                                <option
                                    value="<?= $idJd; ?>"
                                    data-dokter-id="<?= $jdDokterId; ?>"
                                    data-hari="<?= htmlspecialchars($jd['hari']); ?>"
                                    data-jam-mulai="<?= htmlspecialchars(substr((string) $jd['jam_mulai'], 0, 5)); ?>"
                                    data-jam-selesai="<?= htmlspecialchars(substr((string) $jd['jam_selesai'], 0, 5)); ?>"
                                    data-kuota="<?= (int) ($jd['kuota'] ?? 0); ?>"
                                    <?= ($tersedia && $jadwalId === $idJd) ? 'selected' : ''; ?>
                                    <?= !$tersedia ? 'data-tidak-tersedia="1" disabled' : ''; ?>
                                >
                                    <?= htmlspecialchars($jd['nama_dokter']); ?> —
                                    <?= htmlspecialchars($jd['hari']); ?>
                                    (<?= htmlspecialchars(substr((string) $jd['jam_mulai'], 0, 5)); ?> - <?= htmlspecialchars(substr((string) $jd['jam_selesai'], 0, 5)); ?> WIB)<?= $labelJdTambahan; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text text-muted" id="infoJadwalDipilih">Pilih dokter terlebih dahulu untuk menyaring jadwal praktik.</small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Tanggal Kunjungan <span class="text-danger">*</span></label>
                        <input
                            type="date"
                            name="tanggal_kunjungan"
                            id="inputTanggal"
                            class="form-control"
                            min="<?= htmlspecialchars($hariIni); ?>"
                            value="<?= htmlspecialchars($tanggalKunjungan); ?>"
                            required
                        >
                        <small class="form-text text-muted" id="infoHariTanggal"></small>
                        <div class="mt-1">
                            <small class="form-text fw-semibold" id="infoSisaKuota"></small>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Jam Kunjungan <span class="text-danger">*</span></label>
                        <input
                            type="time"
                            name="jam_kunjungan"
                            id="inputJam"
                            class="form-control"
                            value="<?= htmlspecialchars(substr($jamKunjungan, 0, 5)); ?>"
                            required
                        >
                        <small class="form-text text-muted" id="infoRentangJam"></small>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Keluhan Awal <span class="text-danger">*</span></label>
                        <textarea
                            name="keluhan"
                            rows="4"
                            class="form-control"
                            required
                        ><?= htmlspecialchars($keluhan); ?></textarea>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="index.php" class="btn-outline-custom">Batal</a>
                    <button type="submit" id="btnSimpanBooking" class="btn-primary-custom">
                        <i class="bi bi-check-lg"></i>
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
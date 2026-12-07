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
    $dataNotif = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtNotif));
    $totalNotifikasi = (int) ($dataNotif['total'] ?? 0);
    mysqli_stmt_close($stmtNotif);
}

// AMBIL DATA DOKTER & SPESIALISASI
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

// AMBIL DATA JADWAL DOKTER
$jadwalList = [];
$qJadwal = mysqli_query(
    $conn,
    "SELECT jd.id, jd.dokter_id, jd.hari, jd.jam_mulai, jd.jam_selesai, jd.kuota, jd.status,
            d.nama_dokter, s.nama_spesialisasi
     FROM jadwal_dokter jd
     INNER JOIN dokter d ON jd.dokter_id = d.id
     LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
     ORDER BY d.nama_dokter ASC, FIELD(jd.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), jd.jam_mulai ASC"
);
if ($qJadwal) {
    while ($row = mysqli_fetch_assoc($qJadwal)) {
        $jadwalList[] = $row;
    }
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

$dokterId = filter_input(INPUT_GET, 'dokter_id', FILTER_VALIDATE_INT) ?: 0;
$jadwalId = filter_input(INPUT_GET, 'jadwal_id', FILTER_VALIDATE_INT) ?: 0;
$tanggalKunjungan = trim($_GET['tanggal'] ?? '');
$jamKunjungan = trim($_GET['jam'] ?? '');
$keluhan = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_booking_pasien'] ?? '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif ($pasienId < 1) {
        $error = 'Profil pasien Anda belum terdaftar pada sistem.';
    } else {
        $dokterId = filter_input(INPUT_POST, 'dokter_id', FILTER_VALIDATE_INT) ?: 0;
        $jadwalId = filter_input(INPUT_POST, 'jadwal_id', FILTER_VALIDATE_INT) ?: 0;
        $tanggalKunjungan = trim($_POST['tanggal_kunjungan'] ?? '');
        $jamKunjungan = trim($_POST['jam_kunjungan'] ?? '');
        $keluhan = trim($_POST['keluhan'] ?? '');

        if (strlen($jamKunjungan) === 5) {
            $jamKunjungan .= ':00';
        }

        $jadwalDipilih = null;
        foreach ($jadwalList as $jd) {
            if ((int) $jd['id'] === $jadwalId) {
                $jadwalDipilih = $jd;
                break;
            }
        }

        $hariTanggal = '';
        if ($tanggalKunjungan !== '' && strtotime($tanggalKunjungan) !== false) {
            $hariTanggal = $mapHari[(int) date('N', strtotime($tanggalKunjungan))] ?? '';
        }

        if ($dokterId < 1) {
            $error = 'Silakan pilih dokter terlebih dahulu.';
        } elseif ($jadwalId < 1 || !$jadwalDipilih) {
            $error = 'Silakan pilih jadwal praktik dokter yang valid.';
        } elseif ((int) $jadwalDipilih['dokter_id'] !== $dokterId) {
            $error = 'Jadwal praktik tidak sesuai dengan dokter yang dipilih.';
        } elseif (($jadwalDipilih['status'] ?? '') !== 'tersedia') {
            $error = 'Jadwal praktik dokter sedang tidak tersedia.';
        } elseif ($tanggalKunjungan === '' || strtotime($tanggalKunjungan) === false) {
            $error = 'Tanggal kunjungan wajib diisi dengan format yang valid.';
        } elseif ($tanggalKunjungan < date('Y-m-d')) {
            $error = 'Tanggal kunjungan tidak boleh di masa lalu.';
        } elseif ($hariTanggal !== $jadwalDipilih['hari']) {
            $error = "Tanggal kunjungan jatuh pada hari {$hariTanggal}, tidak sesuai dengan jadwal hari {$jadwalDipilih['hari']}.";
        } elseif ($jamKunjungan === '' || strtotime($jamKunjungan) === false) {
            $error = 'Jam kunjungan wajib diisi.';
        } elseif ($jamKunjungan < $jadwalDipilih['jam_mulai'] || $jamKunjungan > $jadwalDipilih['jam_selesai']) {
            $error = 'Jam kunjungan harus berada di rentang jam praktik (' . substr((string) $jadwalDipilih['jam_mulai'], 0, 5) . ' - ' . substr((string) $jadwalDipilih['jam_selesai'], 0, 5) . ' WIB).';
        } elseif ($keluhan === '') {
            $error = 'Keluhan awal wajib diisi.';
        } else {
            $kuotaJadwal = (int) ($jadwalDipilih['kuota'] ?? 0);
            if ($kuotaJadwal > 0) {
                $stmtKuota = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS terpakai
                     FROM janji_temu
                     WHERE jadwal_id = ?
                       AND tanggal_kunjungan = ?
                       AND status NOT IN ('ditolak', 'dibatalkan')"
                );
                if ($stmtKuota) {
                    mysqli_stmt_bind_param($stmtKuota, "is", $jadwalId, $tanggalKunjungan);
                    mysqli_stmt_execute($stmtKuota);
                    $dataKuota = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtKuota));
                    $terpakai = (int) ($dataKuota['terpakai'] ?? 0);
                    mysqli_stmt_close($stmtKuota);

                    if ($terpakai >= $kuotaJadwal) {
                        $error = 'Kuota pada jadwal dan tanggal kunjungan tersebut sudah penuh.';
                    }
                }
            }
        }

        if ($error === '') {
            $statusAwal = 'menunggu';
            $stmtInsert = mysqli_prepare(
                $conn,
                "INSERT INTO janji_temu
                    (pasien_id, dokter_id, jadwal_id, tanggal_kunjungan, jam_kunjungan, keluhan, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            if ($stmtInsert) {
                mysqli_stmt_bind_param(
                    $stmtInsert,
                    "iiissss",
                    $pasienId,
                    $dokterId,
                    $jadwalId,
                    $tanggalKunjungan,
                    $jamKunjungan,
                    $keluhan,
                    $statusAwal
                );

                if (mysqli_stmt_execute($stmtInsert)) {
                    $newId = mysqli_insert_id($conn);
                    mysqli_stmt_close($stmtInsert);

                    $pesanNotif = "Pengajuan booking kunjungan tanggal " . date('d-m-Y', strtotime($tanggalKunjungan)) . " pukul " . substr($jamKunjungan, 0, 5) . " WIB berhasil dikirim dan menunggu konfirmasi.";
                    $stmtInsNotif = mysqli_prepare(
                        $conn,
                        "INSERT INTO notifikasi (user_id, judul, pesan, status)
                         VALUES (?, 'Booking Dokter Diajukan', ?, 'belum_dibaca')"
                    );
                    if ($stmtInsNotif) {
                        mysqli_stmt_bind_param($stmtInsNotif, "is", $userId, $pesanNotif);
                        mysqli_stmt_execute($stmtInsNotif);
                        mysqli_stmt_close($stmtInsNotif);
                    }

                    $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
                    $_SESSION['swal'] = [
                        'title' => 'Booking Berhasil Diajukan',
                        'text'  => 'Janji temu Anda sudah tercatat',
                        'icon'  => 'success',
                    ];
                    header("Location: show.php?id=" . $newId);
                    exit;
                } else {
                    $error = 'Gagal menyimpan booking: ' . mysqli_stmt_error($stmtInsert);
                    mysqli_stmt_close($stmtInsert);
                }
            } else {
                $error = 'Gagal menyiapkan query penyimpanan booking.';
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
                <h2>Buat Booking Dokter</h2>
                <p>Pilih dokter, jadwal praktik yang tersedia, tanggal, dan jam kunjungan Anda.</p>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger fade-up mb-4">
                <i class="bi bi-exclamation-circle me-1"></i>
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="content-card fade-up">
            <div class="content-card-header mb-4">
                <div>
                    <h5>Form Pengajuan Booking</h5>
                    <p>Pastikan tanggal kunjungan sesuai dengan hari praktik jadwal dokter yang dipilih.</p>
                </div>
            </div>

            <form method="POST" id="formBookingCreate">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Dokter <span class="text-danger">*</span></label>
                        <select name="dokter_id" id="selectDokter" class="form-select" required>
                            <option value="">-- Pilih Dokter --</option>
                            <?php foreach ($dokterList as $dk): ?>
                                <?php $idDk = (int) $dk['id']; ?>
                                <option value="<?= $idDk; ?>" <?= $dokterId === $idDk ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($dk['nama_dokter']); ?>
                                    (<?= htmlspecialchars($dk['nama_spesialisasi'] ?? 'Umum'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Jadwal Praktik <span class="text-danger">*</span></label>
                        <select name="jadwal_id" id="selectJadwal" class="form-select" required>
                            <option value="">-- Pilih Jadwal Praktik --</option>
                            <?php foreach ($jadwalList as $jd): ?>
                                <?php
                                $idJd = (int) $jd['id'];
                                $tersedia = (($jd['status'] ?? '') === 'tersedia');
                                ?>
                                <option
                                    value="<?= $idJd; ?>"
                                    data-dokter-id="<?= (int) $jd['dokter_id']; ?>"
                                    data-hari="<?= htmlspecialchars($jd['hari']); ?>"
                                    data-jam-mulai="<?= htmlspecialchars(substr((string) $jd['jam_mulai'], 0, 5)); ?>"
                                    data-jam-selesai="<?= htmlspecialchars(substr((string) $jd['jam_selesai'], 0, 5)); ?>"
                                    data-kuota="<?= (int) ($jd['kuota'] ?? 0); ?>"
                                    <?= $jadwalId === $idJd ? 'selected' : ''; ?>
                                    <?= !$tersedia ? 'data-tidak-tersedia="1" disabled' : ''; ?>
                                >
                                    <?= htmlspecialchars($jd['nama_dokter']); ?> —
                                    <?= htmlspecialchars($jd['hari']); ?>
                                    (<?= htmlspecialchars(substr((string) $jd['jam_mulai'], 0, 5)); ?> - <?= htmlspecialchars(substr((string) $jd['jam_selesai'], 0, 5)); ?> WIB)
                                    <?= !$tersedia ? ' [Tidak Tersedia]' : ''; ?>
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
                            min="<?= date('Y-m-d'); ?>"
                            value="<?= htmlspecialchars($tanggalKunjungan); ?>"
                            required
                        >
                        <small class="form-text text-muted" id="infoHariTanggal"></small>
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
                            placeholder="Tuliskan keluhan atau gejala yang Anda rasakan..."
                            required
                        ><?= htmlspecialchars($keluhan); ?></textarea>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="index.php" class="btn-outline-custom">Batal</a>
                    <button type="submit" id="btnSimpanBooking" class="btn-primary-custom">
                        <i class="bi bi-send"></i>
                        Ajukan Booking
                    </button>
                </div>
            </form>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
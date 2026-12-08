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

$mapHari = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];

$mapHariKeNomor = [
    'Senin'  => 1,
    'Selasa' => 2,
    'Rabu'   => 3,
    'Kamis'  => 4,
    'Jumat'  => 5,
    'Sabtu'  => 6,
    'Minggu' => 7,
];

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

// DAFTAR DOKTER YANG SUDAH DIBOOKING (STATUS AKTIF MENUNGGU / DISETUJUI)
$dokterDibookingIds = [];
$qDokterBooked = mysqli_query(
    $conn,
    "SELECT DISTINCT dokter_id
     FROM janji_temu
     WHERE status IN ('menunggu', 'disetujui')"
);
if ($qDokterBooked) {
    while ($rBooked = mysqli_fetch_assoc($qDokterBooked)) {
        $dokterDibookingIds[] = (int) $rBooked['dokter_id'];
    }
}

// AMBIL DATA DOKTER, SPESIALISASI & KETERSEDIAAN JADWAL
$dokterList = [];
$qDokter = mysqli_query(
    $conn,
    "SELECT
        d.id,
        d.nama_dokter,
        s.nama_spesialisasi,
        SUM(CASE WHEN jd.status = 'tersedia' THEN 1 ELSE 0 END) AS jumlah_jadwal_tersedia
     FROM dokter d
     LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
     LEFT JOIN jadwal_dokter jd ON jd.dokter_id = d.id
     GROUP BY d.id, d.nama_dokter, s.nama_spesialisasi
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

$dokterId = filter_input(INPUT_GET, 'dokter_id', FILTER_VALIDATE_INT) ?: 0;
$jadwalId = filter_input(INPUT_GET, 'jadwal_id', FILTER_VALIDATE_INT) ?: 0;
$tanggalKunjungan = '';
$jamKunjungan = '';
$keluhan = '';
$error = '';

// Jika pasien membuka link langsung untuk dokter yang sudah dibooking
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $dokterId > 0 && in_array($dokterId, $dokterDibookingIds, true)) {
    $error = 'Dokter yang dipilih sudah dibooking dan saat ini berstatus Tidak Tersedia. Silakan pilih dokter lain.';
    $dokterId = 0;
    $jadwalId = 0;
}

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
        $keluhan = trim($_POST['keluhan'] ?? '');

        $jadwalDipilih = null;
        foreach ($jadwalList as $jd) {
            if ((int) $jd['id'] === $jadwalId) {
                $jadwalDipilih = $jd;
                break;
            }
        }

        if ($dokterId < 1) {
            $error = 'Silakan pilih dokter terlebih dahulu.';
        } elseif ($jadwalId < 1 || !$jadwalDipilih) {
            $error = 'Silakan pilih jadwal praktik dokter yang valid.';
        } elseif ((int) $jadwalDipilih['dokter_id'] !== $dokterId) {
            $error = 'Jadwal praktik tidak sesuai dengan dokter yang dipilih.';
        } elseif (($jadwalDipilih['status'] ?? '') !== 'tersedia' || in_array($dokterId, $dokterDibookingIds, true)) {
            $error = 'Dokter dan jadwal praktik tersebut sudah dibooking dan sedang tidak tersedia.';
        } elseif ($keluhan === '') {
            $error = 'Keluhan awal wajib diisi.';
        } else {
            // PAKSA TANGGAL & JAM KUNJUNGAN MENGIKUTI JADWAL PRAKTIK
            $hariJadwal = (string) ($jadwalDipilih['hari'] ?? '');
            $nomorHariTarget = $mapHariKeNomor[$hariJadwal] ?? 0;
            $jamMulaiNorm = substr((string) $jadwalDipilih['jam_mulai'], 0, 5);

            if ($nomorHariTarget === 0) {
                $error = 'Hari jadwal praktik tidak valid.';
            } else {
                $nomorHariSekarang = (int) date('N');
                $selisihHari = ($nomorHariTarget - $nomorHariSekarang + 7) % 7;

                if ($selisihHari === 0 && date('H:i') > $jamMulaiNorm) {
                    $selisihHari = 7;
                }

                $tanggalKunjungan = date('Y-m-d', strtotime("+{$selisihHari} days"));
                $jamKunjungan = strlen($jamMulaiNorm) === 5 ? $jamMulaiNorm . ':00' : $jamMulaiNorm;
            }
        }

        if ($error === '') {
            mysqli_begin_transaction($conn);

            try {
                // KUNCI BARIS DOKTER & CEK ULANG DOUBLE BOOKING
                $lockDokter = mysqli_prepare($conn, "SELECT id FROM dokter WHERE id = ? FOR UPDATE");
                if (!$lockDokter) {
                    throw new Exception('Gagal mengunci data dokter.');
                }
                mysqli_stmt_bind_param($lockDokter, "i", $dokterId);
                mysqli_stmt_execute($lockDokter);
                mysqli_stmt_close($lockDokter);

                $cekDokterBooked = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS aktif
                     FROM janji_temu
                     WHERE dokter_id = ?
                       AND status IN ('menunggu', 'disetujui')"
                );
                if (!$cekDokterBooked) {
                    throw new Exception('Gagal memeriksa status booking dokter.');
                }
                mysqli_stmt_bind_param($cekDokterBooked, "i", $dokterId);
                mysqli_stmt_execute($cekDokterBooked);
                $aktifDokter = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekDokterBooked))['aktif'] ?? 0);
                mysqli_stmt_close($cekDokterBooked);

                if ($aktifDokter > 0) {
                    throw new Exception('DOKTER_SUDAH_DIBOOKING');
                }

                // KUNCI BARIS JADWAL & CEK STATUS SERTA KUOTA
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

                if (($jadwalTerkunci['status'] ?? '') !== 'tersedia') {
                    throw new Exception('DOKTER_SUDAH_DIBOOKING');
                }

                $kuotaJadwal = (int) ($jadwalTerkunci['kuota'] ?? 0);
                if ($kuotaJadwal > 0) {
                    $stmtKuota = mysqli_prepare(
                        $conn,
                        "SELECT COUNT(*) AS terpakai
                         FROM janji_temu
                         WHERE jadwal_id = ?
                           AND tanggal_kunjungan = ?
                           AND status NOT IN ('ditolak', 'dibatalkan')"
                    );
                    if (!$stmtKuota) {
                        throw new Exception('Gagal memeriksa kuota jadwal.');
                    }
                    mysqli_stmt_bind_param($stmtKuota, "is", $jadwalId, $tanggalKunjungan);
                    mysqli_stmt_execute($stmtKuota);
                    $dataKuota = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtKuota));
                    $terpakai = (int) ($dataKuota['terpakai'] ?? 0);
                    mysqli_stmt_close($stmtKuota);

                    if ($terpakai >= $kuotaJadwal) {
                        throw new Exception('KUOTA_PENUH');
                    }
                }

                $statusAwal = 'menunggu';
                $stmtInsert = mysqli_prepare(
                    $conn,
                    "INSERT INTO janji_temu
                        (pasien_id, dokter_id, jadwal_id, tanggal_kunjungan, jam_kunjungan, keluhan, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                if (!$stmtInsert) {
                    throw new Exception('Gagal menyiapkan query penyimpanan booking.');
                }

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

                if (!mysqli_stmt_execute($stmtInsert)) {
                    mysqli_stmt_close($stmtInsert);
                    throw new Exception('Gagal menyimpan data booking.');
                }
                $newId = mysqli_insert_id($conn);
                mysqli_stmt_close($stmtInsert);

                // UBAH STATUS JADWAL DOKTER MENJADI TIDAK TERSEDIA
                $stmtNonaktifJadwal = mysqli_prepare(
                    $conn,
                    "UPDATE jadwal_dokter
                     SET status = 'tidak_tersedia'
                     WHERE dokter_id = ?"
                );
                if (!$stmtNonaktifJadwal) {
                    throw new Exception('Gagal menyiapkan pembaruan status dokter.');
                }
                mysqli_stmt_bind_param($stmtNonaktifJadwal, "i", $dokterId);
                if (!mysqli_stmt_execute($stmtNonaktifJadwal)) {
                    mysqli_stmt_close($stmtNonaktifJadwal);
                    throw new Exception('Gagal memperbarui status dokter menjadi tidak tersedia.');
                }
                mysqli_stmt_close($stmtNonaktifJadwal);

                $pesanNotif = "Pengajuan booking kunjungan tanggal " . date('d-m-Y', strtotime($tanggalKunjungan)) . " pukul " . substr($jamKunjungan, 0, 5) . " WIB berhasil dikirim dan menunggu konfirmasi.";
                $stmtInsNotif = mysqli_prepare(
                    $conn,
                    "INSERT INTO notifikasi (user_id, judul, pesan, status)
                     VALUES (?, 'Booking Dokter Diajukan', ?, 'belum_dibaca')"
                );
                if ($stmtInsNotif) {
                    mysqli_stmt_bind_param($stmtInsNotif, "is", $userId, $pesanNotif);
                    if (!mysqli_stmt_execute($stmtInsNotif)) {
                        mysqli_stmt_close($stmtInsNotif);
                        throw new Exception('Gagal menyimpan notifikasi.');
                    }
                    mysqli_stmt_close($stmtInsNotif);
                }

                mysqli_commit($conn);

                $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
                $_SESSION['swal'] = [
                    'title' => 'Booking Berhasil Diajukan',
                    'text'  => 'Janji temu Anda sudah tercatat.',
                    'icon'  => 'success',
                ];
                header("Location: show.php?id=" . $newId);
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                if ($e->getMessage() === 'DOKTER_SUDAH_DIBOOKING') {
                    $error = 'Dokter tersebut sudah dibooking dan saat ini berstatus Tidak Tersedia.';
                } elseif ($e->getMessage() === 'KUOTA_PENUH') {
                    $error = 'Kuota pada jadwal dan tanggal kunjungan tersebut sudah penuh.';
                } else {
                    $error = 'Gagal menyimpan booking. Silakan coba lagi.';
                }
            }
        }
    }
}
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<style>
    #inputTanggal[readonly],
    #inputJam[readonly] {
        background-color: #f1f5f9 !important;
        color: #475569 !important;
        cursor: not-allowed !important;
        pointer-events: none !important;
        user-select: none !important;
    }

    #inputTanggal[readonly]::-webkit-calendar-picker-indicator,
    #inputJam[readonly]::-webkit-calendar-picker-indicator {
        opacity: 0.45;
        pointer-events: none !important;
    }
</style>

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
                <p>Pilih dokter dan jadwal praktik yang masih tersedia untuk kunjungan Anda.</p>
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
                    <p>Tanggal dan jam kunjungan otomatis mengikuti jadwal praktik yang dipilih.</p>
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
                                <?php
                                $idDk = (int) $dk['id'];
                                $dokterTidakTersedia = in_array($idDk, $dokterDibookingIds, true)
                                    || ((int) ($dk['jumlah_jadwal_tersedia'] ?? 0) === 0);
                                ?>
                                <option
                                    value="<?= $idDk; ?>"
                                    <?= $dokterTidakTersedia ? 'data-tidak-tersedia="1" disabled' : ''; ?>
                                    <?= (!$dokterTidakTersedia && $dokterId === $idDk) ? 'selected' : ''; ?>
                                >
                                    <?= htmlspecialchars($dk['nama_dokter']); ?>
                                    (<?= htmlspecialchars($dk['nama_spesialisasi'] ?? 'Umum'); ?>)<?= $dokterTidakTersedia ? ' [Tidak Tersedia]' : ''; ?>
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
                                $jdDokterId = (int) $jd['dokter_id'];
                                $tersedia = (($jd['status'] ?? '') === 'tersedia')
                                    && !in_array($jdDokterId, $dokterDibookingIds, true);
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
                            readonly
                            tabindex="-1"
                            required
                        >
                        <small class="form-text text-muted" id="infoHariTanggal">Otomatis mengikuti hari jadwal praktik yang dipilih.</small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Jam Kunjungan <span class="text-danger">*</span></label>
                        <input
                            type="time"
                            name="jam_kunjungan"
                            id="inputJam"
                            class="form-control"
                            value="<?= htmlspecialchars(substr($jamKunjungan, 0, 5)); ?>"
                            readonly
                            tabindex="-1"
                            required
                        >
                        <small class="form-text text-muted" id="infoRentangJam">Otomatis mengikuti jam mulai jadwal praktik yang dipilih.</small>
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
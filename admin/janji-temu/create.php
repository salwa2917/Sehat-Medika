<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'janji-temu';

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

// Pastikan jadwal dokter tidak terkunci secara global agar status ketersediaan berlaku per masing-masing pasien
mysqli_query(
    $conn,
    "UPDATE jadwal_dokter
     SET status = 'tersedia'
     WHERE status = 'tidak_tersedia'"
);

// NOTIFIKASI BELUM DIBACA
$userId = (int) ($_SESSION['user_id'] ?? 0);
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

// PETA DOKTER YANG MASIH DIBOOKING PER MASING-MASING PASIEN
$dokterDibookingPerPasien = [];
$queryDokterBooked = mysqli_query(
    $conn,
    "SELECT DISTINCT pasien_id, dokter_id
     FROM janji_temu
     WHERE status NOT IN ('selesai', 'dibatalkan', 'ditolak', 'tidak_hadir')"
);
if ($queryDokterBooked) {
    while ($rBooked = mysqli_fetch_assoc($queryDokterBooked)) {
        $pKey = (string) ((int) $rBooked['pasien_id']);
        if (!isset($dokterDibookingPerPasien[$pKey])) {
            $dokterDibookingPerPasien[$pKey] = [];
        }
        $dokterDibookingPerPasien[$pKey][] = (int) $rBooked['dokter_id'];
    }
}

// AMBIL DAFTAR PASIEN
$pasienList = [];
$queryPasien = mysqli_query(
    $conn,
    "SELECT p.id, u.nama, u.email, p.no_hp
     FROM pasien p
     INNER JOIN users u ON p.user_id = u.id
     ORDER BY u.nama ASC"
);
if ($queryPasien) {
    while ($row = mysqli_fetch_assoc($queryPasien)) {
        $pasienList[] = $row;
    }
}

// AMBIL DAFTAR DOKTER BESERTA KETERSEDIAAN JADWALNYA
$dokterList = [];
$queryDokter = mysqli_query(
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
if ($queryDokter) {
    while ($row = mysqli_fetch_assoc($queryDokter)) {
        $dokterList[] = $row;
    }
}

// AMBIL DAFTAR JADWAL DOKTER
$jadwalList = [];
$queryJadwal = mysqli_query(
    $conn,
    "SELECT jd.id, jd.dokter_id, jd.hari, jd.jam_mulai, jd.jam_selesai, jd.kuota, jd.status, d.nama_dokter
     FROM jadwal_dokter jd
     INNER JOIN dokter d ON jd.dokter_id = d.id
     ORDER BY d.nama_dokter ASC,
              FIELD(jd.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
              jd.jam_mulai ASC"
);
if ($queryJadwal) {
    while ($row = mysqli_fetch_assoc($queryJadwal)) {
        $jadwalList[] = $row;
    }
}

// REKAP KUOTA TERPAKAI PER JADWAL_ID DAN TANGGAL_KUNJUNGAN (MULAI HARI INI KE DEPAN)
$terpakaiPerJadwalTanggal = [];
$stmtRekapKuota = mysqli_prepare(
    $conn,
    "SELECT jadwal_id, tanggal_kunjungan, COUNT(*) AS terpakai
     FROM janji_temu
     WHERE tanggal_kunjungan >= CURDATE()
       AND status NOT IN ('ditolak', 'dibatalkan', 'tidak_hadir')
     GROUP BY jadwal_id, tanggal_kunjungan"
);
if ($stmtRekapKuota) {
    mysqli_stmt_execute($stmtRekapKuota);
    $resRekapKuota = mysqli_stmt_get_result($stmtRekapKuota);
    while ($rKuota = mysqli_fetch_assoc($resRekapKuota)) {
        $jIdKey = (string) ((int) $rKuota['jadwal_id']);
        $tglKey = (string) $rKuota['tanggal_kunjungan'];
        if (!isset($terpakaiPerJadwalTanggal[$jIdKey])) {
            $terpakaiPerJadwalTanggal[$jIdKey] = [];
        }
        $terpakaiPerJadwalTanggal[$jIdKey][$tglKey] = (int) $rKuota['terpakai'];
    }
    mysqli_stmt_close($stmtRekapKuota);
}

$error = '';
$tanggal_kunjungan = trim($_POST['tanggal_kunjungan'] ?? '');
$jam_kunjungan = trim($_POST['jam_kunjungan'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pasien_id = filter_input(INPUT_POST, 'pasien_id', FILTER_VALIDATE_INT);
    $dokter_id = filter_input(INPUT_POST, 'dokter_id', FILTER_VALIDATE_INT);
    $jadwal_id = filter_input(INPUT_POST, 'jadwal_id', FILTER_VALIDATE_INT);
    $tanggal_kunjungan = trim($_POST['tanggal_kunjungan'] ?? '');
    $jam_input = substr(trim($_POST['jam_kunjungan'] ?? ''), 0, 5);
    $status = 'disetujui';
    $keluhan = trim($_POST['keluhan'] ?? '');
    $catatan_admin = trim($_POST['catatan_admin'] ?? '');

    if (!$pasien_id || $pasien_id < 1) {
        $error = 'Pasien wajib dipilih.';
    } elseif (!$dokter_id || $dokter_id < 1) {
        $error = 'Dokter wajib dipilih.';
    } elseif (!$jadwal_id || $jadwal_id < 1) {
        $error = 'Jadwal praktik wajib dipilih.';
    } elseif ($tanggal_kunjungan === '') {
        $error = 'Tanggal kunjungan wajib diisi.';
    } elseif ($jam_input === '') {
        $error = 'Jam kunjungan wajib diisi.';
    }

    // CEK PASIEN
    if ($error === '') {
        $cekPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE id = ?");
        mysqli_stmt_bind_param($cekPasien, "i", $pasien_id);
        mysqli_stmt_execute($cekPasien);
        if (mysqli_stmt_get_result($cekPasien)->num_rows === 0) {
            $error = 'Data pasien tidak ditemukan.';
        }
        mysqli_stmt_close($cekPasien);
    }

    // CEK DOKTER
    if ($error === '') {
        $cekDokter = mysqli_prepare($conn, "SELECT id FROM dokter WHERE id = ?");
        mysqli_stmt_bind_param($cekDokter, "i", $dokter_id);
        mysqli_stmt_execute($cekDokter);
        if (mysqli_stmt_get_result($cekDokter)->num_rows === 0) {
            $error = 'Data dokter tidak ditemukan.';
        }
        mysqli_stmt_close($cekDokter);
    }

    // CEK JADWAL DOKTER & VALIDASI TANGGAL SESUAI HARI + JAM DALAM RENTANG PRAKTIK
    $jadwalDipilih = null;
    if ($error === '') {
        $cekJadwal = mysqli_prepare(
            $conn,
            "SELECT id, dokter_id, hari, jam_mulai, jam_selesai, kuota, status
             FROM jadwal_dokter
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($cekJadwal, "i", $jadwal_id);
        mysqli_stmt_execute($cekJadwal);
        $jadwalDipilih = mysqli_fetch_assoc(mysqli_stmt_get_result($cekJadwal));
        mysqli_stmt_close($cekJadwal);

        if (!$jadwalDipilih) {
            $error = 'Jadwal praktik tidak ditemukan.';
        } elseif ((int) $jadwalDipilih['dokter_id'] !== $dokter_id) {
            $error = 'Jadwal praktik harus milik dokter yang sama dengan dokter yang dipilih.';
        } elseif (($jadwalDipilih['status'] ?? '') !== 'tersedia') {
            $error = 'Jadwal praktik tersebut sedang tidak tersedia.';
        } else {
            $hariJadwal = (string) ($jadwalDipilih['hari'] ?? '');
            $nomorHariTarget = $mapHariKeNomor[$hariJadwal] ?? 0;
            $jamMulaiNorm = substr((string) $jadwalDipilih['jam_mulai'], 0, 5);
            $jamSelesaiNorm = substr((string) $jadwalDipilih['jam_selesai'], 0, 5);

            $tglObj = DateTime::createFromFormat('Y-m-d', $tanggal_kunjungan);
            $tglValidFormat = $tglObj && $tglObj->format('Y-m-d') === $tanggal_kunjungan;

            $jamObj = DateTime::createFromFormat('H:i', $jam_input);
            $jamValidFormat = $jamObj && $jamObj->format('H:i') === $jam_input;

            if ($nomorHariTarget === 0) {
                $error = 'Hari jadwal praktik tidak valid.';
            } elseif (!$tglValidFormat) {
                $error = 'Format tanggal kunjungan tidak valid.';
            } elseif ($tanggal_kunjungan < date('Y-m-d')) {
                $error = 'Tanggal kunjungan tidak boleh kurang dari hari ini.';
            } elseif ((int) date('N', strtotime($tanggal_kunjungan)) !== $nomorHariTarget) {
                $hariDipilihLabel = $mapHari[(int) date('N', strtotime($tanggal_kunjungan))] ?? '';
                $error = "Tanggal yang dipilih jatuh pada hari {$hariDipilihLabel}. Pilih tanggal yang jatuh pada hari {$hariJadwal}.";
            } elseif (!$jamValidFormat) {
                $error = 'Format jam kunjungan tidak valid.';
            } elseif ($jam_input < $jamMulaiNorm || $jam_input > $jamSelesaiNorm) {
                $error = "Jam kunjungan harus berada dalam rentang jadwal praktik ({$jamMulaiNorm} - {$jamSelesaiNorm} WIB).";
            } else {
                $jam_kunjungan = $jam_input;
            }
        }
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            $cekDokterBooked = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS aktif
                 FROM janji_temu
                 WHERE pasien_id = ?
                   AND dokter_id = ?
                   AND status NOT IN ('selesai', 'dibatalkan', 'ditolak', 'tidak_hadir')"
            );
            if (!$cekDokterBooked) {
                throw new Exception('Gagal memeriksa status booking dokter.');
            }
            mysqli_stmt_bind_param($cekDokterBooked, "ii", $pasien_id, $dokter_id);
            mysqli_stmt_execute($cekDokterBooked);
            $aktifDokter = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekDokterBooked))['aktif'] ?? 0);
            mysqli_stmt_close($cekDokterBooked);

            if ($aktifDokter > 0) {
                throw new Exception('DOKTER_SUDAH_DIBOOKING');
            }

            $lockJadwal = mysqli_prepare(
                $conn,
                "SELECT id, kuota, status FROM jadwal_dokter WHERE id = ? FOR UPDATE"
            );
            if (!$lockJadwal) {
                throw new Exception('Gagal mengunci data jadwal.');
            }
            mysqli_stmt_bind_param($lockJadwal, "i", $jadwal_id);
            mysqli_stmt_execute($lockJadwal);
            $jadwalTerkunci = mysqli_fetch_assoc(mysqli_stmt_get_result($lockJadwal));
            mysqli_stmt_close($lockJadwal);

            if (($jadwalTerkunci['status'] ?? '') !== 'tersedia') {
                throw new Exception('DOKTER_SUDAH_DIBOOKING');
            }

            $kuotaMaks = (int) ($jadwalTerkunci['kuota'] ?? 0);
            if ($kuotaMaks > 0) {
                $cekKuota = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS terpakai
                     FROM janji_temu
                     WHERE jadwal_id = ?
                       AND tanggal_kunjungan = ?
                       AND status NOT IN ('ditolak', 'dibatalkan', 'tidak_hadir')"
                );
                if (!$cekKuota) {
                    throw new Exception('Gagal memeriksa sisa kuota.');
                }
                mysqli_stmt_bind_param($cekKuota, "is", $jadwal_id, $tanggal_kunjungan);
                mysqli_stmt_execute($cekKuota);
                $terpakai = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekKuota))['terpakai'] ?? 0);
                mysqli_stmt_close($cekKuota);

                if ($terpakai >= $kuotaMaks) {
                    throw new Exception('KUOTA_PENUH');
                }
            }

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO janji_temu
                    (pasien_id, dokter_id, jadwal_id, tanggal_kunjungan, jam_kunjungan, keluhan, status, catatan_admin)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if (!$stmt) {
                throw new Exception('Gagal menyiapkan query janji temu.');
            }

            $keluhanSimpan = $keluhan !== '' ? $keluhan : null;
            $catatanSimpan = $catatan_admin !== '' ? $catatan_admin : null;
            $jamSimpan = strlen($jam_kunjungan) === 5 ? $jam_kunjungan . ':00' : $jam_kunjungan;

            mysqli_stmt_bind_param(
                $stmt,
                "iiisssss",
                $pasien_id,
                $dokter_id,
                $jadwal_id,
                $tanggal_kunjungan,
                $jamSimpan,
                $keluhanSimpan,
                $status,
                $catatanSimpan
            );

            if (!mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                throw new Exception('Gagal menyimpan data janji temu.');
            }
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Janji temu berhasil ditambahkan.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if ($e->getMessage() === 'DOKTER_SUDAH_DIBOOKING') {
                $error = 'Pasien tersebut sudah memiliki booking aktif dengan dokter ini.';
            } elseif ($e->getMessage() === 'KUOTA_PENUH') {
                $error = 'Kuota pasien pada jadwal dan tanggal tersebut sudah penuh.';
            } else {
                $error = 'Gagal menyimpan data janji temu. Silakan coba lagi.';
            }
        }
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Menyimpan',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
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

                <span class="heading-label d-block">MANAJEMEN DATA</span>
                <h2>Tambah Janji Temu</h2>
                <p>Daftarkan jadwal kunjungan pasien baru ke dokter yang tersedia.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-calendar-plus"></i>
                        <h6>Informasi Janji Temu</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Pasien</label>
                            <select
                                name="pasien_id"
                                id="selectPasien"
                                class="form-select"
                                data-booked-dokter='<?= htmlspecialchars(json_encode($dokterDibookingPerPasien, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                                required
                            >
                                <option value="">Pilih pasien</option>
                                <?php foreach ($pasienList as $p): ?>
                                    <option
                                        value="<?= (int) $p['id']; ?>"
                                        <?= ((int) ($_POST['pasien_id'] ?? 0) === (int) $p['id']) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($p['nama']); ?>
                                        <?= !empty($p['email']) ? ' (' . htmlspecialchars($p['email']) . ')' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Dokter</label>
                            <select name="dokter_id" id="selectDokter" class="form-select" required>
                                <option value="">Pilih dokter</option>
                                <?php foreach ($dokterList as $d): ?>
                                    <?php
                                    $dId = (int) $d['id'];
                                    $globalTidakTersedia = ((int) ($d['jumlah_jadwal_tersedia'] ?? 0) === 0);
                                    ?>
                                    <option
                                        value="<?= $dId; ?>"
                                        <?= $globalTidakTersedia ? 'data-global-tidak-tersedia="1" data-tidak-tersedia="1"' : ''; ?>
                                        <?= (!$globalTidakTersedia && (int) ($_POST['dokter_id'] ?? 0) === $dId) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($d['nama_dokter']); ?>
                                        <?= !empty($d['nama_spesialisasi']) ? ' - ' . htmlspecialchars($d['nama_spesialisasi']) : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jadwal Praktik</label>
                            <select
                                name="jadwal_id"
                                id="selectJadwal"
                                class="form-select"
                                data-terpakai='<?= htmlspecialchars(json_encode($terpakaiPerJadwalTanggal, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                                required
                            >
                                <option value="">Pilih jadwal praktik</option>
                                <?php foreach ($jadwalList as $jd): ?>
                                    <?php
                                    $jdId = (int) $jd['id'];
                                    $jdDokterId = (int) $jd['dokter_id'];
                                    $jamMulaiLabel = substr((string) $jd['jam_mulai'], 0, 5);
                                    $jamSelesaiLabel = substr((string) $jd['jam_selesai'], 0, 5);
                                    $jadwalTersedia = (($jd['status'] ?? '') === 'tersedia');
                                    ?>
                                    <option
                                        value="<?= $jdId; ?>"
                                        data-dokter-id="<?= $jdDokterId; ?>"
                                        data-hari="<?= htmlspecialchars($jd['hari']); ?>"
                                        data-jam-mulai="<?= htmlspecialchars($jamMulaiLabel); ?>"
                                        data-jam-selesai="<?= htmlspecialchars($jamSelesaiLabel); ?>"
                                        data-kuota="<?= (int) $jd['kuota']; ?>"
                                        <?= !$jadwalTersedia ? 'data-global-tidak-tersedia="1" data-tidak-tersedia="1"' : ''; ?>
                                        <?= ($jadwalTersedia && (int) ($_POST['jadwal_id'] ?? 0) === $jdId) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($jd['nama_dokter']); ?> &bull;
                                        <?= htmlspecialchars($jd['hari']); ?>
                                        (<?= htmlspecialchars($jamMulaiLabel . ' - ' . $jamSelesaiLabel); ?>)
                                        [Kuota: <?= (int) $jd['kuota']; ?>]
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-text text-muted" id="infoJadwalDipilih">
                                Pilih dokter terlebih dahulu agar jadwal yang tampil sesuai dokternya.
                            </small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <input type="hidden" name="status" value="disetujui">
                            <input
                                type="text"
                                class="form-control"
                                value="Disetujui"
                                readonly
                            >
                            <small class="form-text text-muted">
                                Janji temu yang dibuat oleh admin otomatis berstatus Disetujui.
                            </small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tanggal Kunjungan</label>
                            <input
                                type="date"
                                name="tanggal_kunjungan"
                                id="inputTanggal"
                                class="form-control"
                                min="<?= date('Y-m-d'); ?>"
                                value="<?= htmlspecialchars($tanggal_kunjungan); ?>"
                                required
                            >
                            <small class="form-text text-muted" id="infoHariTanggal">
                                Pilih jadwal praktik terlebih dahulu untuk menentukan hari kunjungan.
                            </small>
                            <div class="mt-1">
                                <small class="form-text fw-semibold" id="infoSisaKuota"></small>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Kunjungan</label>
                            <input
                                type="time"
                                name="jam_kunjungan"
                                id="inputJam"
                                class="form-control"
                                value="<?= htmlspecialchars(substr($jam_kunjungan, 0, 5)); ?>"
                                required
                            >
                            <small class="form-text text-muted" id="infoRentangJam">
                                Pilih jadwal praktik terlebih dahulu untuk melihat rentang jam.
                            </small>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Keluhan Pasien (Opsional)</label>
                            <textarea
                                name="keluhan"
                                class="form-control"
                                rows="3"
                                placeholder="Tuliskan keluhan awal atau gejala yang dirasakan pasien..."
                            ><?= htmlspecialchars($_POST['keluhan'] ?? ''); ?></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Catatan Admin (Opsional)</label>
                            <textarea
                                name="catatan_admin"
                                class="form-control"
                                rows="3"
                                placeholder="Catatan internal atau informasi tambahan untuk pasien..."
                            ><?= htmlspecialchars($_POST['catatan_admin'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" id="btnSimpanBooking" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Janji Temu
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
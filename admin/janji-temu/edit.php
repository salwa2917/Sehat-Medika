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

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID janji temu tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA JANJI TEMU
|--------------------------------------------------------------------------
*/
$query = "
    SELECT
        j.*,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        s.nama_spesialisasi
    FROM janji_temu j
    INNER JOIN pasien p ON j.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
    WHERE j.id = ?
";

$stmt = mysqli_prepare($conn, $query);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat mengambil data janji temu.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$janji = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$janji) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data janji temu tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

// DAFTAR DOKTER YANG SUDAH DIBOOKING OLEH JANJI TEMU LAIN
$dokterDibookingIds = [];
$stmtDokBooked = mysqli_prepare(
    $conn,
    "SELECT DISTINCT dokter_id
     FROM janji_temu
     WHERE id != ?
       AND status IN ('menunggu', 'disetujui')"
);
if ($stmtDokBooked) {
    mysqli_stmt_bind_param($stmtDokBooked, "i", $id);
    mysqli_stmt_execute($stmtDokBooked);
    $resDokBooked = mysqli_stmt_get_result($stmtDokBooked);
    while ($rBooked = mysqli_fetch_assoc($resDokBooked)) {
        $dokterDibookingIds[] = (int) $rBooked['dokter_id'];
    }
    mysqli_stmt_close($stmtDokBooked);
}

// AMBIL DAFTAR PASIEN
$pasienList = [];
$queryPasien = mysqli_query(
    $conn,
    "SELECT p.id, u.nama, u.email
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
$jadwalLamaId = (int) ($janji['jadwal_id'] ?? $janji['id_jadwal'] ?? 0);
$jadwalList = [];
$queryJadwalList = mysqli_query(
    $conn,
    "SELECT jd.id, jd.dokter_id, jd.hari, jd.jam_mulai, jd.jam_selesai, jd.kuota, jd.status, d.nama_dokter
     FROM jadwal_dokter jd
     INNER JOIN dokter d ON jd.dokter_id = d.id
     ORDER BY d.nama_dokter ASC,
              FIELD(jd.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
              jd.jam_mulai ASC"
);
if ($queryJadwalList) {
    while ($row = mysqli_fetch_assoc($queryJadwalList)) {
        $jadwalList[] = $row;
    }
}

// REKAP KUOTA TERPAKAI PER JADWAL_ID DAN TANGGAL_KUNJUNGAN (KECUALI JANJI TEMU INI SENDIRI)
$terpakaiPerJadwalTanggal = [];
$stmtRekapKuota = mysqli_prepare(
    $conn,
    "SELECT jadwal_id, tanggal_kunjungan, COUNT(*) AS terpakai
     FROM janji_temu
     WHERE id != ?
       AND status NOT IN ('ditolak', 'dibatalkan')
     GROUP BY jadwal_id, tanggal_kunjungan"
);
if ($stmtRekapKuota) {
    mysqli_stmt_bind_param($stmtRekapKuota, "i", $id);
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

// NOTIFIKASI BELUM DIBACA ADMIN
$userId = (int) ($_SESSION['user_id'] ?? 0);
$totalNotifikasi = 0;

$stmtNotifCount = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ? AND status = 'belum_dibaca'"
);

if ($stmtNotifCount) {
    mysqli_stmt_bind_param($stmtNotifCount, "i", $userId);
    mysqli_stmt_execute($stmtNotifCount);
    $dataNotifCount = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtNotifCount));
    $totalNotifikasi = (int) ($dataNotifCount['total'] ?? 0);
    mysqli_stmt_close($stmtNotifCount);
}

$pasienId = (int) ($janji['pasien_id'] ?? $janji['id_pasien'] ?? 0);
$dokterId = (int) ($janji['dokter_id'] ?? $janji['id_dokter'] ?? 0);
$dokterLamaId = $dokterId;
$jadwalId = (int) ($janji['jadwal_id'] ?? $janji['id_jadwal'] ?? 0);

if ($dokterId < 1 && !empty($janji['nama_dokter'])) {
    foreach ($dokterList as $dItem) {
        if (strcasecmp(trim($dItem['nama_dokter']), trim($janji['nama_dokter'])) === 0) {
            $dokterId = (int) $dItem['id'];
            $dokterLamaId = $dokterId;
            break;
        }
    }
}

$tanggalKunjungan = (string) ($janji['tanggal_kunjungan'] ?? '');
$jamKunjungan = substr((string) ($janji['jam_kunjungan'] ?? ''), 0, 5);
$keluhan = (string) ($janji['keluhan'] ?? '');
$status = (string) ($janji['status'] ?? 'menunggu');
$catatanAdmin = (string) ($janji['catatan_admin'] ?? '');
$error = '';

$allowedStatus = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dibatalkan',
    'selesai',
];

function sinkronStatusJadwalDokter(mysqli $conn, int $targetDokterId): void
{
    if ($targetDokterId < 1) {
        return;
    }

    $stmtCekAktif = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS aktif
         FROM janji_temu
         WHERE dokter_id = ?
           AND status IN ('menunggu', 'disetujui')"
    );
    if (!$stmtCekAktif) {
        throw new Exception('Gagal memeriksa status aktif dokter.');
    }
    mysqli_stmt_bind_param($stmtCekAktif, "i", $targetDokterId);
    mysqli_stmt_execute($stmtCekAktif);
    $jumlahAktif = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCekAktif))['aktif'] ?? 0);
    mysqli_stmt_close($stmtCekAktif);

    $statusJadwalBaru = $jumlahAktif > 0 ? 'tidak_tersedia' : 'tersedia';
    $stmtUpdJadwal = mysqli_prepare(
        $conn,
        "UPDATE jadwal_dokter
         SET status = ?
         WHERE dokter_id = ?"
    );
    if (!$stmtUpdJadwal) {
        throw new Exception('Gagal menyiapkan sinkronisasi status jadwal dokter.');
    }
    mysqli_stmt_bind_param($stmtUpdJadwal, "si", $statusJadwalBaru, $targetDokterId);
    if (!mysqli_stmt_execute($stmtUpdJadwal)) {
        mysqli_stmt_close($stmtUpdJadwal);
        throw new Exception('Gagal menyinkronkan status jadwal dokter.');
    }
    mysqli_stmt_close($stmtUpdJadwal);
}

/*
|--------------------------------------------------------------------------
| PROSES UPDATE
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pasienBaru = filter_input(INPUT_POST, 'pasien_id', FILTER_VALIDATE_INT);
    $dokterBaru = filter_input(INPUT_POST, 'dokter_id', FILTER_VALIDATE_INT);
    $jadwalBaru = filter_input(INPUT_POST, 'jadwal_id', FILTER_VALIDATE_INT);
    $tanggalBaru = trim($_POST['tanggal_kunjungan'] ?? '');
    $jamBaru = trim($_POST['jam_kunjungan'] ?? '');
    $keluhanBaru = trim($_POST['keluhan'] ?? '');
    $statusBaru = trim($_POST['status'] ?? '');
    $catatanBaru = trim($_POST['catatan_admin'] ?? '');

    if (!$pasienBaru || $pasienBaru < 1) {
        $error = 'Pasien wajib dipilih.';
    } elseif (!$dokterBaru || $dokterBaru < 1) {
        $error = 'Dokter wajib dipilih.';
    } elseif (!$jadwalBaru || $jadwalBaru < 1) {
        $error = 'Jadwal praktik wajib dipilih.';
    } elseif (!in_array($statusBaru, $allowedStatus, true)) {
        $error = 'Status janji temu tidak valid.';
    } elseif ($statusBaru === 'ditolak' && $catatanBaru === '') {
        $error = 'Catatan wajib diisi jika janji temu ditolak.';
    } elseif ($status === 'selesai' && $statusBaru !== 'selesai') {
        $error = 'Janji temu yang sudah selesai tidak dapat diubah ke status lain.';
    } elseif ($status === 'dibatalkan' && $statusBaru !== 'dibatalkan') {
        $error = 'Janji temu yang sudah dibatalkan tidak dapat diaktifkan kembali.';
    }

    // CEK PASIEN
    if ($error === '') {
        $cekPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE id = ?");
        mysqli_stmt_bind_param($cekPasien, "i", $pasienBaru);
        mysqli_stmt_execute($cekPasien);
        if (mysqli_stmt_get_result($cekPasien)->num_rows === 0) {
            $error = 'Data pasien tidak ditemukan.';
        }
        mysqli_stmt_close($cekPasien);
    }

    // CEK DOKTER
    if ($error === '') {
        $cekDokter = mysqli_prepare($conn, "SELECT id FROM dokter WHERE id = ?");
        mysqli_stmt_bind_param($cekDokter, "i", $dokterBaru);
        mysqli_stmt_execute($cekDokter);
        if (mysqli_stmt_get_result($cekDokter)->num_rows === 0) {
            $error = 'Data dokter tidak ditemukan.';
        }
        mysqli_stmt_close($cekDokter);
    }

    // CEK JADWAL DOKTER & OTOMATIS PAKSA TANGGAL + JAM MENGIKUTI JADWAL PRAKTIK
    if ($error === '') {
        $cekJadwal = mysqli_prepare(
            $conn,
            "SELECT id, dokter_id, hari, jam_mulai, jam_selesai, kuota, status
             FROM jadwal_dokter
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($cekJadwal, "i", $jadwalBaru);
        mysqli_stmt_execute($cekJadwal);
        $jadwalDipilih = mysqli_fetch_assoc(mysqli_stmt_get_result($cekJadwal));
        mysqli_stmt_close($cekJadwal);

        $jadwalDiganti = (
            (int) $jadwalBaru !== (int) $janji['jadwal_id'] ||
            (int) $dokterBaru !== (int) $janji['dokter_id']
        );

        if (!$jadwalDipilih) {
            $error = 'Jadwal praktik tidak ditemukan.';
        } elseif ((int) $jadwalDipilih['dokter_id'] !== $dokterBaru) {
            $error = 'Jadwal praktik harus milik dokter yang sama dengan dokter yang dipilih.';
        } elseif ($jadwalDiganti && ($jadwalDipilih['status'] ?? '') !== 'tersedia') {
            $error = 'Dokter dan jadwal praktik tersebut sedang tidak tersedia.';
        } else {
            $hariJadwal = (string) ($jadwalDipilih['hari'] ?? '');
            $nomorHariTarget = $mapHariKeNomor[$hariJadwal] ?? 0;
            $jamMulaiNorm = substr((string) $jadwalDipilih['jam_mulai'], 0, 5);
            $jamSelesaiNorm = substr((string) $jadwalDipilih['jam_selesai'], 0, 5);

            if ($nomorHariTarget === 0) {
                $error = 'Hari jadwal praktik tidak valid.';
            } else {
                $tglLama = (string) ($janji['tanggal_kunjungan'] ?? '');
                $jamLama = substr((string) ($janji['jam_kunjungan'] ?? ''), 0, 5);
                $hariTglLama = $tglLama !== '' ? ($mapHari[(int) date('N', strtotime($tglLama))] ?? '') : '';

                if (!$jadwalDiganti && $tglLama !== '' && $hariTglLama === $hariJadwal) {
                    $tanggalBaru = $tglLama;
                    $jamBaru = ($jamLama >= $jamMulaiNorm && $jamLama <= $jamSelesaiNorm)
                        ? $jamLama
                        : $jamMulaiNorm;
                } else {
                    $nomorHariSekarang = (int) date('N');
                    $selisihHari = ($nomorHariTarget - $nomorHariSekarang + 7) % 7;

                    if ($selisihHari === 0 && date('H:i') > $jamMulaiNorm) {
                        $selisihHari = 7;
                    }

                    $tanggalBaru = date('Y-m-d', strtotime("+{$selisihHari} days"));
                    $jamBaru = $jamMulaiNorm;
                }
            }
        }
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            if (in_array($statusBaru, ['menunggu', 'disetujui'], true)) {
                $cekDokterBooked = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS aktif
                     FROM janji_temu
                     WHERE dokter_id = ?
                       AND id != ?
                       AND status IN ('menunggu', 'disetujui')"
                );
                if (!$cekDokterBooked) {
                    throw new Exception('Gagal memeriksa status booking dokter.');
                }
                mysqli_stmt_bind_param($cekDokterBooked, "ii", $dokterBaru, $id);
                mysqli_stmt_execute($cekDokterBooked);
                $aktifDokterLain = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekDokterBooked))['aktif'] ?? 0);
                mysqli_stmt_close($cekDokterBooked);

                if ($aktifDokterLain > 0) {
                    throw new Exception('DOKTER_SUDAH_DIBOOKING');
                }
            }

            if (!in_array($statusBaru, ['ditolak', 'dibatalkan'], true)) {
                $lockJadwal = mysqli_prepare(
                    $conn,
                    "SELECT id, kuota FROM jadwal_dokter WHERE id = ? FOR UPDATE"
                );
                if (!$lockJadwal) {
                    throw new Exception('Gagal mengunci data jadwal.');
                }
                mysqli_stmt_bind_param($lockJadwal, "i", $jadwalBaru);
                mysqli_stmt_execute($lockJadwal);
                $jadwalTerkunci = mysqli_fetch_assoc(mysqli_stmt_get_result($lockJadwal));
                mysqli_stmt_close($lockJadwal);

                $kuotaMaks = (int) ($jadwalTerkunci['kuota'] ?? 0);
                if ($kuotaMaks > 0) {
                    $cekKuota = mysqli_prepare(
                        $conn,
                        "SELECT COUNT(*) AS terpakai
                         FROM janji_temu
                         WHERE jadwal_id = ?
                           AND tanggal_kunjungan = ?
                           AND id != ?
                           AND status NOT IN ('ditolak', 'dibatalkan')"
                    );
                    if (!$cekKuota) {
                        throw new Exception('Gagal memeriksa sisa kuota.');
                    }
                    mysqli_stmt_bind_param($cekKuota, "isi", $jadwalBaru, $tanggalBaru, $id);
                    mysqli_stmt_execute($cekKuota);
                    $terpakai = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekKuota))['terpakai'] ?? 0);
                    mysqli_stmt_close($cekKuota);

                    if ($terpakai >= $kuotaMaks) {
                        throw new Exception('KUOTA_PENUH');
                    }
                }
            }

            $keluhanSimpan = $keluhanBaru !== '' ? $keluhanBaru : null;
            $catatanSimpan = $catatanBaru !== '' ? $catatanBaru : null;
            $jamSimpan = strlen($jamBaru) === 5 ? $jamBaru . ':00' : $jamBaru;

            $update = mysqli_prepare(
                $conn,
                "UPDATE janji_temu
                 SET pasien_id = ?,
                     dokter_id = ?,
                     jadwal_id = ?,
                     tanggal_kunjungan = ?,
                     jam_kunjungan = ?,
                     keluhan = ?,
                     status = ?,
                     catatan_admin = ?
                 WHERE id = ?"
            );

            if (!$update) {
                throw new Exception('Gagal menyiapkan query update janji temu.');
            }

            mysqli_stmt_bind_param(
                $update,
                "iiisssssi",
                $pasienBaru,
                $dokterBaru,
                $jadwalBaru,
                $tanggalBaru,
                $jamSimpan,
                $keluhanSimpan,
                $statusBaru,
                $catatanSimpan,
                $id
            );

            if (!mysqli_stmt_execute($update)) {
                mysqli_stmt_close($update);
                throw new Exception('Gagal memperbarui data janji temu.');
            }
            mysqli_stmt_close($update);

            // SINKRONKAN STATUS JADWAL DOKTER (TIDAK TERSEDIA / TERSEDIA)
            sinkronStatusJadwalDokter($conn, (int) $dokterBaru);
            if ($dokterLamaId > 0 && $dokterLamaId !== (int) $dokterBaru) {
                sinkronStatusJadwalDokter($conn, $dokterLamaId);
            }

            $stmtDok = mysqli_prepare($conn, "SELECT nama_dokter FROM dokter WHERE id = ?");
            $namaDokterBaru = $janji['nama_dokter'];
            if ($stmtDok) {
                mysqli_stmt_bind_param($stmtDok, "i", $dokterBaru);
                mysqli_stmt_execute($stmtDok);
                $dataDok = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtDok));
                if (!empty($dataDok['nama_dokter'])) {
                    $namaDokterBaru = $dataDok['nama_dokter'];
                }
                mysqli_stmt_close($stmtDok);
            }

            $judul = '';
            $pesanNotif = '';
            $tglLabel = date('d-m-Y', strtotime($tanggalBaru));
            $jamLabel = date('H:i', strtotime($jamSimpan));

            if ($statusBaru === 'disetujui') {
                $judul = 'Janji Temu Disetujui';
                $pesanNotif = "Janji temu Anda dengan {$namaDokterBaru} pada {$tglLabel} pukul {$jamLabel} WIB telah disetujui.";
            } elseif ($statusBaru === 'ditolak') {
                $judul = 'Janji Temu Ditolak';
                $pesanNotif = "Janji temu Anda dengan {$namaDokterBaru} pada {$tglLabel} tidak dapat diproses."
                    . ($catatanBaru !== '' ? " Alasan: {$catatanBaru}" : '');
            } elseif ($statusBaru === 'dibatalkan') {
                $judul = 'Janji Temu Dibatalkan';
                $pesanNotif = "Janji temu Anda dengan {$namaDokterBaru} pada {$tglLabel} telah dibatalkan.";
            } elseif ($statusBaru === 'selesai') {
                $judul = 'Kunjungan Selesai';
                $pesanNotif = "Kunjungan Anda dengan {$namaDokterBaru} pada {$tglLabel} telah ditandai sebagai selesai.";
            }

            if ($judul !== '') {
                $stmtUser = mysqli_prepare($conn, "SELECT user_id FROM pasien WHERE id = ?");
                if ($stmtUser) {
                    mysqli_stmt_bind_param($stmtUser, "i", $pasienBaru);
                    mysqli_stmt_execute($stmtUser);
                    $dataUser = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUser));
                    mysqli_stmt_close($stmtUser);

                    if ($dataUser && !empty($dataUser['user_id'])) {
                        $userIdPasien = (int) $dataUser['user_id'];
                        $stmtInsertNotif = mysqli_prepare(
                            $conn,
                            "INSERT INTO notifikasi (user_id, judul, pesan, status)
                             VALUES (?, ?, ?, 'belum_dibaca')"
                        );

                        if ($stmtInsertNotif) {
                            mysqli_stmt_bind_param($stmtInsertNotif, "iss", $userIdPasien, $judul, $pesanNotif);
                            if (!mysqli_stmt_execute($stmtInsertNotif)) {
                                mysqli_stmt_close($stmtInsertNotif);
                                throw new Exception('Gagal mengirim notifikasi ke pasien.');
                            }
                            mysqli_stmt_close($stmtInsertNotif);
                        }
                    }
                }
            }

            mysqli_commit($conn);
            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data janji temu dan status ketersediaan dokter berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if ($e->getMessage() === 'DOKTER_SUDAH_DIBOOKING') {
                $error = 'Dokter tersebut sudah dibooking dan saat ini berstatus Tidak Tersedia.';
            } elseif ($e->getMessage() === 'KUOTA_PENUH') {
                $error = 'Kuota pasien pada jadwal dan tanggal tersebut sudah penuh.';
            } else {
                $error = 'Data janji temu gagal diperbarui. Silakan coba lagi.';
            }
        }
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Memperbarui',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
    }

    if ($pasienBaru) {
        $pasienId = (int) $pasienBaru;
    }
    if ($dokterBaru) {
        $dokterId = (int) $dokterBaru;
    }
    if ($jadwalBaru) {
        $jadwalId = (int) $jadwalBaru;
    }
    if ($tanggalBaru !== '') {
        $tanggalKunjungan = $tanggalBaru;
    }
    if ($jamBaru !== '') {
        $jamKunjungan = substr($jamBaru, 0, 5);
    }
    $keluhan = $keluhanBaru;
    if (in_array($statusBaru, $allowedStatus, true)) {
        $status = $statusBaru;
    }
    $catatanAdmin = $catatanBaru;
}

$statusClassMap = [
    'menunggu'   => 'status-menunggu',
    'disetujui'  => 'status-disetujui',
    'selesai'    => 'status-selesai',
    'ditolak'    => 'status-ditolak',
    'dibatalkan' => 'status-dibatalkan',
];
$statusBadgeClass = $statusClassMap[$status] ?? 'status-dibatalkan';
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

                <span class="heading-label d-block">MANAJEMEN DATA</span>
                <h2>Kelola Janji Temu #<?= (int) $id; ?></h2>
                <p>Perbarui ringkasan jadwal, status, dan catatan admin untuk janji temu pasien.</p>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="show.php?id=<?= (int) $id; ?>" class="btn-outline-custom">
                    <i class="bi bi-eye"></i>
                    Detail
                </a>
            </div>
        </div>

        <form method="POST">
            <div class="row g-4">

                <!-- RINGKASAN JANJI TEMU (BISA DIEDIT) -->
                <div class="col-lg-6 fade-up">
                    <div class="form-card h-100">
                        <div class="form-section">
                            <div class="form-section-title">
                                <i class="bi bi-calendar2-check-fill"></i>
                                <h6>Ringkasan Janji Temu</h6>
                            </div>

                            <p class="text-muted small mb-3">
                                Status saat ini:
                                <span class="status <?= htmlspecialchars($statusBadgeClass); ?>">
                                    <?= htmlspecialchars(ucfirst($status)); ?>
                                </span>
                            </p>

                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Pasien <span class="text-danger">*</span></label>
                                    <select name="pasien_id" class="form-select" required>
                                        <option value="">Pilih pasien</option>
                                        <?php foreach ($pasienList as $p): ?>
                                            <?php $pId = (int) $p['id']; ?>
                                            <option
                                                value="<?= $pId; ?>"
                                                <?= ($pasienId === $pId) ? 'selected' : ''; ?>
                                            >
                                                <?= htmlspecialchars($p['nama']); ?>
                                                <?= !empty($p['email']) ? ' (' . htmlspecialchars($p['email']) . ')' : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Dokter <span class="text-danger">*</span></label>
                                    <select name="dokter_id" id="selectDokter" class="form-select" required>
                                        <option value="">Pilih dokter</option>
                                        <?php foreach ($dokterList as $d): ?>
                                            <?php
                                            $dId = (int) $d['id'];
                                            $dokterTidakTersedia = ($dId !== $dokterLamaId)
                                                && (
                                                    in_array($dId, $dokterDibookingIds, true)
                                                    || ((int) ($d['jumlah_jadwal_tersedia'] ?? 0) === 0)
                                                );
                                            ?>
                                            <option
                                                value="<?= $dId; ?>"
                                                <?= ($dokterId === $dId) ? 'selected' : ''; ?>
                                                <?= $dokterTidakTersedia ? 'data-tidak-tersedia="1" disabled' : ''; ?>
                                            >
                                                <?= htmlspecialchars($d['nama_dokter']); ?>
                                                <?= !empty($d['nama_spesialisasi']) ? ' - ' . htmlspecialchars($d['nama_spesialisasi']) : ''; ?>
                                                <?= $dokterTidakTersedia ? ' [Tidak Tersedia]' : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">
                                        Dokter yang sudah dibooking pasien lain otomatis berstatus Tidak Tersedia.
                                    </small>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Jadwal Praktik <span class="text-danger">*</span></label>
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
                                            $tersedia = ((($jd['status'] ?? '') === 'tersedia') && !in_array($jdDokterId, $dokterDibookingIds, true))
                                                || ($jdId === $jadwalLamaId);
                                            $labelStatusJadwal = !$tersedia ? ' [Tidak Tersedia]' : '';
                                            ?>
                                            <option
                                                value="<?= $jdId; ?>"
                                                data-dokter-id="<?= $jdDokterId; ?>"
                                                data-hari="<?= htmlspecialchars($jd['hari']); ?>"
                                                data-jam-mulai="<?= htmlspecialchars($jamMulaiLabel); ?>"
                                                data-jam-selesai="<?= htmlspecialchars($jamSelesaiLabel); ?>"
                                                data-kuota="<?= (int) $jd['kuota']; ?>"
                                                <?= ($jadwalId === $jdId) ? 'selected' : ''; ?>
                                                <?= !$tersedia ? 'data-tidak-tersedia="1" disabled' : ''; ?>
                                            >
                                                <?= htmlspecialchars($jd['nama_dokter']); ?> &bull;
                                                <?= htmlspecialchars($jd['hari']); ?>
                                                (<?= htmlspecialchars($jamMulaiLabel . ' - ' . $jamSelesaiLabel); ?>)
                                                [Kuota: <?= (int) $jd['kuota']; ?>]<?= htmlspecialchars($labelStatusJadwal); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted" id="infoJadwalDipilih"></small>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Tanggal Kunjungan <span class="text-danger">*</span></label>
                                    <input
                                        type="date"
                                        name="tanggal_kunjungan"
                                        id="inputTanggal"
                                        class="form-control"
                                        value="<?= htmlspecialchars($tanggalKunjungan); ?>"
                                        readonly
                                        tabindex="-1"
                                        required
                                    >
                                    <small class="form-text text-muted" id="infoHariTanggal">
                                        Otomatis mengikuti hari jadwal praktik yang dipilih.
                                    </small>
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
                                        value="<?= htmlspecialchars($jamKunjungan); ?>"
                                        readonly
                                        tabindex="-1"
                                        required
                                    >
                                    <small class="form-text text-muted" id="infoRentangJam">
                                        Otomatis mengikuti jam mulai jadwal praktik yang dipilih.
                                    </small>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Keluhan Pasien</label>
                                    <textarea
                                        name="keluhan"
                                        class="form-control"
                                        rows="4"
                                        placeholder="Keluhan awal atau gejala yang dirasakan pasien..."
                                    ><?= htmlspecialchars($keluhan); ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STATUS & CATATAN ADMIN -->
                <div class="col-lg-6 fade-up">
                    <div class="form-card h-100 d-flex flex-column justify-content-between">
                        <div class="form-section">
                            <div class="form-section-title">
                                <i class="bi bi-sliders"></i>
                                <h6>Status & Catatan Admin</h6>
                            </div>

                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">
                                        Status Janji Temu <span class="text-danger">*</span>
                                    </label>
                                    <select name="status" id="selectStatus" class="form-select" required>
                                        <option value="menunggu" <?= $status === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                        <option value="disetujui" <?= $status === 'disetujui' ? 'selected' : ''; ?>>Disetujui</option>
                                        <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                                        <option value="dibatalkan" <?= $status === 'dibatalkan' ? 'selected' : ''; ?>>Dibatalkan</option>
                                        <option value="selesai" <?= $status === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Catatan Admin</label>
                                    <textarea
                                        name="catatan_admin"
                                        class="form-control"
                                        rows="6"
                                        placeholder="Tambahkan catatan atau instruksi untuk pasien..."
                                    ><?= htmlspecialchars($catatanAdmin); ?></textarea>
                                    <small class="form-text">
                                        Wajib diisi jika status diubah menjadi <strong>Ditolak</strong> sebagai alasan penolakan.
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div class="form-actions">
                            <a href="index.php" class="btn-outline-custom">
                                Batal
                            </a>

                            <button type="submit" id="btnSimpanBooking" class="btn-primary-custom">
                                <i class="bi bi-save"></i>
                                Simpan Perubahan
                            </button>
                        </div>
                    </div>
                </div>

            </div>
        </form>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
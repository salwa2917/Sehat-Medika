<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('dokter');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$dokterId = (int) ($_SESSION['dokter_id'] ?? 0);
$namaDokterLogin = trim((string) ($_SESSION['nama'] ?? ''));

if ($dokterId < 1 && $namaDokterLogin !== '') {
    $stmtDokter = mysqli_prepare(
        $conn,
        "SELECT id
         FROM dokter
         WHERE nama_dokter = ?
         LIMIT 1"
    );
    if ($stmtDokter) {
        mysqli_stmt_bind_param($stmtDokter, "s", $namaDokterLogin);
        mysqli_stmt_execute($stmtDokter);
        $resDokter = mysqli_stmt_get_result($stmtDokter);
        if ($resDokter && ($rowDokter = mysqli_fetch_assoc($resDokter))) {
            $dokterId = (int) $rowDokter['id'];
            $_SESSION['dokter_id'] = $dokterId;
        }
        mysqli_stmt_close($stmtDokter);
    }
}

$activeMenu = 'riwayat';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

$janjiId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$janjiId || $janjiId < 1 || $dokterId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID riwayat pemeriksaan tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$sql = "
    SELECT
        jt.id AS janji_id,
        jt.pasien_id,
        jt.dokter_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.keluhan,
        jt.status,
        p.NIK,
        p.no_hp,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        pa.id AS pemeriksaan_awal_id,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        pa.catatan AS catatan_pemeriksaan
    FROM janji_temu jt
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
    WHERE jt.id = ? AND jt.dokter_id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan data riwayat pemeriksaan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "ii", $janjiId, $dokterId);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data riwayat pemeriksaan tidak tersedia atau bukan milik dokter ini.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$pasienId = (int) ($data['pasien_id'] ?? 0);
$namaSp = $data['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($data['spesialisasi_id']) ? (int) $data['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi')
    ? ikonSpesialisasi($namaSp)
    : 'bi-hospital';
$kodeAntrean = function_exists('formatKodeAntrean')
    ? formatKodeAntrean(
        $conn,
        (string) $data['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) ($data['dokter_id'] ?? $dokterId),
        (string) $data['jam_kunjungan'],
        (int) $data['janji_id']
    )
    : 'A-' . str_pad((string) $data['janji_id'], 2, '0', STR_PAD_LEFT);

// AMBIL DAFTAR OBAT MASTER
$daftarObatMaster = [];
$petaObatByNama = [];
$resObat = mysqli_query($conn, "SELECT id, nama_obat FROM obat ORDER BY nama_obat ASC");
if ($resObat) {
    while ($rowObat = mysqli_fetch_assoc($resObat)) {
        $daftarObatMaster[] = $rowObat;
        $kunciNama = mb_strtolower(trim((string) ($rowObat['nama_obat'] ?? '')));
        if ($kunciNama !== '' && !isset($petaObatByNama[$kunciNama])) {
            $petaObatByNama[$kunciNama] = (int) $rowObat['id'];
        }
    }
}

// AMBIL RESEP OBAT SAAT INI (JIKA ADA)
$resepIdSaatIni = 0;
$namaObatSaatIni = '';
$stmtResep = mysqli_prepare(
    $conn,
    "SELECT ro.id, dr.nama_obat
     FROM resep_obat ro
     LEFT JOIN detail_resep dr ON dr.resep_id = ro.id
     WHERE ro.janji_temu_id = ?
     ORDER BY ro.id DESC, dr.id ASC
     LIMIT 1"
);
if ($stmtResep) {
    mysqli_stmt_bind_param($stmtResep, "i", $janjiId);
    mysqli_stmt_execute($stmtResep);
    $rowR = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtResep));
    if ($rowR) {
        $resepIdSaatIni = (int) ($rowR['id'] ?? 0);
        $namaObatSaatIni = trim((string) ($rowR['nama_obat'] ?? ''));
    }
    mysqli_stmt_close($stmtResep);
}

$statusDiizinkan = [
    'menunggu_obat'       => 'Menunggu Obat',
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
    'selesai'             => 'Selesai',
    'tidak_hadir'         => 'Tidak Hadir',
];

$statusDipilih = trim((string) ($_POST['status'] ?? ($data['status'] ?? 'selesai')));
if (!array_key_exists($statusDipilih, $statusDiizinkan)) {
    $statusDipilih = 'selesai';
}

$namaObatInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['nama_obat'] ?? ''))
    : $namaObatSaatIni;

$catatanInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['catatan'] ?? ''))
    : (string) ($data['catatan_pemeriksaan'] ?? '');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!array_key_exists($statusDipilih, $statusDiizinkan)) {
        $error = 'Status riwayat yang dipilih tidak valid.';
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            $stmtUpdJanji = mysqli_prepare(
                $conn,
                "UPDATE janji_temu SET status = ? WHERE id = ? AND dokter_id = ?"
            );
            if (!$stmtUpdJanji) {
                throw new Exception('Gagal menyiapkan query update status.');
            }
            mysqli_stmt_bind_param($stmtUpdJanji, "sii", $statusDipilih, $janjiId, $dokterId);
            if (!mysqli_stmt_execute($stmtUpdJanji)) {
                mysqli_stmt_close($stmtUpdJanji);
                throw new Exception('Gagal memperbarui status kunjungan.');
            }
            mysqli_stmt_close($stmtUpdJanji);

            $catatanSimpan = $catatanInput !== '' ? $catatanInput : null;
            if (!empty($data['pemeriksaan_awal_id'])) {
                $awalId = (int) $data['pemeriksaan_awal_id'];
                $stmtUpdAwal = mysqli_prepare(
                    $conn,
                    "UPDATE pemeriksaan_awal SET catatan = ? WHERE id = ?"
                );
                if (!$stmtUpdAwal) {
                    throw new Exception('Gagal menyiapkan query update catatan.');
                }
                mysqli_stmt_bind_param($stmtUpdAwal, "si", $catatanSimpan, $awalId);
                if (!mysqli_stmt_execute($stmtUpdAwal)) {
                    mysqli_stmt_close($stmtUpdAwal);
                    throw new Exception('Gagal memperbarui catatan pemeriksaan.');
                }
                mysqli_stmt_close($stmtUpdAwal);
            } else {
                $stmtInsAwal = mysqli_prepare(
                    $conn,
                    "INSERT INTO pemeriksaan_awal
                        (janji_temu_id, admin_id, tekanan_darah, berat_badan, suhu_tubuh, catatan)
                     VALUES (?, NULL, '-', 0, 0, ?)"
                );
                if (!$stmtInsAwal) {
                    throw new Exception('Gagal menyiapkan query simpan catatan.');
                }
                mysqli_stmt_bind_param($stmtInsAwal, "is", $janjiId, $catatanSimpan);
                if (!mysqli_stmt_execute($stmtInsAwal)) {
                    mysqli_stmt_close($stmtInsAwal);
                    throw new Exception('Gagal menyimpan catatan pemeriksaan.');
                }
                mysqli_stmt_close($stmtInsAwal);
            }

            if ($namaObatInput !== '') {
                $kunciObat = mb_strtolower($namaObatInput);
                $obatIdPadanan = $petaObatByNama[$kunciObat] ?? null;

                if ($resepIdSaatIni > 0) {
                    $stmtUpdResep = mysqli_prepare(
                        $conn,
                        "UPDATE resep_obat SET catatan = ? WHERE id = ?"
                    );
                    if ($stmtUpdResep) {
                        mysqli_stmt_bind_param($stmtUpdResep, "si", $catatanSimpan, $resepIdSaatIni);
                        mysqli_stmt_execute($stmtUpdResep);
                        mysqli_stmt_close($stmtUpdResep);
                    }

                    $delDet = mysqli_prepare($conn, "DELETE FROM detail_resep WHERE resep_id = ?");
                    if ($delDet) {
                        mysqli_stmt_bind_param($delDet, "i", $resepIdSaatIni);
                        mysqli_stmt_execute($delDet);
                        mysqli_stmt_close($delDet);
                    }

                    $dosisBawaan = '-';
                    $jumlahBawaan = 1;
                    $aturanBawaan = 'Menunggu apoteker';
                    $insDet = mysqli_prepare(
                        $conn,
                        "INSERT INTO detail_resep
                            (resep_id, obat_id, nama_obat, dosis, jumlah, aturan_pakai)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    if ($insDet) {
                        mysqli_stmt_bind_param(
                            $insDet,
                            "iissis",
                            $resepIdSaatIni,
                            $obatIdPadanan,
                            $namaObatInput,
                            $dosisBawaan,
                            $jumlahBawaan,
                            $aturanBawaan
                        );
                        mysqli_stmt_execute($insDet);
                        mysqli_stmt_close($insDet);
                    }
                } else {
                    $statusResep = 'menunggu';
                    $tanggalResep = date('Y-m-d H:i:s');
                    $insResep = mysqli_prepare(
                        $conn,
                        "INSERT INTO resep_obat
                            (janji_temu_id, dokter_id, apoteker_id, catatan, status, tanggal_resep)
                         VALUES (?, ?, NULL, ?, ?, ?)"
                    );
                    if ($insResep) {
                        mysqli_stmt_bind_param(
                            $insResep,
                            "iisss",
                            $janjiId,
                            $dokterId,
                            $catatanSimpan,
                            $statusResep,
                            $tanggalResep
                        );
                        mysqli_stmt_execute($insResep);
                        $newResepId = (int) mysqli_insert_id($conn);
                        mysqli_stmt_close($insResep);

                        $dosisBawaan = '-';
                        $jumlahBawaan = 1;
                        $aturanBawaan = 'Menunggu apoteker';
                        $insDet = mysqli_prepare(
                            $conn,
                            "INSERT INTO detail_resep
                                (resep_id, obat_id, nama_obat, dosis, jumlah, aturan_pakai)
                             VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        if ($insDet) {
                            mysqli_stmt_bind_param(
                                $insDet,
                                "iissis",
                                $newResepId,
                                $obatIdPadanan,
                                $namaObatInput,
                                $dosisBawaan,
                                $jumlahBawaan,
                                $aturanBawaan
                            );
                            mysqli_stmt_execute($insDet);
                            mysqli_stmt_close($insDet);
                        }
                    }
                }
            } elseif ($resepIdSaatIni > 0) {
                $delDet = mysqli_prepare($conn, "DELETE FROM detail_resep WHERE resep_id = ?");
                if ($delDet) {
                    mysqli_stmt_bind_param($delDet, "i", $resepIdSaatIni);
                    mysqli_stmt_execute($delDet);
                    mysqli_stmt_close($delDet);
                }
                $delRes = mysqli_prepare($conn, "DELETE FROM resep_obat WHERE id = ?");
                if ($delRes) {
                    mysqli_stmt_bind_param($delRes, "i", $resepIdSaatIni);
                    mysqli_stmt_execute($delRes);
                    mysqli_stmt_close($delRes);
                }
            }

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Riwayat pemeriksaan berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: show.php?id=" . $janjiId);
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = 'Gagal memperbarui riwayat pemeriksaan. Silakan coba lagi.';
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
}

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

$tensiTampil = trim((string) ($data['tekanan_darah'] ?? ''));
$bbTampil = trim((string) ($data['berat_badan'] ?? ''));
$suhuTampil = trim((string) ($data['suhu_tubuh'] ?? ''));
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="pemeriksaan-page">

            <div class="page-heading fade-up">
                <div>
                    <a href="index.php" class="btn-outline-custom d-inline-flex mb-2">
                        <i class="bi bi-arrow-left"></i>
                        Kembali
                    </a>

                    <span class="heading-label d-block">RIWAYAT PEMERIKSAAN</span>
                    <h2>Edit Riwayat Pemeriksaan</h2>
                    <p>Perbarui status kunjungan, resep obat, dan catatan pemeriksaan pasien.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a href="show.php?id=<?= (int) $janjiId; ?>" class="btn-outline-custom">
                        <i class="bi bi-eye"></i>
                        Detail
                    </a>
                </div>
            </div>

            <div class="row g-4">

                <div class="col-lg-5 fade-up">
                    <div class="detail-card h-100">
                        <div class="detail-header">
                            <div class="detail-avatar">
                                <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                            </div>

                            <div>
                                <h5><?= htmlspecialchars($data['nama_pasien']); ?></h5>
                                <p>
                                    No. Antrean: <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                                    &bull;
                                    NIK: <?= htmlspecialchars($data['NIK'] ?? '-'); ?>
                                </p>
                            </div>
                        </div>

                        <div class="detail-grid">
                            <div class="detail-item">
                                <label>Nomor Antrean</label>
                                <strong>
                                    <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                                    <?= htmlspecialchars($kodeAntrean); ?>
                                </strong>
                            </div>

                            <div class="detail-item">
                                <label>Spesialisasi</label>
                                <strong>
                                    <i class="bi <?= htmlspecialchars($ikonSp); ?> me-1"></i>
                                    <?= htmlspecialchars($namaSp); ?>
                                </strong>
                            </div>

                            <div class="detail-item">
                                <label>Tanggal Kunjungan</label>
                                <strong><?= date('d-m-Y', strtotime($data['tanggal_kunjungan'])); ?></strong>
                            </div>

                            <div class="detail-item">
                                <label>Jam Kunjungan</label>
                                <strong><?= htmlspecialchars(substr((string) $data['jam_kunjungan'], 0, 5)); ?> WIB</strong>
                            </div>

                            <div class="detail-item">
                                <label>Tekanan Darah</label>
                                <strong><?= htmlspecialchars($tensiTampil !== '' ? $tensiTampil . ' mmHg' : '-'); ?></strong>
                            </div>

                            <div class="detail-item">
                                <label>Berat / Suhu Tubuh</label>
                                <strong>
                                    <?= htmlspecialchars(($bbTampil !== '' && (float) $bbTampil > 0) ? $bbTampil . ' kg' : '-'); ?>
                                    &bull;
                                    <?= htmlspecialchars(($suhuTampil !== '' && (float) $suhuTampil > 0) ? $suhuTampil . ' °C' : '-'); ?>
                                </strong>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7 fade-up">
                    <div class="form-card h-100">
                        <form method="POST">

                            <div class="form-section">
                                <div class="form-section-title">
                                    <i class="bi bi-pencil-square"></i>
                                    <h6>Perbarui Status, Resep &amp; Catatan</h6>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Status Kunjungan <span class="text-danger">*</span></label>
                                        <select name="status" class="form-select" required>
                                            <?php foreach ($statusDiizinkan as $kodeSt => $labelSt): ?>
                                                <option value="<?= htmlspecialchars($kodeSt); ?>" <?= ($statusDipilih === $kodeSt) ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($labelSt); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Resep Obat</label>
                                        <input
                                            type="text"
                                            name="nama_obat"
                                            list="daftarObatDatalistEdit"
                                            class="form-control"
                                            placeholder="Kosongkan jika tidak ada resep obat"
                                            value="<?= htmlspecialchars($namaObatInput); ?>"
                                        >
                                        <datalist id="daftarObatDatalistEdit">
                                            <?php foreach ($daftarObatMaster as $obat): ?>
                                                <option value="<?= htmlspecialchars($obat['nama_obat']); ?>">
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label">Catatan Pemeriksaan</label>
                                        <textarea
                                            name="catatan"
                                            class="form-control"
                                            rows="4"
                                            placeholder="Catatan hasil pemeriksaan atau diagnosis..."
                                        ><?= htmlspecialchars($catatanInput); ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions">
                                <a href="index.php" class="btn-outline-custom">Batal</a>

                                <button type="submit" class="btn-primary-custom">
                                    <i class="bi bi-save"></i>
                                    Simpan Perubahan
                                </button>
                            </div>

                        </form>
                    </div>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/antrean.php';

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
        "SELECT id, nama_dokter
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

$activeMenu = 'pemeriksaan';
$extraJs = BASE_URL . '/assets/js/pemeriksaan.js';

$janjiId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$janjiId || $janjiId < 1 || $dokterId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID janji temu tidak ditemukan atau akun dokter belum terhubung.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$sqlJanji = "
    SELECT
        jt.id AS janji_id,
        jt.pasien_id,
        jt.dokter_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.status,
        p.NIK,
        p.no_hp,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        pa.id AS pemeriksaan_awal_id,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        pa.catatan AS catatan_awal
    FROM janji_temu jt
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
    WHERE jt.id = ? AND jt.dokter_id = ?
    LIMIT 1
";

$stmtJanji = mysqli_prepare($conn, $sqlJanji);
if (!$stmtJanji) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan data pemeriksaan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmtJanji, "ii", $janjiId, $dokterId);
mysqli_stmt_execute($stmtJanji);
$janji = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtJanji));
mysqli_stmt_close($stmtJanji);

if (!$janji) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data janji temu tidak tersedia atau bukan milik dokter ini.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$pasienId = (int) ($janji['pasien_id'] ?? 0);
$namaSp = $janji['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($janji['spesialisasi_id']) ? (int) $janji['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi')
    ? ikonSpesialisasi($namaSp)
    : 'bi-hospital';
$petaKodeSpesialisasi = function_exists('bangunPetaKodeSpesialisasi')
    ? bangunPetaKodeSpesialisasi($conn)
    : [];
$kodeAntrean = function_exists('formatKodeAntrean')
    ? formatKodeAntrean(
        $conn,
        (string) $janji['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) ($janji['dokter_id'] ?? $dokterId),
        (string) $janji['jam_kunjungan'],
        (int) $janji['janji_id'],
        $petaKodeSpesialisasi
    )
    : 'A-' . str_pad((string) $janji['janji_id'], 2, '0', STR_PAD_LEFT);

$daftarAlergi = [];
if ($pasienId > 0) {
    $stmtAlergi = mysqli_prepare(
        $conn,
        "SELECT nama_obat, reaksi, tingkat, catatan
         FROM alergi_obat
         WHERE pasien_id = ?
         ORDER BY id DESC"
    );
    if ($stmtAlergi) {
        mysqli_stmt_bind_param($stmtAlergi, "i", $pasienId);
        mysqli_stmt_execute($stmtAlergi);
        $resAlergi = mysqli_stmt_get_result($stmtAlergi);
        while ($resAlergi && ($rowAlergi = mysqli_fetch_assoc($resAlergi))) {
            $daftarAlergi[] = $rowAlergi;
        }
        mysqli_stmt_close($stmtAlergi);
    }
}

$daftarObatMaster = [];
$petaObatByNama = [];
$resObat = mysqli_query(
    $conn,
    "SELECT id, nama_obat
     FROM obat
     ORDER BY nama_obat ASC"
);
if ($resObat) {
    while ($rowObat = mysqli_fetch_assoc($resObat)) {
        $daftarObatMaster[] = $rowObat;
        $kunciNama = mb_strtolower(trim((string) ($rowObat['nama_obat'] ?? '')));
        if ($kunciNama !== '' && !isset($petaObatByNama[$kunciNama])) {
            $petaObatByNama[$kunciNama] = (int) $rowObat['id'];
        }
    }
}

$statusDiizinkanDokter = [
    'menunggu_obat'       => 'Menunggu Obat',
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
    'selesai'             => 'Selesai',
    'tidak_hadir'         => 'Tidak Hadir',
];

$statusDipilih = trim((string) ($_POST['status'] ?? ''));
if (!array_key_exists($statusDipilih, $statusDiizinkanDokter)) {
    $statusSaatIni = strtolower(trim((string) ($janji['status'] ?? '')));
    if (array_key_exists($statusSaatIni, $statusDiizinkanDokter)) {
        $statusDipilih = $statusSaatIni;
    } else {
        $statusDipilih = 'menunggu_obat';
    }
}

$catatanDokter = trim((string) ($_POST['catatan_dokter'] ?? ''));

$itemResepInput = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $arrNama = $_POST['nama_obat'] ?? [];
    $arrAturan = $_POST['aturan_pakai'] ?? [];
    if (!is_array($arrNama)) {
        $arrNama = [$arrNama];
    }
    if (!is_array($arrAturan)) {
        $arrAturan = [];
    }

    foreach ($arrNama as $idx => $nm) {
        $namaClean = trim((string) $nm);
        $aturanClean = trim((string) ($arrAturan[$idx] ?? ''));
        if ($namaClean !== '' || $aturanClean !== '') {
            $itemResepInput[] = [
                'nama_obat'    => $namaClean,
                'aturan_pakai' => $aturanClean,
            ];
        }
    }
}

if (empty($itemResepInput)) {
    $itemResepInput[] = [
        'nama_obat'    => '',
        'aturan_pakai' => '',
    ];
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!array_key_exists($statusDipilih, $statusDiizinkanDokter)) {
        $error = 'Status kunjungan yang dipilih tidak valid.';
    }

    $itemResepValid = [];
    foreach ($itemResepInput as $itm) {
        if ($itm['nama_obat'] !== '') {
            $itemResepValid[] = $itm;
        } elseif ($itm['aturan_pakai'] !== '') {
            $error = 'Ada aturan pakai yang diisi tetapi nama obatnya masih kosong.';
            break;
        }
    }

    $adaResep = !empty($itemResepValid);

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            $stmtUpd = mysqli_prepare(
                $conn,
                "UPDATE janji_temu
                 SET status = ?
                 WHERE id = ? AND dokter_id = ?"
            );
            if (!$stmtUpd) {
                throw new Exception('Gagal menyiapkan update janji_temu: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmtUpd, "sii", $statusDipilih, $janjiId, $dokterId);
            if (!mysqli_stmt_execute($stmtUpd)) {
                $err = mysqli_stmt_error($stmtUpd);
                mysqli_stmt_close($stmtUpd);
                throw new Exception('Gagal mengupdate status janji temu: ' . $err);
            }
            mysqli_stmt_close($stmtUpd);

            if ($catatanDokter !== '') {
                $labelCatatan = "[Catatan Dokter] " . $catatanDokter;

                if (!empty($janji['pemeriksaan_awal_id'])) {
                    $awalId = (int) $janji['pemeriksaan_awal_id'];
                    $catatanLama = trim((string) ($janji['catatan_awal'] ?? ''));
                    $catatanGabung = $catatanLama !== ''
                        ? ($catatanLama . " | " . $labelCatatan)
                        : $labelCatatan;

                    $stmtUpdAwal = mysqli_prepare(
                        $conn,
                        "UPDATE pemeriksaan_awal SET catatan = ? WHERE id = ?"
                    );
                    if (!$stmtUpdAwal) {
                        throw new Exception('Gagal menyiapkan update pemeriksaan_awal: ' . mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($stmtUpdAwal, "si", $catatanGabung, $awalId);
                    if (!mysqli_stmt_execute($stmtUpdAwal)) {
                        $err = mysqli_stmt_error($stmtUpdAwal);
                        mysqli_stmt_close($stmtUpdAwal);
                        throw new Exception('Gagal mengupdate catatan pemeriksaan: ' . $err);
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
                        throw new Exception('Gagal menyiapkan insert pemeriksaan_awal: ' . mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($stmtInsAwal, "is", $janjiId, $labelCatatan);
                    if (!mysqli_stmt_execute($stmtInsAwal)) {
                        $err = mysqli_stmt_error($stmtInsAwal);
                        mysqli_stmt_close($stmtInsAwal);
                        throw new Exception('Gagal menyimpan catatan pemeriksaan: ' . $err);
                    }
                    mysqli_stmt_close($stmtInsAwal);
                }
            }

            if ($adaResep) {
                $statusResep = 'menunggu';
                $tanggalResep = date('Y-m-d H:i:s');
                $catatanResepSimpan = $catatanDokter !== '' ? $catatanDokter : null;

                $stmtResep = mysqli_prepare(
                    $conn,
                    "INSERT INTO resep_obat
                        (janji_temu_id, dokter_id, catatan, status, tanggal_resep)
                     VALUES (?, ?, ?, ?, ?)"
                );
                if (!$stmtResep) {
                    throw new Exception('Gagal menyiapkan insert resep_obat: ' . mysqli_error($conn));
                }
                mysqli_stmt_bind_param(
                    $stmtResep,
                    "iisss",
                    $janjiId,
                    $dokterId,
                    $catatanResepSimpan,
                    $statusResep,
                    $tanggalResep
                );
                if (!mysqli_stmt_execute($stmtResep)) {
                    $err = mysqli_stmt_error($stmtResep);
                    mysqli_stmt_close($stmtResep);
                    throw new Exception('Gagal menyimpan resep_obat: ' . $err);
                }
                $resepIdBaru = (int) mysqli_insert_id($conn);
                mysqli_stmt_close($stmtResep);

                $stmtDetailWithId = mysqli_prepare(
                    $conn,
                    "INSERT INTO detail_resep
                        (resep_id, obat_id, nama_obat, dosis, jumlah, aturan_pakai)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmtDetailNoId = mysqli_prepare(
                    $conn,
                    "INSERT INTO detail_resep
                        (resep_id, obat_id, nama_obat, dosis, jumlah, aturan_pakai)
                     VALUES (?, NULL, ?, ?, ?, ?)"
                );
                if (!$stmtDetailWithId || !$stmtDetailNoId) {
                    throw new Exception('Gagal menyiapkan insert detail_resep: ' . mysqli_error($conn));
                }

                $dosisBawaan = '-';
                $jumlahBawaan = 1;

                foreach ($itemResepValid as $itm) {
                    $namaObatRow = $itm['nama_obat'];
                    $aturanRow = $itm['aturan_pakai'] !== '' ? $itm['aturan_pakai'] : 'Menunggu apoteker';
                    $kunciObat = mb_strtolower($namaObatRow);
                    $obatIdPadanan = $petaObatByNama[$kunciObat] ?? null;

                    if ($obatIdPadanan !== null) {
                        mysqli_stmt_bind_param(
                            $stmtDetailWithId,
                            "iissis",
                            $resepIdBaru,
                            $obatIdPadanan,
                            $namaObatRow,
                            $dosisBawaan,
                            $jumlahBawaan,
                            $aturanRow
                        );
                        if (!mysqli_stmt_execute($stmtDetailWithId)) {
                            $err = mysqli_stmt_error($stmtDetailWithId);
                            mysqli_stmt_close($stmtDetailWithId);
                            mysqli_stmt_close($stmtDetailNoId);
                            throw new Exception('Gagal menyimpan detail_resep: ' . $err);
                        }
                    } else {
                        mysqli_stmt_bind_param(
                            $stmtDetailNoId,
                            "issis",
                            $resepIdBaru,
                            $namaObatRow,
                            $dosisBawaan,
                            $jumlahBawaan,
                            $aturanRow
                        );
                        if (!mysqli_stmt_execute($stmtDetailNoId)) {
                            $err = mysqli_stmt_error($stmtDetailWithId);
                            mysqli_stmt_close($stmtDetailWithId);
                            mysqli_stmt_close($stmtDetailNoId);
                            throw new Exception('Gagal menyimpan detail_resep (tanpa obat_id): ' . $err);
                        }
                    }
                }

                mysqli_stmt_close($stmtDetailWithId);
                mysqli_stmt_close($stmtDetailNoId);
            }

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => $adaResep
                    ? 'Pemeriksaan dan resep obat disimpan. Data pasien telah masuk ke Riwayat.'
                    : 'Pemeriksaan disimpan. Data pasien telah masuk ke Riwayat.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage();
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

$tensiTampil = trim((string) ($janji['tekanan_darah'] ?? ''));
$bbTampil = trim((string) ($janji['berat_badan'] ?? ''));
$suhuTampil = trim((string) ($janji['suhu_tubuh'] ?? ''));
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

                    <span class="heading-label d-block">PELAYANAN MEDIS</span>
                    <h2>Pemeriksaan &amp; Resep Pasien</h2>
                    <p>Catat hasil pemeriksaan, berikan resep obat, dan pindahkan pasien ke riwayat pemeriksaan.</p>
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
                                <h5><?= htmlspecialchars($janji['nama_pasien']); ?></h5>
                                <p>
                                    No. Antrean: <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                                    &bull;
                                    NIK: <?= htmlspecialchars($janji['NIK'] ?? '-'); ?>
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
                                <label>Dokter</label>
                                <strong><?= htmlspecialchars($janji['nama_dokter'] ?? '-'); ?></strong>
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
                                <strong><?= date('d-m-Y', strtotime($janji['tanggal_kunjungan'])); ?></strong>
                            </div>

                            <div class="detail-item">
                                <label>Jam Kunjungan</label>
                                <strong><?= htmlspecialchars(substr((string) $janji['jam_kunjungan'], 0, 5)); ?> WIB</strong>
                            </div>

                            <div class="detail-item">
                                <label>Tekanan Darah</label>
                                <strong><?= htmlspecialchars($tensiTampil !== '' ? $tensiTampil . ' mmHg' : '-'); ?></strong>
                            </div>

                            <div class="detail-item">
                                <label>Berat Badan</label>
                                <strong><?= htmlspecialchars(($bbTampil !== '' && (float) $bbTampil > 0) ? $bbTampil . ' kg' : '-'); ?></strong>
                            </div>

                            <div class="detail-item">
                                <label>Suhu Tubuh</label>
                                <strong><?= htmlspecialchars(($suhuTampil !== '' && (float) $suhuTampil > 0) ? $suhuTampil . ' °C' : '-'); ?></strong>
                            </div>

                            <div class="detail-item full-width">
                                <label>Riwayat Alergi Obat</label>
                                <?php if (!empty($daftarAlergi)): ?>
                                    <?php foreach ($daftarAlergi as $alg): ?>
                                        <?php
                                        $detailParts = [];
                                        if (!empty(trim((string) ($alg['reaksi'] ?? '')))) {
                                            $detailParts[] = 'Reaksi: ' . htmlspecialchars(trim((string) $alg['reaksi']));
                                        }
                                        if (!empty(trim((string) ($alg['tingkat'] ?? '')))) {
                                            $detailParts[] = 'Tingkat: ' . htmlspecialchars(trim((string) $alg['tingkat']));
                                        }
                                        if (!empty(trim((string) ($alg['catatan'] ?? '')))) {
                                            $detailParts[] = 'Catatan: ' . htmlspecialchars(trim((string) $alg['catatan']));
                                        }
                                        ?>
                                        <div>
                                            <strong class="text-danger"><?= htmlspecialchars($alg['nama_obat'] ?? '-'); ?></strong>
                                            <?php if (!empty($detailParts)): ?>
                                                <strong>(<?= implode(', ', $detailParts); ?>)</strong>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <strong>Tidak ada riwayat alergi obat.</strong>
                                <?php endif; ?>
                            </div>

                            <div class="detail-item full-width">
                                <label>Catatan Pemeriksaan Awal</label>
                                <strong>
                                    <?= !empty($janji['catatan_awal'])
                                        ? nl2br(htmlspecialchars($janji['catatan_awal']))
                                        : 'Belum ada catatan pemeriksaan awal.'; ?>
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
                                    <i class="bi bi-clipboard2-pulse"></i>
                                    <h6>Status Kunjungan, Resep Obat &amp; Catatan</h6>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Status Kunjungan <span class="text-danger">*</span></label>
                                        <select name="status" class="form-select" required>
                                            <?php foreach ($statusDiizinkanDokter as $kodeSt => $labelSt): ?>
                                                <option value="<?= htmlspecialchars($kodeSt); ?>" <?= ($statusDipilih === $kodeSt) ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($labelSt); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text">Status ini akan menempatkan pasien pada bagian Riwayat.</small>
                                    </div>

                                    <div class="col-12">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label class="form-label mb-0">Resep Obat &amp; Aturan Pakai</label>
                                            <button type="button" id="btnTambahObat" class="btn-outline-custom py-2 px-3">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Obat
                                            </button>
                                        </div>

                                        <div id="daftarItemObat" class="d-flex flex-column gap-2">
                                            <?php foreach ($itemResepInput as $itm): ?>
                                                <div class="detail-item resep-row-item">
                                                    <div class="row g-2 align-items-center">
                                                        <div class="col-md-6">
                                                            <input
                                                                type="text"
                                                                name="nama_obat[]"
                                                                list="daftarObatDatalist"
                                                                class="form-control"
                                                                placeholder="Ketik nama obat (opsional)..."
                                                                value="<?= htmlspecialchars($itm['nama_obat']); ?>"
                                                            >
                                                        </div>
                                                        <div class="col-md-5">
                                                            <input
                                                                type="text"
                                                                name="aturan_pakai[]"
                                                                class="form-control"
                                                                placeholder="Aturan pakai (misal: 3x1 sesudah makan)"
                                                                value="<?= htmlspecialchars($itm['aturan_pakai']); ?>"
                                                            >
                                                        </div>
                                                        <div class="col-md-1 text-end">
                                                            <button type="button" class="action-btn delete-btn border-0 btn-hapus-obat" title="Hapus baris obat">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>

                                        <datalist id="daftarObatDatalist">
                                            <?php foreach ($daftarObatMaster as $obat): ?>
                                                <option value="<?= htmlspecialchars($obat['nama_obat']); ?>">
                                            <?php endforeach; ?>
                                        </datalist>
                                        <small class="form-text d-block mt-2">
                                            Bisa tambah beberapa obat dengan aturan pakai berbeda. Detail jumlah &amp; aturan pakai akhir diproses apoteker.
                                        </small>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label">Catatan Pemeriksaan Dokter</label>
                                        <textarea
                                            name="catatan_dokter"
                                            class="form-control"
                                            rows="4"
                                            placeholder="Tulis hasil pemeriksaan, diagnosis, atau catatan untuk apoteker/pasien..."
                                        ><?= htmlspecialchars($catatanDokter); ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions">
                                <a href="index.php" class="btn-outline-custom">Batal</a>

                                <button type="submit" class="btn-primary-custom">
                                    <i class="bi bi-save"></i>
                                    Simpan Pemeriksaan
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
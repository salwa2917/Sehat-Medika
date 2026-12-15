<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/antrean.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'pemeriksaan-awal';
$extraJs = BASE_URL . '/assets/js/pemeriksaan.js';
$jamBatasOperasional = defined('JAM_TUTUP_OPERASIONAL') ? JAM_TUTUP_OPERASIONAL : '17:00:00';

$janjiId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$janjiId || $janjiId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID janji temu tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$sqlJanji = "
    SELECT
        jt.id AS janji_id,
        jt.dokter_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.keluhan,
        jt.status,
        p.id AS pasien_id,
        p.NIK,
        p.no_hp,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        pa.id AS pemeriksaan_id
    FROM janji_temu jt
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
    WHERE jt.id = ?
";

$stmtJanji = $conn->prepare($sqlJanji);
if (!$stmtJanji) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan data janji temu.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$stmtJanji->bind_param("i", $janjiId);
$stmtJanji->execute();
$janji = $stmtJanji->get_result()->fetch_assoc();
$stmtJanji->close();

if (!$janji) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data janji temu tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

if (!empty($janji['pemeriksaan_id'])) {
    $_SESSION['swal'] = [
        'title' => 'Sudah Diperiksa',
        'text'  => 'Pemeriksaan awal untuk janji temu ini sudah tercatat.',
        'icon'  => 'info',
    ];
    header("Location: show.php?id=" . (int) $janjiId);
    exit;
}

$tanggalKunjunganJanji = (string) ($janji['tanggal_kunjungan'] ?? '');
$hariIni = date('Y-m-d');
$waktuSekarang = date('H:i:s');

// JIKA SUDAH LEWAT TANGGAL ATAU HARI INI SUDAH MELEWATI JAM OPERASIONAL -> TANDAI 'tidak_hadir'
if ($tanggalKunjunganJanji < $hariIni || ($tanggalKunjunganJanji === $hariIni && $waktuSekarang > $jamBatasOperasional)) {
    if (in_array(strtolower(trim((string) ($janji['status'] ?? ''))), ['disetujui', 'menunggu_pemeriksaan'], true)) {
        $stmtSetTidakHadir = $conn->prepare(
            "UPDATE janji_temu
             SET status = 'tidak_hadir',
                 catatan_admin = CASE
                     WHEN catatan_admin IS NULL OR TRIM(catatan_admin) = ''
                     THEN 'Otomatis ditandai tidak hadir karena melewati jam operasional sebelum pemeriksaan awal.'
                     ELSE catatan_admin
                 END
             WHERE id = ?"
        );
        if ($stmtSetTidakHadir) {
            $stmtSetTidakHadir->bind_param("i", $janjiId);
            $stmtSetTidakHadir->execute();
            $stmtSetTidakHadir->close();
        }
    }

    $_SESSION['swal'] = [
        'title' => 'Melewati Jam Operasional',
        'text'  => 'Waktu operasional telah lewat; status janji temu ditandai tidak hadir.',
        'icon'  => 'warning',
    ];
    header("Location: index.php");
    exit;
}

if (($janji['status'] ?? '') !== 'disetujui') {
    $_SESSION['swal'] = [
        'title' => 'Belum Disetujui',
        'text'  => 'Pemeriksaan awal hanya dapat dilakukan pada janji temu yang berstatus disetujui.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

if ($tanggalKunjunganJanji > $hariIni) {
    $_SESSION['swal'] = [
        'title' => 'Belum Hari Kunjungan',
        'text'  => 'Pemeriksaan awal baru dapat dilakukan pada hari kunjungan (' . date('d-m-Y', strtotime($tanggalKunjunganJanji)) . ').',
        'icon'  => 'warning',
    ];
    header("Location: index.php");
    exit;
}

$pasienId = (int) ($janji['pasien_id'] ?? 0);
$namaSp = $janji['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($janji['spesialisasi_id']) ? (int) $janji['spesialisasi_id'] : null;
$ikonPemeriksaan = function_exists('ikonPemeriksaanAwal')
    ? ikonPemeriksaanAwal()
    : 'bi-clipboard2-pulse';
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
        (int) ($janji['dokter_id'] ?? 0),
        (string) $janji['jam_kunjungan'],
        (int) $janji['janji_id'],
        $petaKodeSpesialisasi
    )
    : 'A-' . str_pad((string) $janji['janji_id'], 2, '0', STR_PAD_LEFT);

$alergiTersimpan = [];
if ($pasienId > 0) {
    $stmtAlergi = $conn->prepare(
        "SELECT nama_obat, reaksi, tingkat, catatan
         FROM alergi_obat
         WHERE pasien_id = ?
         ORDER BY id ASC"
    );
    if ($stmtAlergi) {
        $stmtAlergi->bind_param("i", $pasienId);
        $stmtAlergi->execute();
        $resAlergi = $stmtAlergi->get_result();
        while ($resAlergi && ($rowAlergi = $resAlergi->fetch_assoc())) {
            $namaAlg = trim((string) ($rowAlergi['nama_obat'] ?? ''));
            if ($namaAlg !== '') {
                $alergiTersimpan[] = [
                    'nama_obat' => $namaAlg,
                    'reaksi'    => trim((string) ($rowAlergi['reaksi'] ?? '')),
                    'tingkat'   => trim((string) ($rowAlergi['tingkat'] ?? '')),
                    'catatan'   => trim((string) ($rowAlergi['catatan'] ?? '')),
                ];
            }
        }
        $stmtAlergi->close();
    }
}

$tekananDarah = trim($_POST['tekanan_darah'] ?? '');
$beratBadan = trim($_POST['berat_badan'] ?? '');
$suhuTubuh = trim($_POST['suhu_tubuh'] ?? '');
$catatan = trim($_POST['catatan'] ?? '');

$itemAlergiInput = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $arrNamaAlg = $_POST['alergi_nama'] ?? [];
    $arrReaksiAlg = $_POST['alergi_reaksi'] ?? [];
    $arrTingkatAlg = $_POST['alergi_tingkat'] ?? [];
    $arrCatatanAlg = $_POST['alergi_catatan'] ?? [];

    if (!is_array($arrNamaAlg)) {
        $arrNamaAlg = [$arrNamaAlg];
    }

    foreach ($arrNamaAlg as $idx => $nmAlg) {
        $nmClean = trim((string) $nmAlg);
        $rkClean = trim((string) ($arrReaksiAlg[$idx] ?? ''));
        $tkClean = trim((string) ($arrTingkatAlg[$idx] ?? ''));
        $ctClean = trim((string) ($arrCatatanAlg[$idx] ?? ''));

        if ($nmClean !== '' || $rkClean !== '' || $tkClean !== '' || $ctClean !== '') {
            $itemAlergiInput[] = [
                'nama_obat' => $nmClean,
                'reaksi'    => $rkClean,
                'tingkat'   => $tkClean,
                'catatan'   => $ctClean,
            ];
        }
    }
} else {
    $itemAlergiInput = $alergiTersimpan;
}

$bukaFormAlergi = !empty($itemAlergiInput);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($tekananDarah === '') {
        $error = 'Tekanan darah wajib diisi.';
    } elseif (!preg_match('/^\d{2,3}\/\d{2,3}$/', $tekananDarah)) {
        $error = 'Format tekanan darah tidak valid (contoh: 120/80).';
    } elseif ($beratBadan === '' || !is_numeric($beratBadan) || (float) $beratBadan <= 0) {
        $error = 'Berat badan wajib diisi dengan angka lebih dari 0.';
    } elseif ($suhuTubuh === '' || !is_numeric($suhuTubuh) || (float) $suhuTubuh < 30 || (float) $suhuTubuh > 45) {
        $error = 'Suhu tubuh wajib diisi dengan nilai yang wajar (30 - 45 °C).';
    }

    $daftarAlergiBaru = [];
    if ($error === '') {
        foreach ($itemAlergiInput as $algRow) {
            if ($algRow['nama_obat'] === '') {
                $error = 'Nama obat alergi wajib diisi jika detail reaksi/tingkat/catatan diisi.';
                break;
            }
            $kunci = mb_strtolower($algRow['nama_obat']);
            $daftarAlergiBaru[$kunci] = [
                'nama_obat' => $algRow['nama_obat'],
                'reaksi'    => $algRow['reaksi'] !== '' ? $algRow['reaksi'] : null,
                'tingkat'   => $algRow['tingkat'] !== '' ? $algRow['tingkat'] : null,
                'catatan'   => $algRow['catatan'] !== '' ? $algRow['catatan'] : null,
            ];
        }
    }

    if ($error === '') {
        $adminId = (int) ($_SESSION['user_id'] ?? 0);
        $beratSimpan = number_format((float) $beratBadan, 1, '.', '');
        $suhuSimpan = number_format((float) $suhuTubuh, 1, '.', '');
        $catatanSimpan = $catatan !== '' ? $catatan : null;

        $conn->begin_transaction();

        try {
            $stmtInsert = $conn->prepare(
                "INSERT INTO pemeriksaan_awal
                    (janji_temu_id, admin_id, tekanan_darah, berat_badan, suhu_tubuh, catatan)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            if (!$stmtInsert) {
                throw new Exception('Gagal menyiapkan query pemeriksaan awal.');
            }
            $stmtInsert->bind_param(
                "iissss",
                $janjiId,
                $adminId,
                $tekananDarah,
                $beratSimpan,
                $suhuSimpan,
                $catatanSimpan
            );
            if (!$stmtInsert->execute()) {
                $stmtInsert->close();
                throw new Exception('Gagal menyimpan hasil pemeriksaan awal.');
            }
            $stmtInsert->close();

            if ($pasienId > 0 && !empty($daftarAlergiBaru)) {
                $existingKeys = array_map(
                    static fn($val) => mb_strtolower($val['nama_obat']),
                    $alergiTersimpan
                );

                $stmtInsAlergi = $conn->prepare(
                    "INSERT INTO alergi_obat (pasien_id, nama_obat, reaksi, tingkat, catatan)
                     VALUES (?, ?, ?, ?, ?)"
                );
                if (!$stmtInsAlergi) {
                    throw new Exception('Gagal menyiapkan query alergi obat.');
                }

                foreach ($daftarAlergiBaru as $kunciAlg => $algData) {
                    if (!in_array($kunciAlg, $existingKeys, true)) {
                        $namaAlg = $algData['nama_obat'];
                        $reaksiAlg = $algData['reaksi'];
                        $tingkatAlg = $algData['tingkat'];
                        $catatanAlg = $algData['catatan'];

                        $stmtInsAlergi->bind_param(
                            "issss",
                            $pasienId,
                            $namaAlg,
                            $reaksiAlg,
                            $tingkatAlg,
                            $catatanAlg
                        );
                        if (!$stmtInsAlergi->execute()) {
                            $stmtInsAlergi->close();
                            throw new Exception('Gagal menyimpan alergi obat.');
                        }
                    }
                }
                $stmtInsAlergi->close();
            }

            $stmtStatus = $conn->prepare(
                "UPDATE janji_temu
                 SET status = 'menunggu_pemeriksaan'
                 WHERE id = ?"
            );
            if (!$stmtStatus) {
                throw new Exception('Gagal menyiapkan query update status janji temu.');
            }
            $stmtStatus->bind_param("i", $janjiId);
            if (!$stmtStatus->execute()) {
                $stmtStatus->close();
                throw new Exception('Gagal mengupdate status janji temu.');
            }
            $stmtStatus->close();

            $conn->commit();

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Hasil pemeriksaan awal pasien berhasil disimpan.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = 'Gagal menyimpan hasil pemeriksaan awal. Silakan coba lagi.';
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

        <div class="pemeriksaan-page">

            <div class="page-heading fade-up">
                <div>
                    <a href="index.php" class="btn-outline-custom d-inline-flex mb-2">
                        <i class="bi bi-arrow-left"></i>
                        Kembali
                    </a>

                    <span class="heading-label d-block">PELAYANAN PASIEN</span>
                    <h2>Input Pemeriksaan Awal</h2>
                    <p>Catat tekanan darah, berat badan, suhu tubuh, riwayat alergi obat, dan catatan awal pasien.</p>
                </div>
            </div>

            <div class="row g-4">

                <div class="col-lg-5 fade-up">
                    <div class="detail-card h-100">
                        <div class="detail-header">
                            <div class="detail-avatar">
                                <i class="bi <?= htmlspecialchars($ikonPemeriksaan); ?>"></i>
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
                                    <i class="bi <?= htmlspecialchars($ikonPemeriksaan); ?> me-1"></i>
                                    <?= htmlspecialchars($kodeAntrean); ?>
                                </strong>
                            </div>

                            <div class="detail-item">
                                <label>Dokter Tujuan</label>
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

                            <div class="detail-item full-width">
                                <label>Keluhan Awal</label>
                                <strong>
                                    <?= !empty($janji['keluhan'])
                                        ? nl2br(htmlspecialchars($janji['keluhan']))
                                        : 'Tidak ada keluhan awal yang dicatat.'; ?>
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
                                    <i class="bi bi-heart-pulse"></i>
                                    <h6>Tanda Vital, Alergi Obat &amp; Catatan</h6>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Tekanan Darah <span class="text-danger">*</span></label>
                                        <input
                                            type="text"
                                            name="tekanan_darah"
                                            class="form-control"
                                            placeholder="120/80"
                                            value="<?= htmlspecialchars($tekananDarah); ?>"
                                            required
                                        >
                                        <small class="form-text">Format: sistolik/diastolik (mmHg)</small>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label">Berat Badan (kg) <span class="text-danger">*</span></label>
                                        <input
                                            type="number"
                                            step="0.1"
                                            min="1"
                                            name="berat_badan"
                                            class="form-control"
                                            placeholder="60.5"
                                            value="<?= htmlspecialchars($beratBadan); ?>"
                                            required
                                        >
                                        <small class="form-text">Satuan kilogram (kg)</small>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label">Suhu Tubuh (°C) <span class="text-danger">*</span></label>
                                        <input
                                            type="number"
                                            step="0.1"
                                            min="30"
                                            max="45"
                                            name="suhu_tubuh"
                                            class="form-control"
                                            placeholder="36.5"
                                            value="<?= htmlspecialchars($suhuTubuh); ?>"
                                            required
                                        >
                                        <small class="form-text">Satuan derajat Celsius (°C)</small>
                                    </div>

                                    <div class="col-12">
                                        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                            <label class="form-label mb-0">Alergi Obat (Opsional)</label>
                                            <button type="button" id="btnToggleAlergi" class="btn-outline-custom py-2 px-3">
                                                <i class="bi bi-plus-circle"></i>
                                                <?= $bukaFormAlergi ? 'Tambah Alergi Obat' : 'Ada Alergi Obat?'; ?>
                                            </button>
                                        </div>

                                        <div id="wadahAlergiObat" class="<?= $bukaFormAlergi ? '' : 'd-none'; ?>">
                                            <div id="daftarBarisAlergi" class="d-flex flex-column gap-2">
                                                <?php if (!empty($itemAlergiInput)): ?>
                                                    <?php foreach ($itemAlergiInput as $alg): ?>
                                                        <div class="detail-item alergi-row-item">
                                                            <div class="row g-2 align-items-center">
                                                                <div class="col-md-4">
                                                                    <label class="form-label">Nama Obat</label>
                                                                    <input
                                                                        type="text"
                                                                        name="alergi_nama[]"
                                                                        class="form-control"
                                                                        placeholder="Contoh: Paracetamol"
                                                                        value="<?= htmlspecialchars($alg['nama_obat']); ?>"
                                                                    >
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <label class="form-label">Reaksi</label>
                                                                    <input
                                                                        type="text"
                                                                        name="alergi_reaksi[]"
                                                                        class="form-control"
                                                                        placeholder="Contoh: Gatal, bengkak"
                                                                        value="<?= htmlspecialchars($alg['reaksi']); ?>"
                                                                    >
                                                                </div>
                                                                <div class="col-md-3">
                                                                    <label class="form-label">Tingkat</label>
                                                                    <input
                                                                        type="text"
                                                                        name="alergi_tingkat[]"
                                                                        class="form-control"
                                                                        placeholder="Ringan / Sedang / Berat"
                                                                        value="<?= htmlspecialchars($alg['tingkat']); ?>"
                                                                    >
                                                                </div>
                                                                <div class="col-md-1 text-end">
                                                                    <button type="button" class="action-btn delete-btn border-0 btn-hapus-alergi mt-md-4" title="Hapus alergi">
                                                                        <i class="bi bi-trash"></i>
                                                                    </button>
                                                                </div>
                                                                <div class="col-12">
                                                                    <label class="form-label">Catatan Alergi</label>
                                                                    <input
                                                                        type="text"
                                                                        name="alergi_catatan[]"
                                                                        class="form-control"
                                                                        placeholder="Catatan tambahan alergi obat (opsional)"
                                                                        value="<?= htmlspecialchars($alg['catatan']); ?>"
                                                                    >
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <small class="form-text d-block mt-1">
                                            Klik tombol di atas jika pasien memiliki alergi obat untuk mengisi nama obat, reaksi, tingkat, dan catatan.
                                        </small>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label">Catatan Pemeriksaan (Opsional)</label>
                                        <textarea
                                            name="catatan"
                                            class="form-control"
                                            rows="4"
                                            placeholder="Catatan kondisi fisik awal atau observasi tambahan..."
                                        ><?= htmlspecialchars($catatan); ?></textarea>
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
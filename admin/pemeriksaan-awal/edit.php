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

$idParam = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idParam || $idParam < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID pemeriksaan awal tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$sql = "
    SELECT
        pa.id AS pemeriksaan_id,
        pa.janji_temu_id,
        pa.admin_id,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        pa.catatan,
        pa.created_at,
        jt.dokter_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.keluhan,
        jt.status AS status_janji,
        p.id AS pasien_id,
        p.NIK,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi
    FROM pemeriksaan_awal pa
    INNER JOIN janji_temu jt ON jt.id = pa.janji_temu_id
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    WHERE pa.id = ? OR pa.janji_temu_id = ?
    ORDER BY (pa.id = ?) DESC
    LIMIT 1
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan data pemeriksaan awal.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$stmt->bind_param("iii", $idParam, $idParam, $idParam);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$data) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data pemeriksaan awal tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$statusJanjiSaatIni = strtolower(trim((string) ($data['status_janji'] ?? '')));
if (in_array($statusJanjiSaatIni, ['tidak_hadir', 'dibatalkan', 'ditolak', 'selesai'], true)) {
    $_SESSION['swal'] = [
        'title' => 'Tidak Dapat Diedit',
        'text'  => 'Data pemeriksaan awal tidak dapat diubah karena status janji temu sudah ' . str_replace('_', ' ', $statusJanjiSaatIni) . '.',
        'icon'  => 'warning',
    ];
    header("Location: show.php?id=" . (int) $data['janji_temu_id']);
    exit;
}

$pasienId = (int) ($data['pasien_id'] ?? 0);
$namaSp = $data['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($data['spesialisasi_id']) ? (int) $data['spesialisasi_id'] : null;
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
        (string) $data['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) ($data['dokter_id'] ?? 0),
        (string) $data['jam_kunjungan'],
        (int) $data['janji_temu_id'],
        $petaKodeSpesialisasi
    )
    : 'A-' . str_pad((string) $data['janji_temu_id'], 2, '0', STR_PAD_LEFT);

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

$pemeriksaanId = (int) $data['pemeriksaan_id'];
$janjiTemuId = (int) $data['janji_temu_id'];
$tekananDarah = (string) ($data['tekanan_darah'] ?? '');
$beratBadan = (string) ($data['berat_badan'] ?? '');
$suhuTubuh = (string) ($data['suhu_tubuh'] ?? '');
$itemAlergiInput = $alergiTersimpan;
$catatan = (string) ($data['catatan'] ?? '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tekananBaru = trim($_POST['tekanan_darah'] ?? '');
    $beratBaru = trim($_POST['berat_badan'] ?? '');
    $suhuBaru = trim($_POST['suhu_tubuh'] ?? '');
    $catatanBaru = trim($_POST['catatan'] ?? '');

    $arrNamaAlg = $_POST['alergi_nama'] ?? [];
    $arrReaksiAlg = $_POST['alergi_reaksi'] ?? [];
    $arrTingkatAlg = $_POST['alergi_tingkat'] ?? [];
    $arrCatatanAlg = $_POST['alergi_catatan'] ?? [];
    if (!is_array($arrNamaAlg)) {
        $arrNamaAlg = [$arrNamaAlg];
    }

    $alergiBaruInput = [];
    foreach ($arrNamaAlg as $idx => $nmAlg) {
        $nmClean = trim((string) $nmAlg);
        $rkClean = trim((string) ($arrReaksiAlg[$idx] ?? ''));
        $tkClean = trim((string) ($arrTingkatAlg[$idx] ?? ''));
        $ctClean = trim((string) ($arrCatatanAlg[$idx] ?? ''));

        if ($nmClean !== '' || $rkClean !== '' || $tkClean !== '' || $ctClean !== '') {
            $alergiBaruInput[] = [
                'nama_obat' => $nmClean,
                'reaksi'    => $rkClean,
                'tingkat'   => $tkClean,
                'catatan'   => $ctClean,
            ];
        }
    }

    if ($tekananBaru === '') {
        $error = 'Tekanan darah wajib diisi.';
    } elseif (!preg_match('/^\d{2,3}\/\d{2,3}$/', $tekananBaru)) {
        $error = 'Format tekanan darah tidak valid (contoh: 120/80).';
    } elseif ($beratBaru === '' || !is_numeric($beratBaru) || (float) $beratBaru <= 0) {
        $error = 'Berat badan wajib diisi dengan angka lebih dari 0.';
    } elseif ($suhuBaru === '' || !is_numeric($suhuBaru) || (float) $suhuBaru < 30 || (float) $suhuBaru > 45) {
        $error = 'Suhu tubuh wajib diisi dengan nilai yang wajar (30 - 45 °C).';
    }

    $daftarAlergiBaru = [];
    if ($error === '') {
        foreach ($alergiBaruInput as $algRow) {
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
        $beratSimpan = number_format((float) $beratBaru, 1, '.', '');
        $suhuSimpan = number_format((float) $suhuBaru, 1, '.', '');
        $catatanSimpan = $catatanBaru !== '' ? $catatanBaru : null;

        $conn->begin_transaction();

        try {
            $stmtUpdate = $conn->prepare(
                "UPDATE pemeriksaan_awal
                 SET admin_id = ?,
                     tekanan_darah = ?,
                     berat_badan = ?,
                     suhu_tubuh = ?,
                     catatan = ?
                 WHERE id = ?"
            );
            if (!$stmtUpdate) {
                throw new Exception('Gagal menyiapkan query update pemeriksaan awal.');
            }
            $stmtUpdate->bind_param(
                "issssi",
                $adminId,
                $tekananBaru,
                $beratSimpan,
                $suhuSimpan,
                $catatanSimpan,
                $pemeriksaanId
            );
            if (!$stmtUpdate->execute()) {
                $stmtUpdate->close();
                throw new Exception('Gagal memperbarui hasil pemeriksaan awal.');
            }
            $stmtUpdate->close();

            if ($pasienId > 0) {
                $stmtDelAlergi = $conn->prepare("DELETE FROM alergi_obat WHERE pasien_id = ?");
                if (!$stmtDelAlergi) {
                    throw new Exception('Gagal menyiapkan query hapus alergi obat lama.');
                }
                $stmtDelAlergi->bind_param("i", $pasienId);
                if (!$stmtDelAlergi->execute()) {
                    $stmtDelAlergi->close();
                    throw new Exception('Gagal menghapus alergi obat lama.');
                }
                $stmtDelAlergi->close();

                if (!empty($daftarAlergiBaru)) {
                    $stmtInsAlergi = $conn->prepare(
                        "INSERT INTO alergi_obat (pasien_id, nama_obat, reaksi, tingkat, catatan)
                         VALUES (?, ?, ?, ?, ?)"
                    );
                    if (!$stmtInsAlergi) {
                        throw new Exception('Gagal menyiapkan query simpan alergi obat.');
                    }
                    foreach ($daftarAlergiBaru as $algData) {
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
                    $stmtInsAlergi->close();
                }
            }

            $conn->commit();

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Hasil pemeriksaan awal berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: show.php?id=" . $janjiTemuId);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = 'Gagal memperbarui hasil pemeriksaan awal. Silakan coba lagi.';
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

    $tekananDarah = $tekananBaru;
    $beratBadan = $beratBaru;
    $suhuTubuh = $suhuBaru;
    $itemAlergiInput = $alergiBaruInput;
    $catatan = $catatanBaru;
}

$bukaFormAlergi = !empty($itemAlergiInput);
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
                    <h2>Edit Pemeriksaan Awal</h2>
                    <p>Perbarui tanda vital, riwayat alergi obat, dan catatan pemeriksaan awal pasien.</p>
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
                                    <i class="bi <?= htmlspecialchars($ikonPemeriksaan); ?> me-1"></i>
                                    <?= htmlspecialchars($kodeAntrean); ?>
                                </strong>
                            </div>

                            <div class="detail-item">
                                <label>Dokter Tujuan</label>
                                <strong><?= htmlspecialchars($data['nama_dokter'] ?? '-'); ?></strong>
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

                            <div class="detail-item full-width">
                                <label>Keluhan Awal</label>
                                <strong>
                                    <?= !empty($data['keluhan'])
                                        ? nl2br(htmlspecialchars($data['keluhan']))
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
                                    <h6>Perbarui Tanda Vital, Alergi Obat &amp; Catatan</h6>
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
                                            Klik tombol di atas untuk menambah atau mengubah data alergi obat pasien.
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
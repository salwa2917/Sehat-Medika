<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/antrean.php';

$conn = $GLOBALS['conn'];
wajibRole('apoteker');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'resep-obat';

$resepId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$resepId || $resepId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID resep tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$kolomDetail = [];
$resColDetail = mysqli_query($conn, "SHOW COLUMNS FROM detail_resep");
if ($resColDetail) {
    while ($col = mysqli_fetch_assoc($resColDetail)) {
        if (!empty($col['Field'])) {
            $kolomDetail[strtolower((string) $col['Field'])] = true;
        }
    }
}
$adaHargaSatuanDetail = isset($kolomDetail['harga_satuan']);
$adaSubtotalDetail    = isset($kolomDetail['subtotal']);

$sqlResep = "
    SELECT
        ro.id AS resep_id,
        ro.janji_temu_id,
        ro.dokter_id,
        ro.catatan AS catatan_resep,
        ro.tanggal_resep,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.status AS status_janji,
        p.NIK,
        u.nama AS nama_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh
    FROM resep_obat ro
    INNER JOIN janji_temu jt ON jt.id = ro.janji_temu_id
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = COALESCE(ro.dokter_id, jt.dokter_id)
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
    WHERE ro.id = ?
    LIMIT 1
";

$stmtResep = mysqli_prepare($conn, $sqlResep);
if (!$stmtResep) {
    die("Gagal menyiapkan query resep: " . mysqli_error($conn));
}
mysqli_stmt_bind_param($stmtResep, "i", $resepId);
mysqli_stmt_execute($stmtResep);
$resep = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtResep));
mysqli_stmt_close($stmtResep);

if (!$resep) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data resep obat tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$detailObat = [];
$stmtDetail = mysqli_prepare(
    $conn,
    "SELECT
        dr.id,
        dr.resep_id,
        dr.obat_id,
        dr.nama_obat,
        dr.dosis,
        dr.jumlah,
        dr.aturan_pakai,
        o.id AS master_obat_id,
        o.stok,
        o.harga,
        o.status AS status_obat,
        o.satuan
     FROM detail_resep dr
     LEFT JOIN obat o
        ON o.id = dr.obat_id
        OR (dr.obat_id IS NULL AND LOWER(TRIM(o.nama_obat)) = LOWER(TRIM(dr.nama_obat)))
     WHERE dr.resep_id = ?
     ORDER BY dr.id ASC"
);
if ($stmtDetail) {
    mysqli_stmt_bind_param($stmtDetail, "i", $resepId);
    mysqli_stmt_execute($stmtDetail);
    $resDetail = mysqli_stmt_get_result($stmtDetail);
    while ($resDetail && ($rowDet = mysqli_fetch_assoc($resDetail))) {
        $detailObat[] = $rowDet;
    }
    mysqli_stmt_close($stmtDetail);
}

$opsiStatusResep = [
    'menunggu_obat'       => 'Menunggu Obat',
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
];

$statusSaatIni = strtolower(trim((string) ($resep['status_janji'] ?? 'menunggu_obat')));
if (!array_key_exists($statusSaatIni, $opsiStatusResep)) {
    $statusSaatIni = 'menunggu_pembayaran';
}

$statusDipilih = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? strtolower(trim((string) ($_POST['status'] ?? $statusSaatIni)))
    : $statusSaatIni;

if (!array_key_exists($statusDipilih, $opsiStatusResep)) {
    $statusDipilih = 'menunggu_pembayaran';
}

// Pisahkan catatan umum, catatan per obat tersimpan, dan baris ringkasan tagihan lama
$catatanMentah = (string) ($resep['catatan_resep'] ?? '');
$catatanUmumAwal = '';
$catatanPerNamaObatAwal = [];

if ($catatanMentah !== '') {
    $blokBagian = preg_split("/\n\n/", $catatanMentah);
    foreach ($blokBagian as $blok) {
        $blokTrim = trim((string) $blok);
        if ($blokTrim === '') {
            continue;
        }

        if (strpos($blokTrim, "Catatan Obat:") === 0) {
            $lines = explode("\n", $blokTrim);
            foreach ($lines as $line) {
                $lineBersih = trim((string) $line);
                if (strpos($lineBersih, "-") === 0) {
                    $lineBersih = trim(substr($lineBersih, 1));
                }
                if (preg_match('/^\[(.+?)\]\s*(.*)$/u', $lineBersih, $cocok)) {
                    $namaObatKey = mb_strtolower(trim((string) $cocok[1]), 'UTF-8');
                    $isiCat = trim((string) $cocok[2]);
                    if ($namaObatKey !== '' && $isiCat !== '') {
                        $catatanPerNamaObatAwal[$namaObatKey] = $isiCat;
                    }
                }
            }
        } elseif (strpos($blokTrim, "Total Tagihan Obat Tersedia:") === 0) {
            // Diabaikan saat dimuat ke input agar otomatis dihitung ulang saat disimpan
        } else {
            $catatanUmumAwal = ($catatanUmumAwal !== '')
                ? ($catatanUmumAwal . "\n\n" . $blokTrim)
                : $blokTrim;
        }
    }
}

$catatanObatAwalByDetId = [];
foreach ($detailObat as $item) {
    $detId = (int) $item['id'];
    $namaKey = mb_strtolower(trim((string) ($item['nama_obat'] ?? '')), 'UTF-8');
    $catatanObatAwalByDetId[$detId] = $catatanPerNamaObatAwal[$namaKey] ?? '';
}

$catatanInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['catatan'] ?? ''))
    : $catatanUmumAwal;

$aturanPost = $_POST['aturan_pakai'] ?? [];
$catatanObatPost = $_POST['catatan_obat'] ?? [];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!array_key_exists($statusDipilih, $opsiStatusResep)) {
        $error = 'Status kunjungan tidak valid.';
    }

    $barisCatatanObat = [];
    if (!empty($detailObat)) {
        foreach ($detailObat as $item) {
            $detId = (int) $item['id'];
            $catItem = array_key_exists($detId, $catatanObatPost)
                ? trim((string) $catatanObatPost[$detId])
                : (string) ($catatanObatAwalByDetId[$detId] ?? '');

            if ($catItem !== '') {
                $barisCatatanObat[] = '[' . ($item['nama_obat'] ?? 'Obat') . '] ' . $catItem;
            }
        }
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            $stmtObatById = mysqli_prepare(
                $conn,
                "SELECT id, nama_obat, COALESCE(stok, 0) AS stok, COALESCE(harga, 0) AS harga, COALESCE(status, 'aktif') AS status_obat
                 FROM obat
                 WHERE id = ?
                 LIMIT 1"
            );
            $stmtObatByNama = mysqli_prepare(
                $conn,
                "SELECT id, nama_obat, COALESCE(stok, 0) AS stok, COALESCE(harga, 0) AS harga, COALESCE(status, 'aktif') AS status_obat
                 FROM obat
                 WHERE LOWER(TRIM(nama_obat)) = LOWER(TRIM(?))
                 LIMIT 1"
            );
            $stmtKurangStok = mysqli_prepare(
                $conn,
                "UPDATE obat
                 SET stok = stok - ?
                 WHERE id = ?"
            );
            $stmtTambahStok = mysqli_prepare(
                $conn,
                "UPDATE obat
                 SET stok = stok + ?
                 WHERE id = ?"
            );

            if (!$stmtObatById || !$stmtObatByNama || !$stmtKurangStok || !$stmtTambahStok) {
                throw new Exception('Gagal menyiapkan query penyesuaian stok dan harga obat.');
            }

            $totalTagihanObat = 0.0;
            $perubahanStatus = ($statusSaatIni !== $statusDipilih);

            if (!empty($detailObat)) {
                $stmtUpdDetail = mysqli_prepare(
                    $conn,
                    "UPDATE detail_resep
                     SET aturan_pakai = ?
                     WHERE id = ? AND resep_id = ?"
                );
                if (!$stmtUpdDetail) {
                    throw new Exception('Gagal menyiapkan query update aturan pakai: ' . mysqli_error($conn));
                }

                foreach ($detailObat as $item) {
                    $detId = (int) $item['id'];
                    $qty = (int) ($item['jumlah'] ?? 0);
                    $obatIdItem = (int) ($item['obat_id'] ?? 0);
                    $namaItem = trim((string) ($item['nama_obat'] ?? ''));
                    $catItem = array_key_exists($detId, $catatanObatPost)
                        ? trim((string) $catatanObatPost[$detId])
                        : (string) ($catatanObatAwalByDetId[$detId] ?? '');

                    $teksAturan = trim((string) ($aturanPost[$detId] ?? ''));
                    if ($teksAturan === '' || strtolower($teksAturan) === 'menunggu apoteker') {
                        $teksAturan = '-';
                    }

                    mysqli_stmt_bind_param($stmtUpdDetail, "sii", $teksAturan, $detId, $resepId);
                    if (!mysqli_stmt_execute($stmtUpdDetail)) {
                        $err = mysqli_stmt_error($stmtUpdDetail);
                        mysqli_stmt_close($stmtUpdDetail);
                        throw new Exception('Gagal menyimpan aturan pakai obat: ' . $err);
                    }

                    $obatRow = null;
                    if ($obatIdItem > 0) {
                        mysqli_stmt_bind_param($stmtObatById, "i", $obatIdItem);
                        mysqli_stmt_execute($stmtObatById);
                        $obatRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtObatById));
                    }
                    if (!$obatRow && $namaItem !== '') {
                        mysqli_stmt_bind_param($stmtObatByNama, "s", $namaItem);
                        mysqli_stmt_execute($stmtObatByNama);
                        $obatRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtObatByNama));
                    }

                    $stokSekarang = $obatRow ? (int) $obatRow['stok'] : 0;
                    $hargaSatuan  = $obatRow ? (float) $obatRow['harga'] : 0.0;
                    $stObat       = $obatRow ? strtolower(trim((string) $obatRow['status_obat'])) : 'tidak_ada';

                    $adaDiKlinikDanCukup = (
                        $obatRow !== null
                        && $qty > 0
                        && !in_array($stObat, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true)
                        && ($stokSekarang >= $qty || $statusSaatIni === 'menunggu_pembayaran')
                    );

                    if ($adaDiKlinikDanCukup && $qty > 0) {
                        $subtotalItem = $qty * $hargaSatuan;
                        $totalTagihanObat += $subtotalItem;

                        if ($perubahanStatus) {
                            $targetObatId = (int) $obatRow['id'];
                            if ($statusSaatIni === 'menunggu_obat' && $statusDipilih === 'menunggu_pembayaran') {
                                mysqli_stmt_bind_param($stmtKurangStok, "ii", $qty, $targetObatId);
                                if (!mysqli_stmt_execute($stmtKurangStok)) {
                                    throw new Exception('Gagal mengurangi stok obat "' . $obatRow['nama_obat'] . '".');
                                }
                            } elseif ($statusSaatIni === 'menunggu_pembayaran' && $statusDipilih === 'menunggu_obat') {
                                mysqli_stmt_bind_param($stmtTambahStok, "ii", $qty, $targetObatId);
                                if (!mysqli_stmt_execute($stmtTambahStok)) {
                                    throw new Exception('Gagal mengembalikan stok obat "' . $obatRow['nama_obat'] . '".');
                                }
                            }
                        }

                        if ($adaHargaSatuanDetail || $adaSubtotalDetail) {
                            $sets = [];
                            $typesDet = "";
                            $paramsDet = [];

                            if ($adaHargaSatuanDetail) {
                                $sets[] = "harga_satuan = ?";
                                $typesDet .= "d";
                                $paramsDet[] = $hargaSatuan;
                            }
                            if ($adaSubtotalDetail) {
                                $sets[] = "subtotal = ?";
                                $typesDet .= "d";
                                $paramsDet[] = $subtotalItem;
                            }

                            $typesDet .= "i";
                            $paramsDet[] = $detId;
                            $stmtSetHarga = mysqli_prepare($conn, "UPDATE detail_resep SET " . implode(", ", $sets) . " WHERE id = ?");
                            if ($stmtSetHarga) {
                                mysqli_stmt_bind_param($stmtSetHarga, $typesDet, ...$paramsDet);
                                mysqli_stmt_execute($stmtSetHarga);
                                mysqli_stmt_close($stmtSetHarga);
                            }
                        }
                    } else {
                        if ($adaHargaSatuanDetail || $adaSubtotalDetail) {
                            $sets = [];
                            if ($adaHargaSatuanDetail) {
                                $sets[] = "harga_satuan = 0";
                            }
                            if ($adaSubtotalDetail) {
                                $sets[] = "subtotal = 0";
                            }
                            if (!empty($sets)) {
                                mysqli_query($conn, "UPDATE detail_resep SET " . implode(", ", $sets) . " WHERE id = " . $detId);
                            }
                        }

                        if ($catItem === '') {
                            $labelObat = $namaItem !== '' ? $namaItem : 'Obat';
                            $sudahAdaCatatan = false;
                            foreach ($barisCatatanObat as $sudah) {
                                if (str_starts_with($sudah, '[' . $labelObat . ']')) {
                                    $sudahAdaCatatan = true;
                                    break;
                                }
                            }
                            if (!$sudahAdaCatatan) {
                                $barisCatatanObat[] = '[' . $labelObat . '] Tidak tersedia di klinik.';
                            }
                        }
                    }
                }
                mysqli_stmt_close($stmtUpdDetail);
            }

            mysqli_stmt_close($stmtObatById);
            mysqli_stmt_close($stmtObatByNama);
            mysqli_stmt_close($stmtKurangStok);
            mysqli_stmt_close($stmtTambahStok);

            $bagianCatatan = [];
            if ($catatanInput !== '') {
                $bagianCatatan[] = $catatanInput;
            }
            if (!empty($barisCatatanObat)) {
                $bagianCatatan[] = "Catatan Obat:\n- " . implode("\n- ", $barisCatatanObat);
            }
            $bagianCatatan[] = "Total Tagihan Obat Tersedia: Rp " . number_format($totalTagihanObat, 0, ',', '.');
            $catatanSimpan = implode("\n\n", $bagianCatatan);

            $stmtUpdResep = mysqli_prepare(
                $conn,
                "UPDATE resep_obat
                 SET catatan = ?
                 WHERE id = ?"
            );
            if (!$stmtUpdResep) {
                throw new Exception('Gagal menyiapkan query update resep: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmtUpdResep, "si", $catatanSimpan, $resepId);
            if (!mysqli_stmt_execute($stmtUpdResep)) {
                $err = mysqli_stmt_error($stmtUpdResep);
                mysqli_stmt_close($stmtUpdResep);
                throw new Exception('Gagal memperbarui catatan resep: ' . $err);
            }
            mysqli_stmt_close($stmtUpdResep);

            $janjiId = (int) $resep['janji_temu_id'];
            $stmtUpdJanji = mysqli_prepare(
                $conn,
                "UPDATE janji_temu
                 SET status = ?
                 WHERE id = ?"
            );
            if (!$stmtUpdJanji) {
                throw new Exception('Gagal menyiapkan query update janji_temu: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmtUpdJanji, "si", $statusDipilih, $janjiId);
            if (!mysqli_stmt_execute($stmtUpdJanji)) {
                $err = mysqli_stmt_error($stmtUpdJanji);
                mysqli_stmt_close($stmtUpdJanji);
                throw new Exception('Gagal memperbarui status kunjungan: ' . $err);
            }
            mysqli_stmt_close($stmtUpdJanji);

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data resep, catatan obat, stok, dan perhitungan harga obat berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage() ?: 'Gagal menyimpan perubahan resep.';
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

$namaSp = $resep['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($resep['spesialisasi_id']) ? (int) $resep['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi')
    ? ikonSpesialisasi($namaSp)
    : 'bi-hospital';
$kodeAntrean = function_exists('formatKodeAntrean')
    ? formatKodeAntrean(
        $conn,
        (string) $resep['tanggal_kunjungan'],
        $spId,
        $namaSp,
        (int) ($resep['dokter_id'] ?? 0),
        (string) $resep['jam_kunjungan'],
        (int) $resep['janji_temu_id']
    )
    : 'R-' . str_pad((string) $resepId, 2, '0', STR_PAD_LEFT);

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

$estimasiTotalTersedia = 0.0;
foreach ($detailObat as $itmPreview) {
    $qPrev = (int) ($itmPreview['jumlah'] ?? 0);
    $stPrev = isset($itmPreview['stok']) ? (int) $itmPreview['stok'] : 0;
    $hrPrev = isset($itmPreview['harga']) ? (float) $itmPreview['harga'] : 0.0;
    $adaPrev = ($itmPreview['master_obat_id'] !== null) && ($qPrev > 0) && ($stPrev >= $qPrev || $statusSaatIni === 'menunggu_pembayaran');
    if ($adaPrev) {
        $estimasiTotalTersedia += ($qPrev * $hrPrev);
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

                    <span class="heading-label d-block">PELAYANAN FARMASI</span>
                    <h2>Proses Resep Obat</h2>
                    <p>Isi aturan pakai tiap obat, beri catatan bila ada obat habis/kosong, dan perbarui status resep pasien.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a href="show.php?id=<?= (int) $resepId; ?>" class="btn-outline-custom">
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
                                <h5><?= htmlspecialchars($resep['nama_pasien']); ?></h5>
                                <p>
                                    No. Antrean: <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                                    &bull;
                                    NIK: <?= htmlspecialchars($resep['NIK'] ?? '-'); ?>
                                </p>
                            </div>
                        </div>

                        <div class="detail-grid">
                            <div class="detail-item">
                                <label>Dokter Penulis Resep</label>
                                <strong><?= htmlspecialchars($resep['nama_dokter'] ?? '-'); ?></strong>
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
                                <strong><?= date('d-m-Y', strtotime($resep['tanggal_kunjungan'])); ?></strong>
                            </div>

                            <div class="detail-item">
                                <label>Jam Kunjungan</label>
                                <strong><?= htmlspecialchars(substr((string) $resep['jam_kunjungan'], 0, 5)); ?> WIB</strong>
                            </div>

                            <div class="detail-item full-width">
                                <label>Total Tagihan Obat Tersedia</label>
                                <strong>Rp <?= number_format($estimasiTotalTersedia, 0, ',', '.'); ?></strong>
                            </div>

                            <div class="detail-item full-width">
                                <label>Catatan Resep / Dokter</label>
                                <strong>
                                    <?= !empty($resep['catatan_resep'])
                                        ? nl2br(htmlspecialchars($resep['catatan_resep']))
                                        : 'Tidak ada catatan tambahan.'; ?>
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
                                    <h6>Status Kunjungan, Aturan Pakai &amp; Catatan Obat</h6>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Status Kunjungan <span class="text-danger">*</span></label>
                                        <select name="status" class="form-select" required>
                                            <?php foreach ($opsiStatusResep as $kodeSt => $labelSt): ?>
                                                <option value="<?= htmlspecialchars($kodeSt); ?>" <?= ($statusDipilih === $kodeSt) ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($labelSt); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Catatan Apoteker</label>
                                        <input
                                            type="text"
                                            name="catatan"
                                            class="form-control"
                                            placeholder="Opsional, catatan penyerahan obat..."
                                            value="<?= htmlspecialchars($catatanInput); ?>"
                                        >
                                    </div>
                                </div>

                                <div class="d-flex flex-column gap-3">
                                    <?php if (!empty($detailObat)): ?>
                                        <?php foreach ($detailObat as $item): ?>
                                            <?php
                                            $detId = (int) $item['id'];
                                            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                                                $nilaiAturan = trim((string) ($aturanPost[$detId] ?? ''));
                                                $nilaiCatatanObat = array_key_exists($detId, $catatanObatPost)
                                                    ? trim((string) $catatanObatPost[$detId])
                                                    : (string) ($catatanObatAwalByDetId[$detId] ?? '');
                                            } else {
                                                $rawAturan = trim((string) ($item['aturan_pakai'] ?? ''));
                                                $isKosong = (
                                                    $rawAturan === ''
                                                    || $rawAturan === '-'
                                                    || strtolower($rawAturan) === 'null'
                                                    || strtolower($rawAturan) === 'menunggu apoteker'
                                                );
                                                $nilaiAturan = $isKosong ? '' : $rawAturan;
                                                $nilaiCatatanObat = (string) ($catatanObatAwalByDetId[$detId] ?? '');
                                            }

                                            $qtyButuh = (int) ($item['jumlah'] ?? 0);
                                            $adaMaster = ($item['master_obat_id'] !== null);
                                            $stokObat = $adaMaster ? (int) ($item['stok'] ?? 0) : null;
                                            $hargaObat = $adaMaster ? (float) ($item['harga'] ?? 0) : 0.0;
                                            $stObat = strtolower(trim((string) ($item['status_obat'] ?? 'aktif')));
                                            $bisaHitung = $adaMaster
                                                && $qtyButuh > 0
                                                && ($stokObat >= $qtyButuh || $statusSaatIni === 'menunggu_pembayaran')
                                                && !in_array($stObat, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true);
                                            $subtotalTampil = $bisaHitung ? ($qtyButuh * $hargaObat) : 0.0;
                                            ?>
                                            <div class="detail-item">
                                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                    <div>
                                                        <strong><?= htmlspecialchars($item['nama_obat']); ?></strong>
                                                        <?php if (!$adaMaster): ?>
                                                            <small class="form-text d-block text-danger fw-bold">
                                                                Tidak tersedia di klinik
                                                            </small>
                                                        <?php else: ?>
                                                            <small class="form-text d-block <?= !$bisaHitung ? 'text-danger fw-bold' : ''; ?>">
                                                                Stok: <?= (int) $stokObat; ?> <?= htmlspecialchars((string) ($item['satuan'] ?? '')); ?>
                                                                &bull;
                                                                Harga: Rp <?= number_format($hargaObat, 0, ',', '.'); ?>
                                                                &bull;
                                                                Subtotal: Rp <?= number_format($subtotalTampil, 0, ',', '.'); ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </div>

                                                    <span class="data-count">
                                                        Jumlah: <?= $qtyButuh; ?>
                                                    </span>
                                                </div>

                                                <div class="row g-2">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Aturan Pakai Obat Ini</label>
                                                        <input
                                                            type="text"
                                                            name="aturan_pakai[<?= $detId; ?>]"
                                                            class="form-control"
                                                            value="<?= htmlspecialchars($nilaiAturan); ?>"
                                                            placeholder="Misal: 3x1 sesudah makan"
                                                        >
                                                    </div>

                                                    <div class="col-md-6">
                                                        <label class="form-label">Catatan Obat (Bila Habis / Kosong)</label>
                                                        <input
                                                            type="text"
                                                            name="catatan_obat[<?= $detId; ?>]"
                                                            class="form-control"
                                                            value="<?= htmlspecialchars($nilaiCatatanObat); ?>"
                                                            placeholder="Misal: Stok habis, konfirmasi dokter / ganti obat"
                                                        >
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="detail-item text-center">
                                            <small class="form-text">Belum ada detail obat pada resep ini.</small>
                                        </div>
                                    <?php endif; ?>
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
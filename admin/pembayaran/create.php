<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'pembayaran';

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

/**
 * Mengambil catatan per obat dari kolom resep_obat.catatan
 * Format yang disimpan apoteker: [Nama Obat] Catatan...
 */
function ekstrakCatatanObatDariResep(string $catatanMentah): array
{
    $hasil = [];
    if ($catatanMentah === '') {
        return $hasil;
    }

    $blokBagian = preg_split("/\n\n/", $catatanMentah);
    foreach ($blokBagian as $blok) {
        $blokTrim = trim((string) $blok);
        if ($blokTrim === '' || strpos($blokTrim, "Catatan Obat:") !== 0) {
            continue;
        }

        $lines = explode("\n", $blokTrim);
        foreach ($lines as $line) {
            $lineBersih = trim((string) $line);
            if (strpos($lineBersih, "-") === 0) {
                $lineBersih = trim(substr($lineBersih, 1));
            }
            if (preg_match('/^\[(.+?)\]\s*(.*)$/u', $lineBersih, $cocok)) {
                $key = mb_strtolower(trim((string) $cocok[1]), 'UTF-8');
                $cat = trim((string) $cocok[2]);
                if ($key !== '' && $cat !== '') {
                    $hasil[$key] = $cat;
                }
            }
        }
    }

    return $hasil;
}

$error = '';

$queryJanji = "
    SELECT
        jt.id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.keluhan,
        jt.status AS status_janji,
        u.nama AS nama_pasien,
        d.nama_dokter,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        COALESCE((
            SELECT ro.catatan
            FROM resep_obat ro
            WHERE ro.janji_temu_id = jt.id
            ORDER BY ro.id DESC
            LIMIT 1
        ), '') AS catatan_resep,
        COALESCE((
            SELECT SUM(
                CASE
                    WHEN o.id IS NOT NULL
                     AND COALESCE(dr.jumlah, 0) > 0
                     AND LOWER(TRIM(COALESCE(o.status, 'aktif'))) NOT IN ('habis', 'nonaktif', 'tidak_tersedia', 'kosong')
                     AND COALESCE(o.stok, 0) >= COALESCE(dr.jumlah, 0)
                    THEN COALESCE(dr.jumlah, 0) * COALESCE(o.harga, 0)
                    ELSE 0
                END
            )
            FROM resep_obat ro
            INNER JOIN detail_resep dr ON dr.resep_id = ro.id
            LEFT JOIN obat o
                ON o.id = dr.obat_id
                OR (dr.obat_id IS NULL AND LOWER(TRIM(o.nama_obat)) = LOWER(TRIM(dr.nama_obat)))
            WHERE ro.janji_temu_id = jt.id
        ), 0) AS estimasi_biaya_obat
    FROM janji_temu jt
    INNER JOIN pasien p ON jt.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON jt.dokter_id = d.id
    LEFT JOIN pemeriksaan_awal pa ON pa.janji_temu_id = jt.id
    WHERE LOWER(TRIM(COALESCE(jt.status, ''))) IN ('menunggu_pembayaran', 'selesai')
      AND NOT EXISTS (
          SELECT 1
          FROM pembayaran pb
          WHERE pb.janji_temu_id = jt.id
      )
    ORDER BY jt.tanggal_kunjungan DESC, jt.jam_kunjungan DESC, jt.id DESC
";

$resultJanji = mysqli_query($conn, $queryJanji);
$daftarJanji = [];
$petaBiayaObat = [];
$petaInfoJanji = [];

if ($resultJanji) {
    while ($rowJ = mysqli_fetch_assoc($resultJanji)) {
        $jid = (int) $rowJ['id'];
        $daftarJanji[] = $rowJ;
        $petaBiayaObat[$jid] = (int) round((float) ($rowJ['estimasi_biaya_obat'] ?? 0));
        $catatanObatResep = ekstrakCatatanObatDariResep((string) ($rowJ['catatan_resep'] ?? ''));

        // Ambil semua obat pada resep (baik tersedia maupun tidak tersedia)
        $obatItems = [];
        $stmtObat = mysqli_prepare(
            $conn,
            "SELECT
                COALESCE(o.nama_obat, dr.nama_obat) AS nama_obat,
                dr.nama_obat AS nama_obat_resep,
                dr.dosis,
                dr.jumlah,
                dr.aturan_pakai,
                o.id AS master_obat_id,
                COALESCE(o.harga, 0) AS harga,
                COALESCE(o.stok, 0) AS stok,
                o.satuan,
                o.status AS status_obat
             FROM resep_obat ro
             INNER JOIN detail_resep dr ON dr.resep_id = ro.id
             LEFT JOIN obat o
                ON o.id = dr.obat_id
                OR (dr.obat_id IS NULL AND LOWER(TRIM(o.nama_obat)) = LOWER(TRIM(dr.nama_obat)))
             WHERE ro.janji_temu_id = ?
             ORDER BY dr.id ASC"
        );
        if ($stmtObat) {
            mysqli_stmt_bind_param($stmtObat, "i", $jid);
            mysqli_stmt_execute($stmtObat);
            $resObat = mysqli_stmt_get_result($stmtObat);
            while ($resObat && ($rowO = mysqli_fetch_assoc($resObat))) {
                $jmlObat = (int) ($rowO['jumlah'] ?? 0);
                $hrgObat = (float) ($rowO['harga'] ?? 0);
                $stokObat = (int) ($rowO['stok'] ?? 0);
                $adaMaster = ($rowO['master_obat_id'] !== null);
                $stObat = strtolower(trim((string) ($rowO['status_obat'] ?? 'aktif')));
                $tersedia = $adaMaster
                    && $jmlObat > 0
                    && !in_array($stObat, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true)
                    && $stokObat >= $jmlObat;

                $namaTampil = (string) ($rowO['nama_obat'] ?? '-');
                $namaResep = (string) ($rowO['nama_obat_resep'] ?? $namaTampil);
                $keyCat1 = mb_strtolower(trim($namaTampil), 'UTF-8');
                $keyCat2 = mb_strtolower(trim($namaResep), 'UTF-8');
                $catApoteker = $catatanObatResep[$keyCat1] ?? ($catatanObatResep[$keyCat2] ?? '');

                $obatItems[] = [
                    'nama_obat'        => $namaTampil,
                    'dosis'            => (string) ($rowO['dosis'] ?? '-'),
                    'jumlah'           => $jmlObat,
                    'aturan_pakai'     => (string) ($rowO['aturan_pakai'] ?? '-'),
                    'satuan'           => (string) ($rowO['satuan'] ?? ''),
                    'tersedia'         => $tersedia,
                    'catatan_apoteker' => $catApoteker,
                    'subtotal'         => $tersedia ? (int) round($jmlObat * $hrgObat) : 0,
                ];
            }
            mysqli_stmt_close($stmtObat);
        }

        $petaInfoJanji[$jid] = [
            'nama_pasien'       => (string) ($rowJ['nama_pasien'] ?? '-'),
            'nama_dokter'       => (string) ($rowJ['nama_dokter'] ?? '-'),
            'tanggal_kunjungan' => !empty($rowJ['tanggal_kunjungan']) ? date('d-m-Y', strtotime($rowJ['tanggal_kunjungan'])) : '-',
            'jam_kunjungan'     => !empty($rowJ['jam_kunjungan']) ? substr((string) $rowJ['jam_kunjungan'], 0, 5) . ' WIB' : '-',
            'keluhan'           => trim((string) ($rowJ['keluhan'] ?? '')) !== '' ? (string) $rowJ['keluhan'] : '-',
            'tekanan_darah'     => trim((string) ($rowJ['tekanan_darah'] ?? '')) !== '' ? (string) $rowJ['tekanan_darah'] : '-',
            'berat_badan'       => trim((string) ($rowJ['berat_badan'] ?? '')) !== '' ? (string) $rowJ['berat_badan'] . ' kg' : '-',
            'suhu_tubuh'        => trim((string) ($rowJ['suhu_tubuh'] ?? '')) !== '' ? (string) $rowJ['suhu_tubuh'] . ' °C' : '-',
            'obat'              => $obatItems,
        ];
    }
}

$opsiMetode = [
    'transfer' => 'Transfer',
    'debit'    => 'Debit',
    'tunai'    => 'Tunai',
];
$allowedStatus = ['belum_bayar', 'menunggu', 'lunas'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $janji_temu_id = filter_input(INPUT_POST, 'janji_temu_id', FILTER_VALIDATE_INT);

    $biayaPemeriksaanRaw = str_replace(['.', ','], ['', '.'], trim($_POST['biaya_pemeriksaan'] ?? '0'));
    $biayaObatRaw = str_replace(['.', ','], ['', '.'], trim($_POST['biaya_obat'] ?? '0'));

    $biayaPemeriksaan = is_numeric($biayaPemeriksaanRaw) ? (float) $biayaPemeriksaanRaw : -1.0;
    $biayaObat = is_numeric($biayaObatRaw) ? (float) $biayaObatRaw : -1.0;
    $jumlah = ($biayaPemeriksaan >= 0 && $biayaObat >= 0) ? ($biayaPemeriksaan + $biayaObat) : 0.0;

    $metode = strtolower(trim($_POST['metode_pembayaran'] ?? ''));
    $status = strtolower(trim($_POST['status'] ?? 'lunas'));

    if (!$janji_temu_id || $janji_temu_id <= 0) {
        $error = 'Silakan pilih janji temu.';
    } elseif ($biayaPemeriksaan < 0 || $biayaObat < 0) {
        $error = 'Biaya pemeriksaan dan biaya obat tidak boleh bernilai negatif.';
    } elseif ($jumlah <= 0) {
        $error = 'Total pembayaran harus lebih dari 0.';
    } elseif ($metode !== '' && !array_key_exists($metode, $opsiMetode)) {
        $error = 'Metode pembayaran tidak valid. Pilih Transfer, Debit, atau Tunai.';
    } elseif (!in_array($status, $allowedStatus, true)) {
        $error = 'Status pembayaran tidak valid.';
    } else {
        $cek = mysqli_prepare($conn, "
            SELECT jt.id
            FROM janji_temu jt
            WHERE jt.id = ?
              AND LOWER(TRIM(COALESCE(jt.status, ''))) IN ('menunggu_pembayaran', 'selesai')
              AND NOT EXISTS (
                  SELECT 1
                  FROM pembayaran pb
                  WHERE pb.janji_temu_id = jt.id
              )
        ");

        if (!$cek) {
            $error = 'Gagal memeriksa data janji temu.';
        } else {
            mysqli_stmt_bind_param($cek, "i", $janji_temu_id);
            mysqli_stmt_execute($cek);
            $hasilCek = mysqli_stmt_get_result($cek);
            $ditemukan = $hasilCek && mysqli_num_rows($hasilCek) > 0;
            mysqli_stmt_close($cek);

            if (!$ditemukan) {
                $error = 'Janji temu tidak ditemukan, belum siap bayar, atau sudah memiliki pembayaran.';
            } else {
                $metodeSimpan = $metode !== '' ? $metode : null;
                $tanggalBayarSimpan = ($status === 'lunas') ? date('Y-m-d H:i:s') : null;
                $adminSimpan = $userId > 0 ? $userId : null;

                mysqli_begin_transaction($conn);

                try {
                    $insert = mysqli_prepare($conn, "
                        INSERT INTO pembayaran (
                            janji_temu_id,
                            jumlah,
                            metode_pembayaran,
                            status,
                            tanggal_pembayaran,
                            biaya_pemeriksaan,
                            biaya_obat,
                            admin_id
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");

                    if (!$insert) {
                        throw new Exception('Gagal menyiapkan data pembayaran.');
                    }

                    mysqli_stmt_bind_param(
                        $insert,
                        "idsssddi",
                        $janji_temu_id,
                        $jumlah,
                        $metodeSimpan,
                        $status,
                        $tanggalBayarSimpan,
                        $biayaPemeriksaan,
                        $biayaObat,
                        $adminSimpan
                    );

                    if (!mysqli_stmt_execute($insert)) {
                        mysqli_stmt_close($insert);
                        throw new Exception('Pembayaran gagal ditambahkan.');
                    }
                    mysqli_stmt_close($insert);

                    if ($status === 'lunas') {
                        $updJanji = mysqli_prepare(
                            $conn,
                            "UPDATE janji_temu SET status = 'selesai' WHERE id = ?"
                        );
                        if ($updJanji) {
                            mysqli_stmt_bind_param($updJanji, "i", $janji_temu_id);
                            mysqli_stmt_execute($updJanji);
                            mysqli_stmt_close($updJanji);
                        }
                    }

                    mysqli_commit($conn);

                    $_SESSION['swal'] = [
                        'title' => 'Berhasil!',
                        'text'  => 'Data pembayaran berhasil ditambahkan.',
                        'icon'  => 'success',
                    ];
                    header("Location: index.php");
                    exit;
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    $error = $e->getMessage() ?: 'Pembayaran gagal ditambahkan.';
                }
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

$janjiTerpilih = filter_input(INPUT_GET, 'janji_id', FILTER_VALIDATE_INT)
    ?: (int) ($_POST['janji_temu_id'] ?? 0);

$infoTerpilih = $petaInfoJanji[$janjiTerpilih] ?? null;

$biayaPeriksaInput = $_POST['biaya_pemeriksaan'] ?? '';
$biayaObatInput = $_POST['biaya_obat'] ?? (string) ($petaBiayaObat[$janjiTerpilih] ?? 0);

$totalPreview = (
    (is_numeric(str_replace(['.', ','], ['', '.'], (string) $biayaPeriksaInput)) ? (float) str_replace(['.', ','], ['', '.'], (string) $biayaPeriksaInput) : 0.0)
    + (is_numeric(str_replace(['.', ','], ['', '.'], (string) $biayaObatInput)) ? (float) str_replace(['.', ','], ['', '.'], (string) $biayaObatInput) : 0.0)
);

require_once __DIR__ . '/../../layouts/header.php';
require_once __DIR__ . '/../../layouts/sidebar.php';
?>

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
                <h2>Tambah Pembayaran</h2>
                <p>Tambahkan data pembayaran berdasarkan keluhan, pemeriksaan awal, dan resep obat pasien.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-credit-card"></i>
                        <h6>Informasi Pembayaran</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Janji Temu Pasien <span class="text-danger">*</span></label>
                            <select name="janji_temu_id" id="janjiTemuSelect" class="form-select" required>
                                <option value="">Pilih Janji Temu</option>

                                <?php foreach ($daftarJanji as $janji): ?>
                                    <?php $jid = (int) $janji['id']; ?>
                                    <option
                                        value="<?= $jid; ?>"
                                        data-biaya-obat="<?= (int) ($petaBiayaObat[$jid] ?? 0); ?>"
                                        <?= ($janjiTerpilih === $jid) ? 'selected' : ''; ?>
                                    >
                                        #<?= $jid; ?> -
                                        <?= htmlspecialchars($janji['nama_pasien']); ?> -
                                        <?= htmlspecialchars($janji['nama_dokter']); ?> -
                                        <?= date('d-m-Y', strtotime($janji['tanggal_kunjungan'])); ?>
                                        (<?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) ($janji['status_janji'] ?? 'menunggu_pembayaran')))); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-text">
                                Menampilkan pasien yang sudah selesai diproses obatnya (Menunggu Pembayaran) dan belum memiliki pembayaran.
                            </small>
                        </div>

                        <div class="col-12" id="ringkasanPasienWrap" style="<?= $infoTerpilih ? '' : 'display:none;'; ?>">
                            <div class="p-3 border rounded-3 bg-light">
                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 pb-2 mb-3 border-bottom">
                                    <div>
                                        <strong class="d-block" id="infoNamaPasien">
                                            <?= htmlspecialchars($infoTerpilih['nama_pasien'] ?? '-'); ?>
                                        </strong>
                                        <small class="text-muted" id="infoSubPasien">
                                            <?= $infoTerpilih
                                                ? htmlspecialchars('Dokter: ' . $infoTerpilih['nama_dokter'] . ' • ' . $infoTerpilih['tanggal_kunjungan'] . ' (' . $infoTerpilih['jam_kunjungan'] . ')')
                                                : ''; ?>
                                        </small>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 small">
                                        <span class="badge bg-white text-dark border fw-normal px-2 py-1">
                                            TD: <strong id="infoTensi"><?= htmlspecialchars($infoTerpilih['tekanan_darah'] ?? '-'); ?></strong>
                                        </span>
                                        <span class="badge bg-white text-dark border fw-normal px-2 py-1">
                                            BB: <strong id="infoBB"><?= htmlspecialchars($infoTerpilih['berat_badan'] ?? '-'); ?></strong>
                                        </span>
                                        <span class="badge bg-white text-dark border fw-normal px-2 py-1">
                                            Suhu: <strong id="infoSuhu"><?= htmlspecialchars($infoTerpilih['suhu_tubuh'] ?? '-'); ?></strong>
                                        </span>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <small class="text-muted d-block fw-semibold">Keluhan Pasien</small>
                                    <div id="infoKeluhan" class="small"><?= htmlspecialchars($infoTerpilih['keluhan'] ?? '-'); ?></div>
                                </div>

                                <div>
                                    <small class="text-muted d-block fw-semibold mb-1">Obat pada Resep &amp; Catatan Apoteker</small>
                                    <ul class="list-group list-group-flush bg-white border rounded-2" id="listInfoObat">
                                        <?php if (!empty($infoTerpilih['obat'])): ?>
                                            <?php foreach ($infoTerpilih['obat'] as $ob): ?>
                                                <?php
                                                $dosisText = ($ob['dosis'] !== '' && $ob['dosis'] !== '-') ? ' • Dosis: ' . $ob['dosis'] : '';
                                                $aturanText = ($ob['aturan_pakai'] !== '' && $ob['aturan_pakai'] !== '-') ? ' — ' . $ob['aturan_pakai'] : '';
                                                $satuanText = ($ob['satuan'] ?? '') !== '' ? ' ' . $ob['satuan'] : '';
                                                $tersediaOb = !empty($ob['tersedia']);
                                                $catApt = trim((string) ($ob['catatan_apoteker'] ?? ''));
                                                ?>
                                                <li class="list-group-item small py-2 d-flex justify-content-between align-items-start gap-2">
                                                    <div>
                                                        <strong><?= htmlspecialchars($ob['nama_obat']); ?></strong>
                                                        (Jumlah: <strong><?= (int) $ob['jumlah']; ?><?= htmlspecialchars($satuanText); ?></strong><?= htmlspecialchars($dosisText); ?>)
                                                        <span class="text-muted"><?= htmlspecialchars($aturanText); ?></span>
                                                        <?php if (!$tersediaOb): ?>
                                                            <span class="badge bg-danger-subtle text-danger ms-1">Tidak tersedia</span>
                                                        <?php endif; ?>
                                                        <?php if ($catApt !== ''): ?>
                                                            <div class="text-muted mt-1">
                                                                <i class="bi bi-chat-left-text me-1"></i>Catatan apoteker: <?= htmlspecialchars($catApt); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                    <strong>Rp <?= number_format((int) ($ob['subtotal'] ?? 0), 0, ',', '.'); ?></strong>
                                                </li>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <li class="list-group-item small text-muted py-2">Tidak ada obat pada resep ini.</li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Biaya Pemeriksaan (Rp) <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                name="biaya_pemeriksaan"
                                id="biayaPemeriksaan"
                                class="form-control"
                                min="0"
                                step="1"
                                placeholder="Contoh: 50000"
                                value="<?= htmlspecialchars((string) $biayaPeriksaInput); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Biaya Obat (Rp) <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                name="biaya_obat"
                                id="biayaObat"
                                class="form-control"
                                min="0"
                                step="1"
                                placeholder="Contoh: 25000"
                                value="<?= htmlspecialchars((string) $biayaObatInput); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Total Pembayaran (Rp)</label>
                            <input
                                type="text"
                                id="totalPembayaranPreview"
                                class="form-control"
                                value="Rp <?= number_format($totalPreview, 0, ',', '.'); ?>"
                                readonly
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Metode Pembayaran</label>
                            <?php $metodeDipilih = strtolower(trim($_POST['metode_pembayaran'] ?? '')); ?>
                            <select name="metode_pembayaran" class="form-select">
                                <option value="">Belum ditentukan</option>
                                <?php foreach ($opsiMetode as $kodeMet => $labelMet): ?>
                                    <option
                                        value="<?= htmlspecialchars($kodeMet); ?>"
                                        <?= ($metodeDipilih === $kodeMet) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($labelMet); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status Pembayaran <span class="text-danger">*</span></label>
                            <?php $statusDipilih = strtolower(trim($_POST['status'] ?? 'lunas')); ?>
                            <select name="status" class="form-select" required>
                                <option value="belum_bayar" <?= $statusDipilih === 'belum_bayar' ? 'selected' : ''; ?>>Belum Bayar</option>
                                <option value="menunggu" <?= $statusDipilih === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                <option value="lunas" <?= $statusDipilih === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
                            </select>
                            <small class="form-text">
                                Tanggal pembayaran tercatat otomatis saat status diset Lunas.
                            </small>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Pembayaran
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const dataJanji = <?= json_encode($petaInfoJanji, JSON_UNESCAPED_UNICODE); ?>;
    const selectJanji = document.getElementById('janjiTemuSelect');
    const inputPeriksa = document.getElementById('biayaPemeriksaan');
    const inputObat = document.getElementById('biayaObat');
    const previewTotal = document.getElementById('totalPembayaranPreview');

    const wrapRingkasan = document.getElementById('ringkasanPasienWrap');
    const namaPasienEl = document.getElementById('infoNamaPasien');
    const subPasienEl = document.getElementById('infoSubPasien');
    const keluhanEl = document.getElementById('infoKeluhan');
    const tensiEl = document.getElementById('infoTensi');
    const bbEl = document.getElementById('infoBB');
    const suhuEl = document.getElementById('infoSuhu');
    const listObatEl = document.getElementById('listInfoObat');

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function updateTotal() {
        const periksa = parseFloat(inputPeriksa && inputPeriksa.value !== '' ? inputPeriksa.value : 0) || 0;
        const obat = parseFloat(inputObat && inputObat.value !== '' ? inputObat.value : 0) || 0;
        const total = Math.max(0, periksa) + Math.max(0, obat);

        if (previewTotal) {
            previewTotal.value = 'Rp ' + Math.round(total).toLocaleString('id-ID');
        }
    }

    function renderRingkasan(janjiId) {
        const info = dataJanji[janjiId];
        if (!info || !wrapRingkasan) {
            if (wrapRingkasan) wrapRingkasan.style.display = 'none';
            return;
        }

        wrapRingkasan.style.display = '';
        if (namaPasienEl) namaPasienEl.textContent = info.nama_pasien || '-';
        if (subPasienEl) {
            subPasienEl.textContent = 'Dokter: ' + (info.nama_dokter || '-') + ' • ' + (info.tanggal_kunjungan || '-') + ' (' + (info.jam_kunjungan || '-') + ')';
        }
        if (keluhanEl) keluhanEl.textContent = info.keluhan || '-';
        if (tensiEl) tensiEl.textContent = info.tekanan_darah || '-';
        if (bbEl) bbEl.textContent = info.berat_badan || '-';
        if (suhuEl) suhuEl.textContent = info.suhu_tubuh || '-';

        if (listObatEl) {
            if (Array.isArray(info.obat) && info.obat.length > 0) {
                listObatEl.innerHTML = info.obat.map(function (ob) {
                    const dosisText = (ob.dosis && ob.dosis !== '-') ? ' • Dosis: ' + escapeHtml(ob.dosis) : '';
                    const aturanText = (ob.aturan_pakai && ob.aturan_pakai !== '-') ? ' — ' + escapeHtml(ob.aturan_pakai) : '';
                    const satuanText = ob.satuan ? ' ' + escapeHtml(ob.satuan) : '';
                    const badgeTidakAda = !ob.tersedia
                        ? '<span class="badge bg-danger-subtle text-danger ms-1">Tidak tersedia</span>'
                        : '';
                    const catatanHtml = ob.catatan_apoteker
                        ? '<div class="text-muted mt-1"><i class="bi bi-chat-left-text me-1"></i>Catatan apoteker: ' + escapeHtml(ob.catatan_apoteker) + '</div>'
                        : '';
                    const subNum = Number(ob.subtotal || 0);
                    return '<li class="list-group-item small py-2 d-flex justify-content-between align-items-start gap-2">' +
                        '<div>' +
                            '<strong>' + escapeHtml(ob.nama_obat || '-') + '</strong> ' +
                            '(Jumlah: <strong>' + escapeHtml(ob.jumlah ?? 0) + satuanText + '</strong>' + dosisText + ')' +
                            '<span class="text-muted">' + aturanText + '</span>' +
                            badgeTidakAda +
                            catatanHtml +
                        '</div>' +
                        '<strong>Rp ' + Math.round(subNum).toLocaleString('id-ID') + '</strong>' +
                    '</li>';
                }).join('');
            } else {
                listObatEl.innerHTML = '<li class="list-group-item small text-muted py-2">Tidak ada obat pada resep ini.</li>';
            }
        }
    }

    if (selectJanji) {
        selectJanji.addEventListener('change', function () {
            const jid = parseInt(this.value || '0', 10);
            const opt = this.options[this.selectedIndex];
            if (inputObat && opt && opt.getAttribute('data-biaya-obat') !== null) {
                inputObat.value = opt.getAttribute('data-biaya-obat') || '0';
                updateTotal();
            }
            renderRingkasan(jid);
        });
    }

    if (inputPeriksa) inputPeriksa.addEventListener('input', updateTotal);
    if (inputObat) inputObat.addEventListener('input', updateTotal);
    updateTotal();
});
</script>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
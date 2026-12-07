<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID pembayaran tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$activeMenu = 'pembayaran';

$stmt = mysqli_prepare($conn, "
    SELECT
        pb.*,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.keluhan,
        jt.status AS status_janji,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter
    FROM pembayaran pb
    INNER JOIN janji_temu jt ON pb.janji_temu_id = jt.id
    INNER JOIN pasien p ON jt.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON jt.dokter_id = d.id
    WHERE pb.id = ?
");
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat mengambil data pembayaran.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$pembayaran = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$pembayaran) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data pembayaran tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$janjiIdData = (int) ($pembayaran['janji_temu_id'] ?? 0);
$daftarObatResep = [];
if ($janjiIdData > 0) {
    $stmtObat = mysqli_prepare(
        $conn,
        "SELECT
            dr.nama_obat,
            dr.dosis,
            dr.jumlah,
            dr.aturan_pakai,
            o.id AS master_obat_id,
            o.harga,
            o.stok,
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
        mysqli_stmt_bind_param($stmtObat, "i", $janjiIdData);
        mysqli_stmt_execute($stmtObat);
        $resObat = mysqli_stmt_get_result($stmtObat);
        while ($resObat && ($rowO = mysqli_fetch_assoc($resObat))) {
            $daftarObatResep[] = $rowO;
        }
        mysqli_stmt_close($stmtObat);
    }
}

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

$opsiMetode = [
    'transfer' => 'Transfer',
    'debit'    => 'Debit',
    'tunai'    => 'Tunai',
];
$allowedStatus = ['belum_bayar', 'menunggu', 'lunas'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $biayaPemeriksaanRaw = str_replace(['.', ','], ['', '.'], trim($_POST['biaya_pemeriksaan'] ?? '0'));
    $biayaObatRaw = str_replace(['.', ','], ['', '.'], trim($_POST['biaya_obat'] ?? '0'));

    $biayaPemeriksaan = is_numeric($biayaPemeriksaanRaw) ? (float) $biayaPemeriksaanRaw : -1.0;
    $biayaObat = is_numeric($biayaObatRaw) ? (float) $biayaObatRaw : -1.0;
    $jumlah = ($biayaPemeriksaan >= 0 && $biayaObat >= 0) ? ($biayaPemeriksaan + $biayaObat) : 0.0;

    $metode = strtolower(trim($_POST['metode_pembayaran'] ?? ''));
    $status = strtolower(trim($_POST['status'] ?? 'belum_bayar'));

    if ($biayaPemeriksaan < 0 || $biayaObat < 0) {
        $error = 'Biaya pemeriksaan dan biaya obat tidak boleh bernilai negatif.';
    } elseif ($jumlah <= 0) {
        $error = 'Total pembayaran harus lebih dari 0.';
    } elseif ($metode !== '' && !array_key_exists($metode, $opsiMetode)) {
        $error = 'Metode pembayaran tidak valid. Pilih Transfer, Debit, atau Tunai.';
    } elseif (!in_array($status, $allowedStatus, true)) {
        $error = 'Status pembayaran tidak valid.';
    } else {
        $metodeSimpan = $metode !== '' ? $metode : null;
        $adminSimpan = $userId > 0 ? $userId : null;

        if ($status === 'lunas') {
            $tanggalBayarSimpan = !empty($pembayaran['tanggal_pembayaran'])
                ? (string) $pembayaran['tanggal_pembayaran']
                : date('Y-m-d H:i:s');
        } else {
            $tanggalBayarSimpan = null;
        }

        mysqli_begin_transaction($conn);

        try {
            $update = mysqli_prepare(
                $conn,
                "UPDATE pembayaran
                 SET jumlah = ?,
                     metode_pembayaran = ?,
                     status = ?,
                     tanggal_pembayaran = ?,
                     biaya_pemeriksaan = ?,
                     biaya_obat = ?,
                     admin_id = ?
                 WHERE id = ?"
            );

            if (!$update) {
                throw new Exception('Gagal menyiapkan query pembaruan pembayaran.');
            }

            mysqli_stmt_bind_param(
                $update,
                "dsssddii",
                $jumlah,
                $metodeSimpan,
                $status,
                $tanggalBayarSimpan,
                $biayaPemeriksaan,
                $biayaObat,
                $adminSimpan,
                $id
            );

            if (!mysqli_stmt_execute($update)) {
                mysqli_stmt_close($update);
                throw new Exception('Gagal memperbarui data pembayaran.');
            }
            mysqli_stmt_close($update);

            if ($janjiIdData > 0) {
                $statusJanjiBaru = ($status === 'lunas') ? 'selesai' : 'menunggu_pembayaran';
                $updJanji = mysqli_prepare(
                    $conn,
                    "UPDATE janji_temu SET status = ? WHERE id = ?"
                );
                if ($updJanji) {
                    mysqli_stmt_bind_param($updJanji, "si", $statusJanjiBaru, $janjiIdData);
                    mysqli_stmt_execute($updJanji);
                    mysqli_stmt_close($updJanji);
                }
            }

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data pembayaran berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage() ?: 'Gagal memperbarui data pembayaran.';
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

    if ($biayaPemeriksaan >= 0) {
        $pembayaran['biaya_pemeriksaan'] = $biayaPemeriksaan;
    }
    if ($biayaObat >= 0) {
        $pembayaran['biaya_obat'] = $biayaObat;
    }
    if ($jumlah > 0) {
        $pembayaran['jumlah'] = $jumlah;
    }
    $pembayaran['metode_pembayaran'] = $metode;
    $pembayaran['status'] = $status;
}

$biayaPeriksaVal = (float) ($pembayaran['biaya_pemeriksaan'] ?? 0);
$biayaObatVal = (float) ($pembayaran['biaya_obat'] ?? 0);
$totalVal = (float) ($pembayaran['jumlah'] ?? ($biayaPeriksaVal + $biayaObatVal));
$metodeSaatIni = strtolower(trim((string) ($pembayaran['metode_pembayaran'] ?? '')));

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
                <h2>Edit Pembayaran #<?= (int) $id; ?></h2>
                <p>Perbarui rincian biaya, metode, atau status transaksi pembayaran.</p>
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
                        <div class="col-md-6">
                            <label class="form-label">Pasien &amp; Janji Temu</label>
                            <input
                                type="text"
                                class="form-control"
                                value="#<?= (int) $pembayaran['janji_temu_id']; ?> - <?= htmlspecialchars($pembayaran['nama_pasien']); ?> (<?= date('d-m-Y', strtotime($pembayaran['tanggal_kunjungan'])); ?>)"
                                readonly
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Dokter</label>
                            <input
                                type="text"
                                class="form-control"
                                value="<?= htmlspecialchars($pembayaran['nama_dokter']); ?>"
                                readonly
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Data Obat pada Resep</label>
                            <div class="p-3 border rounded-3 bg-light">
                                <?php if (!empty($daftarObatResep)): ?>
                                    <ul class="list-group list-group-flush bg-white border rounded-2">
                                        <?php foreach ($daftarObatResep as $ob): ?>
                                            <?php
                                            $jml = (int) ($ob['jumlah'] ?? 0);
                                            $hrg = (float) ($ob['harga'] ?? 0);
                                            $adaMaster = ($ob['master_obat_id'] !== null);
                                            $stObat = strtolower(trim((string) ($ob['status_obat'] ?? 'aktif')));
                                            $tersedia = $adaMaster && $jml > 0 && !in_array($stObat, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true);
                                            $sub = $tersedia ? ($jml * $hrg) : 0.0;
                                            $dosisText = (!empty($ob['dosis']) && $ob['dosis'] !== '-') ? ' • Dosis: ' . $ob['dosis'] : '';
                                            $aturanText = (!empty($ob['aturan_pakai']) && $ob['aturan_pakai'] !== '-') ? ' — ' . $ob['aturan_pakai'] : '';
                                            $satuanText = !empty($ob['satuan']) ? ' ' . $ob['satuan'] : '';
                                            ?>
                                            <li class="list-group-item small py-2 d-flex justify-content-between align-items-center gap-2">
                                                <div>
                                                    <strong><?= htmlspecialchars($ob['nama_obat'] ?? '-'); ?></strong>
                                                    (Jumlah: <strong><?= $jml; ?><?= htmlspecialchars($satuanText); ?></strong><?= htmlspecialchars($dosisText); ?>)
                                                    <span class="text-muted"><?= htmlspecialchars($aturanText); ?></span>
                                                    <?php if (!$tersedia): ?>
                                                        <span class="badge bg-danger-subtle text-danger ms-1">Tidak tersedia</span>
                                                    <?php endif; ?>
                                                </div>
                                                <strong>Rp <?= number_format($sub, 0, ',', '.'); ?></strong>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <small class="text-muted d-block">Tidak ada data obat pada resep kunjungan ini.</small>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Biaya Pemeriksaan (Rp) <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                name="biaya_pemeriksaan"
                                id="biayaPemeriksaanEdit"
                                class="form-control"
                                min="0"
                                step="1"
                                value="<?= htmlspecialchars((string) (int) $biayaPeriksaVal); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Biaya Obat (Rp) <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                name="biaya_obat"
                                id="biayaObatEdit"
                                class="form-control"
                                min="0"
                                step="1"
                                value="<?= htmlspecialchars((string) (int) $biayaObatVal); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Total Pembayaran (Rp)</label>
                            <input
                                type="text"
                                id="totalPembayaranEditPreview"
                                class="form-control"
                                value="Rp <?= number_format($totalVal, 0, ',', '.'); ?>"
                                readonly
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Metode Pembayaran</label>
                            <select name="metode_pembayaran" class="form-select">
                                <option value="">Belum ditentukan</option>
                                <?php foreach ($opsiMetode as $kodeMet => $labelMet): ?>
                                    <option
                                        value="<?= htmlspecialchars($kodeMet); ?>"
                                        <?= ($metodeSaatIni === $kodeMet) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($labelMet); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status Pembayaran <span class="text-danger">*</span></label>
                            <?php $statusSaatIni = strtolower(trim((string) ($pembayaran['status'] ?? 'belum_bayar'))); ?>
                            <select name="status" class="form-select" required>
                                <option value="belum_bayar" <?= $statusSaatIni === 'belum_bayar' ? 'selected' : ''; ?>>Belum Bayar</option>
                                <option value="menunggu" <?= $statusSaatIni === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                <option value="lunas" <?= $statusSaatIni === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
                            </select>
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

    </section>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputPeriksa = document.getElementById('biayaPemeriksaanEdit');
    const inputObat = document.getElementById('biayaObatEdit');
    const previewTotal = document.getElementById('totalPembayaranEditPreview');

    function updateTotalEdit() {
        const periksa = parseFloat(inputPeriksa && inputPeriksa.value !== '' ? inputPeriksa.value : 0) || 0;
        const obat = parseFloat(inputObat && inputObat.value !== '' ? inputObat.value : 0) || 0;
        const total = Math.max(0, periksa) + Math.max(0, obat);

        if (previewTotal) {
            previewTotal.value = 'Rp ' + Math.round(total).toLocaleString('id-ID');
        }
    }

    if (inputPeriksa) inputPeriksa.addEventListener('input', updateTotalEdit);
    if (inputObat) inputObat.addEventListener('input', updateTotalEdit);
    updateTotalEdit();
});
</script>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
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

$statusBayar = strtolower(trim((string) ($pembayaran['status'] ?? 'belum_bayar')));
$labelStatusBayar = ucwords(str_replace('_', ' ', $statusBayar));

$statusPillStyle = 'background:#FDECEC;color:#D64550;';
$statusIconClass = 'bi-x-circle-fill';
if ($statusBayar === 'lunas') {
    $statusPillStyle = 'background:#E6F7EE;color:#1E8E5A;';
    $statusIconClass = 'bi-check-circle-fill';
} elseif ($statusBayar === 'menunggu') {
    $statusPillStyle = 'background:#FFF4E5;color:#C87D12;';
    $statusIconClass = 'bi-hourglass-split';
}

$labelMetode = [
    'transfer' => 'Transfer',
    'debit'    => 'Debit',
    'tunai'    => 'Tunai',
];
$kodeMet = strtolower(trim((string) ($pembayaran['metode_pembayaran'] ?? '')));
$teksMetode = $labelMetode[$kodeMet] ?? (($pembayaran['metode_pembayaran'] ?? '') !== '' ? (string) $pembayaran['metode_pembayaran'] : '-');

$biayaPeriksa = (float) ($pembayaran['biaya_pemeriksaan'] ?? 0);
$biayaObat = (float) ($pembayaran['biaya_obat'] ?? 0);
$jumlahTotal = (float) ($pembayaran['jumlah'] ?? ($biayaPeriksa + $biayaObat));
$tglKunjungan = !empty($pembayaran['tanggal_kunjungan'])
    ? date('d-m-Y', strtotime($pembayaran['tanggal_kunjungan']))
    : '-';
$jamKunjungan = !empty($pembayaran['jam_kunjungan'])
    ? substr((string) $pembayaran['jam_kunjungan'], 0, 5) . ' WIB'
    : '-';
$tglPembayaran = !empty($pembayaran['tanggal_pembayaran'])
    ? date('d-m-Y', strtotime($pembayaran['tanggal_pembayaran']))
    : '-';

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

                <span class="heading-label d-block">INFORMASI PEMBAYARAN</span>
                <h2>Detail Pembayaran #<?= (int) $pembayaran['id']; ?></h2>
                <p>Rincian transaksi pembayaran, obat resep, dan kunjungan terkait.</p>
            </div>
        </div>

        <div class="detail-card fade-up">
            <div class="detail-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="detail-avatar">
                        <i class="bi bi-receipt-cutoff"></i>
                    </div>

                    <div>
                        <h5 class="mb-1"><?= htmlspecialchars($pembayaran['nama_pasien']); ?></h5>
                        <p class="mb-0">Janji Temu #<?= (int) $pembayaran['janji_temu_id']; ?></p>
                    </div>
                </div>

                <div>
                    <span
                        class="d-inline-flex align-items-center gap-1 px-3 py-2 fw-semibold"
                        style="border-radius:999px;font-size:12.5px;<?= $statusPillStyle; ?>"
                    >
                        <i class="bi <?= htmlspecialchars($statusIconClass); ?>"></i>
                        <?= htmlspecialchars($labelStatusBayar); ?>
                    </span>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Dokter</label>
                    <strong><?= htmlspecialchars($pembayaran['nama_dokter']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Metode Pembayaran</label>
                    <strong><?= htmlspecialchars($teksMetode); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal Kunjungan</label>
                    <strong><?= htmlspecialchars($tglKunjungan); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Jam Kunjungan</label>
                    <strong><?= htmlspecialchars($jamKunjungan); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Biaya Pemeriksaan</label>
                    <strong>Rp <?= number_format($biayaPeriksa, 0, ',', '.'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Biaya Obat</label>
                    <strong>Rp <?= number_format($biayaObat, 0, ',', '.'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Total Pembayaran</label>
                    <strong>Rp <?= number_format($jumlahTotal, 0, ',', '.'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal Pembayaran</label>
                    <strong><?= htmlspecialchars($tglPembayaran); ?></strong>
                </div>

                <div class="detail-item full-width">
                    <label>Daftar Obat pada Resep</label>
                    <?php if (!empty($daftarObatResep)): ?>
                        <div class="d-flex flex-column gap-2 mt-2">
                            <?php foreach ($daftarObatResep as $ob): ?>
                                <?php
                                $jml = (int) ($ob['jumlah'] ?? 0);
                                $hrg = (float) ($ob['harga'] ?? 0);
                                $adaMaster = ($ob['master_obat_id'] !== null);
                                $stObat = strtolower(trim((string) ($ob['status_obat'] ?? 'aktif')));
                                $tersedia = $adaMaster && $jml > 0 && !in_array($stObat, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true);
                                $sub = $tersedia ? ($jml * $hrg) : 0.0;

                                $satuanText = !empty($ob['satuan']) ? ' ' . trim((string) $ob['satuan']) : '';
                                $dosisVal = (!empty($ob['dosis']) && $ob['dosis'] !== '-') ? trim((string) $ob['dosis']) : '-';
                                $aturanVal = (!empty($ob['aturan_pakai']) && $ob['aturan_pakai'] !== '-') ? trim((string) $ob['aturan_pakai']) : '-';
                                ?>
                                <div class="detail-item">
                                    <div class="d-flex justify-content-between align-items-start gap-3">
                                        <div>
                                            <strong class="text-break"><?= htmlspecialchars($ob['nama_obat'] ?? '-'); ?></strong>
                                            <?php if (!$tersedia): ?>
                                                <span class="badge bg-danger-subtle text-danger ms-2">Tidak tersedia</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end" style="flex-shrink: 0;">
                                            <strong>Rp <?= number_format($sub, 0, ',', '.'); ?></strong>
                                        </div>
                                    </div>

                                    <div class="row g-2 mt-1 small">
                                        <div class="col-md-4">
                                            <span class="text-muted d-block">Jumlah</span>
                                            <strong><?= $jml . htmlspecialchars($satuanText); ?></strong>
                                        </div>
                                        <div class="col-md-4">
                                            <span class="text-muted d-block">Dosis</span>
                                            <strong><?= htmlspecialchars($dosisVal); ?></strong>
                                        </div>
                                        <div class="col-md-4">
                                            <span class="text-muted d-block">Aturan Pakai</span>
                                            <strong><?= htmlspecialchars($aturanVal); ?></strong>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <strong>Tidak ada data obat pada resep kunjungan ini.</strong>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
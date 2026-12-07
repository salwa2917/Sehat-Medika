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
        d.nama_dokter,
        ua.nama AS nama_admin
    FROM pembayaran pb
    INNER JOIN janji_temu jt ON pb.janji_temu_id = jt.id
    INNER JOIN pasien p ON jt.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON jt.dokter_id = d.id
    LEFT JOIN users ua ON pb.admin_id = ua.id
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

$statusBayar = strtolower(trim((string) ($pembayaran['status'] ?? 'belum_bayar')));
$badgeClass = 'status-badge ';
if ($statusBayar === 'lunas') {
    $badgeClass .= 'success';
} elseif ($statusBayar === 'menunggu') {
    $badgeClass .= 'warning';
} else {
    $badgeClass .= 'danger';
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
    ? substr((string) $pembayaran['jam_kunjungan'], 0, 5)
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
                <p>Informasi lengkap transaksi pembayaran, obat resep, dan janji temu terkait.</p>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="edit.php?id=<?= (int) $pembayaran['id']; ?>" class="btn-primary-custom">
                    <i class="bi bi-pencil-square"></i>
                    Edit Pembayaran
                </a>
            </div>
        </div>

        <div class="detail-card fade-up">
            <div class="detail-header">
                <div class="detail-avatar">
                    <i class="bi bi-receipt-cutoff"></i>
                </div>

                <div>
                    <h5><?= htmlspecialchars($pembayaran['nama_pasien']); ?></h5>
                    <p>
                        Janji Temu #<?= (int) $pembayaran['janji_temu_id']; ?> &bull;
                        <span class="<?= htmlspecialchars($badgeClass); ?>">
                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $statusBayar))); ?>
                        </span>
                    </p>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Nama Pasien</label>
                    <strong><?= htmlspecialchars($pembayaran['nama_pasien']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Dokter</label>
                    <strong><?= htmlspecialchars($pembayaran['nama_dokter']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal &amp; Jam Kunjungan</label>
                    <strong>
                        <?= htmlspecialchars($tglKunjungan); ?>
                        &bull;
                        <?= htmlspecialchars($jamKunjungan); ?> WIB
                    </strong>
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
                    <label>Metode Pembayaran</label>
                    <strong><?= htmlspecialchars($teksMetode); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal Pembayaran</label>
                    <strong><?= htmlspecialchars($tglPembayaran); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Admin Pemroses</label>
                    <strong><?= htmlspecialchars($pembayaran['nama_admin'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Status Pembayaran</label>
                    <div>
                        <span class="<?= htmlspecialchars($badgeClass); ?>">
                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $statusBayar))); ?>
                        </span>
                    </div>
                </div>

                <div class="detail-item full-width">
                    <label>Daftar Obat pada Resep</label>
                    <?php if (!empty($daftarObatResep)): ?>
                        <ul class="list-group list-group-flush border rounded-2 mt-2">
                            <?php foreach ($daftarObatResep as $ob): ?>
                                <?php
                                $jml = (int) ($ob['jumlah'] ?? 0);
                                $hrg = (float) ($ob['harga'] ?? 0);
                                $adaMaster = ($ob['master_obat_id'] !== null);
                                $stObat = strtolower(trim((string) ($ob['status_obat'] ?? 'aktif')));
                                $tersedia = $adaMaster && $jml > 0 && !in_array($stObat, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true);
                                $sub = $tersedia ? ($jml * $hrg) : 0.0;

                                $satuanText = !empty($ob['satuan']) ? ' ' . trim((string) $ob['satuan']) : '';
                                $dosisText = (!empty($ob['dosis']) && $ob['dosis'] !== '-') ? ' • Dosis: ' . trim((string) $ob['dosis']) : '';
                                $aturanText = (!empty($ob['aturan_pakai']) && $ob['aturan_pakai'] !== '-') ? ' • Aturan: ' . trim((string) $ob['aturan_pakai']) : '';
                                ?>
                                <li class="list-group-item small py-2 px-3 d-flex justify-content-between align-items-center gap-3">
                                    <div style="min-width: 0; flex: 1;">
                                        <div class="d-flex align-items-center flex-wrap gap-2">
                                            <strong class="text-break"><?= htmlspecialchars($ob['nama_obat'] ?? '-'); ?></strong>
                                            <?php if (!$tersedia): ?>
                                                <span class="badge bg-danger-subtle text-danger">Tidak tersedia</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-muted mt-1" style="line-height: 1.4;">
                                            Jumlah: <strong><?= $jml . htmlspecialchars($satuanText); ?></strong><?= htmlspecialchars($dosisText . $aturanText); ?>
                                        </div>
                                    </div>

                                    <div class="text-end" style="flex-shrink: 0;">
                                        <strong>Rp <?= number_format($sub, 0, ',', '.'); ?></strong>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <strong>Tidak ada data obat pada resep kunjungan ini.</strong>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
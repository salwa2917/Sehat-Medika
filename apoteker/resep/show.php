<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('apoteker');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'resep-obat';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

$resepId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$resepId || $resepId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID resep obat tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$labelStatusMap = [
    'menunggu_obat'       => 'Menunggu Obat',
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
    'selesai'             => 'Selesai',
];

$warnaStatusMap = [
    'menunggu_pembayaran' => 'status-badge warning',
    'menunggu_obat'       => 'status-badge warning',
    'selesai'             => 'status-badge success',
];

$sql = "
    SELECT
        ro.id AS resep_id,
        ro.janji_temu_id,
        ro.dokter_id,
        ro.catatan AS catatan_resep,
        ro.tanggal_resep,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.keluhan,
        jt.status AS status_janji,
        p.id AS pasien_id,
        p.NIK,
        p.no_hp,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi
    FROM resep_obat ro
    LEFT JOIN janji_temu jt ON jt.id = ro.janji_temu_id
    LEFT JOIN pasien p ON p.id = jt.pasien_id
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = COALESCE(ro.dokter_id, jt.dokter_id)
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    WHERE ro.id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan detail resep obat.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $resepId);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data resep obat tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$pasienId = (int) ($data['pasien_id'] ?? 0);
$janjiTemuId = (int) ($data['janji_temu_id'] ?? 0);
$namaSp = $data['nama_spesialisasi'] ?? 'Umum';
$spId = !empty($data['spesialisasi_id']) ? (int) $data['spesialisasi_id'] : null;
$ikonSp = function_exists('ikonSpesialisasi')
    ? ikonSpesialisasi($namaSp)
    : 'bi-hospital';
$kodeAntrean = ($janjiTemuId > 0 && function_exists('formatKodeAntrean'))
    ? formatKodeAntrean(
        $conn,
        (string) ($data['tanggal_kunjungan'] ?? ''),
        $spId,
        $namaSp,
        (int) ($data['dokter_id'] ?? 0),
        (string) ($data['jam_kunjungan'] ?? ''),
        $janjiTemuId
    )
    : 'R-' . str_pad((string) $resepId, 2, '0', STR_PAD_LEFT);

$daftarAlergi = [];
if ($pasienId > 0) {
    $stmtAlergi = mysqli_prepare(
        $conn,
        "SELECT nama_obat, reaksi, tingkat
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

$detailItems = [];
$stmtDetail = mysqli_prepare(
    $conn,
    "SELECT id, obat_id, nama_obat, dosis, jumlah, aturan_pakai
     FROM detail_resep
     WHERE resep_id = ?
     ORDER BY id ASC"
);
if ($stmtDetail) {
    mysqli_stmt_bind_param($stmtDetail, "i", $resepId);
    mysqli_stmt_execute($stmtDetail);
    $resDet = mysqli_stmt_get_result($stmtDetail);
    while ($resDet && ($rowDet = mysqli_fetch_assoc($resDet))) {
        if (!empty($rowDet['nama_obat'])) {
            $detailItems[] = $rowDet;
        }
    }
    mysqli_stmt_close($stmtDetail);
}

$statusDb = strtolower(trim((string) ($data['status_janji'] ?? 'menunggu_obat')));
$teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
$kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge warning';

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

                    <span class="heading-label d-block">DETAIL RESEP OBAT</span>
                    <h2><?= htmlspecialchars($data['nama_pasien'] ?? '-'); ?></h2>
                    <p>Rincian resep obat pasien, riwayat alergi, catatan, dan status penyiapan obat.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <a href="edit.php?id=<?= (int) $resepId; ?>" class="btn-primary-custom">
                        <i class="bi bi-pencil-square"></i>
                        Proses / Edit Resep
                    </a>
                </div>
            </div>

            <div class="detail-card fade-up">

                <div class="detail-header">
                    <div class="detail-avatar">
                        <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                    </div>

                    <div>
                        <h5><?= htmlspecialchars($data['nama_pasien'] ?? '-'); ?></h5>
                        <p>
                            No. Antrean: <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                            &bull;
                            NIK: <?= htmlspecialchars($data['NIK'] ?? '-'); ?>
                            <?php if (!empty($data['tanggal_resep'])): ?>
                                &bull;
                                Resep: <?= date('d-m-Y H:i', strtotime($data['tanggal_resep'])); ?> WIB
                            <?php endif; ?>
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
                        <label>Status Kunjungan</label>
                        <div>
                            <span class="<?= htmlspecialchars($kelasBadge); ?>">
                                <?= htmlspecialchars($teksStatus); ?>
                            </span>
                        </div>
                    </div>

                    <div class="detail-item">
                        <label>Dokter Penulis Resep</label>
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
                        <label>Jadwal Kunjungan</label>
                        <strong>
                            <?= !empty($data['tanggal_kunjungan'])
                                ? date('d-m-Y', strtotime($data['tanggal_kunjungan']))
                                : '-'; ?>
                            <?= !empty($data['jam_kunjungan'])
                                ? ' &bull; ' . htmlspecialchars(substr((string) $data['jam_kunjungan'], 0, 5)) . ' WIB'
                                : ''; ?>
                        </strong>
                    </div>

                    <div class="detail-item">
                        <label>Kontak Pasien</label>
                        <strong>
                            <?= htmlspecialchars($data['email_pasien'] ?: '-'); ?>
                            <?= !empty($data['no_hp']) ? ' &bull; ' . htmlspecialchars($data['no_hp']) : ''; ?>
                        </strong>
                    </div>

                    <div class="detail-item full-width">
                        <label>Riwayat Alergi Obat</label>
                        <?php if (!empty($daftarAlergi)): ?>
                            <div class="small text-danger">
                                <?php foreach ($daftarAlergi as $alg): ?>
                                    <div>
                                        <strong><?= htmlspecialchars($alg['nama_obat'] ?? '-'); ?></strong>
                                        <?= !empty($alg['tingkat']) ? ' (' . htmlspecialchars($alg['tingkat']) . ')' : ''; ?>
                                        <?= !empty($alg['reaksi']) ? ' — ' . htmlspecialchars($alg['reaksi']) : ''; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <strong>Tidak ada riwayat alergi obat.</strong>
                        <?php endif; ?>
                    </div>

                    <div class="detail-item full-width">
                        <label>Catatan Resep</label>
                        <strong>
                            <?= !empty($data['catatan_resep'])
                                ? nl2br(htmlspecialchars($data['catatan_resep']))
                                : 'Tidak ada catatan tambahan pada resep ini.'; ?>
                        </strong>
                    </div>

                    <div class="detail-item full-width">
                        <label>Daftar Obat Diresepkan</label>
                        <?php if (!empty($detailItems)): ?>
                            <div class="d-flex flex-column gap-2 mt-2">
                                <?php foreach ($detailItems as $itm): ?>
                                    <div class="detail-item">
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 flex-wrap">
                                            <strong>
                                                <i class="bi bi-capsule-pill me-1"></i>
                                                <?= htmlspecialchars($itm['nama_obat']); ?>
                                            </strong>

                                            <span class="<?= htmlspecialchars($kelasBadge); ?>">
                                                <?= htmlspecialchars($teksStatus); ?>
                                            </span>
                                        </div>

                                        <div class="row g-2">
                                            <div class="col-md-4">
                                                <small class="form-text d-block">Dosis</small>
                                                <strong><?= htmlspecialchars($itm['dosis'] ?: '-'); ?></strong>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="form-text d-block">Jumlah</small>
                                                <strong><?= htmlspecialchars((string) ($itm['jumlah'] ?? '-')); ?></strong>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="form-text d-block">Aturan Pakai</small>
                                                <strong><?= htmlspecialchars($itm['aturan_pakai'] ?: '-'); ?></strong>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="detail-item mt-2">
                                <small class="form-text">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Belum ada rincian obat pada resep ini.
                                </small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>

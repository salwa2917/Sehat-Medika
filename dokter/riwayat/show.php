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

$labelStatusMap = [
    'menunggu'             => 'Menunggu',
    'disetujui'            => 'Disetujui',
    'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
    'sedang_diperiksa'     => 'Sedang Diperiksa',
    'menunggu_obat'        => 'Menunggu Obat',
    'menunggu_pembayaran'  => 'Menunggu Pembayaran',
    'selesai'              => 'Selesai',
    'tidak_hadir'          => 'Tidak Hadir',
    'ditolak'              => 'Ditolak',
    'dibatalkan'           => 'Dibatalkan',
];

$warnaStatusMap = [
    'selesai'              => 'status-badge success',
    'disetujui'            => 'status-badge success',
    'menunggu'             => 'status-badge warning',
    'menunggu_pemeriksaan' => 'status-badge warning',
    'sedang_diperiksa'     => 'status-badge warning',
    'menunggu_obat'        => 'status-badge warning',
    'menunggu_pembayaran'  => 'status-badge warning',
    'ditolak'              => 'status-badge danger',
    'dibatalkan'           => 'status-badge danger',
    'tidak_hadir'          => 'status-badge danger',
];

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
        u.email AS email_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi,
        pa.id AS pemeriksaan_awal_id,
        pa.tekanan_darah,
        pa.berat_badan,
        pa.suhu_tubuh,
        pa.catatan AS catatan_pemeriksaan,
        pa.created_at AS waktu_pemeriksaan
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
        'text'  => 'Terjadi kesalahan saat menyiapkan detail riwayat pemeriksaan.',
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

$daftarResep = [];
$stmtResep = mysqli_prepare(
    $conn,
    "SELECT
        ro.id AS resep_id,
        ro.status AS status_resep,
        ro.catatan AS catatan_resep,
        ro.tanggal_resep,
        dr.nama_obat,
        dr.dosis,
        dr.jumlah,
        dr.aturan_pakai
     FROM resep_obat ro
     LEFT JOIN detail_resep dr ON dr.resep_id = ro.id
     WHERE ro.janji_temu_id = ?
     ORDER BY ro.id DESC, dr.id ASC"
);
if ($stmtResep) {
    mysqli_stmt_bind_param($stmtResep, "i", $janjiId);
    mysqli_stmt_execute($stmtResep);
    $resObatDetail = mysqli_stmt_get_result($stmtResep);
    while ($resObatDetail && ($rowObat = mysqli_fetch_assoc($resObatDetail))) {
        if (!empty($rowObat['nama_obat'])) {
            $daftarResep[] = $rowObat;
        }
    }
    mysqli_stmt_close($stmtResep);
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

$statusDb = strtolower(trim((string) ($data['status'] ?? 'selesai')));
$teksStatus = $labelStatusMap[$statusDb] ?? ucwords(str_replace('_', ' ', $statusDb));
$kelasBadge = $warnaStatusMap[$statusDb] ?? 'status-badge success';

$tensiTampil = trim((string) ($data['tekanan_darah'] ?? ''));
$bbTampil = trim((string) ($data['berat_badan'] ?? ''));
$suhuTampil = trim((string) ($data['suhu_tubuh'] ?? ''));
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<style>
.resep-list-card {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-top: 8px;
}

.resep-item-box {
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 12px 14px;
    background: #f8fafc;
    transition: border-color 0.2s ease, background-color 0.2s ease;
}

.resep-item-box:hover {
    border-color: #cbd5e1;
    background: #ffffff;
}

.resep-item-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}

.resep-obat-title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 700;
    font-size: 14px;
    color: #0f172a;
}

.resep-obat-icon {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #e0f2fe;
    color: #0284c7;
    font-size: 14px;
}

.resep-meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 8px;
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px dashed #cbd5e1;
    font-size: 12.5px;
}

.resep-meta-label {
    display: block;
    font-size: 11px;
    color: #64748b;
    margin-bottom: 2px;
}

.resep-meta-val {
    font-weight: 600;
    color: #1e293b;
}

.resep-empty-box {
    border: 1px dashed #cbd5e1;
    border-radius: 14px;
    padding: 14px 16px;
    background: #f8fafc;
    color: #64748b;
    font-size: 13px;
    margin-top: 8px;
}
</style>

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

                    <span class="heading-label d-block">DETAIL RIWAYAT PEMERIKSAAN</span>
                    <h2><?= htmlspecialchars($data['nama_pasien']); ?></h2>
                    <p>Detail hasil pemeriksaan, tanda vital, catatan medis, dan resep obat pasien.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <a href="edit.php?id=<?= (int) $janjiId; ?>" class="btn-primary-custom">
                        <i class="bi bi-pencil-square"></i>
                        Edit Riwayat
                    </a>
                </div>
            </div>

            <div class="detail-card fade-up">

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
                            &bull;
                            Kunjungan: <?= date('d-m-Y', strtotime($data['tanggal_kunjungan'])); ?> (<?= htmlspecialchars(substr((string) $data['jam_kunjungan'], 0, 5)); ?> WIB)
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
                        <label>Dokter Pemeriksa</label>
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
                        <label>Keluhan Awal</label>
                        <strong>
                            <?= !empty($data['keluhan'])
                                ? nl2br(htmlspecialchars($data['keluhan']))
                                : 'Tidak ada keluhan awal yang dicatat.'; ?>
                        </strong>
                    </div>

                    <div class="detail-item full-width">
                        <label>Catatan Pemeriksaan &amp; Dokter</label>
                        <strong>
                            <?= !empty($data['catatan_pemeriksaan'])
                                ? nl2br(htmlspecialchars($data['catatan_pemeriksaan']))
                                : 'Belum ada catatan pemeriksaan.'; ?>
                        </strong>
                    </div>

                    <div class="detail-item full-width">
                        <label>Resep Obat</label>
                        <?php if (!empty($daftarResep)): ?>
                            <div class="resep-list-card">
                                <?php foreach ($daftarResep as $rsp): ?>
                                    <?php
                                    $stResepDb = strtolower(trim((string) ($rsp['status_resep'] ?? 'menunggu')));
                                    $stResepLabel = ucwords(str_replace('_', ' ', $stResepDb));
                                    $stResepBadge = match ($stResepDb) {
                                        'selesai', 'diserahkan', 'diambil' => 'status-badge success',
                                        'batal', 'ditolak' => 'status-badge danger',
                                        default => 'status-badge warning',
                                    };
                                    ?>
                                    <div class="resep-item-box">
                                        <div class="resep-item-top">
                                            <div class="resep-obat-title">
                                                <span class="resep-obat-icon">
                                                    <i class="bi bi-capsule-pill"></i>
                                                </span>
                                                <span><?= htmlspecialchars($rsp['nama_obat']); ?></span>
                                            </div>

                                            <span class="<?= htmlspecialchars($stResepBadge); ?>">
                                                <?= htmlspecialchars($stResepLabel); ?>
                                            </span>
                                        </div>

                                        <div class="resep-meta-grid">
                                            <div>
                                                <span class="resep-meta-label">Dosis</span>
                                                <span class="resep-meta-val"><?= htmlspecialchars($rsp['dosis'] ?: '-'); ?></span>
                                            </div>
                                            <div>
                                                <span class="resep-meta-label">Jumlah</span>
                                                <span class="resep-meta-val"><?= htmlspecialchars((string) ($rsp['jumlah'] ?? '-')); ?></span>
                                            </div>
                                            <div>
                                                <span class="resep-meta-label">Aturan Pakai</span>
                                                <span class="resep-meta-val"><?= htmlspecialchars($rsp['aturan_pakai'] ?: '-'); ?></span>
                                            </div>
                                            <div>
                                                <span class="resep-meta-label">Tanggal Resep</span>
                                                <span class="resep-meta-val">
                                                    <?= !empty($rsp['tanggal_resep'])
                                                        ? date('d-m-Y H:i', strtotime($rsp['tanggal_resep']))
                                                        : '-'; ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="resep-empty-box">
                                <i class="bi bi-info-circle me-1"></i>
                                Tidak ada resep obat yang diberikan pada kunjungan ini.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
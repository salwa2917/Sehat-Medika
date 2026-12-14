<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'pemeriksaan-awal';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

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
        p.no_hp,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        d.spesialisasi_id,
        s.nama_spesialisasi
    FROM pemeriksaan_awal pa
    INNER JOIN janji_temu jt ON jt.id = pa.janji_temu_id
    INNER JOIN pasien p ON p.id = jt.pasien_id
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN dokter d ON d.id = jt.dokter_id
    LEFT JOIN spesialisasi s ON s.id = d.spesialisasi_id
    WHERE pa.janji_temu_id = ? OR pa.id = ?
    ORDER BY (pa.janji_temu_id = ?) DESC
    LIMIT 1
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan detail pemeriksaan awal.',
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
        (int) ($data['dokter_id'] ?? 0),
        (string) $data['jam_kunjungan'],
        (int) $data['janji_temu_id']
    )
    : 'A-' . str_pad((string) $data['janji_temu_id'], 2, '0', STR_PAD_LEFT);

$daftarAlergi = [];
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
                $daftarAlergi[] = $rowAlergi;
            }
        }
        $stmtAlergi->close();
    }
}

$statusJanji = strtolower(trim((string) ($data['status_janji'] ?? 'menunggu')));
$labelStatusJanji = ucwords(str_replace('_', ' ', $statusJanji));

$statusPillStyle = 'background:#FFF4E5;color:#C87D12;';
$statusIconClass = 'bi-hourglass-split';
if (in_array($statusJanji, ['disetujui', 'selesai', 'terlaksana'], true)) {
    $statusPillStyle = 'background:#E6F7EE;color:#1E8E5A;';
    $statusIconClass = 'bi-check-circle-fill';
} elseif (in_array($statusJanji, ['ditolak', 'dibatalkan'], true)) {
    $statusPillStyle = 'background:#FDECEC;color:#D64550;';
    $statusIconClass = 'bi-x-circle-fill';
}

$tglDicatat = !empty($data['created_at']) ? date('d-m-Y', strtotime($data['created_at'])) : '-';
$jamDicatat = !empty($data['created_at']) ? date('H:i', strtotime($data['created_at'])) . ' WIB' : '-';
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

                    <span class="heading-label d-block">INFORMASI PEMERIKSAAN AWAL</span>
                    <h2>Detail Pemeriksaan Awal</h2>
                    <p>Hasil pemeriksaan awal pasien sebelum konsultasi dokter.</p>
                </div>
            </div>

            <div class="detail-card fade-up">

                <div class="detail-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="detail-avatar">
                            <i class="bi <?= htmlspecialchars($ikonSp); ?>"></i>
                        </div>

                        <div>
                            <h5 class="mb-1"><?= htmlspecialchars($data['nama_pasien']); ?></h5>
                            <p class="mb-0"><?= htmlspecialchars($namaSp); ?></p>
                        </div>
                    </div>

                    <div>
                        <span
                            class="d-inline-flex align-items-center gap-1 px-3 py-2 fw-semibold"
                            style="border-radius:999px;font-size:12.5px;<?= $statusPillStyle; ?>"
                        >
                            <i class="bi <?= htmlspecialchars($statusIconClass); ?>"></i>
                            <?= htmlspecialchars($labelStatusJanji); ?>
                        </span>
                    </div>
                </div>

                <div class="detail-grid">
                    <div class="detail-item">
                        <label>Nomor Antrean</label>
                        <strong><?= htmlspecialchars($kodeAntrean); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>NIK</label>
                        <strong><?= htmlspecialchars($data['NIK'] ?? '-'); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>Email Pasien</label>
                        <strong><?= htmlspecialchars($data['email_pasien'] ?: '-'); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>Nomor HP Pasien</label>
                        <strong><?= htmlspecialchars($data['no_hp'] ?: '-'); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>Tanggal Kunjungan</label>
                        <strong><?= htmlspecialchars(date('d-m-Y', strtotime($data['tanggal_kunjungan']))); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>Jam Kunjungan</label>
                        <strong><?= htmlspecialchars(substr((string) $data['jam_kunjungan'], 0, 5)); ?> WIB</strong>
                    </div>

                    <div class="detail-item">
                        <label>Dokter Tujuan</label>
                        <strong><?= htmlspecialchars($data['nama_dokter'] ?? '-'); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>Tekanan Darah</label>
                        <strong><?= htmlspecialchars($data['tekanan_darah']); ?> mmHg</strong>
                    </div>

                    <div class="detail-item">
                        <label>Berat Badan</label>
                        <strong><?= htmlspecialchars($data['berat_badan']); ?> kg</strong>
                    </div>

                    <div class="detail-item">
                        <label>Suhu Tubuh</label>
                        <strong><?= htmlspecialchars($data['suhu_tubuh']); ?> &deg;C</strong>
                    </div>

                    <div class="detail-item">
                        <label>Tanggal Dicatat</label>
                        <strong><?= htmlspecialchars($tglDicatat); ?></strong>
                    </div>

                    <div class="detail-item">
                        <label>Jam Dicatat</label>
                        <strong><?= htmlspecialchars($jamDicatat); ?></strong>
                    </div>

                    <div class="detail-item full-width">
                        <label>Riwayat Alergi Obat</label>
                        <?php if (!empty($daftarAlergi)): ?>
                            <div class="d-flex flex-column gap-2 mt-2">
                                <?php foreach ($daftarAlergi as $alg): ?>
                                    <div class="detail-item">
                                        <strong class="text-danger"><?= htmlspecialchars($alg['nama_obat'] ?? '-'); ?></strong>
                                        <div class="row g-2 mt-1">
                                            <div class="col-md-4">
                                                <small class="form-text d-block">Reaksi</small>
                                                <strong><?= htmlspecialchars(!empty($alg['reaksi']) ? $alg['reaksi'] : '-'); ?></strong>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="form-text d-block">Tingkat</small>
                                                <strong><?= htmlspecialchars(!empty($alg['tingkat']) ? $alg['tingkat'] : '-'); ?></strong>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="form-text d-block">Catatan</small>
                                                <strong><?= htmlspecialchars(!empty($alg['catatan']) ? $alg['catatan'] : '-'); ?></strong>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <strong>Tidak ada riwayat alergi obat (tidak alergi obat).</strong>
                        <?php endif; ?>
                    </div>

                    <div class="detail-item full-width">
                        <label>Keluhan Awal (Janji Temu)</label>
                        <strong>
                            <?= !empty($data['keluhan'])
                                ? nl2br(htmlspecialchars($data['keluhan']))
                                : 'Tidak ada keluhan awal yang dicatat.'; ?>
                        </strong>
                    </div>

                    <div class="detail-item full-width">
                        <label>Catatan Pemeriksaan Awal</label>
                        <strong>
                            <?= !empty($data['catatan'])
                                ? nl2br(htmlspecialchars($data['catatan']))
                                : 'Belum ada catatan pemeriksaan tambahan.'; ?>
                        </strong>
                    </div>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
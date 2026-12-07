<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('apoteker');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'obat';
$extraCss = BASE_URL . '/assets/css/admin/pemeriksaan-awal.css';

$obatId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$obatId || $obatId < 1) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Valid',
        'text'  => 'ID obat tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$kolomObat = [];
$resCols = mysqli_query($conn, "SHOW COLUMNS FROM obat");
if ($resCols) {
    while ($col = mysqli_fetch_assoc($resCols)) {
        if (!empty($col['Field'])) {
            $kolomObat[strtolower((string) $col['Field'])] = true;
        }
    }
}

$adaKode     = isset($kolomObat['kode_obat']);
$adaKategori = isset($kolomObat['kategori']);
$adaSatuan   = isset($kolomObat['satuan']);
$adaStok     = isset($kolomObat['stok']);
$adaHarga    = isset($kolomObat['harga']);

$selectFields = ["id", "nama_obat"];
if ($adaKode) {
    $selectFields[] = "kode_obat";
}
if ($adaKategori) {
    $selectFields[] = "kategori";
}
if ($adaSatuan) {
    $selectFields[] = "satuan";
}
if ($adaStok) {
    $selectFields[] = "stok";
}
if ($adaHarga) {
    $selectFields[] = "harga";
}

$stmtGet = mysqli_prepare(
    $conn,
    "SELECT " . implode(", ", $selectFields) . " FROM obat WHERE id = ? LIMIT 1"
);
if (!$stmtGet) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat memuat detail obat.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

mysqli_stmt_bind_param($stmtGet, "i", $obatId);
mysqli_stmt_execute($stmtGet);
$dataObat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtGet));
mysqli_stmt_close($stmtGet);

if (!$dataObat) {
    $_SESSION['swal'] = [
        'title' => 'Data Tidak Ditemukan',
        'text'  => 'Data obat tidak tersedia.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$namaObat = (string) ($dataObat['nama_obat'] ?? '-');
$kodeObat = $adaKode ? trim((string) ($dataObat['kode_obat'] ?? '')) : '';
$kategori = $adaKategori ? trim((string) ($dataObat['kategori'] ?? '')) : '';
$satuan   = $adaSatuan ? trim((string) ($dataObat['satuan'] ?? '')) : '';
$stokVal  = $adaStok ? (int) ($dataObat['stok'] ?? 0) : null;
$hargaVal = $adaHarga ? (float) ($dataObat['harga'] ?? 0) : null;

$kelasBadge = 'status-badge success';
$teksStatus = 'Tersedia';
if ($adaStok) {
    if ($stokVal <= 0) {
        $kelasBadge = 'status-badge danger';
        $teksStatus = 'Habis';
    } elseif ($stokVal <= 10) {
        $kelasBadge = 'status-badge warning';
        $teksStatus = 'Menipis';
    } else {
        $kelasBadge = 'status-badge success';
        $teksStatus = 'Aman';
    }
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

                    <span class="heading-label d-block">DETAIL OBAT</span>
                    <h2><?= htmlspecialchars($namaObat); ?></h2>
                    <p>Informasi lengkap, stok, dan harga satuan obat di Klinik Sehat Medika.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <a href="edit.php?id=<?= (int) $obatId; ?>" class="btn-primary-custom">
                        <i class="bi bi-pencil-square"></i>
                        Edit Obat
                    </a>
                </div>
            </div>

            <div class="detail-card fade-up">

                <div class="detail-header">
                    <div class="detail-avatar">
                        <i class="bi bi-capsule-pill"></i>
                    </div>

                    <div>
                        <h5><?= htmlspecialchars($namaObat); ?></h5>
                        <p>
                            ID Obat: <strong>#<?= (int) $obatId; ?></strong>
                            <?php if ($adaKode && $kodeObat !== ''): ?>
                                &bull; Kode: <strong><?= htmlspecialchars($kodeObat); ?></strong>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="detail-grid">
                    <div class="detail-item">
                        <label>Nama Obat</label>
                        <strong><?= htmlspecialchars($namaObat); ?></strong>
                    </div>

                    <?php if ($adaStok): ?>
                        <div class="detail-item">
                            <label>Status Ketersediaan</label>
                            <div>
                                <span class="<?= htmlspecialchars($kelasBadge); ?>">
                                    <?= htmlspecialchars($teksStatus); ?>
                                </span>
                            </div>
                        </div>

                        <div class="detail-item">
                            <label>Jumlah Stok</label>
                            <strong><?= number_format($stokVal, 0, ',', '.'); ?></strong>
                        </div>
                    <?php endif; ?>

                    <?php if ($adaKategori): ?>
                        <div class="detail-item">
                            <label>Kategori</label>
                            <strong><?= htmlspecialchars($kategori !== '' ? $kategori : '-'); ?></strong>
                        </div>
                    <?php endif; ?>

                    <?php if ($adaSatuan): ?>
                        <div class="detail-item">
                            <label>Satuan</label>
                            <strong><?= htmlspecialchars($satuan !== '' ? $satuan : '-'); ?></strong>
                        </div>
                    <?php endif; ?>

                    <?php if ($adaHarga): ?>
                        <div class="detail-item">
                            <label>Harga Satuan</label>
                            <strong>Rp <?= number_format($hargaVal, 0, ',', '.'); ?></strong>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
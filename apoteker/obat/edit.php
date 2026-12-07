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
$adaStatus   = isset($kolomObat['status']);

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
if ($adaStatus) {
    $selectFields[] = "status";
}

$stmtGet = mysqli_prepare(
    $conn,
    "SELECT " . implode(", ", $selectFields) . " FROM obat WHERE id = ? LIMIT 1"
);
if (!$stmtGet) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memuat Data',
        'text'  => 'Terjadi kesalahan saat menyiapkan form edit obat.',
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

$namaObat = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['nama_obat'] ?? ''))
    : (string) ($dataObat['nama_obat'] ?? '');

$kodeObat = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['kode_obat'] ?? ''))
    : (string) ($dataObat['kode_obat'] ?? '');

$kategori = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['kategori'] ?? ''))
    : (string) ($dataObat['kategori'] ?? '');

$satuan = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string) ($_POST['satuan'] ?? ''))
    : (string) ($dataObat['satuan'] ?? '');

$stokRaw = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['stok'] ?? 0)
    : ($dataObat['stok'] ?? 0);

$hargaRaw = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['harga'] ?? 0)
    : ($dataObat['harga'] ?? 0);

$stokVal  = is_numeric($stokRaw) ? (int) $stokRaw : 0;
$hargaVal = is_numeric($hargaRaw) ? (float) $hargaRaw : 0.0;

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($namaObat === '') {
        $error = 'Nama obat wajib diisi.';
    } elseif ($adaStok && $stokVal < 0) {
        $error = 'Stok obat tidak boleh kurang dari 0.';
    } elseif ($adaHarga && $hargaVal < 0) {
        $error = 'Harga obat tidak boleh kurang dari 0.';
    }

    if ($error === '') {
        $setClauses = ["nama_obat = ?"];
        $types = "s";
        $params = [$namaObat];

        if ($adaKode) {
            $setClauses[] = "kode_obat = ?";
            $types .= "s";
            $params[] = ($kodeObat !== '' ? $kodeObat : null);
        }
        if ($adaKategori) {
            $setClauses[] = "kategori = ?";
            $types .= "s";
            $params[] = ($kategori !== '' ? $kategori : null);
        }
        if ($adaSatuan) {
            $setClauses[] = "satuan = ?";
            $types .= "s";
            $params[] = ($satuan !== '' ? $satuan : null);
        }
        if ($adaStok) {
            $setClauses[] = "stok = ?";
            $types .= "i";
            $params[] = $stokVal;
        }
        if ($adaHarga) {
            $setClauses[] = "harga = ?";
            $types .= "d";
            $params[] = $hargaVal;
        }
        if ($adaStatus && $adaStok) {
            $setClauses[] = "status = ?";
            $types .= "s";
            $params[] = ($stokVal <= 0) ? 'habis' : 'aktif';
        }

        $types .= "i";
        $params[] = $obatId;

        $sqlUpd = "UPDATE obat SET " . implode(", ", $setClauses) . " WHERE id = ?";
        $stmtUpd = mysqli_prepare($conn, $sqlUpd);

        if (!$stmtUpd) {
            $error = 'Gagal menyiapkan query pembaruan data obat.';
        } else {
            mysqli_stmt_bind_param($stmtUpd, $types, ...$params);
            if (mysqli_stmt_execute($stmtUpd)) {
                mysqli_stmt_close($stmtUpd);

                $_SESSION['swal'] = [
                    'title' => 'Berhasil!',
                    'text'  => 'Data obat berhasil diperbarui.',
                    'icon'  => 'success',
                ];
                header("Location: show.php?id=" . $obatId);
                exit;
            }
            mysqli_stmt_close($stmtUpd);
            $error = 'Gagal memperbarui data obat.';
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

                    <span class="heading-label d-block">MANAJEMEN FARMASI</span>
                    <h2>Edit Data Obat</h2>
                    <p>Perbarui stok dan harga satuan obat di Klinik Sehat Medika.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a href="show.php?id=<?= (int) $obatId; ?>" class="btn-outline-custom">
                        <i class="bi bi-eye"></i>
                        Detail
                    </a>
                </div>
            </div>

            <div class="form-card fade-up">
                <form method="POST">

                    <div class="form-section">
                        <div class="form-section-title">
                            <i class="bi bi-capsule-pill"></i>
                            <h6>Informasi Obat</h6>
                        </div>

                        <div class="row g-3">
                            <?php if ($adaKode): ?>
                                <div class="col-md-4">
                                    <label class="form-label">Kode Obat</label>
                                    <input
                                        type="text"
                                        name="kode_obat"
                                        class="form-control"
                                        value="<?= htmlspecialchars($kodeObat); ?>"
                                    >
                                </div>
                            <?php endif; ?>

                            <div class="<?= $adaKode ? 'col-md-8' : 'col-md-12'; ?>">
                                <label class="form-label">Nama Obat <span class="text-danger">*</span></label>
                                <input
                                    type="text"
                                    name="nama_obat"
                                    class="form-control"
                                    value="<?= htmlspecialchars($namaObat); ?>"
                                    required
                                >
                            </div>

                            <?php if ($adaKategori): ?>
                                <div class="col-md-6">
                                    <label class="form-label">Kategori</label>
                                    <input
                                        type="text"
                                        name="kategori"
                                        class="form-control"
                                        value="<?= htmlspecialchars($kategori); ?>"
                                    >
                                </div>
                            <?php endif; ?>

                            <?php if ($adaSatuan): ?>
                                <div class="col-md-6">
                                    <label class="form-label">Satuan</label>
                                    <input
                                        type="text"
                                        name="satuan"
                                        class="form-control"
                                        value="<?= htmlspecialchars($satuan); ?>"
                                    >
                                </div>
                            <?php endif; ?>

                            <?php if ($adaStok): ?>
                                <div class="col-md-6">
                                    <label class="form-label">Stok <span class="text-danger">*</span></label>
                                    <input
                                        type="number"
                                        min="0"
                                        name="stok"
                                        class="form-control"
                                        value="<?= (int) $stokVal; ?>"
                                        required
                                    >
                                </div>
                            <?php endif; ?>

                            <?php if ($adaHarga): ?>
                                <div class="col-md-6">
                                    <label class="form-label">Harga Satuan (Rp) <span class="text-danger">*</span></label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="1"
                                        name="harga"
                                        class="form-control"
                                        value="<?= (int) $hargaVal; ?>"
                                        required
                                    >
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

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
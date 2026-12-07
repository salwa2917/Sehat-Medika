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

$namaObat = trim((string) ($_POST['nama_obat'] ?? ''));
$kodeObat = trim((string) ($_POST['kode_obat'] ?? ''));
$kategori = trim((string) ($_POST['kategori'] ?? ''));
$satuan   = trim((string) ($_POST['satuan'] ?? ''));
$stokRaw  = $_POST['stok'] ?? 0;
$hargaRaw = $_POST['harga'] ?? 0;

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
        $insertCols = ["nama_obat"];
        $placeholders = ["?"];
        $types = "s";
        $params = [$namaObat];

        if ($adaKode) {
            $insertCols[] = "kode_obat";
            $placeholders[] = "?";
            $types .= "s";
            $params[] = ($kodeObat !== '' ? $kodeObat : null);
        }
        if ($adaKategori) {
            $insertCols[] = "kategori";
            $placeholders[] = "?";
            $types .= "s";
            $params[] = ($kategori !== '' ? $kategori : null);
        }
        if ($adaSatuan) {
            $insertCols[] = "satuan";
            $placeholders[] = "?";
            $types .= "s";
            $params[] = ($satuan !== '' ? $satuan : null);
        }
        if ($adaStok) {
            $insertCols[] = "stok";
            $placeholders[] = "?";
            $types .= "i";
            $params[] = $stokVal;
        }
        if ($adaHarga) {
            $insertCols[] = "harga";
            $placeholders[] = "?";
            $types .= "d";
            $params[] = $hargaVal;
        }
        if ($adaStatus) {
            $insertCols[] = "status";
            $placeholders[] = "?";
            $types .= "s";
            $params[] = ($adaStok && $stokVal <= 0) ? 'habis' : 'aktif';
        }

        $sqlIns = "INSERT INTO obat (" . implode(", ", $insertCols) . ") VALUES (" . implode(", ", $placeholders) . ")";
        $stmtIns = mysqli_prepare($conn, $sqlIns);

        if (!$stmtIns) {
            $error = 'Gagal menyiapkan query simpan data obat.';
        } else {
            mysqli_stmt_bind_param($stmtIns, $types, ...$params);
            if (mysqli_stmt_execute($stmtIns)) {
                $newId = (int) mysqli_insert_id($conn);
                mysqli_stmt_close($stmtIns);

                $_SESSION['swal'] = [
                    'title' => 'Berhasil!',
                    'text'  => 'Data obat berhasil ditambahkan.',
                    'icon'  => 'success',
                ];
                header("Location: show.php?id=" . $newId);
                exit;
            }
            mysqli_stmt_close($stmtIns);
            $error = 'Gagal menyimpan data obat ke database.';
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
                    <h2>Tambah Data Obat</h2>
                    <p>Tambahkan obat baru beserta stok awal dan harga satuan untuk perhitungan resep.</p>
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
                                        placeholder="Contoh: OBT-001"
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
                                    placeholder="Contoh: Paracetamol 500 mg"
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
                                        placeholder="Contoh: Analgesik / Antipiretik"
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
                                        placeholder="Contoh: Strip, Botol, Tablet"
                                        value="<?= htmlspecialchars($satuan); ?>"
                                    >
                                </div>
                            <?php endif; ?>

                            <?php if ($adaStok): ?>
                                <div class="col-md-6">
                                    <label class="form-label">Stok Awal <span class="text-danger">*</span></label>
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
                            Simpan Obat
                        </button>
                    </div>

                </form>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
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

$keyword = trim($_GET['cari'] ?? '');
$filterStok = trim($_GET['stok'] ?? '');

$daftarObat = [];
$totalObat = 0;
$totalStokAman = 0;
$totalStokMenipis = 0;
$totalStokHabis = 0;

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

$sql = "SELECT " . implode(", ", $selectFields) . " FROM obat WHERE 1=1";
$types = "";
$params = [];

if ($adaStok && $filterStok !== '') {
    if ($filterStok === 'habis') {
        $sql .= " AND COALESCE(stok, 0) <= 0";
    } elseif ($filterStok === 'menipis') {
        $sql .= " AND COALESCE(stok, 0) > 0 AND COALESCE(stok, 0) <= 10";
    } elseif ($filterStok === 'aman') {
        $sql .= " AND COALESCE(stok, 0) > 10";
    }
}

if ($keyword !== '') {
    $searchConds = ["nama_obat LIKE ?"];
    $cari = "%{$keyword}%";
    $types .= "s";
    $params[] = $cari;

    if ($adaKode) {
        $searchConds[] = "kode_obat LIKE ?";
        $types .= "s";
        $params[] = $cari;
    }
    if ($adaKategori) {
        $searchConds[] = "kategori LIKE ?";
        $types .= "s";
        $params[] = $cari;
    }
    if ($adaSatuan) {
        $searchConds[] = "satuan LIKE ?";
        $types .= "s";
        $params[] = $cari;
    }

    $sql .= " AND (" . implode(" OR ", $searchConds) . ")";
}

$sql .= $adaStok
    ? " ORDER BY (COALESCE(stok, 0) <= 10) DESC, nama_obat ASC, id DESC"
    : " ORDER BY nama_obat ASC, id DESC";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $resData = mysqli_stmt_get_result($stmt);
    while ($resData && ($row = mysqli_fetch_assoc($resData))) {
        $daftarObat[] = $row;
    }
    mysqli_stmt_close($stmt);
}

if ($adaStok) {
    $resStat = mysqli_query(
        $conn,
        "SELECT
            COUNT(*) AS total_all,
            SUM(CASE WHEN COALESCE(stok, 0) > 10 THEN 1 ELSE 0 END) AS stok_aman,
            SUM(CASE WHEN COALESCE(stok, 0) > 0 AND COALESCE(stok, 0) <= 10 THEN 1 ELSE 0 END) AS stok_menipis,
            SUM(CASE WHEN COALESCE(stok, 0) <= 0 THEN 1 ELSE 0 END) AS stok_habis
         FROM obat"
    );
    if ($resStat && ($rowStat = mysqli_fetch_assoc($resStat))) {
        $totalObat = (int) ($rowStat['total_all'] ?? 0);
        $totalStokAman = (int) ($rowStat['stok_aman'] ?? 0);
        $totalStokMenipis = (int) ($rowStat['stok_menipis'] ?? 0);
        $totalStokHabis = (int) ($rowStat['stok_habis'] ?? 0);
    }
} else {
    $resStat = mysqli_query($conn, "SELECT COUNT(*) AS total_all FROM obat");
    if ($resStat && ($rowStat = mysqli_fetch_assoc($resStat))) {
        $totalObat = (int) ($rowStat['total_all'] ?? 0);
        $totalStokAman = $totalObat;
    }
}

$jumlahTampil = count($daftarObat);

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
                    <span class="heading-label">MANAJEMEN FARMASI</span>
                    <h2>Data Obat</h2>
                    <p>Kelola katalog obat, harga satuan, dan ketersediaan stok yang dipakai pada perhitungan resep.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= BASE_URL; ?>/apoteker/resep/index.php" class="btn-outline-custom">
                        <i class="bi bi-prescription2"></i>
                        Resep Pasien
                    </a>

                    <a href="create.php" class="btn-primary-custom">
                        <i class="bi bi-plus-lg"></i>
                        Tambah Obat
                    </a>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon blue">
                                <i class="bi bi-capsule"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalObat, 0, ',', '.'); ?></div>
                        <div class="stat-name">Total Jenis Obat</div>
                    </div>
                </div>

                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon green">
                                <i class="bi bi-check2-circle"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalStokAman, 0, ',', '.'); ?></div>
                        <div class="stat-name">Stok Aman</div>
                    </div>
                </div>

                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon orange">
                                <i class="bi bi-exclamation-triangle"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalStokMenipis, 0, ',', '.'); ?></div>
                        <div class="stat-name">Stok Menipis (&le; 10)</div>
                    </div>
                </div>

                <div class="col-6 col-xl-3 fade-up">
                    <div class="stat-card h-100">
                        <div class="stat-top">
                            <div class="stat-icon purple">
                                <i class="bi bi-x-octagon"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($totalStokHabis, 0, ',', '.'); ?></div>
                        <div class="stat-name">Stok Habis</div>
                    </div>
                </div>
            </div>

            <div class="content-card fade-up">

                <div class="content-card-header">
                    <div>
                        <h5>Daftar Obat Klinik</h5>
                        <p>Obat yang terdaftar &amp; mencukupi stoknya otomatis mengurangi stok dan dihitung ke harga resep.</p>
                    </div>

                    <span class="data-count">
                        <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                    </span>
                </div>

                <form method="GET" class="search-form">
                    <div class="search-box">
                        <i class="bi bi-search"></i>
                        <input
                            type="text"
                            name="cari"
                            placeholder="Cari nama obat<?= $adaKode ? ', kode obat' : ''; ?><?= $adaKategori ? ', atau kategori' : ''; ?>..."
                            value="<?= htmlspecialchars($keyword); ?>"
                        >
                        <?php if ($keyword !== '' || $filterStok !== ''): ?>
                            <a href="index.php" class="clear-search" title="Reset filter">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if ($adaStok): ?>
                        <select name="stok" class="form-select" style="max-width: 200px;">
                            <option value="">Semua Status Stok</option>
                            <option value="aman" <?= ($filterStok === 'aman') ? 'selected' : ''; ?>>Stok Aman (&gt; 10)</option>
                            <option value="menipis" <?= ($filterStok === 'menipis') ? 'selected' : ''; ?>>Stok Menipis (1 - 10)</option>
                            <option value="habis" <?= ($filterStok === 'habis') ? 'selected' : ''; ?>>Stok Habis (0)</option>
                        </select>
                    <?php endif; ?>

                    <button type="submit" class="btn-search">
                        <i class="bi bi-search me-1"></i>
                        Filter
                    </button>
                </form>

                <div class="table-responsive">
                    <table class="table patient-table align-middle">
                        <thead>
                            <tr>
                                <th width="5%">No</th>
                                <?php if ($adaKode): ?>
                                    <th>Kode</th>
                                <?php endif; ?>
                                <th>Nama Obat</th>
                                <?php if ($adaKategori): ?>
                                    <th>Kategori</th>
                                <?php endif; ?>
                                <?php if ($adaSatuan): ?>
                                    <th>Satuan</th>
                                <?php endif; ?>
                                <?php if ($adaHarga): ?>
                                    <th>Harga Satuan</th>
                                <?php endif; ?>
                                <?php if ($adaStok): ?>
                                    <th>Stok</th>
                                    <th>Status</th>
                                <?php endif; ?>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if ($jumlahTampil > 0): ?>
                                <?php $no = 1; ?>
                                <?php foreach ($daftarObat as $ob): ?>
                                    <?php
                                    $obatId = (int) ($ob['id'] ?? 0);
                                    $namaObat = (string) ($ob['nama_obat'] ?? '-');
                                    $kodeObat = $adaKode ? trim((string) ($ob['kode_obat'] ?? '')) : '';
                                    $kategoriObat = $adaKategori ? trim((string) ($ob['kategori'] ?? '')) : '';
                                    $satuanObat = $adaSatuan ? trim((string) ($ob['satuan'] ?? '')) : '';
                                    $stokVal = $adaStok ? (int) ($ob['stok'] ?? 0) : null;
                                    $hargaVal = $adaHarga ? (float) ($ob['harga'] ?? 0) : null;
                                    $stDb = $adaStatus ? strtolower(trim((string) ($ob['status'] ?? 'aktif'))) : 'aktif';

                                    $kelasBadge = 'status-badge success';
                                    $teksStatus = 'Tersedia';
                                    if ($adaStok) {
                                        if (in_array($stDb, ['habis', 'nonaktif', 'tidak_tersedia', 'kosong'], true) || $stokVal <= 0) {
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
                                    ?>
                                    <tr>
                                        <td><span class="number-cell"><?= $no++; ?></span></td>

                                        <?php if ($adaKode): ?>
                                            <td>
                                                <span class="badge bg-light text-dark border px-2 py-2">
                                                    <strong><?= htmlspecialchars($kodeObat !== '' ? $kodeObat : 'OBT-' . str_pad((string) $obatId, 3, '0', STR_PAD_LEFT)); ?></strong>
                                                </span>
                                            </td>
                                        <?php endif; ?>

                                        <td>
                                            <div class="patient-name">
                                                <div class="patient-avatar">
                                                    <i class="bi bi-capsule-pill"></i>
                                                </div>
                                                <div>
                                                    <strong><?= htmlspecialchars($namaObat); ?></strong>
                                                    <?php if (!$adaKode): ?>
                                                        <span>ID: #<?= $obatId; ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>

                                        <?php if ($adaKategori): ?>
                                            <td><?= htmlspecialchars($kategoriObat !== '' ? $kategoriObat : '-'); ?></td>
                                        <?php endif; ?>

                                        <?php if ($adaSatuan): ?>
                                            <td><?= htmlspecialchars($satuanObat !== '' ? $satuanObat : '-'); ?></td>
                                        <?php endif; ?>

                                        <?php if ($adaHarga): ?>
                                            <td><strong>Rp <?= number_format($hargaVal, 0, ',', '.'); ?></strong></td>
                                        <?php endif; ?>

                                        <?php if ($adaStok): ?>
                                            <td><strong><?= number_format($stokVal, 0, ',', '.'); ?></strong></td>
                                            <td>
                                                <span class="<?= htmlspecialchars($kelasBadge); ?>">
                                                    <?= htmlspecialchars($teksStatus); ?>
                                                </span>
                                            </td>
                                        <?php endif; ?>

                                        <td>
                                            <div class="action-buttons">
                                                <a
                                                    href="show.php?id=<?= $obatId; ?>"
                                                    class="action-btn detail-btn"
                                                    title="Detail Obat"
                                                >
                                                    <i class="bi bi-eye"></i>
                                                </a>

                                                <a
                                                    href="edit.php?id=<?= $obatId; ?>"
                                                    class="action-btn edit-btn"
                                                    title="Edit Obat"
                                                >
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>

                                                <button
                                                    type="button"
                                                    class="action-btn delete-btn border-0"
                                                    title="Hapus Obat"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalHapusObat"
                                                    data-id="<?= $obatId; ?>"
                                                    data-nama="<?= htmlspecialchars($namaObat, ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-stok="<?= htmlspecialchars($adaStok ? number_format($stokVal, 0, ',', '.') . ($satuanObat !== '' ? ' ' . $satuanObat : '') : '-', ENT_QUOTES, 'UTF-8'); ?>"
                                                >
                                                    <i class="bi bi-trash3"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9">
                                        <div class="empty-state">
                                            <div class="empty-icon">
                                                <i class="bi bi-capsule"></i>
                                            </div>
                                            <h6>Belum ada data obat</h6>
                                            <p>Tambahkan data obat baru agar ketersediaan stok dan harga obat klinik tercatat.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="table-footer">
                    <span>Menampilkan <?= $jumlahTampil; ?> data obat</span>
                    <span>Sehat Medika &copy; <?= date('Y'); ?></span>
                </div>

            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/hapus.php'; ?>
<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>

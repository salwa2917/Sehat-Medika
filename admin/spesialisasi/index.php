<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_spesialisasi'])) {
    $_SESSION['csrf_spesialisasi'] = bin2hex(random_bytes(32));
}

// PENGATURAN HALAMAN
$activeMenu = 'spesialisasi';

// KONVERSI QUERY ?pesan=... LAMA KE $_SESSION['swal'] (JIKA ADA)
$pesan = $_GET['pesan'] ?? '';
$daftarPesan = [
    'ditambah'     => ['Berhasil!', 'Data spesialisasi berhasil ditambahkan.', 'success'],
    'diubah'       => ['Berhasil!', 'Data spesialisasi berhasil diubah.', 'success'],
    'dihapus'      => ['Terhapus!', 'Data spesialisasi berhasil dihapus.', 'success'],
    'digunakan'    => ['Tidak Bisa Dihapus', 'Spesialisasi tidak dapat dihapus karena masih digunakan oleh data dokter.', 'error'],
    'csrf_invalid' => ['Akses Ditolak', 'Token keamanan tidak valid. Silakan coba lagi.', 'error'],
    'gagal'        => ['Gagal Memproses', 'Data spesialisasi gagal dihapus.', 'error'],
];

if ($pesan !== '' && isset($daftarPesan[$pesan])) {
    $_SESSION['swal'] = [
        'title' => $daftarPesan[$pesan][0],
        'text'  => $daftarPesan[$pesan][1],
        'icon'  => $daftarPesan[$pesan][2],
    ];
    header("Location: index.php");
    exit;
}

// PENCARIAN SPESIALISASI
$keyword = trim($_GET['search'] ?? '');

if ($keyword !== '') {
    $sql = "SELECT *
            FROM spesialisasi
            WHERE nama_spesialisasi LIKE ?
               OR deskripsi LIKE ?
            ORDER BY id DESC";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        die("Query spesialisasi gagal: " . mysqli_error($conn));
    }

    $cari = "%{$keyword}%";
    mysqli_stmt_bind_param($stmt, "ss", $cari, $cari);
    mysqli_stmt_execute($stmt);
    $resultSpesialisasi = mysqli_stmt_get_result($stmt);
} else {
    $query = "SELECT *
              FROM spesialisasi
              ORDER BY id DESC";

    $resultSpesialisasi = mysqli_query($conn, $query);
    if (!$resultSpesialisasi) {
        die("Query spesialisasi gagal: " . mysqli_error($conn));
    }
}

$jumlahTampil = $resultSpesialisasi ? mysqli_num_rows($resultSpesialisasi) : 0;

// TOTAL DATA SPESIALISASI
$resultTotal = mysqli_query($conn, "SELECT COUNT(*) AS total FROM spesialisasi");
$dataTotal = $resultTotal ? mysqli_fetch_assoc($resultTotal) : [];
$totalSpesialisasi = (int) ($dataTotal['total'] ?? 0);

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
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <!-- PAGE HEADER -->
        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">MANAJEMEN DATA</span>
                <h2>Spesialisasi</h2>
                <p>Kelola data spesialisasi dokter di Sehat Medika.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Spesialisasi
            </a>
        </div>

        <!-- SUMMARY -->
        <div class="summary-card fade-up">
            <div class="summary-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </div>

            <div class="summary-info">
                <span>Total Spesialisasi</span>
                <h3><?= number_format($totalSpesialisasi, 0, ',', '.'); ?></h3>
                <small>Jumlah bidang spesialisasi dokter terdaftar</small>
            </div>

            <div class="summary-decoration">
                <i class="bi bi-heart-pulse"></i>
            </div>
        </div>

        <!-- CONTENT CARD -->
        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Daftar Spesialisasi</h5>
                    <p>Data bidang spesialisasi dokter di klinik.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <!-- SEARCH -->
            <form method="GET" class="search-form">
                <div class="search-box">
                    <i class="bi bi-search"></i>

                    <input
                        type="text"
                        name="search"
                        placeholder="Cari nama spesialisasi atau deskripsi..."
                        value="<?= htmlspecialchars($keyword); ?>"
                    >

                    <?php if ($keyword !== ''): ?>
                        <a href="index.php" class="clear-search" title="Hapus pencarian">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-search">
                    <i class="bi bi-search me-1"></i>
                    Cari
                </button>
            </form>

            <!-- TABLE -->
            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="8%">No</th>
                            <th width="32%">Spesialisasi</th>
                            <th>Deskripsi</th>
                            <th width="16%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($resultSpesialisasi && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($data = mysqli_fetch_assoc($resultSpesialisasi)): ?>
                                <?php $deskripsiTampil = !empty($data['deskripsi']) ? $data['deskripsi'] : 'Belum ada deskripsi'; ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-heart-pulse-fill"></i>
                                            </div>

                                            <div>
                                                <strong>
                                                    <?= htmlspecialchars($data['nama_spesialisasi']); ?>
                                                </strong>
                                                <span>Spesialisasi dokter</span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <?php if (!empty($data['deskripsi'])): ?>
                                            <span><?= htmlspecialchars($data['deskripsi']); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Belum ada deskripsi</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $data['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $data['id']; ?>"
                                                class="action-btn edit-btn"
                                                title="Edit"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <button
                                                type="button"
                                                class="action-btn delete-btn border-0"
                                                title="Hapus"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalHapusSpesialisasi"
                                                data-id="<?= (int) $data['id']; ?>"
                                                data-nama="<?= htmlspecialchars($data['nama_spesialisasi'], ENT_QUOTES); ?>"
                                                data-deskripsi="<?= htmlspecialchars($deskripsiTampil, ENT_QUOTES); ?>"
                                            >
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-heart-pulse"></i>
                                        </div>

                                        <h6>Data spesialisasi belum tersedia</h6>
                                        <p>
                                            <?php if ($keyword !== ''): ?>
                                                Tidak ada spesialisasi yang cocok dengan pencarian kamu.
                                            <?php else: ?>
                                                Belum ada data spesialisasi yang terdaftar.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Reset Pencarian
                                            </a>
                                        <?php else: ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Spesialisasi
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- TABLE FOOTER -->
            <div class="table-footer">
                <span>Menampilkan <?= $jumlahTampil; ?> data spesialisasi</span>

                <?php if ($keyword !== ''): ?>
                    <a href="index.php" class="btn-outline-custom py-1 px-2">
                        <i class="bi bi-x-circle me-1"></i>
                        Hapus Pencarian
                    </a>
                <?php else: ?>
                    <span>Sehat Medika &copy; <?= date('Y'); ?></span>
                <?php endif; ?>
            </div>

        </div>

    </section>

</main>

<?php
if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    mysqli_stmt_close($stmt);
}
require_once __DIR__ . '/hapus.php';
require_once __DIR__ . '/../../layouts/footer.php';
?>

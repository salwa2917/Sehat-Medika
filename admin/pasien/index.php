<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pasien'])) {
    $_SESSION['csrf_pasien'] = bin2hex(random_bytes(32));
}

// Konversi query ?pesan=... lama (jika ada) ke $_SESSION['swal']
$pesan = $_GET['pesan'] ?? '';
$daftarPesan = [
    'ditambah' => [
        'title' => 'Berhasil!',
        'text'  => 'Data pasien berhasil ditambahkan.',
        'icon'  => 'success',
    ],
    'diubah' => [
        'title' => 'Berhasil!',
        'text'  => 'Data pasien berhasil diperbarui.',
        'icon'  => 'success',
    ],
    'dihapus' => [
        'title' => 'Terhapus!',
        'text'  => 'Data pasien berhasil dihapus.',
        'icon'  => 'success',
    ],
    'gagal' => [
        'title' => 'Tidak Bisa Dihapus',
        'text'  => 'Pasien tidak dapat dihapus karena memiliki riwayat janji temu.',
        'icon'  => 'error',
    ],
    'csrf_invalid' => [
        'title' => 'Akses Ditolak',
        'text'  => 'Token keamanan tidak valid. Silakan coba lagi.',
        'icon'  => 'error',
    ],
    'error_hapus' => [
        'title' => 'Gagal Menghapus',
        'text'  => 'Data pasien gagal dihapus. Silakan coba lagi.',
        'icon'  => 'error',
    ],
];

if ($pesan !== '' && isset($daftarPesan[$pesan])) {
    $_SESSION['swal'] = $daftarPesan[$pesan];
    header("Location: index.php");
    exit;
}

// PENGATURAN HALAMAN
$activeMenu = 'pasien';

// PENCARIAN PASIEN
$keyword = trim($_GET['keyword'] ?? '');

if ($keyword !== '') {
    $sql = "SELECT
                p.id,
                p.nik,
                p.no_hp,
                p.jenis_kelamin,
                p.tanggal_lahir,
                p.alamat,
                u.nama,
                u.email
            FROM pasien p
            INNER JOIN users u ON p.user_id = u.id
            WHERE u.nama LIKE ?
               OR u.email LIKE ?
               OR p.nik LIKE ?
            ORDER BY p.id DESC";

    $stmt = mysqli_prepare($conn, $sql);
    $cari = "%{$keyword}%";
    mysqli_stmt_bind_param($stmt, "sss", $cari, $cari, $cari);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $sql = "SELECT
                p.id,
                p.nik,
                p.no_hp,
                p.jenis_kelamin,
                p.tanggal_lahir,
                p.alamat,
                u.nama,
                u.email
            FROM pasien p
            INNER JOIN users u ON p.user_id = u.id
            ORDER BY p.id DESC";

    $result = mysqli_query($conn, $sql);
}

$jumlahTampil = $result ? mysqli_num_rows($result) : 0;

// TOTAL PASIEN TERDAFTAR
$queryTotal = mysqli_query($conn, "SELECT COUNT(*) AS total FROM pasien");
$dataTotal = $queryTotal ? mysqli_fetch_assoc($queryTotal) : [];
$totalPasien = (int) ($dataTotal['total'] ?? 0);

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
                <span class="heading-label">MANAJEMEN PASIEN</span>
                <h2>Data Pasien</h2>
                <p>Kelola dan pantau informasi pasien yang terdaftar di Klinik Sehat Medika.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Pasien
            </a>
        </div>

        <!-- STATISTIC -->
        <div class="summary-card fade-up">
            <div class="summary-icon">
                <i class="bi bi-people-fill"></i>
            </div>

            <div class="summary-info">
                <span>Total Pasien Terdaftar</span>
                <h3><?= number_format($totalPasien, 0, ',', '.'); ?></h3>
                <small>Jumlah seluruh pasien aktif di sistem</small>
            </div>

            <div class="summary-decoration">
                <i class="bi bi-person-heart"></i>
            </div>
        </div>

        <!-- PATIENT TABLE -->
        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Daftar Pasien</h5>
                    <p>Informasi seluruh pasien yang terdaftar.</p>
                </div>

                <span class="data-count">
                    <?= $jumlahTampil; ?> Data
                </span>
            </div>

            <!-- SEARCH -->
            <form action="" method="GET" class="search-form">
                <div class="search-box">
                    <i class="bi bi-search"></i>

                    <input
                        type="text"
                        name="keyword"
                        placeholder="Cari nama, email, atau NIK pasien..."
                        value="<?= htmlspecialchars($keyword); ?>"
                    >

                    <?php if ($keyword !== ''): ?>
                        <a href="index.php" class="clear-search" title="Hapus pencarian">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-search">
                    Cari
                </button>
            </form>

            <!-- TABLE -->
            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Pasien</th>
                            <th>NIK</th>
                            <th>Nomor HP</th>
                            <th>Jenis Kelamin</th>
                            <th>Tanggal Lahir</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($result && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($pasien = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-fill"></i>
                                            </div>

                                            <div>
                                                <strong><?= htmlspecialchars($pasien['nama']); ?></strong>
                                                <span><?= htmlspecialchars($pasien['email']); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td><?= htmlspecialchars($pasien['nik'] ?: '-'); ?></td>
                                    <td><?= htmlspecialchars($pasien['no_hp'] ?: '-'); ?></td>

                                    <td>
                                        <?php if ($pasien['jenis_kelamin'] === 'Laki-laki'): ?>
                                            <span class="gender-badge male">
                                                <i class="bi bi-gender-male"></i>
                                                Laki-laki
                                            </span>
                                        <?php elseif ($pasien['jenis_kelamin'] === 'Perempuan'): ?>
                                            <span class="gender-badge female">
                                                <i class="bi bi-gender-female"></i>
                                                Perempuan
                                            </span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= !empty($pasien['tanggal_lahir'])
                                            ? date('d-m-Y', strtotime($pasien['tanggal_lahir']))
                                            : '-'; ?>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $pasien['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Lihat Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $pasien['id']; ?>"
                                                class="action-btn edit-btn"
                                                title="Edit Data"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <button
                                                type="button"
                                                class="action-btn delete-btn border-0"
                                                title="Hapus Data"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalHapusPasien"
                                                data-id="<?= (int) $pasien['id']; ?>"
                                                data-nama="<?= htmlspecialchars($pasien['nama'], ENT_QUOTES); ?>"
                                                data-email="<?= htmlspecialchars($pasien['email'], ENT_QUOTES); ?>"
                                            >
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-people"></i>
                                        </div>

                                        <h6>Data Pasien Tidak Ditemukan</h6>
                                        <p>
                                            <?php if ($keyword !== ''): ?>
                                                Tidak ada pasien yang cocok dengan pencarian kamu.
                                            <?php else: ?>
                                                Belum ada pasien yang terdaftar.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword === ''): ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Pasien
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>Menampilkan <?= $jumlahTampil; ?> data pasien</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/hapus.php'; ?>
<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
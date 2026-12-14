<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pasien'])) {
    $_SESSION['csrf_pasien'] = bin2hex(random_bytes(32));
}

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

function hitungPasien(mysqli $conn, string $where = ''): int
{
    $query = "SELECT COUNT(*) AS total FROM pasien";
    if ($where !== '') {
        $query .= " WHERE " . $where;
    }

    $result = mysqli_query($conn, $query);
    if (!$result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);
    return (int) ($data['total'] ?? 0);
}

$activeMenu = 'pasien';
$keyword = trim($_GET['keyword'] ?? '');

$where = '';
$params = [];
$types = '';

if ($keyword !== '') {
    $where = "WHERE u.nama LIKE ?
              OR u.email LIKE ?
              OR p.nik LIKE ?
              OR p.no_hp LIKE ?
              OR p.jenis_kelamin LIKE ?
              OR p.alamat LIKE ?";
    $cari = "%{$keyword}%";
    $params = [$cari, $cari, $cari, $cari, $cari, $cari];
    $types = 'ssssss';
}

$totalPasien = hitungPasien($conn);
$totalLaki = hitungPasien($conn, "jenis_kelamin = 'Laki-laki'");
$totalPerempuan = hitungPasien($conn, "jenis_kelamin = 'Perempuan'");

$sql = "SELECT
            p.id,
            p.nik,
            p.no_hp,
            p.jenis_kelamin,
            p.tanggal_lahir,
            p.alamat,
            p.foto,
            u.nama,
            u.email
        FROM pasien p
        INNER JOIN users u ON p.user_id = u.id
        $where
        ORDER BY p.id DESC";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die('Gagal menyiapkan query data pasien: ' . mysqli_error($conn));
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    die('Gagal mengambil data pasien: ' . mysqli_error($conn));
}

$jumlahTampil = mysqli_num_rows($result);

require_once __DIR__ . '/../../layouts/header.php';
require_once __DIR__ . '/../../layouts/sidebar.php';
?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">MANAJEMEN DATA</span>
                <h2>Data Pasien</h2>
                <p>Kelola data pasien yang terdaftar di Sehat Medika.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Pasien
            </a>
        </div>

        <div class="row g-3 mb-4">

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalPasien, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Pasien</div>
                </div>
            </div>

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-gender-male"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalLaki, 0, ',', '.'); ?></div>
                    <div class="stat-name">Pasien Laki-laki</div>
                </div>
            </div>

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-gender-female"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalPerempuan, 0, ',', '.'); ?></div>
                    <div class="stat-name">Pasien Perempuan</div>
                </div>
            </div>

        </div>

        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Daftar Pasien</h5>
                    <p>Rekap data pasien yang sudah masuk ke klinik.</p>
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
                        name="keyword"
                        placeholder="Cari nama, email, NIK, nomor HP, jenis kelamin, atau alamat..."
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

            <div class="table-responsive">
                <table class="table patient-table align-middle">

                    <thead>
                        <tr>
                            <th width="6%">No</th>
                            <th>Pasien</th>
                            <th>Email</th>
                            <th>NIK</th>
                            <th>Jenis Kelamin</th>
                            <th>Nomor HP</th>
                            <th>Tanggal Lahir</th>
                            <th width="16%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($jumlahTampil > 0): ?>

                            <?php $no = 1; ?>

                            <?php while ($pasien = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $fotoRaw = trim((string) ($pasien['foto'] ?? ''));
                                $fotoRowUrl = '';
                                if ($fotoRaw !== '') {
                                    if (preg_match('#^https?://#i', $fotoRaw)) {
                                        $fotoRowUrl = $fotoRaw;
                                    } else {
                                        $cleanFoto = ltrim($fotoRaw, '/');
                                        if (strpos($cleanFoto, 'storage/uploads/pasien/') === 0) {
                                            $fotoRowUrl = $baseUrl . '/' . $cleanFoto;
                                        } else {
                                            $fotoRowUrl = $baseUrl . '/storage/uploads/pasien/' . rawurlencode(basename($cleanFoto));
                                        }
                                    }
                                }
                                ?>

                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar p-0 overflow-hidden d-flex align-items-center justify-content-center">
                                                <?php if ($fotoRowUrl !== ''): ?>
                                                    <img
                                                        src="<?= htmlspecialchars($fotoRowUrl); ?>"
                                                        alt="Foto <?= htmlspecialchars($pasien['nama']); ?>"
                                                        style="width:100%;height:100%;object-fit:cover;"
                                                        onerror="this.classList.add('d-none'); this.nextElementSibling.classList.remove('d-none');"
                                                    >
                                                    <i class="bi bi-person-fill d-none"></i>
                                                <?php else: ?>
                                                    <i class="bi bi-person-fill"></i>
                                                <?php endif; ?>
                                            </div>

                                            <div>
                                                <strong><?= htmlspecialchars($pasien['nama']); ?></strong>
                                                <span>ID: <?= (int) $pasien['id']; ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <?= !empty($pasien['email'])
                                            ? htmlspecialchars($pasien['email'])
                                            : '<span class="text-muted">-</span>'; ?>
                                    </td>

                                    <td>
                                        <?= !empty($pasien['nik'])
                                            ? htmlspecialchars($pasien['nik'])
                                            : '<span class="text-muted">-</span>'; ?>
                                    </td>

                                    <td>
                                        <?php if (($pasien['jenis_kelamin'] ?? '') === 'Laki-laki'): ?>
                                            <span class="gender-badge male">
                                                <i class="bi bi-gender-male"></i>
                                                Laki-laki
                                            </span>
                                        <?php elseif (($pasien['jenis_kelamin'] ?? '') === 'Perempuan'): ?>
                                            <span class="gender-badge female">
                                                <i class="bi bi-gender-female"></i>
                                                Perempuan
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= !empty($pasien['no_hp'])
                                            ? htmlspecialchars($pasien['no_hp'])
                                            : '<span class="text-muted">-</span>'; ?>
                                    </td>

                                    <td>
                                        <?= !empty($pasien['tanggal_lahir'])
                                            ? date('d-m-Y', strtotime($pasien['tanggal_lahir']))
                                            : '<span class="text-muted">-</span>'; ?>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $pasien['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $pasien['id']; ?>"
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
                                <td colspan="8">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-people"></i>
                                        </div>

                                        <h6>Data pasien belum tersedia</h6>
                                        <p>
                                            <?php if ($keyword !== ''): ?>
                                                Tidak ada data pasien yang cocok dengan pencarian kamu.
                                            <?php else: ?>
                                                Silakan tambahkan data pasien baru.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Reset Pencarian
                                            </a>
                                        <?php else: ?>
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
                <span>Menampilkan <?= $jumlahTampil; ?> dari <?= number_format($totalPasien, 0, ',', '.'); ?> data pasien</span>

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
if ($stmt instanceof mysqli_stmt) {
    mysqli_stmt_close($stmt);
}
require_once __DIR__ . '/hapus.php';
require_once __DIR__ . '/../../layouts/footer.php';
?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_dokter'])) {
    $_SESSION['csrf_dokter'] = bin2hex(random_bytes(32));
}

$activeMenu = 'dokter';

function hitungDokter(mysqli $conn, string $where = ''): int
{
    $query = "SELECT COUNT(*) AS total FROM dokter";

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

$pesan = $_GET['pesan'] ?? '';
$daftarPesan = [
    'ditambah'     => ['Berhasil!', 'Data dokter berhasil ditambahkan.', 'success'],
    'diubah'       => ['Berhasil!', 'Data dokter berhasil diperbarui.', 'success'],
    'dihapus'      => ['Terhapus!', 'Data dokter berhasil dihapus.', 'success'],
    'dipakai'      => ['Tidak Bisa Dihapus', 'Dokter tidak dapat dihapus karena masih memiliki jadwal atau janji temu.', 'warning'],
    'csrf_invalid' => ['Akses Ditolak', 'Token keamanan tidak valid. Silakan coba lagi.', 'error'],
    'gagal'        => ['Gagal Memproses', 'Terjadi kesalahan saat memproses data dokter.', 'error'],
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

$keyword = trim($_GET['keyword'] ?? '');

$where = '';
$params = [];
$types = '';

if ($keyword !== '') {
    $where = "WHERE dokter.nama_dokter LIKE ?
              OR users.email LIKE ?
              OR dokter.no_hp LIKE ?
              OR dokter.jenis_kelamin LIKE ?
              OR spesialisasi.nama_spesialisasi LIKE ?";
    $cari = "%{$keyword}%";
    $params = [$cari, $cari, $cari, $cari, $cari];
    $types = 'sssss';
}

$totalDokter = hitungDokter($conn);
$totalAktif = hitungDokter($conn, "status = 'aktif'");
$totalNonaktif = hitungDokter($conn, "status = 'nonaktif'");

$query = "SELECT
            dokter.id,
            dokter.nama_dokter,
            dokter.jenis_kelamin,
            dokter.foto,
            dokter.no_hp,
            dokter.deskripsi,
            dokter.status,
            users.email AS email_user,
            spesialisasi.nama_spesialisasi
          FROM dokter
          LEFT JOIN users
            ON users.nama = dokter.nama_dokter AND users.role = 'dokter'
          LEFT JOIN spesialisasi
            ON dokter.spesialisasi_id = spesialisasi.id
          $where
          ORDER BY dokter.id DESC";

$stmt = mysqli_prepare($conn, $query);
if (!$stmt) {
    die('Gagal menyiapkan query data dokter: ' . mysqli_error($conn));
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    die('Gagal mengambil data dokter: ' . mysqli_error($conn));
}

$jumlahTampil = mysqli_num_rows($result);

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
                <h2>Data Dokter</h2>
                <p>Kelola informasi dokter dan akun login di Sehat Medika.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Dokter
            </a>
        </div>

        <div class="row g-3 mb-4">

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-person-badge-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalDokter, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Dokter</div>
                </div>
            </div>

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalAktif, 0, ',', '.'); ?></div>
                    <div class="stat-name">Dokter Aktif</div>
                </div>
            </div>

            <div class="col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-person-x-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalNonaktif, 0, ',', '.'); ?></div>
                    <div class="stat-name">Dokter Nonaktif</div>
                </div>
            </div>

        </div>

        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Daftar Dokter</h5>
                    <p>Informasi dokter, email akun, dan bidang spesialisasi di klinik.</p>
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
                        placeholder="Cari nama, email, jenis kelamin, nomor HP, atau spesialisasi..."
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
                            <th>Dokter</th>
                            <th>Email</th>
                            <th>Jenis Kelamin</th>
                            <th>Spesialisasi</th>
                            <th>Nomor HP</th>
                            <th>Status</th>
                            <th width="16%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($jumlahTampil > 0): ?>

                            <?php $no = 1; ?>

                            <?php while ($dokter = mysqli_fetch_assoc($result)): ?>
                                <?php $spesialisasiLabel = $dokter['nama_spesialisasi'] ?: 'Belum ditentukan'; ?>

                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">

                                            <?php if (!empty($dokter['foto'])): ?>

                                                <div class="patient-avatar p-0 overflow-hidden">
                                                    <img
                                                        src="<?= rtrim(BASE_URL, '/'); ?>/storage/uploads/dokter/<?= rawurlencode(basename($dokter['foto'])); ?>"
                                                        alt="Foto <?= htmlspecialchars($dokter['nama_dokter']); ?>"
                                                        style="width: 100%; height: 100%; object-fit: cover;"
                                                    >
                                                </div>

                                            <?php else: ?>

                                                <div class="patient-avatar">
                                                    <i class="bi bi-person-badge-fill"></i>
                                                </div>

                                            <?php endif; ?>

                                            <div>
                                                <strong><?= htmlspecialchars($dokter['nama_dokter']); ?></strong>
                                                <span>ID: <?= (int) $dokter['id']; ?></span>
                                            </div>

                                        </div>
                                    </td>

                                    <td>
                                        <?= !empty($dokter['email_user'])
                                            ? htmlspecialchars($dokter['email_user'])
                                            : '<span class="text-muted">-</span>'; ?>
                                    </td>

                                    <td>
                                        <?php if (($dokter['jenis_kelamin'] ?? '') === 'Laki-laki'): ?>
                                            <span class="gender-badge male">
                                                <i class="bi bi-gender-male"></i>
                                                Laki-laki
                                            </span>
                                        <?php elseif (($dokter['jenis_kelamin'] ?? '') === 'Perempuan'): ?>
                                            <span class="gender-badge female">
                                                <i class="bi bi-gender-female"></i>
                                                Perempuan
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if (!empty($dokter['nama_spesialisasi'])): ?>
                                            <span class="gender-badge male">
                                                <i class="bi bi-heart-pulse-fill"></i>
                                                <?= htmlspecialchars($dokter['nama_spesialisasi']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">Belum ditentukan</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= !empty($dokter['no_hp'])
                                            ? htmlspecialchars($dokter['no_hp'])
                                            : '<span class="text-muted">-</span>'; ?>
                                    </td>

                                    <td>
                                        <?php if (($dokter['status'] ?? '') === 'aktif'): ?>
                                            <span class="status-badge success">
                                                <i class="bi bi-check-circle-fill"></i>
                                                Aktif
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge danger">
                                                <i class="bi bi-x-circle-fill"></i>
                                                Nonaktif
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="action-buttons">

                                            <a
                                                href="show.php?id=<?= (int) $dokter['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $dokter['id']; ?>"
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
                                                data-bs-target="#modalHapusDokter"
                                                data-id="<?= (int) $dokter['id']; ?>"
                                                data-nama="<?= htmlspecialchars($dokter['nama_dokter'], ENT_QUOTES); ?>"
                                                data-spesialisasi="<?= htmlspecialchars($spesialisasiLabel, ENT_QUOTES); ?>"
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
                                            <i class="bi bi-person-x"></i>
                                        </div>

                                        <h6>Data dokter belum tersedia</h6>
                                        <p>
                                            <?php if ($keyword !== ''): ?>
                                                Tidak ada data dokter yang cocok dengan pencarian kamu.
                                            <?php else: ?>
                                                Silakan tambahkan data dokter baru.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Reset Pencarian
                                            </a>
                                        <?php else: ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Dokter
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
                <span>Menampilkan <?= $jumlahTampil; ?> dari <?= number_format($totalDokter, 0, ',', '.'); ?> data dokter</span>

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
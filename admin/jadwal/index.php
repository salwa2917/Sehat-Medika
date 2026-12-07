<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_jadwal'])) {
    $_SESSION['csrf_jadwal'] = bin2hex(random_bytes(32));
}

// PENGATURAN HALAMAN
$activeMenu = 'jadwal';
$tanggalAcuan = date('Y-m-d');

// KONVERSI QUERY ?pesan=... LAMA KE $_SESSION['swal'] (JIKA ADA)
$pesan = $_GET['pesan'] ?? '';
$daftarPesan = [
    'ditambah'     => ['Berhasil!', 'Jadwal dokter berhasil ditambahkan.', 'success'],
    'diubah'       => ['Berhasil!', 'Jadwal dokter berhasil diperbarui.', 'success'],
    'dihapus'      => ['Terhapus!', 'Jadwal dokter berhasil dihapus.', 'success'],
    'dipakai'      => ['Tidak Bisa Dihapus', 'Jadwal tidak dapat dihapus karena masih digunakan pada data janji temu.', 'error'],
    'csrf_invalid' => ['Akses Ditolak', 'Token keamanan tidak valid. Silakan coba lagi.', 'error'],
    'gagal'        => ['Gagal Memproses', 'Terjadi kesalahan. Silakan coba kembali.', 'error'],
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

// PENCARIAN
$keyword = trim($_GET['cari'] ?? '');

$sql = "
    SELECT
        j.id,
        j.dokter_id,
        j.hari,
        j.jam_mulai,
        j.jam_selesai,
        j.kuota,
        j.status,
        d.nama_dokter,
        s.nama_spesialisasi,
        COALESCE((
            SELECT COUNT(*)
            FROM janji_temu jt
            WHERE jt.jadwal_id = j.id
              AND jt.tanggal_kunjungan = ?
              AND jt.status NOT IN ('ditolak', 'dibatalkan')
        ), 0) AS terpakai_hari_ini
    FROM jadwal_dokter j
    JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
";

if ($keyword !== '') {
    $sql .= "
        WHERE d.nama_dokter LIKE ?
           OR s.nama_spesialisasi LIKE ?
           OR j.hari LIKE ?
    ";
}

$sql .= "
    ORDER BY
        FIELD(j.hari,
            'Senin',
            'Selasa',
            'Rabu',
            'Kamis',
            'Jumat',
            'Sabtu',
            'Minggu'
        ),
        j.jam_mulai ASC
";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die("Query jadwal dokter gagal: " . mysqli_error($conn));
}

if ($keyword !== '') {
    $cari = "%{$keyword}%";
    mysqli_stmt_bind_param($stmt, "ssss", $tanggalAcuan, $cari, $cari, $cari);
} else {
    mysqli_stmt_bind_param($stmt, "s", $tanggalAcuan);
}

mysqli_stmt_execute($stmt);
$resultJadwal = mysqli_stmt_get_result($stmt);
$jumlahTampil = $resultJadwal ? mysqli_num_rows($resultJadwal) : 0;

// STATISTIK
function hitungJadwal(mysqli $conn, string $query): int
{
    $result = mysqli_query($conn, $query);

    if (!$result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);

    return (int) ($data['total'] ?? 0);
}

$totalJadwal = hitungJadwal($conn, "SELECT COUNT(*) AS total FROM jadwal_dokter");
$totalTersedia = hitungJadwal($conn, "SELECT COUNT(*) AS total FROM jadwal_dokter WHERE status = 'tersedia'");
$totalTidakTersedia = hitungJadwal($conn, "SELECT COUNT(*) AS total FROM jadwal_dokter WHERE status = 'tidak_tersedia'");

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

        <!-- JUDUL HALAMAN -->
        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">MANAJEMEN DATA</span>
                <h2>Jadwal Dokter</h2>
                <p>Kelola jadwal praktik dokter dan pantau sisa kuota per tanggal kunjungan.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Jadwal
            </a>
        </div>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-calendar-week"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalJadwal, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Jadwal</div>
                </div>
            </div>

            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalTersedia, 0, ',', '.'); ?></div>
                    <div class="stat-name">Jadwal Tersedia</div>
                </div>
            </div>

            <div class="col-12 col-md-4 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-calendar-x"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalTidakTersedia, 0, ',', '.'); ?></div>
                    <div class="stat-name">Tidak Tersedia</div>
                </div>
            </div>
        </div>

        <!-- TABEL JADWAL -->
        <div class="content-card fade-up">

            <div class="content-card-header">
                <div>
                    <h5>Daftar Jadwal Dokter</h5>
                    <p>Kuota awal jadwal dan sisa kuota untuk tanggal <strong><?= date('d-m-Y', strtotime($tanggalAcuan)); ?></strong>.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <!-- PENCARIAN -->
            <form method="GET" class="search-form">
                <div class="search-box">
                    <i class="bi bi-search"></i>

                    <input
                        type="text"
                        name="cari"
                        placeholder="Cari dokter, spesialisasi, atau hari..."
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
                            <th>Hari</th>
                            <th>Jam Praktik</th>
                            <th>Kuota &amp; Sisa Hari Ini</th>
                            <th>Status</th>
                            <th width="16%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($resultJadwal && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($jadwal = mysqli_fetch_assoc($resultJadwal)): ?>
                                <?php
                                $jamMulai = date('H:i', strtotime($jadwal['jam_mulai']));
                                $jamSelesai = date('H:i', strtotime($jadwal['jam_selesai']));
                                $waktuLabel = $jadwal['hari'] . ' (' . $jamMulai . ' - ' . $jamSelesai . ')';

                                $kuotaAwal = (int) ($jadwal['kuota'] ?? 0);
                                $terpakaiHariIni = (int) ($jadwal['terpakai_hari_ini'] ?? 0);
                                $sisaHariIni = max(0, $kuotaAwal - $terpakaiHariIni);
                                ?>
                                <tr>
                                    <td>
                                        <span class="number-cell"><?= $no++; ?></span>
                                    </td>

                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-badge-fill"></i>
                                            </div>

                                            <div>
                                                <strong><?= htmlspecialchars($jadwal['nama_dokter']); ?></strong>
                                                <span><?= htmlspecialchars($jadwal['nama_spesialisasi'] ?? 'Belum ada spesialisasi'); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="gender-badge male">
                                            <i class="bi bi-calendar-event"></i>
                                            <?= htmlspecialchars($jadwal['hari']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <i class="bi bi-clock me-1 text-muted"></i>
                                        <?= htmlspecialchars($jamMulai); ?> - <?= htmlspecialchars($jamSelesai); ?>
                                    </td>

                                    <td>
                                        <strong class="d-block">
                                            Sisa <?= number_format($sisaHariIni, 0, ',', '.'); ?> / <?= number_format($kuotaAwal, 0, ',', '.'); ?> pasien
                                        </strong>
                                        <small class="text-muted">
                                            Terpakai hari ini: <?= number_format($terpakaiHariIni, 0, ',', '.'); ?>
                                        </small>
                                    </td>

                                    <td>
                                        <?php if ($jadwal['status'] === 'tersedia'): ?>
                                            <span class="status-badge success">
                                                <i class="bi bi-check-circle-fill"></i>
                                                Tersedia
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge danger">
                                                <i class="bi bi-x-circle-fill"></i>
                                                Tidak Tersedia
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $jadwal['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $jadwal['id']; ?>"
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
                                                data-bs-target="#modalHapusJadwal"
                                                data-id="<?= (int) $jadwal['id']; ?>"
                                                data-dokter="<?= htmlspecialchars($jadwal['nama_dokter'], ENT_QUOTES); ?>"
                                                data-waktu="<?= htmlspecialchars($waktuLabel, ENT_QUOTES); ?>"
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
                                            <i class="bi bi-calendar-x"></i>
                                        </div>

                                        <h6>Data jadwal dokter belum tersedia</h6>
                                        <p>
                                            <?php if ($keyword !== ''): ?>
                                                Tidak ada jadwal dokter yang cocok dengan pencarian kamu.
                                            <?php else: ?>
                                                Belum ada data jadwal dokter yang terdaftar.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Reset Pencarian
                                            </a>
                                        <?php else: ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Jadwal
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
                <span>Menampilkan <?= $jumlahTampil; ?> data jadwal dokter</span>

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
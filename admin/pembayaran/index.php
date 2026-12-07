<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pembayaran'])) {
    $_SESSION['csrf_pembayaran'] = bin2hex(random_bytes(32));
}

$activeMenu = 'pembayaran';

// KONVERSI QUERY ?pesan=... LAMA KE $_SESSION['swal'] (JIKA ADA)
$pesan = $_GET['pesan'] ?? '';
$daftarPesan = [
    'ditambah'     => ['Berhasil!', 'Data pembayaran berhasil ditambahkan.', 'success'],
    'diubah'       => ['Berhasil!', 'Data pembayaran berhasil diperbarui.', 'success'],
    'dihapus'      => ['Terhapus!', 'Data pembayaran berhasil dihapus.', 'success'],
    'sudah_ada'    => ['Sudah Ada', 'Pembayaran untuk janji temu tersebut sudah tersedia.', 'warning'],
    'csrf_invalid' => ['Akses Ditolak', 'Token keamanan tidak valid. Silakan coba lagi.', 'error'],
    'gagal'        => ['Gagal Memproses', 'Terjadi kesalahan saat memproses data pembayaran.', 'error'],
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

// ANTREAN PASIEN SIAP BAYAR (SUDAH DIPROSES APOTEKER -> menunggu_pembayaran)
$sqlSiapBayar = "
    SELECT
        jt.id AS janji_temu_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.status AS status_janji,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        (
            SELECT GROUP_CONCAT(CONCAT(dr.nama_obat, ' (', dr.jumlah, ')') ORDER BY dr.id ASC SEPARATOR ', ')
            FROM resep_obat ro
            INNER JOIN detail_resep dr ON dr.resep_id = ro.id
            WHERE ro.janji_temu_id = jt.id
        ) AS daftar_obat
    FROM janji_temu jt
    INNER JOIN pasien p ON jt.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON jt.dokter_id = d.id
    WHERE LOWER(TRIM(COALESCE(jt.status, ''))) = 'menunggu_pembayaran'
      AND NOT EXISTS (
          SELECT 1
          FROM pembayaran pb
          WHERE pb.janji_temu_id = jt.id
      )
    ORDER BY jt.tanggal_kunjungan ASC, jt.jam_kunjungan ASC, jt.id ASC
";
$resultSiapBayar = mysqli_query($conn, $sqlSiapBayar);
$jumlahSiapBayar = $resultSiapBayar ? mysqli_num_rows($resultSiapBayar) : 0;

$keyword = trim($_GET['keyword'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$allowedStatus = ['belum_bayar', 'menunggu', 'lunas'];

$query = "
    SELECT
        pb.id,
        pb.janji_temu_id,
        pb.jumlah,
        pb.metode_pembayaran,
        pb.status,
        pb.tanggal_pembayaran,
        pb.biaya_pemeriksaan,
        pb.biaya_obat,
        pb.admin_id,
        jt.tanggal_kunjungan,
        jt.jam_kunjungan,
        jt.status AS status_janji,
        u.nama AS nama_pasien,
        u.email AS email_pasien,
        d.nama_dokter,
        ua.nama AS nama_admin
    FROM pembayaran pb
    INNER JOIN janji_temu jt ON pb.janji_temu_id = jt.id
    INNER JOIN pasien p ON jt.pasien_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    INNER JOIN dokter d ON jt.dokter_id = d.id
    LEFT JOIN users ua ON pb.admin_id = ua.id
    WHERE 1=1
";

$params = [];
$types = '';

if ($keyword !== '') {
    $query .= " AND (u.nama LIKE ? OR d.nama_dokter LIKE ?)";
    $cari = '%' . $keyword . '%';
    $params[] = $cari;
    $params[] = $cari;
    $types .= 'ss';
}

if ($statusFilter !== '' && in_array($statusFilter, $allowedStatus, true)) {
    $query .= " AND pb.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$query .= " ORDER BY pb.id DESC";

$stmt = mysqli_prepare($conn, $query);
$result = false;

if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
}

$jumlahTampil = $result ? mysqli_num_rows($result) : 0;

// STATISTIK PEMBAYARAN
function hitungPembayaran(mysqli $conn, string $where = ''): int
{
    $sql = "SELECT COUNT(*) AS total FROM pembayaran";
    if ($where !== '') {
        $sql .= " WHERE " . $where;
    }
    $res = mysqli_query($conn, $sql);
    if (!$res) {
        return 0;
    }
    $row = mysqli_fetch_assoc($res);
    return (int) ($row['total'] ?? 0);
}

$totalPembayaran = hitungPembayaran($conn);
$totalLunas = hitungPembayaran($conn, "status = 'lunas'");
$totalBelumBayar = hitungPembayaran($conn, "status = 'belum_bayar'");

$totalPendapatan = 0.0;
$resPendapatan = mysqli_query(
    $conn,
    "SELECT COALESCE(SUM(jumlah), 0) AS total FROM pembayaran WHERE status = 'lunas'"
);
if ($resPendapatan) {
    $rowPendapatan = mysqli_fetch_assoc($resPendapatan);
    $totalPendapatan = (float) ($rowPendapatan['total'] ?? 0);
}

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

$labelMetode = [
    'transfer' => 'Transfer',
    'debit'    => 'Debit',
    'tunai'    => 'Tunai',
];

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
                <h2>Data Pembayaran</h2>
                <p>Kelola transaksi pembayaran pasien Sehat Medika.</p>
            </div>

            <a href="create.php" class="btn-primary-custom">
                <i class="bi bi-plus-lg"></i>
                Tambah Pembayaran
            </a>
        </div>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-receipt"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalPembayaran, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Pembayaran</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalLunas, 0, ',', '.'); ?></div>
                    <div class="stat-name">Pembayaran Lunas</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon orange">
                            <i class="bi bi-clock-history"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?= number_format($totalBelumBayar, 0, ',', '.'); ?></div>
                    <div class="stat-name">Belum Dibayar</div>
                </div>
            </div>

            <div class="col-6 col-xl-3 fade-up">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-wallet2"></i>
                        </div>
                    </div>
                    <div class="stat-number">Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?></div>
                    <div class="stat-name">Total Pendapatan</div>
                </div>
            </div>
        </div>

        <!-- ANTREAN PASIEN SIAP BAYAR DARI APOTEKER -->
        <div class="content-card mb-4 fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Antrean Siap Bayar</h5>
                    <p>Pasien yang resep obatnya sudah selesai diproses apoteker dan siap diinput pembayarannya oleh admin.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahSiapBayar, 0, ',', '.'); ?> Pasien
                </span>
            </div>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Jadwal Kunjungan</th>
                            <th>Daftar Obat</th>
                            <th>Status</th>
                            <th width="160" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($resultSiapBayar && $jumlahSiapBayar > 0): ?>
                            <?php $noSb = 1; ?>
                            <?php while ($sb = mysqli_fetch_assoc($resultSiapBayar)): ?>
                                <?php
                                $tglSb = !empty($sb['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime($sb['tanggal_kunjungan']))
                                    : '-';
                                $jamSb = !empty($sb['jam_kunjungan'])
                                    ? substr((string) $sb['jam_kunjungan'], 0, 5)
                                    : '-';
                                ?>
                                <tr>
                                    <td><span class="number-cell"><?= $noSb++; ?></span></td>
                                    <td>
                                        <div class="patient-name">
                                            <div class="patient-avatar">
                                                <i class="bi bi-person-fill"></i>
                                            </div>
                                            <div>
                                                <strong><?= htmlspecialchars($sb['nama_pasien']); ?></strong>
                                                <span>Janji #<?= (int) $sb['janji_temu_id']; ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($sb['nama_dokter']); ?></td>
                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglSb); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamSb); ?> WIB</small>
                                    </td>
                                    <td><span class="small"><?= htmlspecialchars($sb['daftar_obat'] ?: '-'); ?></span></td>
                                    <td>
                                        <span class="status-badge warning">Menunggu Pembayaran</span>
                                    </td>
                                    <td class="text-center">
                                        <a
                                            href="create.php?janji_id=<?= (int) $sb['janji_temu_id']; ?>"
                                            class="btn-primary-custom py-2 px-3"
                                        >
                                            <i class="bi bi-cash-coin"></i>
                                            Bayar
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <i class="bi bi-cash-stack"></i>
                                        </div>
                                        <h6>Belum ada pasien menunggu pembayaran</h6>
                                        <p>Pasien yang baru selesai diproses apoteker akan muncul di sini.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- DAFTAR PEMBAYARAN + FILTER & PENCARIAN DALAM SATU KARTU -->
        <div class="content-card fade-up">
            <div class="content-card-header">
                <div>
                    <h5>Daftar Pembayaran</h5>
                    <p>Data transaksi pembayaran pasien.</p>
                </div>

                <span class="data-count">
                    <?= number_format($jumlahTampil, 0, ',', '.'); ?> Data
                </span>
            </div>

            <form method="GET" class="mb-3">
                <div class="row g-2 align-items-center">
                    <div class="col-lg-7">
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                name="keyword"
                                placeholder="Cari nama pasien atau dokter..."
                                value="<?= htmlspecialchars($keyword); ?>"
                            >
                        </div>
                    </div>

                    <div class="col-lg-3">
                        <select name="status" class="form-select">
                            <option value="">Semua Status</option>
                            <option value="belum_bayar" <?= $statusFilter === 'belum_bayar' ? 'selected' : ''; ?>>Belum Bayar</option>
                            <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                            <option value="lunas" <?= $statusFilter === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
                        </select>
                    </div>

                    <div class="col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn-search w-100 justify-content-center">
                            <i class="bi bi-search"></i>
                            Cari
                        </button>

                        <a href="index.php" class="btn-outline-custom py-2 px-3" title="Reset Filter">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    </div>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table patient-table align-middle">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Kunjungan</th>
                            <th>Rincian &amp; Total</th>
                            <th>Metode &amp; Bayar</th>
                            <th>Status</th>
                            <th width="15%" class="text-center">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($result && $jumlahTampil > 0): ?>
                            <?php $no = 1; ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $statusBayar = $row['status'] ?? 'belum_bayar';
                                $badgeClass = 'status-badge ';
                                if ($statusBayar === 'lunas') {
                                    $badgeClass .= 'success';
                                } elseif ($statusBayar === 'menunggu') {
                                    $badgeClass .= 'warning';
                                } else {
                                    $badgeClass .= 'danger';
                                }

                                $tglKunjungan = !empty($row['tanggal_kunjungan'])
                                    ? date('d-m-Y', strtotime($row['tanggal_kunjungan']))
                                    : '-';

                                $jamKunjungan = !empty($row['jam_kunjungan'])
                                    ? substr((string) $row['jam_kunjungan'], 0, 5)
                                    : '-';

                                $biayaPeriksa = (float) ($row['biaya_pemeriksaan'] ?? 0);
                                $biayaObat = (float) ($row['biaya_obat'] ?? 0);
                                $jumlahTotal = (float) ($row['jumlah'] ?? ($biayaPeriksa + $biayaObat));
                                $jumlahFormatted = 'Rp ' . number_format($jumlahTotal, 0, ',', '.');

                                $tglBayarFormatted = !empty($row['tanggal_pembayaran'])
                                    ? date('d-m-Y', strtotime($row['tanggal_pembayaran']))
                                    : '-';

                                $kodeMetRow = strtolower(trim((string) ($row['metode_pembayaran'] ?? '')));
                                $teksMetode = $labelMetode[$kodeMetRow] ?? (($row['metode_pembayaran'] ?? '') !== '' ? ucfirst((string) $row['metode_pembayaran']) : '-');

                                $infoHapus = ($row['nama_pasien'] ?? '-') . ' - ' . ($row['nama_dokter'] ?? '-');
                                ?>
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
                                                <strong><?= htmlspecialchars($row['nama_pasien']); ?></strong>
                                                <span><?= htmlspecialchars($row['email_pasien'] ?? ('Janji #' . (int) $row['janji_temu_id'])); ?></span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($row['nama_dokter']); ?></strong>
                                        <?php if (!empty($row['nama_admin'])): ?>
                                            <small class="text-muted">Admin: <?= htmlspecialchars($row['nama_admin']); ?></small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($tglKunjungan); ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($jamKunjungan); ?> WIB</small>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($jumlahFormatted); ?></strong>
                                        <small class="text-muted d-block">
                                            Periksa: Rp <?= number_format($biayaPeriksa, 0, ',', '.'); ?>
                                        </small>
                                        <small class="text-muted d-block">
                                            Obat: Rp <?= number_format($biayaObat, 0, ',', '.'); ?>
                                        </small>
                                    </td>

                                    <td>
                                        <strong class="d-block"><?= htmlspecialchars($teksMetode); ?></strong>
                                        <small class="text-muted">Bayar: <?= htmlspecialchars($tglBayarFormatted); ?></small>
                                    </td>

                                    <td>
                                        <span class="<?= htmlspecialchars($badgeClass); ?>">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $statusBayar))); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="action-buttons">
                                            <a
                                                href="show.php?id=<?= (int) $row['id']; ?>"
                                                class="action-btn detail-btn"
                                                title="Detail"
                                            >
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            <a
                                                href="edit.php?id=<?= (int) $row['id']; ?>"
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
                                                data-bs-target="#modalHapusPembayaran"
                                                data-id="<?= (int) $row['id']; ?>"
                                                data-info="<?= htmlspecialchars($infoHapus, ENT_QUOTES); ?>"
                                                data-jumlah="<?= htmlspecialchars($jumlahFormatted, ENT_QUOTES); ?>"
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
                                            <i class="bi bi-receipt-cutoff"></i>
                                        </div>

                                        <h6>Belum ada data pembayaran</h6>
                                        <p>
                                            <?php if ($keyword !== '' || $statusFilter !== ''): ?>
                                                Tidak ada pembayaran yang cocok dengan filter yang dipilih.
                                            <?php else: ?>
                                                Silakan tambahkan pembayaran untuk janji temu yang telah selesai.
                                            <?php endif; ?>
                                        </p>

                                        <?php if ($keyword !== '' || $statusFilter !== ''): ?>
                                            <a href="index.php" class="btn-outline-custom">
                                                Reset Filter
                                            </a>
                                        <?php else: ?>
                                            <a href="create.php" class="btn-primary-custom">
                                                <i class="bi bi-plus-lg"></i>
                                                Tambah Pembayaran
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
                <span>Menampilkan <?= $jumlahTampil; ?> dari <?= number_format($totalPembayaran, 0, ',', '.'); ?> data pembayaran</span>
                <span>Sehat Medika &copy; <?= date('Y'); ?></span>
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
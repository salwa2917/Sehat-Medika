<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memproses',
        'text'  => 'ID dokter tidak valid.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT dokter.*, users.email AS email_user, spesialisasi.nama_spesialisasi
     FROM dokter
     LEFT JOIN users ON users.nama = dokter.nama_dokter AND users.role = 'dokter'
     LEFT JOIN spesialisasi ON dokter.spesialisasi_id = spesialisasi.id
     WHERE dokter.id = ?
     LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$dokter = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$dokter) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memproses',
        'text'  => 'Data dokter tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$activeMenu = 'dokter';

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
                <a href="index.php" class="btn-outline-custom d-inline-flex mb-2">
                    <i class="bi bi-arrow-left"></i>
                    Kembali
                </a>

                <span class="heading-label d-block">INFORMASI DOKTER</span>
                <h2><?= htmlspecialchars($dokter['nama_dokter']); ?></h2>
                <p>Detail informasi dokter yang bertugas di Sehat Medika.</p>
            </div>
        </div>

        <div class="detail-card fade-up">

            <div class="detail-header">
                <?php if (!empty($dokter['foto'])): ?>
                    <div class="detail-avatar p-0 overflow-hidden">
                        <img
                            src="<?= rtrim(BASE_URL, '/'); ?>/storage/uploads/dokter/<?= rawurlencode(basename($dokter['foto'])); ?>"
                            alt="Foto <?= htmlspecialchars($dokter['nama_dokter']); ?>"
                            style="width:100%;height:100%;object-fit:cover;"
                        >
                    </div>
                <?php else: ?>
                    <div class="detail-avatar">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                <?php endif; ?>

                <div>
                    <h5><?= htmlspecialchars($dokter['nama_dokter']); ?></h5>
                    <p>
                        ID: <?= (int) $dokter['id']; ?>
                        &bull; <?= htmlspecialchars($dokter['email_user'] ?? '-'); ?>
                        &bull; <?= htmlspecialchars($dokter['nama_spesialisasi'] ?? 'Belum ditentukan'); ?>
                    </p>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Nama Dokter</label>
                    <strong><?= htmlspecialchars($dokter['nama_dokter']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Email Akun</label>
                    <strong><?= !empty($dokter['email_user']) ? htmlspecialchars($dokter['email_user']) : '-'; ?></strong>
                </div>

                <div class="detail-item">
                    <label>Jenis Kelamin</label>
                    <strong><?= htmlspecialchars($dokter['jenis_kelamin'] ?? '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Spesialisasi</label>
                    <strong><?= htmlspecialchars($dokter['nama_spesialisasi'] ?? 'Belum ditentukan'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Nomor HP</label>
                    <strong><?= !empty($dokter['no_hp']) ? htmlspecialchars($dokter['no_hp']) : '-'; ?></strong>
                </div>

                <div class="detail-item">
                    <label>Status</label>
                    <div>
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
                    </div>
                </div>

                <div class="detail-item full-width">
                    <label>Deskripsi</label>
                    <strong>
                        <?= !empty($dokter['deskripsi'])
                            ? nl2br(htmlspecialchars($dokter['deskripsi']))
                            : 'Belum ada deskripsi'; ?>
                    </strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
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
    "SELECT
        dokter.*,
        users.email AS email_user,
        spesialisasi.nama_spesialisasi
     FROM dokter
     LEFT JOIN users
        ON users.role = 'dokter'
       AND (users.dokter_id = dokter.id OR (users.dokter_id IS NULL AND users.nama = dokter.nama_dokter))
     LEFT JOIN spesialisasi
        ON dokter.spesialisasi_id = spesialisasi.id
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
$isAktif = (($dokter['status'] ?? '') === 'aktif');
$fotoUrl = !empty($dokter['foto'])
    ? $baseUrl . '/storage/uploads/dokter/' . rawurlencode(basename((string) $dokter['foto']))
    : '';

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
                <h2>Detail Dokter</h2>
                <p>Rincian profil dan info dokter di Sehat Medika.</p>
            </div>
        </div>

        <div class="detail-card fade-up">

            <div class="detail-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <?php if ($fotoUrl !== ''): ?>
                        <div class="detail-avatar p-0 overflow-hidden" style="width:74px;height:74px;border-radius:20px;flex-shrink:0;">
                            <img
                                src="<?= htmlspecialchars($fotoUrl); ?>"
                                alt="Foto <?= htmlspecialchars($dokter['nama_dokter']); ?>"
                                style="width:100%;height:100%;object-fit:cover;"
                            >
                        </div>
                    <?php else: ?>
                        <div class="detail-avatar" style="width:74px;height:74px;border-radius:20px;flex-shrink:0;">
                            <i class="bi bi-person-badge-fill"></i>
                        </div>
                    <?php endif; ?>

                    <div>
                        <h5 class="mb-1"><?= htmlspecialchars($dokter['nama_dokter']); ?></h5>
                        <p class="mb-0">ID Dokter: #<?= (int) $dokter['id']; ?></p>
                    </div>
                </div>

                <div>
                    <?php if ($isAktif): ?>
                        <span class="status-badge success">
                            <i class="bi bi-check-circle-fill"></i>
                            Aktif Bertugas
                        </span>
                    <?php else: ?>
                        <span class="status-badge danger">
                            <i class="bi bi-x-circle-fill"></i>
                            Nonaktif
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Spesialisasi</label>
                    <strong><?= htmlspecialchars($dokter['nama_spesialisasi'] ?: 'Belum ditentukan'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Jenis Kelamin</label>
                    <strong><?= htmlspecialchars($dokter['jenis_kelamin'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Email Akun</label>
                    <strong><?= htmlspecialchars($dokter['email_user'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Nomor HP</label>
                    <strong><?= htmlspecialchars($dokter['no_hp'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item full-width">
                    <label>Deskripsi / Catatan Profil</label>
                    <strong style="font-weight:500;line-height:1.7;">
                        <?= !empty($dokter['deskripsi'])
                            ? nl2br(htmlspecialchars($dokter['deskripsi']))
                            : 'Belum ada deskripsi profil.'; ?>
                    </strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
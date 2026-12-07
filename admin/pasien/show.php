<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT p.*, u.nama, u.email
     FROM pasien p
     JOIN users u ON p.user_id = u.id
     WHERE p.id = ?"
);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$pasien) {
    header("Location: index.php");
    exit;
}

$activeMenu = 'pasien';
?>

<?php require_once __DIR__ . '/../../layouts/header.php'; ?>
<?php require_once __DIR__ . '/../../layouts/sidebar.php'; ?>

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

                <span class="heading-label d-block">INFORMASI PASIEN</span>
                <h2><?= htmlspecialchars($pasien['nama']); ?></h2>
                <p>Detail informasi akun dan data pribadi pasien.</p>
            </div>

        </div>

        <div class="detail-card fade-up">

            <div class="detail-header">
                <div class="detail-avatar">
                    <i class="bi bi-person-vcard-fill"></i>
                </div>

                <div>
                    <h5><?= htmlspecialchars($pasien['nama']); ?></h5>
                    <p>Profil pasien Sehat Medika.</p>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>Nama Lengkap</label>
                    <strong><?= htmlspecialchars($pasien['nama']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Email</label>
                    <strong><?= htmlspecialchars($pasien['email']); ?></strong>
                </div>

                <div class="detail-item">
                    <label>NIK</label>
                    <strong><?= htmlspecialchars($pasien['nik'] ?? '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Nomor HP</label>
                    <strong><?= htmlspecialchars($pasien['no_hp'] ?? '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Jenis Kelamin</label>
                    <strong><?= htmlspecialchars($pasien['jenis_kelamin'] ?? '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal Lahir</label>
                    <strong>
                        <?= !empty($pasien['tanggal_lahir'])
                            ? date('d F Y', strtotime($pasien['tanggal_lahir']))
                            : '-'; ?>
                    </strong>
                </div>

                <div class="detail-item full-width">
                    <label>Alamat Lengkap</label>
                    <strong><?= nl2br(htmlspecialchars($pasien['alamat'] ?? '-')); ?></strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>

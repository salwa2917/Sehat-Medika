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

$stmt = mysqli_prepare($conn, "SELECT * FROM spesialisasi WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$spesialisasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$spesialisasi) {
    header("Location: index.php");
    exit;
}


$activeMenu = 'spesialisasi';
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

                <span class="heading-label d-block">INFORMASI SPESIALISASI</span>
                <h2><?= htmlspecialchars($spesialisasi['nama_spesialisasi']); ?></h2>
                <p>Detail informasi bidang spesialisasi dokter di Sehat Medika.</p>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="edit.php?id=<?= (int) $spesialisasi['id']; ?>" class="btn-primary-custom">
                    <i class="bi bi-pencil-square"></i>
                    Edit Spesialisasi
                </a>
            </div>
        </div>

        <div class="detail-card fade-up">

            <div class="detail-header">
                <div class="detail-avatar">
                    <i class="bi bi-heart-pulse-fill"></i>
                </div>

                <div>
                    <h5><?= htmlspecialchars($spesialisasi['nama_spesialisasi']); ?></h5>
                    <p>Data spesialisasi yang tersimpan di database Sehat Medika.</p>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item full-width">
                    <label>Nama Spesialisasi</label>
                    <strong><?= htmlspecialchars($spesialisasi['nama_spesialisasi']); ?></strong>
                </div>

                <div class="detail-item full-width">
                    <label>Deskripsi</label>
                    <strong>
                        <?= !empty($spesialisasi['deskripsi'])
                            ? nl2br(htmlspecialchars($spesialisasi['deskripsi']))
                            : 'Belum ada deskripsi'; ?>
                    </strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
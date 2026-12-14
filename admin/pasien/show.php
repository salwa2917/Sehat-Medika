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
        'text'  => 'ID pasien tidak valid.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT p.*, u.nama, u.email
     FROM pasien p
     JOIN users u ON p.user_id = u.id
     WHERE p.id = ?
     LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$pasien) {
    $_SESSION['swal'] = [
        'title' => 'Gagal Memproses',
        'text'  => 'Data pasien tidak ditemukan.',
        'icon'  => 'error',
    ];
    header("Location: index.php");
    exit;
}

$fotoRawShow = trim((string) ($pasien['foto'] ?? ''));
$fotoShowUrl = '';
if ($fotoRawShow !== '') {
    if (preg_match('#^https?://#i', $fotoRawShow)) {
        $fotoShowUrl = $fotoRawShow;
    } else {
        $cleanFotoShow = ltrim($fotoRawShow, '/');
        if (strpos($cleanFotoShow, 'storage/uploads/pasien/') === 0) {
            $fotoShowUrl = $baseUrl . '/' . $cleanFotoShow;
        } else {
            $fotoShowUrl = $baseUrl . '/storage/uploads/pasien/' . rawurlencode(basename($cleanFotoShow));
        }
    }
}

$activeMenu = 'pasien';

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

                <span class="heading-label d-block">INFORMASI PASIEN</span>
                <h2>Detail Pasien</h2>
                <p>Rincian akun dan data pribadi pasien di Klinik Sehat Medika.</p>
            </div>
        </div>

        <div class="detail-card fade-up">

            <div class="detail-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="detail-avatar p-0 overflow-hidden d-flex align-items-center justify-content-center" style="width:74px;height:74px;border-radius:20px;flex-shrink:0;">
                        <?php if ($fotoShowUrl !== ''): ?>
                            <img
                                src="<?= htmlspecialchars($fotoShowUrl); ?>"
                                alt="Foto <?= htmlspecialchars($pasien['nama']); ?>"
                                style="width:100%;height:100%;object-fit:cover;"
                                onerror="this.classList.add('d-none'); this.nextElementSibling.classList.remove('d-none');"
                            >
                            <i class="bi bi-person-vcard-fill d-none"></i>
                        <?php else: ?>
                            <i class="bi bi-person-vcard-fill"></i>
                        <?php endif; ?>
                    </div>

                    <div>
                        <h5 class="mb-1"><?= htmlspecialchars($pasien['nama']); ?></h5>
                        <p class="mb-0">ID Pasien: #<?= (int) $pasien['id']; ?></p>
                    </div>
                </div>

                <div>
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
                    <?php endif; ?>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <label>NIK</label>
                    <strong><?= htmlspecialchars($pasien['nik'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Tanggal Lahir</label>
                    <strong>
                        <?= !empty($pasien['tanggal_lahir'])
                            ? date('d F Y', strtotime($pasien['tanggal_lahir']))
                            : '-'; ?>
                    </strong>
                </div>

                <div class="detail-item">
                    <label>Email Akun</label>
                    <strong><?= htmlspecialchars($pasien['email'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item">
                    <label>Nomor HP</label>
                    <strong><?= htmlspecialchars($pasien['no_hp'] ?: '-'); ?></strong>
                </div>

                <div class="detail-item full-width">
                    <label>Alamat Lengkap</label>
                    <strong style="font-weight:500;line-height:1.7;">
                        <?= !empty($pasien['alamat'])
                            ? nl2br(htmlspecialchars($pasien['alamat']))
                            : 'Belum ada alamat lengkap.'; ?>
                    </strong>
                </div>
            </div>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


$activeMenu = 'spesialisasi';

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

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_spesialisasi = trim($_POST['nama_spesialisasi'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');

    if ($nama_spesialisasi === '') {
        $error = 'Nama spesialisasi wajib diisi.';
    } elseif (mb_strlen($nama_spesialisasi) > 100) {
        $error = 'Nama spesialisasi maksimal 100 karakter.';
    }

    if ($error === '') {
        $cek = mysqli_prepare(
            $conn,
            "SELECT id FROM spesialisasi WHERE nama_spesialisasi = ? AND id != ?"
        );
        mysqli_stmt_bind_param($cek, "si", $nama_spesialisasi, $id);
        mysqli_stmt_execute($cek);
        if (mysqli_stmt_get_result($cek)->num_rows > 0) {
            $error = 'Nama spesialisasi sudah digunakan data lain.';
        }
        mysqli_stmt_close($cek);
    }

    if ($error === '') {
        $update = mysqli_prepare(
            $conn,
            "UPDATE spesialisasi SET nama_spesialisasi = ?, deskripsi = ? WHERE id = ?"
        );
        $deskripsiSimpan = $deskripsi !== '' ? $deskripsi : null;
        mysqli_stmt_bind_param($update, "ssi", $nama_spesialisasi, $deskripsiSimpan, $id);

        if (mysqli_stmt_execute($update)) {
            mysqli_stmt_close($update);
            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data spesialisasi berhasil diubah.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        }

        mysqli_stmt_close($update);
        $error = 'Data spesialisasi gagal diperbarui.';
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Memperbarui',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
    }

    $spesialisasi['nama_spesialisasi'] = $nama_spesialisasi;
    $spesialisasi['deskripsi'] = $deskripsi;
}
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

                <span class="heading-label d-block">MANAJEMEN DATA</span>
                <h2>Edit Spesialisasi</h2>
                <p>Perbarui informasi bidang spesialisasi dokter.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-heart-pulse"></i>
                        <h6>Informasi Spesialisasi</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Spesialisasi</label>
                            <input
                                type="text"
                                name="nama_spesialisasi"
                                class="form-control"
                                maxlength="100"
                                value="<?= htmlspecialchars($spesialisasi['nama_spesialisasi']); ?>"
                                required
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Deskripsi (Opsional)</label>
                            <textarea
                                name="deskripsi"
                                class="form-control"
                                rows="4"
                            ><?= htmlspecialchars($spesialisasi['deskripsi'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Perubahan
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>


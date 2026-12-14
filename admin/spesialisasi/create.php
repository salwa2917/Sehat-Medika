<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


$activeMenu = 'spesialisasi';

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
            "SELECT id FROM spesialisasi WHERE nama_spesialisasi = ?"
        );
        mysqli_stmt_bind_param($cek, "s", $nama_spesialisasi);
        mysqli_stmt_execute($cek);
        if (mysqli_stmt_get_result($cek)->num_rows > 0) {
            $error = 'Nama spesialisasi sudah terdaftar.';
        }
        mysqli_stmt_close($cek);
    }

    if ($error === '') {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO spesialisasi (nama_spesialisasi, deskripsi) VALUES (?, ?)"
        );
        $deskripsiSimpan = $deskripsi !== '' ? $deskripsi : null;
        mysqli_stmt_bind_param($stmt, "ss", $nama_spesialisasi, $deskripsiSimpan);

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data spesialisasi berhasil ditambahkan.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        }

        mysqli_stmt_close($stmt);
        $error = 'Data spesialisasi gagal disimpan. Silakan coba lagi.';
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Menyimpan',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
    }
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
                <h2>Tambah Spesialisasi</h2>
                <p>Lengkapi informasi bidang spesialisasi dokter baru.</p>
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
                            <label class="form-label">Nama Spesialisasi <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="nama_spesialisasi"
                                class="form-control"
                                maxlength="100"
                                value="<?= htmlspecialchars($_POST['nama_spesialisasi'] ?? ''); ?>"
                                placeholder="Contoh: Spesialis Anak, Penyakit Dalam, Gigi"
                                required
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Deskripsi (Opsional)</label>
                            <textarea
                                name="deskripsi"
                                class="form-control"
                                rows="4"
                                placeholder="Tuliskan keterangan singkat mengenai bidang spesialisasi ini..."
                            ><?= htmlspecialchars($_POST['deskripsi'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Spesialisasi
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>


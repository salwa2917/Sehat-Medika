<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'pasien';
$uploadDir = __DIR__ . '/../../storage/uploads/pasien/';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $jenis_kelamin = $_POST['jenis_kelamin'] ?? '';
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $alamat = trim($_POST['alamat'] ?? '');
    $password = $_POST['password'] ?? '';

    if (
        $nama === '' || $email === '' || $nik === '' ||
        $no_hp === '' || $jenis_kelamin === '' ||
        $tanggal_lahir === '' || $alamat === '' || $password === ''
    ) {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (!preg_match('/^[0-9]{16}$/', $nik)) {
        $error = 'NIK harus terdiri dari 16 digit angka.';
    } elseif (!preg_match('/^[0-9+\-\s]{8,20}$/', $no_hp)) {
        $error = 'Nomor HP tidak valid.';
    } elseif (!in_array($jenis_kelamin, ['Laki-laki', 'Perempuan'], true)) {
        $error = 'Jenis kelamin tidak valid.';
    } elseif (strlen($password) < 8) {
        $error = 'Password wajib diisi minimal 8 karakter.';
    } else {
        $tanggal = DateTime::createFromFormat('Y-m-d', $tanggal_lahir);
        $tanggalValid = $tanggal && $tanggal->format('Y-m-d') === $tanggal_lahir;

        if (!$tanggalValid || $tanggal_lahir > date('Y-m-d')) {
            $error = 'Tanggal lahir tidak valid.';
        }
    }

    if ($error === '') {
        $cek = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($cek, "s", $email);
        mysqli_stmt_execute($cek);
        if (mysqli_stmt_get_result($cek)->num_rows > 0) {
            $error = 'Email sudah terdaftar pada akun lain.';
        }
        mysqli_stmt_close($cek);
    }

    if ($error === '') {
        $cekNik = mysqli_prepare($conn, "SELECT id FROM pasien WHERE nik = ?");
        mysqli_stmt_bind_param($cekNik, "s", $nik);
        mysqli_stmt_execute($cekNik);
        if (mysqli_stmt_get_result($cekNik)->num_rows > 0) {
            $error = 'NIK sudah terdaftar.';
        }
        mysqli_stmt_close($cekNik);
    }

    $fotoFileBaru = null;
    if (
        $error === ''
        && !empty($_FILES['foto']['name'])
        && (int) ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ) {
        if ((int) $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Gagal mengunggah foto pasien.';
        } elseif ((int) $_FILES['foto']['size'] > 2 * 1024 * 1024) {
            $error = 'Ukuran foto maksimal 2 MB.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = $finfo ? finfo_file($finfo, $_FILES['foto']['tmp_name']) : '';
            if ($finfo) {
                finfo_close($finfo);
            }

            $allowedMime = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($allowedMime[$mimeType])) {
                $error = 'Format foto harus JPG, PNG, atau WEBP.';
            } else {
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $namaAman = 'pasien_admin_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMime[$mimeType];
                if (!move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $namaAman)) {
                    $error = 'Gagal menyimpan file foto ke server.';
                } else {
                    $fotoFileBaru = $namaAman;
                }
            }
        }
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            $hashPassword = password_hash($password, PASSWORD_DEFAULT);
            $role = 'pasien';

            $stmtUser = mysqli_prepare(
                $conn,
                "INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param($stmtUser, "ssss", $nama, $email, $hashPassword, $role);

            if (!mysqli_stmt_execute($stmtUser)) {
                throw new Exception('Gagal menyimpan akun pasien.');
            }

            $userId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmtUser);

            $stmtPasien = mysqli_prepare(
                $conn,
                "INSERT INTO pasien (user_id, nik, no_hp, jenis_kelamin, tanggal_lahir, alamat, foto)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmtPasien,
                "issssss",
                $userId,
                $nik,
                $no_hp,
                $jenis_kelamin,
                $tanggal_lahir,
                $alamat,
                $fotoFileBaru
            );

            if (!mysqli_stmt_execute($stmtPasien)) {
                throw new Exception('Gagal menyimpan data pasien.');
            }

            mysqli_stmt_close($stmtPasien);
            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data pasien berhasil ditambahkan.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if ($fotoFileBaru !== null && is_file($uploadDir . $fotoFileBaru)) {
                @unlink($uploadDir . $fotoFileBaru);
            }
            $error = 'Terjadi kesalahan saat menyimpan data pasien.';
        }
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Menyimpan Data Pasien',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
    }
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

                <span class="heading-label d-block">MANAJEMEN DATA</span>
                <h2>Tambah Data Pasien</h2>
                <p>Buat Data Pasien Sehat Medika.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST" enctype="multipart/form-data">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-person-vcard"></i>
                        <h6>Data Pasien</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Pasien <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="nama"
                                class="form-control"
                                value="<?= htmlspecialchars($_POST['nama'] ?? ''); ?>"
                                placeholder="Contoh: Budi Santoso"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label d-block">Jenis Kelamin <span class="text-danger">*</span></label>
                            <?php $jkDipilih = $_POST['jenis_kelamin'] ?? ''; ?>
                            <div class="jk-radio-group">
                                <label class="jk-radio-option" for="tambah_jk_laki">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="tambah_jk_laki"
                                        value="Laki-laki"
                                        <?= ($jkDipilih === 'Laki-laki') ? 'checked' : ''; ?>
                                        required>
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-male"></i>
                                        <span>Laki-laki</span>
                                    </span>
                                </label>

                                <label class="jk-radio-option" for="tambah_jk_perempuan">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="tambah_jk_perempuan"
                                        value="Perempuan"
                                        <?= ($jkDipilih === 'Perempuan') ? 'checked' : ''; ?>
                                        required>
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-female"></i>
                                        <span>Perempuan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>"
                                placeholder="Contoh: budi.santoso@sehatmedika.id"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label for="admin_pasien_password" class="form-label">Password <span class="text-danger">*</span></label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="password"
                                    id="admin_pasien_password"
                                    class="form-control"
                                    placeholder="Minimal 8 karakter"
                                    minlength="8"
                                    required>
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#admin_pasien_password"
                                    aria-label="Tampilkan kata sandi">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">NIK <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="nik"
                                class="form-control"
                                inputmode="numeric"
                                maxlength="16"
                                value="<?= htmlspecialchars($_POST['nik'] ?? ''); ?>"
                                placeholder="16 digit NIK"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nomor HP <span class="text-danger">*</span></label>
                            <input
                                type="tel"
                                name="no_hp"
                                class="form-control"
                                value="<?= htmlspecialchars($_POST['no_hp'] ?? ''); ?>"
                                placeholder="Contoh: 081234567890"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tanggal Lahir <span class="text-danger">*</span></label>
                            <input
                                type="date"
                                name="tanggal_lahir"
                                class="form-control"
                                max="<?= date('Y-m-d'); ?>"
                                value="<?= htmlspecialchars($_POST['tanggal_lahir'] ?? ''); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label for="foto_create_pasien" class="form-label">Foto Pasien</label>
                            <input
                                type="file"
                                name="foto"
                                id="foto_create_pasien"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                            <small class="form-text">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Lengkap <span class="text-danger">*</span></label>
                            <textarea
                                name="alamat"
                                class="form-control"
                                rows="4"
                                placeholder="Tuliskan alamat lengkap pasien..."
                                required><?= htmlspecialchars($_POST['alamat'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Data Pasien
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
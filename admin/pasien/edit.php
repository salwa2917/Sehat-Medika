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

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT p.*, u.nama, u.email, u.id AS user_id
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

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $jenis_kelamin = $_POST['jenis_kelamin'] ?? '';
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $alamat = trim($_POST['alamat'] ?? '');
    $password_baru = (string) ($_POST['password_baru'] ?? '');
    $konfirmasi_password = (string) ($_POST['konfirmasi_password'] ?? '');

    if (
        $nama === '' || $email === '' || $nik === '' ||
        $no_hp === '' || $jenis_kelamin === '' ||
        $tanggal_lahir === '' || $alamat === ''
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
    } elseif ($password_baru !== '' || $konfirmasi_password !== '') {
        if (strlen($password_baru) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($password_baru !== $konfirmasi_password) {
            $error = 'Konfirmasi password baru tidak cocok.';
        }
    }

    if ($error === '') {
        $tanggal = DateTime::createFromFormat('Y-m-d', $tanggal_lahir);
        $tanggalValid = $tanggal && $tanggal->format('Y-m-d') === $tanggal_lahir;

        if (!$tanggalValid || $tanggal_lahir > date('Y-m-d')) {
            $error = 'Tanggal lahir tidak valid.';
        }
    }

    if ($error === '') {
        $cekEmail = mysqli_prepare(
            $conn,
            "SELECT id FROM users WHERE email = ? AND id != ?"
        );
        mysqli_stmt_bind_param($cekEmail, "si", $email, $pasien['user_id']);
        mysqli_stmt_execute($cekEmail);
        if (mysqli_stmt_get_result($cekEmail)->num_rows > 0) {
            $error = 'Email sudah digunakan akun lain.';
        }
        mysqli_stmt_close($cekEmail);
    }

    if ($error === '') {
        $cekNik = mysqli_prepare(
            $conn,
            "SELECT id FROM pasien WHERE nik = ? AND id != ?"
        );
        mysqli_stmt_bind_param($cekNik, "si", $nik, $id);
        mysqli_stmt_execute($cekNik);
        if (mysqli_stmt_get_result($cekNik)->num_rows > 0) {
            $error = 'NIK sudah digunakan pasien lain.';
        }
        mysqli_stmt_close($cekNik);
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            if ($password_baru !== '') {
                $hashPassword = password_hash($password_baru, PASSWORD_DEFAULT);
                $updateUser = mysqli_prepare(
                    $conn,
                    "UPDATE users SET nama = ?, email = ?, password = ? WHERE id = ?"
                );
                mysqli_stmt_bind_param($updateUser, "sssi", $nama, $email, $hashPassword, $pasien['user_id']);
            } else {
                $updateUser = mysqli_prepare(
                    $conn,
                    "UPDATE users SET nama = ?, email = ? WHERE id = ?"
                );
                mysqli_stmt_bind_param($updateUser, "ssi", $nama, $email, $pasien['user_id']);
            }

            if (!mysqli_stmt_execute($updateUser)) {
                throw new Exception('Gagal memperbarui akun.');
            }
            mysqli_stmt_close($updateUser);

            $updatePasien = mysqli_prepare(
                $conn,
                "UPDATE pasien
                 SET nik = ?, no_hp = ?, jenis_kelamin = ?, tanggal_lahir = ?, alamat = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param(
                $updatePasien,
                "sssssi",
                $nik,
                $no_hp,
                $jenis_kelamin,
                $tanggal_lahir,
                $alamat,
                $id
            );

            if (!mysqli_stmt_execute($updatePasien)) {
                throw new Exception('Gagal memperbarui data pasien.');
            }
            mysqli_stmt_close($updatePasien);

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data pasien berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = 'Data pasien gagal diperbarui.';
        }
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Memperbarui',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
    }

    $pasien['nama'] = $nama;
    $pasien['email'] = $email;
    $pasien['nik'] = $nik;
    $pasien['no_hp'] = $no_hp;
    $pasien['jenis_kelamin'] = $jenis_kelamin;
    $pasien['tanggal_lahir'] = $tanggal_lahir;
    $pasien['alamat'] = $alamat;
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

                <span class="heading-label d-block">MANAJEMEN PASIEN</span>
                <h2>Edit Informasi Pasien</h2>
                <p>Pastikan informasi terbaru pasien sudah benar.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-person-lock"></i>
                        <h6>Informasi Akun</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="nama" class="form-control"
                                value="<?= htmlspecialchars($pasien['nama']); ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control"
                                value="<?= htmlspecialchars($pasien['email']); ?>" required>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-person-vcard"></i>
                        <h6>Informasi Pribadi Pasien</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">NIK</label>
                            <input type="text" name="nik" class="form-control"
                                maxlength="16" inputmode="numeric"
                                value="<?= htmlspecialchars($pasien['nik'] ?? ''); ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nomor HP</label>
                            <input type="tel" name="no_hp" class="form-control"
                                value="<?= htmlspecialchars($pasien['no_hp'] ?? ''); ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label d-block">Jenis Kelamin</label>
                            <div class="jk-radio-group">
                                <label class="jk-radio-option" for="edit_jk_laki">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="edit_jk_laki"
                                        value="Laki-laki"
                                        <?= ($pasien['jenis_kelamin'] ?? '') === 'Laki-laki' ? 'checked' : ''; ?>
                                        required
                                    >
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-male"></i>
                                        <span>Laki-laki</span>
                                    </span>
                                </label>

                                <label class="jk-radio-option" for="edit_jk_perempuan">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="edit_jk_perempuan"
                                        value="Perempuan"
                                        <?= ($pasien['jenis_kelamin'] ?? '') === 'Perempuan' ? 'checked' : ''; ?>
                                        required
                                    >
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-female"></i>
                                        <span>Perempuan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" class="form-control"
                                max="<?= date('Y-m-d'); ?>"
                                value="<?= htmlspecialchars($pasien['tanggal_lahir'] ?? ''); ?>" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Lengkap</label>
                            <textarea name="alamat" class="form-control" rows="3" required><?= htmlspecialchars($pasien['alamat'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-key"></i>
                        <h6>Ubah Password Akun (Opsional)</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="edit_password_baru" class="form-label">Password Baru</label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="password_baru"
                                    id="edit_password_baru"
                                    class="form-control"
                                    placeholder="Kosongkan jika tidak diubah"
                                >
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#edit_password_baru"
                                    aria-label="Tampilkan kata sandi"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <small class="form-text">Minimal 8 karakter jika ingin mengganti password.</small>
                        </div>

                        <div class="col-md-6">
                            <label for="edit_konfirmasi_password" class="form-label">Konfirmasi Password Baru</label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="konfirmasi_password"
                                    id="edit_konfirmasi_password"
                                    class="form-control"
                                    placeholder="Ulangi password baru"
                                >
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#edit_konfirmasi_password"
                                    aria-label="Tampilkan kata sandi"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i> Simpan Perubahan
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>

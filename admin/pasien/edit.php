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
    "SELECT p.*, u.nama, u.email, u.id AS user_id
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
    $hapusFotoCentang = !empty($_POST['hapus_foto']);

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
    } elseif ($password_baru !== '' && strlen($password_baru) < 8) {
        $error = 'Password baru minimal 8 karakter.';
    } else {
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
            $error = 'Email sudah digunakan oleh pengguna lain.';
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

    $fotoLama = trim((string) ($pasien['foto'] ?? ''));
    $fotoFinal = $fotoLama !== '' ? $fotoLama : null;
    $fotoBaruTerupload = null;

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
                $namaAman = 'pasien_' . (int) $pasien['user_id'] . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMime[$mimeType];
                if (!move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $namaAman)) {
                    $error = 'Gagal menyimpan file foto ke server.';
                } else {
                    $fotoBaruTerupload = $namaAman;
                    $fotoFinal = $namaAman;
                }
            }
        }
    } elseif ($error === '' && $hapusFotoCentang) {
        $fotoFinal = null;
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
                 SET nik = ?, no_hp = ?, jenis_kelamin = ?, tanggal_lahir = ?, alamat = ?, foto = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param(
                $updatePasien,
                "ssssssi",
                $nik,
                $no_hp,
                $jenis_kelamin,
                $tanggal_lahir,
                $alamat,
                $fotoFinal,
                $id
            );

            if (!mysqli_stmt_execute($updatePasien)) {
                throw new Exception('Gagal memperbarui data pasien.');
            }
            mysqli_stmt_close($updatePasien);

            mysqli_commit($conn);

            if ($fotoLama !== '' && ($fotoBaruTerupload !== null || $hapusFotoCentang)) {
                $pathLama = $uploadDir . basename($fotoLama);
                if (is_file($pathLama) && basename($fotoLama) !== ($fotoBaruTerupload ?? '')) {
                    @unlink($pathLama);
                }
            }

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data pasien diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if ($fotoBaruTerupload !== null && is_file($uploadDir . $fotoBaruTerupload)) {
                @unlink($uploadDir . $fotoBaruTerupload);
            }
            $error = 'Terjadi kesalahan saat memperbarui data pasien.';
        }
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Memperbarui Data Pasien',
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
    if ($error === '') {
        $pasien['foto'] = $fotoFinal;
    }
}

$fotoSaatIni = trim((string) ($pasien['foto'] ?? ''));
$fotoUrlEdit = '';
if ($fotoSaatIni !== '') {
    $fotoUrlEdit = preg_match('#^https?://#i', $fotoSaatIni)
        ? $fotoSaatIni
        : $baseUrl . '/storage/uploads/pasien/' . rawurlencode(basename($fotoSaatIni));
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
                <h2>Edit Data Pasien</h2>
                <p>Perbarui data pasien Sehat Medika.</p>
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
                                value="<?= htmlspecialchars($pasien['nama']); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label d-block">Jenis Kelamin <span class="text-danger">*</span></label>
                            <?php $jkDipilih = $pasien['jenis_kelamin'] ?? ''; ?>
                            <div class="jk-radio-group">
                                <label class="jk-radio-option" for="edit_jk_laki">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="edit_jk_laki"
                                        value="Laki-laki"
                                        <?= ($jkDipilih === 'Laki-laki') ? 'checked' : ''; ?>
                                        required>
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
                                value="<?= htmlspecialchars($pasien['email']); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label for="edit_password_baru" class="form-label">Password Baru</label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="password_baru"
                                    id="edit_password_baru"
                                    class="form-control"
                                    placeholder="Kosongkan jika tidak ingin mengganti password"
                                    minlength="8">
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#edit_password_baru"
                                    aria-label="Tampilkan kata sandi">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <small class="form-text">Isi minimal 8 karakter hanya jika ingin mengganti password.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">NIK <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="nik"
                                class="form-control"
                                maxlength="16"
                                inputmode="numeric"
                                value="<?= htmlspecialchars($pasien['nik'] ?? ''); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nomor HP <span class="text-danger">*</span></label>
                            <input
                                type="tel"
                                name="no_hp"
                                class="form-control"
                                value="<?= htmlspecialchars($pasien['no_hp'] ?? ''); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tanggal Lahir <span class="text-danger">*</span></label>
                            <input
                                type="date"
                                name="tanggal_lahir"
                                class="form-control"
                                max="<?= date('Y-m-d'); ?>"
                                value="<?= htmlspecialchars($pasien['tanggal_lahir'] ?? ''); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label for="foto_edit_pasien" class="form-label">Foto Pasien</label>
                            <?php if ($fotoUrlEdit !== ''): ?>
                                <div class="d-flex align-items-center gap-3 mb-2">
                                    <img
                                        src="<?= htmlspecialchars($fotoUrlEdit); ?>"
                                        alt="Foto <?= htmlspecialchars($pasien['nama']); ?>"
                                        style="width:52px;height:52px;object-fit:cover;border-radius:50%;border:1px solid var(--border);"
                                        onerror="this.style.display='none';">
                                    <small class="text-muted">Foto saat ini. Unggah file baru untuk mengganti.</small>
                                </div>
                            <?php endif; ?>
                            <input
                                type="file"
                                name="foto"
                                id="foto_edit_pasien"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                            <small class="form-text d-block">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>

                            <?php if ($fotoUrlEdit !== ''): ?>
                                <div class="form-check mt-2">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        name="hapus_foto"
                                        value="1"
                                        id="hapus_foto_pasien">
                                    <label class="form-check-label small" for="hapus_foto_pasien">
                                        Hapus foto profil saat ini
                                    </label>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Lengkap <span class="text-danger">*</span></label>
                            <textarea
                                name="alamat"
                                class="form-control"
                                rows="4"
                                required><?= htmlspecialchars($pasien['alamat'] ?? ''); ?></textarea>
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

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>

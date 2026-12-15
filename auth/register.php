<?php

require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$error = '';

if (sudahLogin()) {
    redirectDashboard($_SESSION['role']);
}

if (isset($_POST['register'])) {
    $nama = trim($_POST['nama'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $jenis_kelamin = $_POST['jenis_kelamin'] ?? '';
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $alamat = trim($_POST['alamat'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    $no_hp_bersih = preg_replace('/[\s\-\+]/', '', $no_hp);
    $no_hp_alternatif = $no_hp_bersih;
    if (strpos($no_hp_bersih, '62') === 0) {
        $no_hp_alternatif = '0' . substr($no_hp_bersih, 2);
    } elseif (strpos($no_hp_bersih, '0') === 0) {
        $no_hp_alternatif = '62' . substr($no_hp_bersih, 1);
    }

    if (
        $nama === '' ||
        $nik === '' ||
        $email === '' ||
        $no_hp === '' ||
        $jenis_kelamin === '' ||
        $tanggal_lahir === '' ||
        $alamat === '' ||
        $password === ''
    ) {
        $error = 'Semua data wajib diisi!';
    } elseif (!preg_match('/^\d{16}$/', $nik)) {
        $error = 'NIK harus terdiri dari 16 angka!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid!';
    } elseif (!in_array($jenis_kelamin, ['Laki-laki', 'Perempuan'], true)) {
        $error = 'Jenis kelamin tidak valid!';
    } elseif (!preg_match('/^[0-9+\-\s]{8,20}$/', $no_hp)) {
        $error = 'Nomor HP tidak valid!';
    } elseif (
        !DateTime::createFromFormat('Y-m-d', $tanggal_lahir) ||
        DateTime::createFromFormat('Y-m-d', $tanggal_lahir)->format('Y-m-d') !== $tanggal_lahir ||
        $tanggal_lahir > date('Y-m-d')
    ) {
        $error = 'Tanggal lahir tidak valid!';
    } elseif (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter!';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi password tidak cocok!';
    } else {
        $cek = mysqli_prepare(
            $conn,
            "SELECT id
             FROM users
             WHERE email = ?

             UNION

             SELECT user_id AS id
             FROM pasien
             WHERE nik = ?
                OR REPLACE(REPLACE(REPLACE(no_hp, ' ', ''), '-', ''), '+', '') IN (?, ?)

             UNION

             SELECT id
             FROM dokter
             WHERE REPLACE(REPLACE(REPLACE(no_hp, ' ', ''), '-', ''), '+', '') IN (?, ?)"
        );

        if (!$cek) {
            $error = 'Terjadi kesalahan saat memeriksa data pendaftaran.';
        } else {
            mysqli_stmt_bind_param(
                $cek,
                "ssssss",
                $email,
                $nik,
                $no_hp_bersih,
                $no_hp_alternatif,
                $no_hp_bersih,
                $no_hp_alternatif
            );
            mysqli_stmt_execute($cek);
            $hasil = mysqli_stmt_get_result($cek);

            if ($hasil && mysqli_num_rows($hasil) > 0) {
                $error = 'Email, NIK, atau Nomor HP sudah terdaftar!';
            } else {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                mysqli_begin_transaction($conn);

                try {
                    $query_user = mysqli_prepare(
                        $conn,
                        "INSERT INTO users (nama, email, password, role)
                         VALUES (?, ?, ?, 'pasien')"
                    );

                    if (!$query_user) {
                        throw new Exception('Gagal menyiapkan query akun.');
                    }

                    mysqli_stmt_bind_param($query_user, "sss", $nama, $email, $password_hash);

                    if (!mysqli_stmt_execute($query_user)) {
                        throw new Exception('Gagal menyimpan akun.');
                    }

                    $user_id = mysqli_insert_id($conn);
                    mysqli_stmt_close($query_user);

                    $query_pasien = mysqli_prepare(
                        $conn,
                        "INSERT INTO pasien (user_id, nik, no_hp, jenis_kelamin, tanggal_lahir, alamat)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );

                    if (!$query_pasien) {
                        throw new Exception('Gagal menyiapkan query pasien.');
                    }

                    mysqli_stmt_bind_param(
                        $query_pasien,
                        "isssss",
                        $user_id,
                        $nik,
                        $no_hp_bersih,
                        $jenis_kelamin,
                        $tanggal_lahir,
                        $alamat
                    );

                    if (!mysqli_stmt_execute($query_pasien)) {
                        throw new Exception('Gagal menyimpan data pasien.');
                    }

                    mysqli_stmt_close($query_pasien);
                    mysqli_commit($conn);

                    if ($hasil) {
                        mysqli_free_result($hasil);
                    }
                    mysqli_stmt_close($cek);

                    header('Location: ' . $baseUrl . '/auth/login.php?daftar=berhasil');
                    exit;
                } catch (Exception $e) {
                    mysqli_rollback($conn);
                    $error = 'Pendaftaran gagal. Silakan periksa kembali data kamu.';
                }
            }

            if ($hasil) {
                mysqli_free_result($hasil);
            }
            mysqli_stmt_close($cek);
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Pasien | Sehat Medika</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl); ?>/assets/css/auth.css">
</head>

<body>

<div class="container min-vh-100 d-flex justify-content-center align-items-center py-5">
    <div class="card border-0 shadow-lg register-card" style="width: 100%; border-radius: 20px;">
        <div class="text-center mb-4">
            <img
                src="<?= htmlspecialchars($baseUrl); ?>/assets/images/logo.png"
                alt="Logo Sehat Medika"
                class="auth-logo"
            >
            <h2 class="fw-bold">Sehat Medika</h2>
            <p class="text-muted">Buat akun pasien untuk menikmati layanan klinik</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nama Lengkap</label>
                    <input
                        type="text"
                        name="nama"
                        class="form-control"
                        placeholder="Nama lengkap"
                        value="<?= htmlspecialchars($_POST['nama'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input
                        type="email"
                        name="email"
                        class="form-control"
                        placeholder="Email aktif"
                        value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-md-6">
                    <label for="register_password" class="form-label">Password</label>
                    <div class="password-input-wrap">
                        <input
                            type="password"
                            name="password"
                            id="register_password"
                            class="form-control"
                            placeholder="Minimal 8 karakter"
                            minlength="8"
                            required
                        >
                        <button
                            type="button"
                            class="password-toggle-btn"
                            data-toggle-password="#register_password"
                            aria-label="Tampilkan kata sandi"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="register_konfirmasi_password" class="form-label">Konfirmasi Password</label>
                    <div class="password-input-wrap">
                        <input
                            type="password"
                            name="konfirmasi_password"
                            id="register_konfirmasi_password"
                            class="form-control"
                            placeholder="Ulangi password"
                            required
                        >
                        <button
                            type="button"
                            class="password-toggle-btn"
                            data-toggle-password="#register_konfirmasi_password"
                            aria-label="Tampilkan kata sandi"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">NIK</label>
                    <input
                        type="text"
                        name="nik"
                        class="form-control"
                        placeholder="16 digit NIK"
                        inputmode="numeric"
                        maxlength="16"
                        value="<?= htmlspecialchars($_POST['nik'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-md-6">
                    <label class="form-label">Nomor HP</label>
                    <input
                        type="tel"
                        name="no_hp"
                        class="form-control"
                        placeholder="Contoh: 081234567890"
                        value="<?= htmlspecialchars($_POST['no_hp'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-md-6">
                    <label class="form-label d-block">Jenis Kelamin</label>
                    <?php $jkDipilih = $_POST['jenis_kelamin'] ?? ''; ?>
                    <div class="jk-radio-group">
                        <label class="jk-radio-option" for="jk_laki">
                            <input
                                type="radio"
                                name="jenis_kelamin"
                                id="jk_laki"
                                value="Laki-laki"
                                <?= ($jkDipilih === 'Laki-laki') ? 'checked' : ''; ?>
                                required
                            >
                            <span class="jk-radio-card">
                                <i class="bi bi-gender-male"></i>
                                <span>Laki-laki</span>
                            </span>
                        </label>

                        <label class="jk-radio-option" for="jk_perempuan">
                            <input
                                type="radio"
                                name="jenis_kelamin"
                                id="jk_perempuan"
                                value="Perempuan"
                                <?= ($jkDipilih === 'Perempuan') ? 'checked' : ''; ?>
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
                    <input
                        type="date"
                        name="tanggal_lahir"
                        class="form-control"
                        max="<?= date('Y-m-d'); ?>"
                        value="<?= htmlspecialchars($_POST['tanggal_lahir'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-12">
                    <label class="form-label">Alamat Lengkap</label>
                    <textarea
                        name="alamat"
                        class="form-control"
                        rows="3"
                        placeholder="Masukkan alamat lengkap"
                        required
                    ><?= htmlspecialchars($_POST['alamat'] ?? ''); ?></textarea>
                </div>
            </div>

            <button type="submit" name="register" class="btn btn-primary w-100 py-2 mt-4">
                Daftar Akun Pasien
            </button>
        </form>

        <p class="text-center mt-4 mb-0">
            Sudah punya akun?
            <a href="<?= htmlspecialchars($baseUrl); ?>/auth/login.php">Login sekarang</a>
        </p>

        <div class="text-center mt-3">
            <a href="<?= htmlspecialchars($baseUrl); ?>/index.php" class="text-muted">Kembali ke halaman utama</a>
        </div>
    </div>
</div>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>

</body>

</html>
<?php

require_once __DIR__ . '/../config/auth.php';

$conn = $GLOBALS['conn'];
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$error = '';

if (sudahLogin()) {
    redirectDashboard($_SESSION['role']);
}

if (isset($_POST['login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi!';
    } else {
        $query = mysqli_prepare($conn,
            "SELECT id, nama, email, password, role
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        if (!$query) {
            $error = 'Terjadi kesalahan pada sistem login.';
        } else {
            mysqli_stmt_bind_param($query, "s", $email);
            mysqli_stmt_execute($query);
            $hasil = mysqli_stmt_get_result($query);

            if ($hasil && mysqli_num_rows($hasil) === 1) {
                $user = mysqli_fetch_assoc($hasil);

                if (
                    password_verify($password, $user['password']) &&
                    in_array($user['role'], daftarRole(), true)
                ) {
                    $dokterId = null;

                    if ($user['role'] === 'dokter') {
                        $stmtDokter = mysqli_prepare($conn,
                            "SELECT id
                             FROM dokter
                             WHERE nama_dokter = ?
                             LIMIT 1"
                        );

                        if ($stmtDokter) {
                            mysqli_stmt_bind_param($stmtDokter, "s", $user['nama']);
                            mysqli_stmt_execute($stmtDokter);
                            $resDokter = mysqli_stmt_get_result($stmtDokter);
                            if ($resDokter && ($rowDokter = mysqli_fetch_assoc($resDokter))) {
                                $dokterId = (int)$rowDokter['id'];
                            }
                            if ($resDokter) {
                                mysqli_free_result($resDokter);
                            }
                            mysqli_stmt_close($stmtDokter);
                        }

                        if ($dokterId === null) {
                            $error = 'Akun dokter belum terhubung dengan data dokter.';
                        }
                    }

                    if ($error === '') {
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = (int)$user['id'];
                        $_SESSION['nama'] = $user['nama'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['role'] = $user['role'];

                        if ($user['role'] === 'dokter') {
                            $_SESSION['dokter_id'] = $dokterId;
                        }

                        $_SESSION['login_sukses'] = 'Selamat datang kembali di Sehat Medika ' . $user['nama'] . '!';
                        $_SESSION['tampilkan_loader'] = true;

                        mysqli_free_result($hasil);
                        mysqli_stmt_close($query);

                        redirectDashboard($user['role']);
                    }
                } else {
                    $error = 'Email atau password salah!';
                }
            } else {
                $error = 'Email atau password salah!';
            }

            if ($hasil) {
                mysqli_free_result($hasil);
            }
            mysqli_stmt_close($query);
        }
    }
}

$daftarBerhasil = isset($_GET['daftar']) && $_GET['daftar'] === 'berhasil';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Sehat Medika</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl); ?>/assets/vendor/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl); ?>/assets/css/auth.css">
</head>

<body>

<div class="container min-vh-100 d-flex justify-content-center align-items-center">
    <div class="card shadow border-0 p-4" style="width: 100%; max-width: 450px; border-radius: 20px;">
        <div class="text-center mb-4">
            <img
                src="<?= htmlspecialchars($baseUrl); ?>/assets/images/logo.png"
                alt="Logo Sehat Medika"
                class="auth-logo"
            >
            <h2 class="fw-bold">Sehat Medika</h2>
            <p class="text-muted">Silakan login ke akun kamu</p>
        </div>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label">Email</label>
                <input
                    type="email"
                    name="email"
                    class="form-control"
                    placeholder="Masukkan email"
                    value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>"
                    required
                >
            </div>

            <div class="mb-3">
                <label for="login_password" class="form-label">Password</label>
                <div class="password-input-wrap">
                    <input
                        type="password"
                        name="password"
                        id="login_password"
                        class="form-control"
                        placeholder="Masukkan password"
                        required
                    >
                    <button
                        type="button"
                        class="password-toggle-btn"
                        data-toggle-password="#login_password"
                        aria-label="Tampilkan kata sandi"
                    >
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" name="login" class="btn btn-primary w-100 py-2">
                Login
            </button>
        </form>

        <p class="text-center mt-4 mb-0">
            Belum punya akun?
            <a href="<?= htmlspecialchars($baseUrl); ?>/auth/register.php" class="text-decoration-none">
                Daftar sekarang
            </a>
        </p>

        <div class="text-center mt-3">
            <a href="<?= htmlspecialchars($baseUrl); ?>/index.php" class="text-muted text-decoration-none">
                Kembali ke halaman utama
            </a>
        </div>
    </div>
</div>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/vendor/sweetalert2/dist/sweetalert2.all.min.js"></script>
<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Swal === 'undefined') return;

    <?php if ($daftarBerhasil): ?>
    Swal.fire({
        title: 'Pendaftaran Berhasil!',
        text: 'Silakan login',
        icon: 'success',
        confirmButtonColor: '#1769AA',
        confirmButtonText: 'OK'
    });
    <?php elseif ($error !== ''): ?>
    Swal.fire({
        title: 'Gagal Login',
        text: <?= json_encode($error, JSON_UNESCAPED_UNICODE); ?>,
        icon: 'error',
        confirmButtonColor: '#1769AA',
        confirmButtonText: 'Coba Lagi'
    });
    <?php endif; ?>
});
</script>

</body>

</html>
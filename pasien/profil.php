<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

wajibRole('pasien');

$conn    = $GLOBALS['conn'] ?? null;
$baseUrl = rtrim((string) BASE_URL, '/');
$userId  = (int) ($_SESSION['user_id'] ?? 0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_profil'];

$pageTitle  = 'Profil Pasien';
$breadcrumb = 'Lihat dan perbarui informasi akun serta data diri pasien Anda.';
$activeMenu = 'profil';

function ambilKolomTabel(mysqli $conn, string $tabel): array
{
    $kolom = [];
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$tabel}`");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            if (!empty($row['Field'])) {
                $kolom[] = $row['Field'];
            }
        }
        mysqli_free_result($res);
    }
    return $kolom;
}

$namaUser         = (string) ($_SESSION['nama'] ?? '');
$emailUser        = '';
$passwordHashDb   = '';
$nik              = '';
$noHp             = '';
$jenisKelamin     = '';
$tanggalLahir     = '';
$alamat           = '';
$errors           = [];
$sukses           = '';

if ($conn instanceof mysqli && $userId > 0) {
    $kolomUsers  = ambilKolomTabel($conn, 'users');
    $kolomPasien = ambilKolomTabel($conn, 'pasien');

    $stmtU = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ? LIMIT 1");
    if ($stmtU) {
        mysqli_stmt_bind_param($stmtU, "i", $userId);
        mysqli_stmt_execute($stmtU);
        $resU = mysqli_stmt_get_result($stmtU);
        if ($resU && $rowU = mysqli_fetch_assoc($resU)) {
            $namaUser       = (string) ($rowU['nama'] ?? $namaUser);
            $emailUser      = (string) ($rowU['email'] ?? '');
            $passwordHashDb = (string) ($rowU['password'] ?? '');
        }
        mysqli_stmt_close($stmtU);
    }

    $rowP = null;
    if (in_array('user_id', $kolomPasien, true)) {
        $stmtP = mysqli_prepare($conn, "SELECT * FROM pasien WHERE user_id = ? LIMIT 1");
        if ($stmtP) {
            mysqli_stmt_bind_param($stmtP, "i", $userId);
            mysqli_stmt_execute($stmtP);
            $resP = mysqli_stmt_get_result($stmtP);
            if ($resP) {
                $rowP = mysqli_fetch_assoc($resP);
            }
            mysqli_stmt_close($stmtP);
        }
    }

    if ($rowP) {
        $nik          = (string) ($rowP['nik'] ?? '');
        $noHp         = (string) ($rowP['no_hp'] ?? $rowP['telepon'] ?? $rowP['no_telepon'] ?? '');
        $jenisKelamin = (string) ($rowP['jenis_kelamin'] ?? '');
        $tanggalLahir = (string) ($rowP['tanggal_lahir'] ?? '');
        $alamat       = (string) ($rowP['alamat'] ?? '');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tokenPost = (string) ($_POST['csrf_token'] ?? '');
        if (!hash_equals($csrfToken, $tokenPost)) {
            $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        }

        $namaInput      = trim((string) ($_POST['nama'] ?? ''));
        $emailInput     = trim((string) ($_POST['email'] ?? ''));
        $nikInput       = trim((string) ($_POST['nik'] ?? ''));
        $hpInput        = trim((string) ($_POST['no_hp'] ?? ''));
        $jkInput        = trim((string) ($_POST['jenis_kelamin'] ?? ''));
        $tglLahirInput  = trim((string) ($_POST['tanggal_lahir'] ?? ''));
        $alamatInput    = trim((string) ($_POST['alamat'] ?? ''));
        $passwordLama   = (string) ($_POST['password_lama'] ?? '');
        $passwordBaru   = (string) ($_POST['password_baru'] ?? '');
        $konfirmasiPass = (string) ($_POST['konfirmasi_password'] ?? '');

        if ($namaInput === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        }
        if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email wajib diisi dengan format yang valid.';
        }
        if ($nikInput !== '' && !preg_match('/^[0-9]{16}$/', $nikInput)) {
            $errors[] = 'NIK harus terdiri dari 16 digit angka.';
        }
        if ($hpInput !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $hpInput)) {
            $errors[] = 'Nomor HP tidak valid.';
        }
        if ($jkInput !== '' && !in_array($jkInput, ['Laki-laki', 'Perempuan'], true)) {
            $errors[] = 'Jenis kelamin tidak valid.';
        }
        if ($tglLahirInput !== '') {
            $dt = DateTime::createFromFormat('Y-m-d', $tglLahirInput);
            if (!$dt || $dt->format('Y-m-d') !== $tglLahirInput || $tglLahirInput > date('Y-m-d')) {
                $errors[] = 'Tanggal lahir tidak valid.';
            }
        }

        $inginUbahPassword = ($passwordLama !== '' || $passwordBaru !== '' || $konfirmasiPass !== '');
        if ($inginUbahPassword) {
            if ($passwordLama === '') {
                $errors[] = 'Kata sandi lama wajib diisi untuk mengubah kata sandi.';
            } elseif ($passwordHashDb === '' || !password_verify($passwordLama, $passwordHashDb)) {
                $errors[] = 'Kata sandi lama tidak sesuai.';
            }

            if ($passwordBaru === '') {
                $errors[] = 'Kata sandi baru wajib diisi.';
            } elseif (strlen($passwordBaru) < 6) {
                $errors[] = 'Password baru minimal 6 karakter.';
            } elseif ($passwordBaru !== $konfirmasiPass) {
                $errors[] = 'Konfirmasi password baru tidak cocok.';
            }
        }

        if (empty($errors) && in_array('email', $kolomUsers, true)) {
            $cekEmail = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            if ($cekEmail) {
                mysqli_stmt_bind_param($cekEmail, "si", $emailInput, $userId);
                mysqli_stmt_execute($cekEmail);
                $resEmail = mysqli_stmt_get_result($cekEmail);
                if ($resEmail && mysqli_num_rows($resEmail) > 0) {
                    $errors[] = 'Email sudah digunakan oleh akun lain.';
                }
                mysqli_stmt_close($cekEmail);
            }
        }

        if (empty($errors) && $nikInput !== '' && in_array('nik', $kolomPasien, true)) {
            $cekNik = mysqli_prepare($conn, "SELECT id FROM pasien WHERE nik = ? AND user_id != ? LIMIT 1");
            if ($cekNik) {
                mysqli_stmt_bind_param($cekNik, "si", $nikInput, $userId);
                mysqli_stmt_execute($cekNik);
                $resNik = mysqli_stmt_get_result($cekNik);
                if ($resNik && mysqli_num_rows($resNik) > 0) {
                    $errors[] = 'NIK sudah terdaftar pada pasien lain.';
                }
                mysqli_stmt_close($cekNik);
            }
        }

        if (empty($errors)) {
            mysqli_begin_transaction($conn);

            try {
                $setU   = [];
                $typesU = "";
                $valU   = [];

                if (in_array('nama', $kolomUsers, true)) {
                    $setU[]  = "nama = ?";
                    $typesU .= "s";
                    $valU[]  = $namaInput;
                }
                if (in_array('email', $kolomUsers, true)) {
                    $setU[]  = "email = ?";
                    $typesU .= "s";
                    $valU[]  = $emailInput;
                }
                if ($inginUbahPassword && $passwordBaru !== '' && in_array('password', $kolomUsers, true)) {
                    $hashPass = password_hash($passwordBaru, PASSWORD_DEFAULT);
                    $setU[]   = "password = ?";
                    $typesU  .= "s";
                    $valU[]   = $hashPass;
                }

                if (!empty($setU)) {
                    $typesU .= "i";
                    $valU[]  = $userId;
                    $stmtUpU = mysqli_prepare($conn, "UPDATE users SET " . implode(", ", $setU) . " WHERE id = ?");
                    if (!$stmtUpU) {
                        throw new Exception('Gagal menyiapkan pembaruan akun.');
                    }
                    mysqli_stmt_bind_param($stmtUpU, $typesU, ...$valU);
                    if (!mysqli_stmt_execute($stmtUpU)) {
                        mysqli_stmt_close($stmtUpU);
                        throw new Exception('Gagal memperbarui data akun.');
                    }
                    mysqli_stmt_close($stmtUpU);
                }

                if (in_array('user_id', $kolomPasien, true)) {
                    $kolHp = in_array('no_hp', $kolomPasien, true)
                        ? 'no_hp'
                        : (in_array('telepon', $kolomPasien, true) ? 'telepon' : '');

                    if ($rowP) {
                        $setP   = [];
                        $typesP = "";
                        $valP   = [];

                        if (in_array('nik', $kolomPasien, true)) {
                            $setP[]  = "nik = ?";
                            $typesP .= "s";
                            $valP[]  = $nikInput !== '' ? $nikInput : null;
                        }
                        if ($kolHp !== '') {
                            $setP[]  = "`{$kolHp}` = ?";
                            $typesP .= "s";
                            $valP[]  = $hpInput !== '' ? $hpInput : null;
                        }
                        if (in_array('jenis_kelamin', $kolomPasien, true)) {
                            $setP[]  = "jenis_kelamin = ?";
                            $typesP .= "s";
                            $valP[]  = $jkInput !== '' ? $jkInput : null;
                        }
                        if (in_array('tanggal_lahir', $kolomPasien, true)) {
                            $setP[]  = "tanggal_lahir = ?";
                            $typesP .= "s";
                            $valP[]  = $tglLahirInput !== '' ? $tglLahirInput : null;
                        }
                        if (in_array('alamat', $kolomPasien, true)) {
                            $setP[]  = "alamat = ?";
                            $typesP .= "s";
                            $valP[]  = $alamatInput !== '' ? $alamatInput : null;
                        }

                        if (!empty($setP)) {
                            $typesP .= "i";
                            $valP[]  = $userId;
                            $stmtUpP = mysqli_prepare($conn, "UPDATE pasien SET " . implode(", ", $setP) . " WHERE user_id = ?");
                            if (!$stmtUpP) {
                                throw new Exception('Gagal menyiapkan pembaruan profil pasien.');
                            }
                            mysqli_stmt_bind_param($stmtUpP, $typesP, ...$valP);
                            if (!mysqli_stmt_execute($stmtUpP)) {
                                mysqli_stmt_close($stmtUpP);
                                throw new Exception('Gagal memperbarui data profil pasien.');
                            }
                            mysqli_stmt_close($stmtUpP);
                        }
                    } else {
                        $insCols  = ['user_id'];
                        $insPh    = ['?'];
                        $typesIns = "i";
                        $valIns   = [$userId];

                        if (in_array('nik', $kolomPasien, true)) {
                            $insCols[] = "nik";
                            $insPh[]   = "?";
                            $typesIns .= "s";
                            $valIns[]  = $nikInput !== '' ? $nikInput : null;
                        }
                        if ($kolHp !== '') {
                            $insCols[] = "`{$kolHp}`";
                            $insPh[]   = "?";
                            $typesIns .= "s";
                            $valIns[]  = $hpInput !== '' ? $hpInput : null;
                        }
                        if (in_array('jenis_kelamin', $kolomPasien, true)) {
                            $insCols[] = "jenis_kelamin";
                            $insPh[]   = "?";
                            $typesIns .= "s";
                            $valIns[]  = $jkInput !== '' ? $jkInput : null;
                        }
                        if (in_array('tanggal_lahir', $kolomPasien, true)) {
                            $insCols[] = "tanggal_lahir";
                            $insPh[]   = "?";
                            $typesIns .= "s";
                            $valIns[]  = $tglLahirInput !== '' ? $tglLahirInput : null;
                        }
                        if (in_array('alamat', $kolomPasien, true)) {
                            $insCols[] = "alamat";
                            $insPh[]   = "?";
                            $typesIns .= "s";
                            $valIns[]  = $alamatInput !== '' ? $alamatInput : null;
                        }

                        $stmtInsP = mysqli_prepare(
                            $conn,
                            "INSERT INTO pasien (" . implode(", ", $insCols) . ") VALUES (" . implode(", ", $insPh) . ")"
                        );
                        if (!$stmtInsP) {
                            throw new Exception('Gagal menyiapkan penyimpanan profil pasien.');
                        }
                        mysqli_stmt_bind_param($stmtInsP, $typesIns, ...$valIns);
                        if (!mysqli_stmt_execute($stmtInsP)) {
                            mysqli_stmt_close($stmtInsP);
                            throw new Exception('Gagal menyimpan data profil pasien.');
                        }
                        mysqli_stmt_close($stmtInsP);
                    }
                }

                mysqli_commit($conn);

                if ($inginUbahPassword && isset($hashPass)) {
                    $passwordHashDb = $hashPass;
                }
                $_SESSION['nama'] = $namaInput;
                $namaUser     = $namaInput;
                $emailUser    = $emailInput;
                $nik          = $nikInput;
                $noHp         = $hpInput;
                $jenisKelamin = $jkInput;
                $tanggalLahir = $tglLahirInput;
                $alamat       = $alamatInput;
                $sukses       = 'Profil Anda berhasil diperbarui.';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $errors[] = $e->getMessage() ?: 'Terjadi kesalahan saat menyimpan profil.';
            }
        }
    }
}

require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../layouts/sidebar.php';
?>

<div class="sidebar-overlay" id="overlay"></div>

<main class="main-content">

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <section class="page-content">

        <div class="page-heading fade-up">
            <div>
                <span class="heading-label">INFORMASI AKUN</span>
                <h2>Profil Pasien</h2>
                <p>Kelola informasi akun, data diri pasien, dan keamanan kata sandi Anda.</p>
            </div>
        </div>

        <?php if ($sukses !== ''): ?>
            <div class="alert alert-success mb-4 fade-up">
                <i class="bi bi-check-circle-fill me-2"></i>
                <?= htmlspecialchars($sukses); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger mb-4 fade-up">
                <i class="bi bi-exclamation-circle-fill me-2"></i>
                <strong>Periksa kembali isian berikut:</strong>
                <ul class="mb-0 mt-1">
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="form-card mb-4 fade-up">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-person-lock"></i>
                        <h6>Informasi Akun</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nama" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="nama"
                                id="nama"
                                class="form-control"
                                value="<?= htmlspecialchars($namaUser); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                            <input
                                type="email"
                                name="email"
                                id="email"
                                class="form-control"
                                value="<?= htmlspecialchars($emailUser); ?>"
                                required
                            >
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
                            <label for="nik" class="form-label">NIK</label>
                            <input
                                type="text"
                                name="nik"
                                id="nik"
                                class="form-control"
                                maxlength="16"
                                inputmode="numeric"
                                placeholder="16 digit NIK"
                                value="<?= htmlspecialchars($nik); ?>"
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="no_hp" class="form-label">No. HP / Telepon</label>
                            <input
                                type="tel"
                                name="no_hp"
                                id="no_hp"
                                class="form-control"
                                placeholder="Contoh: 081234567890"
                                value="<?= htmlspecialchars($noHp); ?>"
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label d-block">Jenis Kelamin</label>
                            <div class="jk-radio-group">
                                <label class="jk-radio-option" for="profil_jk_laki">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="profil_jk_laki"
                                        value="Laki-laki"
                                        <?= $jenisKelamin === 'Laki-laki' ? 'checked' : ''; ?>
                                    >
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-male"></i>
                                        <span>Laki-laki</span>
                                    </span>
                                </label>

                                <label class="jk-radio-option" for="profil_jk_perempuan">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="profil_jk_perempuan"
                                        value="Perempuan"
                                        <?= $jenisKelamin === 'Perempuan' ? 'checked' : ''; ?>
                                    >
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-female"></i>
                                        <span>Perempuan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="tanggal_lahir" class="form-label">Tanggal Lahir</label>
                            <input
                                type="date"
                                name="tanggal_lahir"
                                id="tanggal_lahir"
                                class="form-control"
                                max="<?= date('Y-m-d'); ?>"
                                value="<?= htmlspecialchars($tanggalLahir); ?>"
                            >
                        </div>

                        <div class="col-12">
                            <label for="alamat" class="form-label">Alamat Lengkap</label>
                            <textarea
                                name="alamat"
                                id="alamat"
                                class="form-control"
                                rows="3"
                                placeholder="Masukkan alamat lengkap Anda"
                            ><?= htmlspecialchars($alamat); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-key"></i>
                        <h6>Ubah Kata Sandi (Opsional)</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="password_lama" class="form-label">Kata Sandi Lama</label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="password_lama"
                                    id="password_lama"
                                    class="form-control"
                                    placeholder="Wajib jika ingin mengganti sandi"
                                >
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#password_lama"
                                    aria-label="Tampilkan kata sandi lama"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label for="password_baru" class="form-label">Kata Sandi Baru</label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="password_baru"
                                    id="password_baru"
                                    class="form-control"
                                    placeholder="Kosongkan jika tidak ingin mengganti"
                                >
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#password_baru"
                                    aria-label="Tampilkan kata sandi baru"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <small class="form-text">Minimal 6 karakter.</small>
                        </div>

                        <div class="col-md-4">
                            <label for="konfirmasi_password" class="form-label">Konfirmasi Kata Sandi Baru</label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="konfirmasi_password"
                                    id="konfirmasi_password"
                                    class="form-control"
                                    placeholder="Ulangi kata sandi baru"
                                >
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#konfirmasi_password"
                                    aria-label="Tampilkan konfirmasi kata sandi"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="<?= htmlspecialchars($baseUrl); ?>/pasien/dashboard.php" class="btn-outline-custom">
                        Kembali ke Dashboard
                    </a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        <span>Simpan Profil</span>
                    </button>
                </div>
            </form>
        </div>

    </section>

</main>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
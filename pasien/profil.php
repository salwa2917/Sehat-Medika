<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('pasien');

$conn    = $GLOBALS['conn'] ?? null;
$baseUrl = rtrim((string) BASE_URL, '/');
$userId  = (int) ($_SESSION['user_id'] ?? 0);

if (empty($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_profil'];

$pageTitle  = 'Profil Pasien';
$breadcrumb = 'Lihat dan perbarui informasi akun serta data diri pasien Anda.';
$activeMenu = 'profil';

function getFotoPasienUrl(string $foto, string $baseUrl): string
{
    $foto = trim($foto);
    if ($foto === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $foto)) {
        return $foto;
    }
    $cleanPath = ltrim($foto, '/');
    if (strpos($cleanPath, 'storage/uploads/pasien/') === 0) {
        return ($baseUrl !== '' ? $baseUrl : '') . '/' . $cleanPath;
    }
    return ($baseUrl !== '' ? $baseUrl : '') . '/storage/uploads/pasien/' . rawurlencode(basename($cleanPath));
}

$namaUser       = (string) ($_SESSION['nama'] ?? '');
$emailUser      = '';
$passwordHashDb = '';
$nik            = '';
$noHp           = '';
$jenisKelamin   = '';
$tanggalLahir   = '';
$alamat         = '';
$fotoLama       = '';
$errors         = [];
$sukses         = '';
$gagalSimpan    = '';

$uploadDir = __DIR__ . '/../storage/uploads/pasien/';
$tzWib     = new DateTimeZone('Asia/Jakarta');
$hariIni   = (new DateTimeImmutable('now', $tzWib))->format('Y-m-d');

if ($conn instanceof mysqli && $userId > 0) {
    $stmtU = mysqli_prepare($conn, "SELECT nama, email, password FROM users WHERE id = ? LIMIT 1");
    if ($stmtU) {
        mysqli_stmt_bind_param($stmtU, "i", $userId);
        mysqli_stmt_execute($stmtU);
        $resU = mysqli_stmt_get_result($stmtU);
        if ($resU && ($rowU = mysqli_fetch_assoc($resU))) {
            $namaUser       = (string) ($rowU['nama'] ?? $namaUser);
            $emailUser      = (string) ($rowU['email'] ?? '');
            $passwordHashDb = (string) ($rowU['password'] ?? '');
        }
        mysqli_stmt_close($stmtU);
    }

    $rowP = null;
    $stmtP = mysqli_prepare($conn, "SELECT * FROM pasien WHERE user_id = ? LIMIT 1");
    if ($stmtP) {
        mysqli_stmt_bind_param($stmtP, "i", $userId);
        mysqli_stmt_execute($stmtP);
        $resP = mysqli_stmt_get_result($stmtP);
        if ($resP && ($rawP = mysqli_fetch_assoc($resP))) {
            // Normalisasi kunci array ke huruf kecil agar kolom NIK maupun nik terbaca konsisten
            $rowP = array_change_key_case($rawP, CASE_LOWER);
        }
        mysqli_stmt_close($stmtP);
    }

    if ($rowP) {
        $nik          = (string) ($rowP['nik'] ?? '');
        $noHp         = (string) ($rowP['no_hp'] ?? '');
        $jenisKelamin = (string) ($rowP['jenis_kelamin'] ?? '');
        $tanggalLahir = (string) ($rowP['tanggal_lahir'] ?? '');
        $alamat       = (string) ($rowP['alamat'] ?? '');
        $fotoLama     = (string) ($rowP['foto'] ?? '');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Tangani kasus ukuran upload melebihi post_max_size di php.ini (membuat $_POST & $_FILES kosong)
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors[] = 'Ukuran data atau foto profil melebihi batas maksimal server. Gunakan file maksimal 2 MB.';
        } else {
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
                if (!$dt || $dt->format('Y-m-d') !== $tglLahirInput || $tglLahirInput > $hariIni) {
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
                } elseif (strlen($passwordBaru) < 8) {
                    $errors[] = 'Password baru minimal 8 karakter.';
                } elseif ($passwordBaru !== $konfirmasiPass) {
                    $errors[] = 'Konfirmasi password baru tidak cocok.';
                }
            }

            if (empty($errors)) {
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

            if (empty($errors) && $nikInput !== '') {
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

            $namaFileFoto      = $fotoLama;
            $fileTeruploadBaru = null;

            if (empty($errors) && isset($_FILES['foto']) && (int) ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $errCode = (int) $_FILES['foto']['error'];
                if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
                    $errors[] = 'Ukuran foto melebihi batas maksimal server (2 MB).';
                } elseif ($errCode !== UPLOAD_ERR_OK) {
                    $errors[] = 'Gagal mengunggah foto profil (Kode error: ' . $errCode . ').';
                } elseif ((int) $_FILES['foto']['size'] > 2 * 1024 * 1024) {
                    $errors[] = 'Ukuran foto maksimal 2 MB.';
                } else {
                    $ext        = strtolower(pathinfo((string) $_FILES['foto']['name'], PATHINFO_EXTENSION));
                    $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
                    if (!in_array($ext, $allowedExt, true)) {
                        $errors[] = 'Format foto harus JPG, JPEG, PNG, atau WEBP.';
                    } else {
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0775, true);
                        }
                        $namaBaru = 'pasien_' . $userId . '_' . time() . '.' . $ext;
                        if (is_uploaded_file($_FILES['foto']['tmp_name']) && move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $namaBaru)) {
                            $fileTeruploadBaru = $namaBaru;
                            $namaFileFoto      = $namaBaru;
                        } else {
                            $errors[] = 'Gagal menyimpan file foto profil ke folder penyimpanan.';
                        }
                    }
                }
            }

            if (empty($errors)) {
                mysqli_begin_transaction($conn);

                try {
                    if ($inginUbahPassword && $passwordBaru !== '') {
                        $hashPass = password_hash($passwordBaru, PASSWORD_DEFAULT);
                        $stmtUpU  = mysqli_prepare($conn, "UPDATE users SET nama = ?, email = ?, password = ? WHERE id = ?");
                        if (!$stmtUpU) {
                            throw new Exception('Gagal menyiapkan pembaruan akun.');
                        }
                        mysqli_stmt_bind_param($stmtUpU, "sssi", $namaInput, $emailInput, $hashPass, $userId);
                    } else {
                        $stmtUpU = mysqli_prepare($conn, "UPDATE users SET nama = ?, email = ? WHERE id = ?");
                        if (!$stmtUpU) {
                            throw new Exception('Gagal menyiapkan pembaruan akun.');
                        }
                        mysqli_stmt_bind_param($stmtUpU, "ssi", $namaInput, $emailInput, $userId);
                    }

                    if (!mysqli_stmt_execute($stmtUpU)) {
                        mysqli_stmt_close($stmtUpU);
                        throw new Exception('Gagal memperbarui data akun.');
                    }
                    mysqli_stmt_close($stmtUpU);

                    $nikDb      = $nikInput !== '' ? $nikInput : null;
                    $hpDb       = $hpInput !== '' ? $hpInput : null;
                    $jkDb       = $jkInput !== '' ? $jkInput : null;
                    $tglLahirDb = $tglLahirInput !== '' ? $tglLahirInput : null;
                    $alamatDb   = $alamatInput !== '' ? $alamatInput : null;

                    if ($rowP) {
                        if ($fileTeruploadBaru !== null) {
                            $stmtUpP = mysqli_prepare(
                                $conn,
                                "UPDATE pasien
                                 SET nik = ?, no_hp = ?, jenis_kelamin = ?, tanggal_lahir = ?, alamat = ?, foto = ?
                                 WHERE user_id = ?"
                            );
                            if (!$stmtUpP) {
                                throw new Exception('Gagal menyiapkan pembaruan profil pasien.');
                            }
                            mysqli_stmt_bind_param($stmtUpP, "ssssssi", $nikDb, $hpDb, $jkDb, $tglLahirDb, $alamatDb, $namaFileFoto, $userId);
                        } else {
                            $stmtUpP = mysqli_prepare(
                                $conn,
                                "UPDATE pasien
                                 SET nik = ?, no_hp = ?, jenis_kelamin = ?, tanggal_lahir = ?, alamat = ?
                                 WHERE user_id = ?"
                            );
                            if (!$stmtUpP) {
                                throw new Exception('Gagal menyiapkan pembaruan profil pasien.');
                            }
                            mysqli_stmt_bind_param($stmtUpP, "sssssi", $nikDb, $hpDb, $jkDb, $tglLahirDb, $alamatDb, $userId);
                        }

                        if (!mysqli_stmt_execute($stmtUpP)) {
                            mysqli_stmt_close($stmtUpP);
                            throw new Exception('Gagal memperbarui data profil pasien.');
                        }
                        mysqli_stmt_close($stmtUpP);
                    } else {
                        $fotoDb   = $fileTeruploadBaru !== null ? $namaFileFoto : null;
                        $stmtInsP = mysqli_prepare(
                            $conn,
                            "INSERT INTO pasien (user_id, nik, no_hp, jenis_kelamin, tanggal_lahir, alamat, foto)
                             VALUES (?, ?, ?, ?, ?, ?, ?)"
                        );
                        if (!$stmtInsP) {
                            throw new Exception('Gagal menyiapkan penyimpanan profil pasien.');
                        }
                        mysqli_stmt_bind_param($stmtInsP, "issssss", $userId, $nikDb, $hpDb, $jkDb, $tglLahirDb, $alamatDb, $fotoDb);
                        if (!mysqli_stmt_execute($stmtInsP)) {
                            mysqli_stmt_close($stmtInsP);
                            throw new Exception('Gagal menyimpan data profil pasien.');
                        }
                        mysqli_stmt_close($stmtInsP);
                    }

                    mysqli_commit($conn);

                    if ($fileTeruploadBaru !== null && $fotoLama !== '') {
                        $fotoLamaPath = $uploadDir . basename($fotoLama);
                        if (is_file($fotoLamaPath) && basename($fotoLama) !== $fileTeruploadBaru) {
                            @unlink($fotoLamaPath);
                        }
                    }

                    if ($inginUbahPassword && isset($hashPass)) {
                        $passwordHashDb = $hashPass;
                    }
                    $_SESSION['nama'] = $namaInput;
                    $_SESSION['foto'] = $namaFileFoto;
                    $namaUser         = $namaInput;
                    $emailUser        = $emailInput;
                    $nik              = $nikInput;
                    $noHp             = $hpInput;
                    $jenisKelamin     = $jkInput;
                    $tanggalLahir     = $tglLahirInput;
                    $alamat           = $alamatInput;
                    $fotoLama         = $namaFileFoto;
                    $sukses           = 'Profil pasien berhasil diperbarui.';
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    if ($fileTeruploadBaru !== null && is_file($uploadDir . $fileTeruploadBaru)) {
                        @unlink($uploadDir . $fileTeruploadBaru);
                    }
                    $gagalSimpan = $e->getMessage() ?: 'Profil pasien gagal diperbarui.';
                }
            }
        }
    }
}

$fotoUrl = getFotoPasienUrl($fotoLama, $baseUrl);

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
                <p>Kelola informasi akun, foto profil, data diri pasien, dan keamanan kata sandi Anda.</p>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger mb-4 fade-up">
                <i class="bi bi-exclamation-circle-fill me-2"></i>
                <strong>Periksa kembali bagian berikut ini:</strong>
                <ul class="mb-0 mt-1">
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="form-card mb-4 fade-up">
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-person-badge"></i>
                        <h6>Foto &amp; Informasi Akun</h6>
                    </div>

                    <div class="row g-3 align-items-center mb-2">
                        <div class="col-auto">
                            <div id="fotoPreviewBox" class="rounded-circle overflow-hidden border d-flex align-items-center justify-content-center bg-light" style="width: 96px; height: 96px;">
                                <?php if ($fotoUrl !== ''): ?>
                                    <img
                                        id="fotoPreviewImg"
                                        src="<?= htmlspecialchars($fotoUrl); ?>"
                                        alt="Foto <?= htmlspecialchars($namaUser); ?>"
                                        style="width: 100%; height: 100%; object-fit: cover;"
                                        onerror="this.style.display='none'; document.getElementById('fotoFallbackIcon').classList.remove('d-none');"
                                    >
                                    <i id="fotoFallbackIcon" class="bi bi-person-fill text-primary d-none" style="font-size: 2.5rem;"></i>
                                <?php else: ?>
                                    <img
                                        id="fotoPreviewImg"
                                        src=""
                                        alt="Preview Foto"
                                        class="d-none"
                                        style="width: 100%; height: 100%; object-fit: cover;"
                                    >
                                    <i id="fotoFallbackIcon" class="bi bi-person-fill text-primary" style="font-size: 2.5rem;"></i>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col">
                            <label for="foto" class="form-label">Foto Profil Pasien</label>
                            <input
                                type="file"
                                name="foto"
                                id="foto"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            >
                            <small class="form-text">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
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
                                max="<?= htmlspecialchars($hariIni); ?>"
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
                            <small class="form-text">Minimal 8 karakter.</small>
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

    <?php
    $swalPayload = null;
    if ($sukses !== '') {
        $swalPayload = [
            'title' => 'Berhasil!',
            'text'  => $sukses,
            'icon'  => 'success',
        ];
    } elseif ($gagalSimpan !== '') {
        $swalPayload = [
            'title' => 'Gagal Menyimpan',
            'text'  => $gagalSimpan,
            'icon'  => 'error',
        ];
    }
    ?>
    <div
        id="dashboardFlash"
        data-swal="<?= htmlspecialchars($swalPayload ? json_encode($swalPayload, JSON_UNESCAPED_UNICODE) : '', ENT_QUOTES, 'UTF-8'); ?>"
    ></div>

</main>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputFoto    = document.getElementById('foto');
    const previewImg   = document.getElementById('fotoPreviewImg');
    const fallbackIcon = document.getElementById('fotoFallbackIcon');

    if (inputFoto && previewImg) {
        inputFoto.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file || typeof FileReader !== 'function') return;

            const reader = new FileReader();
            reader.onload = function (e) {
                previewImg.src = e.target.result;
                previewImg.classList.remove('d-none');
                previewImg.style.display = 'block';
                if (fallbackIcon) {
                    fallbackIcon.classList.add('d-none');
                }
            };
            reader.readAsDataURL(file);
        });
    }
});
</script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
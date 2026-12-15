<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('dokter');

$conn     = $GLOBALS['conn'] ?? null;
$baseUrl  = rtrim((string) BASE_URL, '/');
$userId   = (int) ($_SESSION['user_id'] ?? 0);
$dokterId = (int) ($_SESSION['dokter_id'] ?? 0);

if (empty($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_profil'];

$pageTitle  = 'Profil Dokter';
$breadcrumb = 'Lihat dan perbarui informasi akun serta data diri dokter Anda.';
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

function getFotoDokterUrl(string $foto, string $baseUrl): string
{
    $foto = trim($foto);
    if ($foto === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $foto)) {
        return $foto;
    }
    $cleanPath = ltrim($foto, '/');
    if (strpos($cleanPath, 'storage/uploads/dokter/') === 0) {
        return ($baseUrl !== '' ? $baseUrl : '') . '/' . $cleanPath;
    }
    return ($baseUrl !== '' ? $baseUrl : '') . '/storage/uploads/dokter/' . rawurlencode(basename($cleanPath));
}

$namaUser         = (string) ($_SESSION['nama'] ?? '');
$emailUser        = '';
$passwordHashDb   = '';
$spesialisasiNama = '';
$noHp             = '';
$noStr            = '';
$jenisKelamin     = '';
$alamat           = '';
$deskripsi        = '';
$fotoLama         = '';
$kolomUsers       = [];
$kolomDokter      = [];
$errors           = [];
$sukses           = '';
$gagalSimpan      = '';

$uploadDir = __DIR__ . '/../storage/uploads/dokter/';

if ($conn instanceof mysqli && $userId > 0) {
    $kolomUsers  = ambilKolomTabel($conn, 'users');
    $kolomDokter = ambilKolomTabel($conn, 'dokter');

    $stmtU = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ? LIMIT 1");
    if ($stmtU) {
        mysqli_stmt_bind_param($stmtU, "i", $userId);
        mysqli_stmt_execute($stmtU);
        $resU = mysqli_stmt_get_result($stmtU);
        if ($resU && $rowU = mysqli_fetch_assoc($resU)) {
            $namaUser       = (string) ($rowU['nama'] ?? $namaUser);
            $emailUser      = (string) ($rowU['email'] ?? '');
            $passwordHashDb = (string) ($rowU['password'] ?? '');
            if (!empty($rowU['foto'])) {
                $fotoLama = (string) $rowU['foto'];
            }
        }
        mysqli_stmt_close($stmtU);
    }

    $rowD = null;
    if ($dokterId > 0) {
        $stmtD = mysqli_prepare($conn, "SELECT * FROM dokter WHERE id = ? LIMIT 1");
        if ($stmtD) {
            mysqli_stmt_bind_param($stmtD, "i", $dokterId);
            mysqli_stmt_execute($stmtD);
            $resD = mysqli_stmt_get_result($stmtD);
            if ($resD) {
                $rowD = mysqli_fetch_assoc($resD);
            }
            mysqli_stmt_close($stmtD);
        }
    }

    if (!$rowD && in_array('user_id', $kolomDokter, true)) {
        $stmtD = mysqli_prepare($conn, "SELECT * FROM dokter WHERE user_id = ? LIMIT 1");
        if ($stmtD) {
            mysqli_stmt_bind_param($stmtD, "i", $userId);
            mysqli_stmt_execute($stmtD);
            $resD = mysqli_stmt_get_result($stmtD);
            if ($resD) {
                $rowD = mysqli_fetch_assoc($resD);
            }
            mysqli_stmt_close($stmtD);
        }
    }

    if (!$rowD && $emailUser !== '' && in_array('email', $kolomDokter, true)) {
        $stmtD = mysqli_prepare($conn, "SELECT * FROM dokter WHERE email = ? LIMIT 1");
        if ($stmtD) {
            mysqli_stmt_bind_param($stmtD, "s", $emailUser);
            mysqli_stmt_execute($stmtD);
            $resD = mysqli_stmt_get_result($stmtD);
            if ($resD) {
                $rowD = mysqli_fetch_assoc($resD);
            }
            mysqli_stmt_close($stmtD);
        }
    }

    if (!$rowD && $namaUser !== '' && in_array('nama_dokter', $kolomDokter, true)) {
        $stmtD = mysqli_prepare($conn, "SELECT * FROM dokter WHERE nama_dokter = ? LIMIT 1");
        if ($stmtD) {
            mysqli_stmt_bind_param($stmtD, "s", $namaUser);
            mysqli_stmt_execute($stmtD);
            $resD = mysqli_stmt_get_result($stmtD);
            if ($resD) {
                $rowD = mysqli_fetch_assoc($resD);
            }
            mysqli_stmt_close($stmtD);
        }
    }

    if ($rowD) {
        $dokterId              = (int) ($rowD['id'] ?? $dokterId);
        $_SESSION['dokter_id'] = $dokterId;
        $namaUser              = (string) ($rowD['nama_dokter'] ?? $namaUser);
        $noHp                  = (string) ($rowD['no_hp'] ?? $rowD['telepon'] ?? $rowD['no_telepon'] ?? '');
        $noStr                 = (string) ($rowD['no_str'] ?? '');
        $jenisKelamin          = (string) ($rowD['jenis_kelamin'] ?? '');
        $alamat                = (string) ($rowD['alamat'] ?? '');
        $deskripsi             = (string) ($rowD['deskripsi'] ?? '');
        if (!empty($rowD['foto'])) {
            $fotoLama = (string) $rowD['foto'];
        }

        if (!empty($rowD['spesialisasi_id'])) {
            $spId  = (int) $rowD['spesialisasi_id'];
            $stmtS = mysqli_prepare($conn, "SELECT nama_spesialisasi FROM spesialisasi WHERE id = ? LIMIT 1");
            if ($stmtS) {
                mysqli_stmt_bind_param($stmtS, "i", $spId);
                mysqli_stmt_execute($stmtS);
                $resS = mysqli_stmt_get_result($stmtS);
                if ($resS && $rowS = mysqli_fetch_assoc($resS)) {
                    $spesialisasiNama = (string) ($rowS['nama_spesialisasi'] ?? '');
                }
                mysqli_stmt_close($stmtS);
            }
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tokenPost = (string) ($_POST['csrf_token'] ?? '');
        if (!hash_equals($csrfToken, $tokenPost)) {
            $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        }

        $namaInput      = trim((string) ($_POST['nama'] ?? ''));
        $emailInput     = trim((string) ($_POST['email'] ?? ''));
        $hpInput        = trim((string) ($_POST['no_hp'] ?? ''));
        $strInput       = trim((string) ($_POST['no_str'] ?? ''));
        $jkInput        = trim((string) ($_POST['jenis_kelamin'] ?? ''));
        $alamatInput    = trim((string) ($_POST['alamat'] ?? ''));
        $deskripsiInput = trim((string) ($_POST['deskripsi'] ?? ''));
        $passwordLama   = (string) ($_POST['password_lama'] ?? '');
        $passwordBaru   = (string) ($_POST['password_baru'] ?? '');
        $konfirmasiPass = (string) ($_POST['konfirmasi_password'] ?? '');

        if ($namaInput === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        }
        if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email wajib diisi dengan format yang valid.';
        }
        if ($hpInput !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $hpInput)) {
            $errors[] = 'Nomor HP tidak valid.';
        }
        if ($jkInput !== '' && !in_array($jkInput, ['Laki-laki', 'Perempuan'], true)) {
            $errors[] = 'Jenis kelamin tidak valid.';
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

        $namaFileFoto      = $fotoLama;
        $fileTeruploadBaru = null;
        $adaKolomFoto      = in_array('foto', $kolomDokter, true) || in_array('foto', $kolomUsers, true);

        if (
            empty($errors)
            && $adaKolomFoto
            && !empty($_FILES['foto']['name'])
            && (int) $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE
        ) {
            if ((int) $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Gagal mengunggah foto profil.';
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
                    $namaBaru = 'dokter_' . ($dokterId > 0 ? $dokterId : $userId) . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $namaBaru)) {
                        $fileTeruploadBaru = $namaBaru;
                        $namaFileFoto      = $namaBaru;
                    } else {
                        $errors[] = 'Gagal menyimpan file foto profil.';
                    }
                }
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
                if (in_array('foto', $kolomUsers, true) && $fileTeruploadBaru !== null) {
                    $setU[]  = "foto = ?";
                    $typesU .= "s";
                    $valU[]  = $namaFileFoto;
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

                if ($rowD && $dokterId > 0) {
                    $kolHp = in_array('no_hp', $kolomDokter, true)
                        ? 'no_hp'
                        : (in_array('telepon', $kolomDokter, true) ? 'telepon' : '');

                    $setD   = [];
                    $typesD = "";
                    $valD   = [];

                    if (in_array('user_id', $kolomDokter, true) && empty($rowD['user_id'])) {
                        $setD[]  = "user_id = ?";
                        $typesD .= "i";
                        $valD[]  = $userId;
                    }
                    if (in_array('nama_dokter', $kolomDokter, true)) {
                        $setD[]  = "nama_dokter = ?";
                        $typesD .= "s";
                        $valD[]  = $namaInput;
                    }
                    if (in_array('email', $kolomDokter, true)) {
                        $setD[]  = "email = ?";
                        $typesD .= "s";
                        $valD[]  = $emailInput;
                    }
                    if ($kolHp !== '') {
                        $setD[]  = "`{$kolHp}` = ?";
                        $typesD .= "s";
                        $valD[]  = $hpInput !== '' ? $hpInput : null;
                    }
                    if (in_array('no_str', $kolomDokter, true)) {
                        $setD[]  = "no_str = ?";
                        $typesD .= "s";
                        $valD[]  = $strInput !== '' ? $strInput : null;
                    }
                    if (in_array('jenis_kelamin', $kolomDokter, true)) {
                        $setD[]  = "jenis_kelamin = ?";
                        $typesD .= "s";
                        $valD[]  = $jkInput !== '' ? $jkInput : null;
                    }
                    if (in_array('alamat', $kolomDokter, true)) {
                        $setD[]  = "alamat = ?";
                        $typesD .= "s";
                        $valD[]  = $alamatInput !== '' ? $alamatInput : null;
                    }
                    if (in_array('deskripsi', $kolomDokter, true)) {
                        $setD[]  = "deskripsi = ?";
                        $typesD .= "s";
                        $valD[]  = $deskripsiInput !== '' ? $deskripsiInput : null;
                    }
                    if (in_array('foto', $kolomDokter, true) && $fileTeruploadBaru !== null) {
                        $setD[]  = "foto = ?";
                        $typesD .= "s";
                        $valD[]  = $namaFileFoto;
                    }

                    if (!empty($setD)) {
                        $typesD .= "i";
                        $valD[]  = $dokterId;
                        $stmtUpD = mysqli_prepare($conn, "UPDATE dokter SET " . implode(", ", $setD) . " WHERE id = ?");
                        if (!$stmtUpD) {
                            throw new Exception('Gagal menyiapkan pembaruan profil dokter.');
                        }
                        mysqli_stmt_bind_param($stmtUpD, $typesD, ...$valD);
                        if (!mysqli_stmt_execute($stmtUpD)) {
                            mysqli_stmt_close($stmtUpD);
                            throw new Exception('Gagal memperbarui data profil dokter.');
                        }
                        mysqli_stmt_close($stmtUpD);
                    }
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
                $noHp             = $hpInput;
                $noStr            = $strInput;
                $jenisKelamin     = $jkInput;
                $alamat           = $alamatInput;
                $deskripsi        = $deskripsiInput;
                $fotoLama         = $namaFileFoto;
                $sukses           = 'Profil dokter berhasil diperbarui.';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                if ($fileTeruploadBaru !== null && is_file($uploadDir . $fileTeruploadBaru)) {
                    @unlink($uploadDir . $fileTeruploadBaru);
                }
                $pesanGagal  = $e->getMessage() ?: 'Profil dokter gagal diperbarui.';
                $gagalSimpan = $pesanGagal;
                $errors[]    = $pesanGagal;
            }
        }
    }
}

$fotoUrl = getFotoDokterUrl($fotoLama, $baseUrl);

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
                <h2>Profil Dokter</h2>
                <p>Kelola informasi akun, foto profil, data diri dokter, dan keamanan kata sandi Anda.</p>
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

                        <?php if ((!empty($kolomDokter) && in_array('foto', $kolomDokter, true)) || (!empty($kolomUsers) && in_array('foto', $kolomUsers, true))): ?>
                            <div class="col">
                                <label for="foto" class="form-label">Foto Profil Dokter</label>
                                <input
                                    type="file"
                                    name="foto"
                                    id="foto"
                                    class="form-control"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                >
                                <small class="form-text">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>
                            </div>
                        <?php endif; ?>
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
                        <h6>Informasi Pribadi Dokter</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="spesialisasi" class="form-label">Spesialisasi</label>
                            <input
                                type="text"
                                id="spesialisasi"
                                class="form-control"
                                value="<?= htmlspecialchars($spesialisasiNama !== '' ? $spesialisasiNama : 'Dokter Umum'); ?>"
                                readonly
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

                        <?php if (!empty($kolomDokter) && in_array('no_str', $kolomDokter, true)): ?>
                            <div class="col-md-6">
                                <label for="no_str" class="form-label">Nomor STR</label>
                                <input
                                    type="text"
                                    name="no_str"
                                    id="no_str"
                                    class="form-control"
                                    placeholder="Masukkan nomor STR"
                                    value="<?= htmlspecialchars($noStr); ?>"
                                >
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($kolomDokter) && in_array('jenis_kelamin', $kolomDokter, true)): ?>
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
                        <?php endif; ?>

                        <?php if (!empty($kolomDokter) && in_array('alamat', $kolomDokter, true)): ?>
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
                        <?php endif; ?>

                        <?php if (!empty($kolomDokter) && in_array('deskripsi', $kolomDokter, true)): ?>
                            <div class="col-12">
                                <label for="deskripsi" class="form-label">Deskripsi / Profil Singkat</label>
                                <textarea
                                    name="deskripsi"
                                    id="deskripsi"
                                    class="form-control"
                                    rows="3"
                                    placeholder="Tuliskan pengalaman atau profil singkat praktik Anda"
                                ><?= htmlspecialchars($deskripsi); ?></textarea>
                            </div>
                        <?php endif; ?>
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
                    <a href="<?= htmlspecialchars($baseUrl); ?>/dokter/dashboard.php" class="btn-outline-custom">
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
        data-swal="<?= htmlspecialchars($swalPayload ? json_encode($swalPayload, JSON_UNESCAPED_UNICODE) : '', ENT_QUOTES, 'UTF-8'); ?>"></div>

</main>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputFoto = document.getElementById('foto');
    const previewImg = document.getElementById('fotoPreviewImg');
    const fallbackIcon = document.getElementById('fotoFallbackIcon');

    if (inputFoto && previewImg) {
        inputFoto.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;

            const fileReaderClass = window['FileReader'];
            if (typeof fileReaderClass !== 'function') return;

            const reader = new fileReaderClass();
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
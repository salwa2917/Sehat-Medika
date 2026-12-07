<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'dokter';

$spesialisasiList = [];
$querySpesialisasi = mysqli_query(
    $conn,
    "SELECT id, nama_spesialisasi FROM spesialisasi ORDER BY nama_spesialisasi ASC"
);
if ($querySpesialisasi) {
    while ($row = mysqli_fetch_assoc($querySpesialisasi)) {
        $spesialisasiList[] = $row;
    }
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$totalNotifikasi = 0;

$stmtNotif = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ? AND status = 'belum_dibaca'"
);
if ($stmtNotif) {
    mysqli_stmt_bind_param($stmtNotif, "i", $userId);
    mysqli_stmt_execute($stmtNotif);
    $dataNotif = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtNotif));
    $totalNotifikasi = (int) ($dataNotif['total'] ?? 0);
    mysqli_stmt_close($stmtNotif);
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_dokter = trim($_POST['nama_dokter'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
    $spesialisasi_id = filter_input(INPUT_POST, 'spesialisasi_id', FILTER_VALIDATE_INT);
    $no_hp = trim($_POST['no_hp'] ?? '');
    $status = $_POST['status'] ?? 'aktif';
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $namaFoto = null;

    if ($nama_dokter === '') {
        $error = 'Nama dokter wajib diisi.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email dokter wajib diisi dengan format yang valid.';
    } elseif ($password === '' || strlen($password) < 6) {
        $error = 'Password wajib diisi minimal 6 karakter.';
    } elseif ($jenis_kelamin !== '' && !in_array($jenis_kelamin, ['Laki-laki', 'Perempuan'], true)) {
        $error = 'Jenis kelamin tidak valid.';
    } elseif ($spesialisasi_id !== null && $spesialisasi_id !== false && $spesialisasi_id < 1) {
        $error = 'Spesialisasi tidak valid.';
    } elseif ($no_hp !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $no_hp)) {
        $error = 'Nomor HP tidak valid.';
    } elseif (!in_array($status, ['aktif', 'nonaktif'], true)) {
        $error = 'Status dokter tidak valid.';
    }

    $spesialisasiSimpan = ($spesialisasi_id && $spesialisasi_id > 0) ? $spesialisasi_id : null;

    if ($error === '') {
        $cekEmail = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($cekEmail, "s", $email);
        mysqli_stmt_execute($cekEmail);
        if (mysqli_stmt_get_result($cekEmail)->num_rows > 0) {
            $error = 'Email sudah terdaftar pada akun lain.';
        }
        mysqli_stmt_close($cekEmail);
    }

    if ($error === '' && $spesialisasiSimpan !== null) {
        $cekSpec = mysqli_prepare($conn, "SELECT id FROM spesialisasi WHERE id = ?");
        mysqli_stmt_bind_param($cekSpec, "i", $spesialisasiSimpan);
        mysqli_stmt_execute($cekSpec);
        if (mysqli_stmt_get_result($cekSpec)->num_rows === 0) {
            $error = 'Spesialisasi yang dipilih tidak ditemukan.';
        }
        mysqli_stmt_close($cekSpec);
    }

    if ($error === '' && !empty($_FILES['foto']['name'])) {
        if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Gagal mengunggah foto dokter.';
        } else {
            $maxSize = 2 * 1024 * 1024;
            if ($_FILES['foto']['size'] > $maxSize) {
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
                    $uploadDir = __DIR__ . '/../../storage/uploads/dokter/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0775, true);
                    }

                    $namaFoto = 'dokter_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMime[$mimeType];
                    $tujuan = $uploadDir . $namaFoto;

                    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $tujuan)) {
                        $error = 'Gagal menyimpan file foto ke server.';
                        $namaFoto = null;
                    }
                }
            }
        }
    }

    if ($error === '') {
        mysqli_begin_transaction($conn);

        try {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $roleDokter = 'dokter';

            // 1. Insert ke tabel dokter (tanpa user_id karena relasi ada di users.dokter_id)
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO dokter (spesialisasi_id, nama_dokter, foto, no_hp, jenis_kelamin, deskripsi, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            if (!$stmt) {
                throw new Exception('Gagal menyiapkan query data dokter.');
            }

            $jkSimpan = $jenis_kelamin !== '' ? $jenis_kelamin : null;
            $noHpSimpan = $no_hp !== '' ? $no_hp : null;
            $deskripsiSimpan = $deskripsi !== '' ? $deskripsi : null;

            mysqli_stmt_bind_param(
                $stmt,
                "issssss",
                $spesialisasiSimpan,
                $nama_dokter,
                $namaFoto,
                $noHpSimpan,
                $jkSimpan,
                $deskripsiSimpan,
                $status
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Gagal menyimpan data dokter.');
            }
            $dokterId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            // 2. Insert ke tabel users dengan dokter_id terhubung ke dokter.id
            $stmtUser = mysqli_prepare(
                $conn,
                "INSERT INTO users (nama, email, password, role, dokter_id) VALUES (?, ?, ?, ?, ?)"
            );
            if (!$stmtUser) {
                throw new Exception('Gagal menyiapkan query akun user dokter.');
            }

            mysqli_stmt_bind_param($stmtUser, "ssssi", $nama_dokter, $email, $passwordHash, $roleDokter, $dokterId);
            if (!mysqli_stmt_execute($stmtUser)) {
                throw new Exception('Gagal membuat akun user dokter.');
            }
            mysqli_stmt_close($stmtUser);

            mysqli_commit($conn);

            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Data dokter dan akun login berhasil ditambahkan.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if ($namaFoto && is_file(__DIR__ . '/../../storage/uploads/dokter/' . $namaFoto)) {
                @unlink(__DIR__ . '/../../storage/uploads/dokter/' . $namaFoto);
            }
            $error = 'Terjadi kesalahan saat menyimpan data dokter.';
        }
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
                <h2>Tambah Dokter</h2>
                <p>Tambahkan informasi dokter dan akun login baru di Sehat Medika.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST" enctype="multipart/form-data">

                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-person-badge"></i>
                        <h6>Informasi Dokter &amp; Akun Login</h6>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Dokter <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="nama_dokter"
                                class="form-control"
                                value="<?= htmlspecialchars($_POST['nama_dokter'] ?? ''); ?>"
                                placeholder="Contoh: dr. Naren, Sp.PD"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label d-block">Jenis Kelamin</label>
                            <?php $jkDipilih = $_POST['jenis_kelamin'] ?? ''; ?>
                            <div class="jk-radio-group">
                                <label class="jk-radio-option" for="tambah_dokter_jk_laki">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="tambah_dokter_jk_laki"
                                        value="Laki-laki"
                                        <?= ($jkDipilih === 'Laki-laki') ? 'checked' : ''; ?>
                                    >
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-male"></i>
                                        <span>Laki-laki</span>
                                    </span>
                                </label>

                                <label class="jk-radio-option" for="tambah_dokter_jk_perempuan">
                                    <input
                                        type="radio"
                                        name="jenis_kelamin"
                                        id="tambah_dokter_jk_perempuan"
                                        value="Perempuan"
                                        <?= ($jkDipilih === 'Perempuan') ? 'checked' : ''; ?>
                                    >
                                    <span class="jk-radio-card">
                                        <i class="bi bi-gender-female"></i>
                                        <span>Perempuan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Email Login <span class="text-danger">*</span></label>
                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>"
                                placeholder="Contoh: dokter.naren@sehatmedika.id"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="tambah_dokter_password" class="form-label">Password <span class="text-danger">*</span></label>
                            <div class="password-input-wrap">
                                <input
                                    type="password"
                                    name="password"
                                    id="tambah_dokter_password"
                                    class="form-control"
                                    placeholder="Minimal 6 karakter"
                                    minlength="6"
                                    required
                                >
                                <button
                                    type="button"
                                    class="password-toggle-btn"
                                    data-toggle-password="#tambah_dokter_password"
                                    aria-label="Tampilkan kata sandi"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Spesialisasi</label>
                            <select name="spesialisasi_id" class="form-select">
                                <option value="">Belum ditentukan</option>
                                <?php foreach ($spesialisasiList as $spec): ?>
                                    <option
                                        value="<?= (int) $spec['id']; ?>"
                                        <?= ((int) ($_POST['spesialisasi_id'] ?? 0) === (int) $spec['id']) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($spec['nama_spesialisasi']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nomor HP</label>
                            <input
                                type="tel"
                                name="no_hp"
                                class="form-control"
                                value="<?= htmlspecialchars($_POST['no_hp'] ?? ''); ?>"
                                placeholder="Contoh: 087890123427"
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="aktif" <?= (($_POST['status'] ?? 'aktif') === 'aktif') ? 'selected' : ''; ?>>Aktif</option>
                                <option value="nonaktif" <?= (($_POST['status'] ?? '') === 'nonaktif') ? 'selected' : ''; ?>>Nonaktif</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Foto Dokter</label>
                            <input
                                type="file"
                                name="foto"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            >
                            <small class="form-text">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Deskripsi</label>
                            <textarea
                                name="deskripsi"
                                class="form-control"
                                rows="4"
                                placeholder="Tuliskan keterangan singkat atau profil dokter..."
                            ><?= htmlspecialchars($_POST['deskripsi'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Dokter
                    </button>
                </div>

            </form>
        </div>

    </section>

</main>

<script src="<?= htmlspecialchars($baseUrl); ?>/assets/js/show-password.js"></script>
<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
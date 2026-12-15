<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activeMenu = 'jadwal';
$daftarHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$jamOperasionalMulai = '08:00';
$jamOperasionalSelesai = '16:00';

// daftar dokter
$dokterList = [];
$queryDokter = mysqli_query(
    $conn,
    "SELECT d.id, d.nama_dokter, s.nama_spesialisasi
     FROM dokter d
     LEFT JOIN spesialisasi s ON d.spesialisasi_id = s.id
     ORDER BY d.nama_dokter ASC"
);
if ($queryDokter) {
    while ($row = mysqli_fetch_assoc($queryDokter)) {
        $dokterList[] = $row;
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dokter_id   = filter_input(INPUT_POST, 'dokter_id', FILTER_VALIDATE_INT);
    $hari        = trim($_POST['hari'] ?? '');
    $jam_mulai   = substr(trim($_POST['jam_mulai'] ?? ''), 0, 5);
    $jam_selesai = substr(trim($_POST['jam_selesai'] ?? ''), 0, 5);
    $kuota       = filter_input(INPUT_POST, 'kuota', FILTER_VALIDATE_INT);
    $status      = $_POST['status'] ?? 'tersedia';

    if (!$dokter_id || $dokter_id < 1) {
        $error = 'Silakan pilih dokter terlebih dahulu.';
    } elseif (!in_array($hari, $daftarHari, true)) {
        $error = 'Hari praktik tidak valid.';
    } elseif ($jam_mulai === '' || $jam_selesai === '') {
        $error = 'Jam mulai dan jam selesai wajib diisi.';
    } elseif ($jam_mulai < $jamOperasionalMulai || $jam_selesai > $jamOperasionalSelesai) {
        $error = 'Jam praktik harus berada dalam jam operasional klinik (08:00 - 16:00 WIB).';
    } elseif ($jam_selesai <= $jam_mulai) {
        $error = 'Jam selesai harus lebih besar dari jam mulai.';
    } elseif ($kuota === false || $kuota === null || $kuota < 1) {
        $error = 'Kuota pasien minimal 1.';
    } elseif (!in_array($status, ['tersedia', 'tidak_tersedia'], true)) {
        $error = 'Pilihan status jadwal tidak sesuai.';
    }

    // cek apakah dokter dengan ID tersebut ada
    if ($error === '') {
        $cekDokter = mysqli_prepare($conn, "SELECT id FROM dokter WHERE id = ?");
        mysqli_stmt_bind_param($cekDokter, "i", $dokter_id);
        mysqli_stmt_execute($cekDokter);
        if (mysqli_stmt_get_result($cekDokter)->num_rows === 0) {
            $error = 'Data dokter tidak ditemukan.';
        }
        mysqli_stmt_close($cekDokter);
    }

    // cek jadwal dokter bentrok dengan jadwal dokter lain pada hari dan waktu yang sama
    if ($error === '') {
        $jamMulaiDb   = $jam_mulai . ':00';
        $jamSelesaiDb = $jam_selesai . ':00';

        $cekBentrok = mysqli_prepare(
            $conn,
            "SELECT id FROM jadwal_dokter
             WHERE dokter_id = ?
               AND hari = ?
               AND jam_mulai < ?
               AND jam_selesai > ?"
        );
        mysqli_stmt_bind_param($cekBentrok, "isss", $dokter_id, $hari, $jamSelesaiDb, $jamMulaiDb);
        mysqli_stmt_execute($cekBentrok);
        if (mysqli_stmt_get_result($cekBentrok)->num_rows > 0) {
            $error = 'Jadwal bentrok dengan jadwal dokter lain pada hari dan rentang waktu yang sama.';
        }
        mysqli_stmt_close($cekBentrok);
    }

    if ($error === '') {
        $jamMulaiDb   = $jam_mulai . ':00';
        $jamSelesaiDb = $jam_selesai . ':00';

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO jadwal_dokter (dokter_id, hari, jam_mulai, jam_selesai, kuota, status)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "isssis",
            $dokter_id,
            $hari,
            $jamMulaiDb,
            $jamSelesaiDb,
            $kuota,
            $status
        );

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Jadwal dokter berhasil ditambahkan.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        }

        mysqli_stmt_close($stmt);
        $error = 'Jadwal dokter gagal disimpan. Silakan coba kembali.';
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
                <h2>Tambah Jadwal Dokter</h2>
                <p>Atur hari, jam praktik (08:00 – 16:00 WIB), kuota pasien, dan status ketersediaan dokter.</p>
            </div>
        </div>

        <div class="form-card fade-up">
            <form method="POST">
                <div class="form-section">
                    <div class="form-section-title">
                        <i class="bi bi-calendar-week"></i>
                        <h6>Informasi Jadwal Praktik</h6>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Dokter</label>
                            <select name="dokter_id" class="form-select" required>
                                <option value="">Pilih dokter</option>
                                <?php foreach ($dokterList as $dok): ?>
                                    <option
                                        value="<?= (int) $dok['id']; ?>"
                                        <?= ((int) ($_POST['dokter_id'] ?? 0) === (int) $dok['id']) ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($dok['nama_dokter']); ?>
                                        <?= !empty($dok['nama_spesialisasi']) ? ' (' . htmlspecialchars($dok['nama_spesialisasi']) . ')' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Hari Praktik</label>
                            <select name="hari" class="form-select" required>
                                <option value="">Pilih hari</option>
                                <?php foreach ($daftarHari as $h): ?>
                                    <option
                                        value="<?= htmlspecialchars($h); ?>"
                                        <?= (($_POST['hari'] ?? '') === $h) ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($h); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Mulai</label>
                            <input
                                type="time"
                                name="jam_mulai"
                                class="form-control"
                                min="08:00"
                                max="16:00"
                                value="<?= htmlspecialchars(substr((string) ($_POST['jam_mulai'] ?? '08:00'), 0, 5)); ?>"
                                required>
                            <small class="form-text text-muted">Jam operasional klinik: 08:00 – 16:00 WIB.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Selesai</label>
                            <input
                                type="time"
                                name="jam_selesai"
                                class="form-control"
                                min="08:00"
                                max="16:00"
                                value="<?= htmlspecialchars(substr((string) ($_POST['jam_selesai'] ?? ''), 0, 5)); ?>"
                                required>
                            <small class="form-text text-muted">Maksimal pukul 16:00 WIB.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kuota Pasien</label>
                            <input
                                type="number"
                                name="kuota"
                                class="form-control"
                                min="1"
                                value="<?= htmlspecialchars($_POST['kuota'] ?? '20'); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status Jadwal</label>
                            <select name="status" class="form-select" required>
                                <option value="tersedia" <?= (($_POST['status'] ?? 'tersedia') === 'tersedia') ? 'selected' : ''; ?>>Tersedia</option>
                                <option value="tidak_tersedia" <?= (($_POST['status'] ?? '') === 'tidak_tersedia') ? 'selected' : ''; ?>>Tidak Tersedia</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-outline-custom">Batal</a>

                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-save"></i>
                        Simpan Jadwal
                    </button>
                </div>
            </form>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
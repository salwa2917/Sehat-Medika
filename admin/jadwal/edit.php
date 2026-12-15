<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM jadwal_dokter WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$jadwal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$jadwal) {
    header("Location: index.php");
    exit;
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
        $error = 'Dokter wajib dipilih.';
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
        $error = 'Status jadwal tidak valid.';
    }

    if ($error === '') {
        $cekDokter = mysqli_prepare($conn, "SELECT id FROM dokter WHERE id = ?");
        mysqli_stmt_bind_param($cekDokter, "i", $dokter_id);
        mysqli_stmt_execute($cekDokter);
        if (mysqli_stmt_get_result($cekDokter)->num_rows === 0) {
            $error = 'Data dokter tidak ditemukan.';
        }
        mysqli_stmt_close($cekDokter);
    }

    if ($error === '') {
        $jamMulaiDb   = $jam_mulai . ':00';
        $jamSelesaiDb = $jam_selesai . ':00';

        $cekBentrok = mysqli_prepare(
            $conn,
            "SELECT id FROM jadwal_dokter
             WHERE dokter_id = ?
               AND hari = ?
               AND id != ?
               AND jam_mulai < ?
               AND jam_selesai > ?"
        );
        mysqli_stmt_bind_param($cekBentrok, "isiss", $dokter_id, $hari, $id, $jamSelesaiDb, $jamMulaiDb);
        mysqli_stmt_execute($cekBentrok);
        if (mysqli_stmt_get_result($cekBentrok)->num_rows > 0) {
            $error = 'Jadwal bertabrakan dengan jadwal dokter lain pada hari dan rentang jam tersebut.';
        }
        mysqli_stmt_close($cekBentrok);
    }

    if ($error === '') {
        $jamMulaiDb   = $jam_mulai . ':00';
        $jamSelesaiDb = $jam_selesai . ':00';

        $update = mysqli_prepare(
            $conn,
            "UPDATE jadwal_dokter
             SET dokter_id = ?, hari = ?, jam_mulai = ?, jam_selesai = ?, kuota = ?, status = ?
             WHERE id = ?"
        );
        mysqli_stmt_bind_param(
            $update,
            "isssisi",
            $dokter_id,
            $hari,
            $jamMulaiDb,
            $jamSelesaiDb,
            $kuota,
            $status,
            $id
        );

        if (mysqli_stmt_execute($update)) {
            mysqli_stmt_close($update);
            $_SESSION['swal'] = [
                'title' => 'Berhasil!',
                'text'  => 'Jadwal dokter berhasil diperbarui.',
                'icon'  => 'success',
            ];
            header("Location: index.php");
            exit;
        }

        mysqli_stmt_close($update);
        $error = 'Jadwal dokter gagal diperbarui. Silakan coba kembali.';
    }

    if ($error !== '') {
        $_SESSION['swal'] = [
            'title'       => 'Gagal Memperbarui',
            'text'        => $error,
            'icon'        => 'error',
            'confirmText' => 'Coba Lagi',
        ];
    }

    $jadwal['dokter_id']   = $dokter_id;
    $jadwal['hari']        = $hari;
    $jadwal['jam_mulai']   = $jam_mulai;
    $jadwal['jam_selesai'] = $jam_selesai;
    $jadwal['kuota']       = $kuota;
    $jadwal['status']      = $status;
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
                <h2>Edit Jadwal Dokter</h2>
                <p>Perbarui waktu praktik (08:00 – 16:00 WIB), kuota pasien, atau status jadwal.</p>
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
                                        <?= ((int) ($jadwal['dokter_id'] ?? 0) === (int) $dok['id']) ? 'selected' : ''; ?>>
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
                                        <?= (($jadwal['hari'] ?? '') === $h) ? 'selected' : ''; ?>>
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
                                value="<?= htmlspecialchars(substr((string) ($jadwal['jam_mulai'] ?? ''), 0, 5)); ?>"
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
                                value="<?= htmlspecialchars(substr((string) ($jadwal['jam_selesai'] ?? ''), 0, 5)); ?>"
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
                                value="<?= htmlspecialchars((string) ($jadwal['kuota'] ?? '1')); ?>"
                                required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status Jadwal</label>
                            <select name="status" class="form-select" required>
                                <option value="tersedia" <?= (($jadwal['status'] ?? 'tersedia') === 'tersedia') ? 'selected' : ''; ?>>Tersedia</option>
                                <option value="tidak_tersedia" <?= (($jadwal['status'] ?? '') === 'tidak_tersedia') ? 'selected' : ''; ?>>Tidak Tersedia</option>
                            </select>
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

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
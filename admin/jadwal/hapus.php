<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_jadwal'])) {
    $_SESSION['csrf_jadwal'] = bin2hex(random_bytes(32));
}

// PROSES HAPUS JIKA REQUEST POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_jadwal'] ?? '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
        $_SESSION['swal'] = [
            'title' => 'Akses Ditolak',
            'text'  => 'Token keamanan tidak valid. Silakan coba lagi.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        header("Location: index.php");
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT id FROM jadwal_dokter WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $jadwal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$jadwal) {
        header("Location: index.php");
        exit;
    }

    // CEK APAKAH JADWAL MASIH DIGUNAKAN DI JANJI TEMU
    $cekJanji = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM janji_temu WHERE jadwal_id = ?"
    );

    if (!$cekJanji) {
        $_SESSION['swal'] = [
            'title' => 'Gagal Memproses',
            'text'  => 'Terjadi kendala saat memeriksa keterkaitan data janji temu.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    mysqli_stmt_bind_param($cekJanji, "i", $id);
    mysqli_stmt_execute($cekJanji);
    $jumlahJanji = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekJanji))['total'] ?? 0);
    mysqli_stmt_close($cekJanji);

    if ($jumlahJanji > 0) {
        $_SESSION['swal'] = [
            'title' => 'Tidak Bisa Dihapus',
            'text'  => 'Jadwal tidak dapat dihapus karena masih digunakan pada data janji temu.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    mysqli_begin_transaction($conn);

    try {
        $hapus = mysqli_prepare($conn, "DELETE FROM jadwal_dokter WHERE id = ?");
        mysqli_stmt_bind_param($hapus, "i", $id);

        if (!mysqli_stmt_execute($hapus)) {
            mysqli_stmt_close($hapus);
            throw new Exception('Gagal menghapus jadwal dokter.');
        }
        mysqli_stmt_close($hapus);

        mysqli_commit($conn);
        $_SESSION['csrf_jadwal'] = bin2hex(random_bytes(32));

        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Jadwal dokter berhasil dihapus.',
            'icon'  => 'success',
        ];
        header("Location: index.php");
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan. Silakan coba kembali.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }
}

// JIKA DIAKSES LANGSUNG LEWAT GET (BUKAN DI-INCLUDE DARI INDEX.PHP)
if (basename($_SERVER['PHP_SELF']) === 'hapus.php') {
    header("Location: index.php");
    exit;
}
?>

<!-- MODAL KONFIRMASI HAPUS JADWAL DOKTER -->
<div class="modal fade" id="modalHapusJadwal" tabindex="-1" aria-labelledby="modalHapusJadwalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusJadwalLabel">Hapus Jadwal Dokter?</h5>
                <p class="text-muted small mb-4">
                    Apakah kamu yakin ingin menghapus jadwal praktik berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Dokter</label>
                    <strong id="hapusNamaDokterJadwal">-</strong>

                    <hr class="my-2">

                    <label>Hari & Jam Praktik</label>
                    <strong id="hapusWaktuJadwal">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Jadwal praktik akan dihapus permanen. Jadwal yang sudah tercatat pada janji temu tidak dapat dihapus.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal']); ?>">
                    <input type="hidden" name="id" id="hapusIdJadwal" value="">

                    <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn btn-danger rounded-3 px-4 py-2 fw-bold" style="font-size:12px;">
                        <i class="bi bi-trash me-1"></i> Ya, Hapus
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>
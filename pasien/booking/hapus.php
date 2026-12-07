<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('pasien');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_booking_pasien'])) {
    $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_booking_pasien'] ?? '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
        $_SESSION['swal'] = [
            'title' => 'Akses Ditolak',
            'text'  => 'Token keamanan tidak valid. Silakan coba lagi.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $pasienId = 0;
    $stmtPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE user_id = ? LIMIT 1");
    if ($stmtPasien) {
        mysqli_stmt_bind_param($stmtPasien, "i", $userId);
        mysqli_stmt_execute($stmtPasien);
        $dataPasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
        $pasienId = (int) ($dataPasien['id'] ?? 0);
        mysqli_stmt_close($stmtPasien);
    }

    if (!$id || $id < 1 || $pasienId < 1) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Valid',
            'text'  => 'ID booking tidak ditemukan.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }

    $stmt = mysqli_prepare($conn, 'SELECT id, status FROM janji_temu WHERE id = ? AND pasien_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $id, $pasienId);
    mysqli_stmt_execute($stmt);
    $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$booking) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Ditemukan',
            'text'  => 'Data booking tidak ditemukan atau bukan milik Anda.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }

    if (!in_array(($booking['status'] ?? ''), ['menunggu', 'disetujui'], true)) {
        $_SESSION['swal'] = [
            'title' => 'Tidak Dapat Dihapus',
            'text'  => 'Booking yang sudah masuk tahap pemeriksaan atau selesai tidak dapat dihapus.',
            'icon'  => 'warning',
        ];
        header('Location: index.php');
        exit;
    }

    $hapus = mysqli_prepare($conn, 'DELETE FROM janji_temu WHERE id = ? AND pasien_id = ?');
    if ($hapus && mysqli_stmt_bind_param($hapus, 'ii', $id, $pasienId) && mysqli_stmt_execute($hapus)) {
        mysqli_stmt_close($hapus);
        $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Booking Anda berhasil dihapus.',
            'icon'  => 'success',
        ];
    } else {
        if ($hapus) {
            mysqli_stmt_close($hapus);
        }
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan saat menghapus data booking.',
            'icon'  => 'error',
        ];
    }

    header('Location: index.php');
    exit;
}

if (basename($_SERVER['PHP_SELF']) === 'hapus.php') {
    header('Location: index.php');
    exit;
}
?>

<!-- MODAL KONFIRMASI HAPUS BOOKING PASIEN -->
<div class="modal fade" id="modalHapusBookingPasien" tabindex="-1" aria-labelledby="modalHapusBookingPasienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusBookingPasienLabel">Hapus Booking?</h5>
                <p class="text-muted small mb-4">
                    Apakah kamu yakin ingin menghapus data booking berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Pasien &amp; Dokter</label>
                    <strong id="hapusInfoBooking">-</strong>

                    <hr class="my-2">

                    <label>Jadwal Kunjungan</label>
                    <strong id="hapusJadwalBooking">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data booking yang dihapus tidak dapat dikembalikan. Booking yang sudah masuk pemeriksaan atau selesai tidak dapat dihapus.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">
                    <input type="hidden" name="id" id="hapusIdBooking" value="">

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

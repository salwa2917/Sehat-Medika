<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pembayaran'])) {
    $_SESSION['csrf_pembayaran'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_pembayaran'] ?? '';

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
    if (!$id || $id < 1) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Valid',
            'text'  => 'ID pembayaran tidak ditemukan.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }

    $stmt = mysqli_prepare($conn, 'SELECT id, janji_temu_id FROM pembayaran WHERE id = ?');
    if (!$stmt) {
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan saat memproses data pembayaran.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $pembayaran = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$pembayaran) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Ditemukan',
            'text'  => 'Data pembayaran sudah tidak ada.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }

    mysqli_begin_transaction($conn);

    try {
        $hapus = mysqli_prepare($conn, 'DELETE FROM pembayaran WHERE id = ?');
        if (!$hapus) {
            throw new Exception('Gagal menyiapkan query hapus pembayaran.');
        }

        mysqli_stmt_bind_param($hapus, 'i', $id);
        if (!mysqli_stmt_execute($hapus)) {
            mysqli_stmt_close($hapus);
            throw new Exception('Gagal menghapus data pembayaran.');
        }
        mysqli_stmt_close($hapus);

        $janjiId = (int) ($pembayaran['janji_temu_id'] ?? 0);
        if ($janjiId > 0) {
            $updJanji = mysqli_prepare(
                $conn,
                "UPDATE janji_temu SET status = 'menunggu_pembayaran' WHERE id = ? AND status = 'selesai'"
            );
            if ($updJanji) {
                mysqli_stmt_bind_param($updJanji, 'i', $janjiId);
                mysqli_stmt_execute($updJanji);
                mysqli_stmt_close($updJanji);
            }
        }

        mysqli_commit($conn);
        $_SESSION['csrf_pembayaran'] = bin2hex(random_bytes(32));

        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Data pembayaran berhasil dihapus.',
            'icon'  => 'success',
        ];
        header('Location: index.php');
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan saat menghapus data pembayaran.',
            'icon'  => 'error',
        ];
        header('Location: index.php');
        exit;
    }
}

if (basename($_SERVER['PHP_SELF']) === 'hapus.php') {
    header('Location: index.php');
    exit;
}
?>

<!-- MODAL KONFIRMASI HAPUS PEMBAYARAN -->
<div class="modal fade" id="modalHapusPembayaran" tabindex="-1" aria-labelledby="modalHapusPembayaranLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusPembayaranLabel">Hapus Data Pembayaran?</h5>
                <p class="text-muted small mb-4">
                    Apakah kamu yakin ingin menghapus data pembayaran berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Pasien &amp; Dokter</label>
                    <strong id="hapusInfoPembayaran">-</strong>

                    <hr class="my-2">

                    <label>Jumlah Pembayaran</label>
                    <strong id="hapusJumlahPembayaran">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data pembayaran yang dihapus tidak dapat dikembalikan.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_pembayaran']); ?>">
                    <input type="hidden" name="id" id="hapusIdPembayaran" value="">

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
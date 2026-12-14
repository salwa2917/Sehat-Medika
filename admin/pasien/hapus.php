<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pasien'])) {
    $_SESSION['csrf_pasien'] = bin2hex(random_bytes(32));
}

$uploadDir = __DIR__ . '/../../storage/uploads/pasien/';

// PROSES HAPUS JIKA REQUEST POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_pasien'] ?? '';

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

    $stmt = mysqli_prepare(
        $conn,
        "SELECT p.id, p.user_id, p.foto
         FROM pasien p
         WHERE p.id = ?"
    );
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$pasien) {
        header("Location: index.php");
        exit;
    }

    // CEK RIWAYAT JANJI TEMU
    $cek = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM janji_temu WHERE pasien_id = ?"
    );
    mysqli_stmt_bind_param($cek, "i", $id);
    mysqli_stmt_execute($cek);
    $jumlahJanji = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))['total'] ?? 0);
    mysqli_stmt_close($cek);

    if ($jumlahJanji > 0) {
        $_SESSION['swal'] = [
            'title' => 'Tidak Bisa Dihapus',
            'text'  => 'Pasien tidak dapat dihapus karena memiliki riwayat janji temu.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    mysqli_begin_transaction($conn);

    try {
        $hapus = mysqli_prepare($conn, "DELETE FROM users WHERE id = ?");
        mysqli_stmt_bind_param($hapus, "i", $pasien['user_id']);

        if (!mysqli_stmt_execute($hapus)) {
            throw new Exception('Gagal menghapus akun pasien.');
        }
        mysqli_stmt_close($hapus);

        mysqli_commit($conn);

        $fotoHapus = trim((string) ($pasien['foto'] ?? ''));
        if ($fotoHapus !== '' && !preg_match('#^https?://#i', $fotoHapus)) {
            $pathFoto = $uploadDir . basename($fotoHapus);
            if (is_file($pathFoto)) {
                @unlink($pathFoto);
            }
        }

        $_SESSION['csrf_pasien'] = bin2hex(random_bytes(32));

        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Data pasien berhasil dihapus.',
            'icon'  => 'success',
        ];
        header("Location: index.php");
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Data pasien gagal dihapus. Silakan coba lagi.',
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

<!-- MODAL KONFIRMASI HAPUS PASIEN -->
<div class="modal fade" id="modalHapusPasien" tabindex="-1" aria-labelledby="modalHapusPasienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusPasienLabel">Hapus Data Pasien</h5>
                <p class="text-muted small mb-4">
                    Apakah Anda yakin ingin menghapus data pasien berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Nama Pasien</label>
                    <strong id="hapusNamaPasien">-</strong>

                    <hr class="my-2">

                    <label>Email</label>
                    <strong id="hapusEmailPasien">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data akun dan informasi pasien akan dihapus permanen. Pasien dengan riwayat janji temu tidak dapat dihapus.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_pasien']); ?>">
                    <input type="hidden" name="id" id="hapusIdPasien" value="">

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
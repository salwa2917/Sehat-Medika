<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_spesialisasi'])) {
    $_SESSION['csrf_spesialisasi'] = bin2hex(random_bytes(32));
}

// PROSES HAPUS JIKA REQUEST POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_spesialisasi'] ?? '';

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

    $stmt = mysqli_prepare($conn, "SELECT id FROM spesialisasi WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $spesialisasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$spesialisasi) {
        header("Location: index.php");
        exit;
    }

    // CEK APAKAH MASIH DIGUNAKAN OLEH DOKTER
    $cekDokter = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM dokter WHERE spesialisasi_id = ?"
    );

    if ($cekDokter) {
        mysqli_stmt_bind_param($cekDokter, "i", $id);
        mysqli_stmt_execute($cekDokter);
        $jumlahDokter = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekDokter))['total'] ?? 0);
        mysqli_stmt_close($cekDokter);

        if ($jumlahDokter > 0) {
            $_SESSION['swal'] = [
                'title' => 'Tidak Bisa Dihapus',
                'text'  => 'Spesialisasi tidak dapat dihapus karena masih digunakan oleh data dokter.',
                'icon'  => 'error',
            ];
            header("Location: index.php");
            exit;
        }
    }

    mysqli_begin_transaction($conn);

    try {
        $hapus = mysqli_prepare($conn, "DELETE FROM spesialisasi WHERE id = ?");
        mysqli_stmt_bind_param($hapus, "i", $id);

        if (!mysqli_stmt_execute($hapus)) {
            throw new Exception('Gagal menghapus data spesialisasi.');
        }
        mysqli_stmt_close($hapus);

        mysqli_commit($conn);
        $_SESSION['csrf_spesialisasi'] = bin2hex(random_bytes(32));

        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Data spesialisasi berhasil dihapus.',
            'icon'  => 'success',
        ];
        header("Location: index.php");
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Data spesialisasi gagal dihapus.',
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

<!-- MODAL KONFIRMASI HAPUS SPESIALISASI -->
<div class="modal fade" id="modalHapusSpesialisasi" tabindex="-1" aria-labelledby="modalHapusSpesialisasiLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusSpesialisasiLabel">Hapus Spesialisasi?</h5>
                <p class="text-muted small mb-4">
                    Apakah kamu yakin ingin menghapus data spesialisasi berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Nama Spesialisasi</label>
                    <strong id="hapusNamaSpesialisasi">-</strong>

                    <hr class="my-2">

                    <label>Deskripsi</label>
                    <strong id="hapusDeskripsiSpesialisasi">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data spesialisasi akan dihapus permanen. Spesialisasi yang masih terdaftar pada dokter tidak dapat dihapus.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_spesialisasi']); ?>">
                    <input type="hidden" name="id" id="hapusIdSpesialisasi" value="">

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
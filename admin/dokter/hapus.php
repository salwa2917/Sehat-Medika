<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_dokter'])) {
    $_SESSION['csrf_dokter'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_dokter'] ?? '';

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
        $_SESSION['swal'] = [
            'title' => 'Gagal Memproses',
            'text'  => 'Data dokter tidak valid.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT id, nama_dokter, foto FROM dokter WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $dokter = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$dokter) {
        $_SESSION['swal'] = [
            'title' => 'Gagal Memproses',
            'text'  => 'Data dokter tidak ditemukan.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $dipakai = false;

    $cekJadwal = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM jadwal_dokter WHERE dokter_id = ?");
    if ($cekJadwal) {
        mysqli_stmt_bind_param($cekJadwal, "i", $id);
        mysqli_stmt_execute($cekJadwal);
        $jumlahJadwal = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekJadwal))['total'] ?? 0);
        mysqli_stmt_close($cekJadwal);
        if ($jumlahJadwal > 0) {
            $dipakai = true;
        }
    }

    if (!$dipakai) {
        $cekJanji = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM janji_temu WHERE dokter_id = ?");
        if ($cekJanji) {
            mysqli_stmt_bind_param($cekJanji, "i", $id);
            mysqli_stmt_execute($cekJanji);
            $jumlahJanji = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekJanji))['total'] ?? 0);
            mysqli_stmt_close($cekJanji);
            if ($jumlahJanji > 0) {
                $dipakai = true;
            }
        }
    }

    if ($dipakai) {
        $_SESSION['swal'] = [
            'title' => 'Tidak Bisa Dihapus',
            'text'  => 'Dokter tidak dapat dihapus karena masih memiliki jadwal atau janji temu.',
            'icon'  => 'warning',
        ];
        header("Location: index.php");
        exit;
    }

    mysqli_begin_transaction($conn);

    try {
        $hapus = mysqli_prepare($conn, "DELETE FROM dokter WHERE id = ?");
        mysqli_stmt_bind_param($hapus, "i", $id);
        if (!mysqli_stmt_execute($hapus)) {
            throw new Exception('Gagal menghapus data dokter.');
        }
        mysqli_stmt_close($hapus);

        $namaDokterHapus = (string) ($dokter['nama_dokter'] ?? '');
        if ($namaDokterHapus !== '') {
            $hapusUser = mysqli_prepare($conn, "DELETE FROM users WHERE nama = ? AND role = 'dokter'");
            mysqli_stmt_bind_param($hapusUser, "s", $namaDokterHapus);
            mysqli_stmt_execute($hapusUser);
            mysqli_stmt_close($hapusUser);
        }

        mysqli_commit($conn);
        $_SESSION['csrf_dokter'] = bin2hex(random_bytes(32));

        if (!empty($dokter['foto'])) {
            $pathFoto = __DIR__ . '/../../storage/uploads/dokter/' . basename($dokter['foto']);
            if (is_file($pathFoto)) {
                @unlink($pathFoto);
            }
        }

        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Data dokter berhasil dihapus.',
            'icon'  => 'success',
        ];
        header("Location: index.php");
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus Data Dokter',
            'text'  => 'Terjadi kesalahan saat menghapus data dokter.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }
}

if (basename($_SERVER['PHP_SELF']) === 'hapus.php') {
    header("Location: index.php");
    exit;
}
?>

<!-- MODAL KONFIRMASI HAPUS DOKTER -->
<div class="modal fade" id="modalHapusDokter" tabindex="-1" aria-labelledby="modalHapusDokterLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusDokterLabel">Hapus Data Dokter</h5>
                <p class="text-muted small mb-4">
                    Apakah Anda yakin ingin menghapus data dokter ini?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Nama Dokter</label>
                    <strong id="hapusNamaDokter">-</strong>

                    <hr class="my-2">

                    <label>Spesialisasi</label>
                    <strong id="hapusSpesialisasiDokter">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Dokter tidak dapat dihapus jika masih memiliki jadwal atau janji temu.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_dokter']); ?>">
                    <input type="hidden" name="id" id="hapusIdDokter" value="">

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

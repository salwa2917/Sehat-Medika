<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_pemeriksaan_awal'])) {
    $_SESSION['csrf_pemeriksaan_awal'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_pemeriksaan_awal'] ?? '';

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
            'title' => 'Data Tidak Valid',
            'text'  => 'ID pemeriksaan awal tidak ditemukan.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $stmt = $conn->prepare("SELECT id, janji_temu_id FROM pemeriksaan_awal WHERE id = ?");
    if (!$stmt) {
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan saat memproses data pemeriksaan awal.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $pemeriksaan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pemeriksaan) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Ditemukan',
            'text'  => 'Data pemeriksaan awal sudah tidak ada.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $janjiTemuId = (int) ($pemeriksaan['janji_temu_id'] ?? 0);

    $conn->begin_transaction();

    try {
        $hapus = $conn->prepare("DELETE FROM pemeriksaan_awal WHERE id = ?");
        if (!$hapus) {
            throw new Exception('Gagal menyiapkan query hapus pemeriksaan awal.');
        }

        $hapus->bind_param("i", $id);
        if (!$hapus->execute()) {
            $hapus->close();
            throw new Exception('Gagal menghapus data pemeriksaan awal.');
        }
        $hapus->close();

        if ($janjiTemuId > 0) {
            $stmtResetStatus = $conn->prepare(
                "UPDATE janji_temu
                 SET status = 'disetujui'
                 WHERE id = ?
                   AND status = 'menunggu_pemeriksaan'"
            );
            if (!$stmtResetStatus) {
                throw new Exception('Gagal menyiapkan query reset status janji temu.');
            }
            $stmtResetStatus->bind_param("i", $janjiTemuId);
            if (!$stmtResetStatus->execute()) {
                $stmtResetStatus->close();
                throw new Exception('Gagal mengembalikan status janji temu.');
            }
            $stmtResetStatus->close();
        }

        $conn->commit();
        $_SESSION['csrf_pemeriksaan_awal'] = bin2hex(random_bytes(32));

        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Data pemeriksaan awal berhasil dihapus.',
            'icon'  => 'success',
        ];
        header("Location: index.php");
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan saat menghapus data pemeriksaan awal.',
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

<!-- MODAL KONFIRMASI HAPUS PEMERIKSAAN AWAL -->
<div class="modal fade" id="modalHapusPemeriksaan" tabindex="-1" aria-labelledby="modalHapusPemeriksaanLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusPemeriksaanLabel">Hapus Pemeriksaan Awal?</h5>
                <p class="text-muted small mb-4">
                    Apakah kamu yakin ingin menghapus data pemeriksaan awal berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Pasien</label>
                    <strong id="hapusNamaPasienPemeriksaan">-</strong>

                    <hr class="my-2">

                    <label>Ringkasan Tanda Vital</label>
                    <strong id="hapusVitalPemeriksaan">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data pemeriksaan awal yang dihapus tidak dapat dikembalikan dan pasien akan kembali masuk antrean pemeriksaan awal.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_pemeriksaan_awal']); ?>">
                    <input type="hidden" name="id" id="hapusIdPemeriksaan" value="">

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
<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('apoteker');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_obat'])) {
    $_SESSION['csrf_obat'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_obat'] ?? '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
        $_SESSION['swal'] = [
            'title' => 'Akses Ditolak',
            'text'  => 'Token keamanan tidak valid. Silakan coba lagi.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $obatId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    if (!$obatId || $obatId < 1) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Valid',
            'text'  => 'ID obat tidak ditemukan.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    $stmtCek = mysqli_prepare($conn, "SELECT id, nama_obat FROM obat WHERE id = ? LIMIT 1");
    if (!$stmtCek) {
        $_SESSION['swal'] = [
            'title' => 'Gagal Memproses',
            'text'  => 'Terjadi kesalahan saat memeriksa data obat.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    mysqli_stmt_bind_param($stmtCek, "i", $obatId);
    mysqli_stmt_execute($stmtCek);
    $obat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCek));
    mysqli_stmt_close($stmtCek);

    if (!$obat) {
        $_SESSION['swal'] = [
            'title' => 'Data Tidak Ditemukan',
            'text'  => 'Data obat sudah tidak tersedia.',
            'icon'  => 'warning',
        ];
        header("Location: index.php");
        exit;
    }

    // CEK APAKAH OBAT SUDAH TERCANTUM PADA DETAIL RESEP PASIEN
    $terpakaiDiResep = false;
    $stmtDipakai = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total
         FROM detail_resep
         WHERE obat_id = ? OR LOWER(TRIM(nama_obat)) = LOWER(TRIM(?))"
    );
    if ($stmtDipakai) {
        $namaObat = (string) ($obat['nama_obat'] ?? '');
        mysqli_stmt_bind_param($stmtDipakai, "is", $obatId, $namaObat);
        mysqli_stmt_execute($stmtDipakai);
        $rowDipakai = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtDipakai));
        $terpakaiDiResep = ((int) ($rowDipakai['total'] ?? 0)) > 0;
        mysqli_stmt_close($stmtDipakai);
    }

    if ($terpakaiDiResep) {
        $_SESSION['swal'] = [
            'title' => 'Tidak Dapat Dihapus',
            'text'  => 'Obat "' . ($obat['nama_obat'] ?? '') . '" sudah tercatat pada riwayat resep pasien.',
            'icon'  => 'warning',
        ];
        header("Location: index.php");
        exit;
    }

    $stmtDel = mysqli_prepare($conn, "DELETE FROM obat WHERE id = ?");
    if (!$stmtDel) {
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Terjadi kesalahan saat menyiapkan query hapus obat.',
            'icon'  => 'error',
        ];
        header("Location: index.php");
        exit;
    }

    mysqli_stmt_bind_param($stmtDel, "i", $obatId);
    if (mysqli_stmt_execute($stmtDel)) {
        mysqli_stmt_close($stmtDel);
        $_SESSION['csrf_obat'] = bin2hex(random_bytes(32));
        $_SESSION['swal'] = [
            'title' => 'Berhasil Dihapus',
            'text'  => 'Data obat "' . ($obat['nama_obat'] ?? '') . '" berhasil dihapus.',
            'icon'  => 'success',
        ];
    } else {
        mysqli_stmt_close($stmtDel);
        $_SESSION['swal'] = [
            'title' => 'Gagal Menghapus',
            'text'  => 'Data obat gagal dihapus dari database.',
            'icon'  => 'error',
        ];
    }

    header("Location: index.php");
    exit;
}

if (basename($_SERVER['PHP_SELF']) === 'hapus.php') {
    header("Location: index.php");
    exit;
}
?>

<!-- MODAL KONFIRMASI HAPUS OBAT -->
<div class="modal fade" id="modalHapusObat" tabindex="-1" aria-labelledby="modalHapusObatLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusObatLabel">Hapus Data Obat?</h5>
                <p class="text-muted small mb-4">
                    Apakah kamu yakin ingin menghapus data obat berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Nama Obat</label>
                    <strong id="hapusNamaObat">-</strong>

                    <hr class="my-2">

                    <label>Stok &amp; Satuan</label>
                    <strong id="hapusStokObat">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data obat yang dihapus tidak dapat dikembalikan. Obat yang sudah tercatat pada riwayat resep pasien tidak dapat dihapus.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_obat']); ?>">
                    <input type="hidden" name="id" id="hapusIdObat" value="">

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


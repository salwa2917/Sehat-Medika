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
    $aksi = trim($_POST['aksi'] ?? 'batalkan');
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if (!in_array($aksi, ['batalkan', 'hapus'], true)) {
        $aksi = 'batalkan';
    }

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

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, dokter_id, jadwal_id, status
         FROM janji_temu
         WHERE id = ? AND pasien_id = ?
         LIMIT 1"
    );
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

    $statusSaatIni = (string) ($booking['status'] ?? '');
    $dokterId = (int) ($booking['dokter_id'] ?? 0);
    $jadwalId = (int) ($booking['jadwal_id'] ?? 0);

    if ($aksi === 'batalkan') {
        if (!in_array($statusSaatIni, ['menunggu', 'disetujui'], true)) {
            $_SESSION['swal'] = [
                'title' => 'Tidak Dapat Dibatalkan',
                'text'  => 'Booking yang sudah masuk pemeriksaan, selesai, ditolak, atau dibatalkan tidak dapat dibatalkan lagi.',
                'icon'  => 'warning',
            ];
            header('Location: index.php');
            exit;
        }

        mysqli_begin_transaction($conn);

        try {
            $batalkan = mysqli_prepare(
                $conn,
                "UPDATE janji_temu
                 SET status = 'dibatalkan'
                 WHERE id = ? AND pasien_id = ? AND status IN ('menunggu', 'disetujui')"
            );
            if (!$batalkan) {
                throw new Exception('Gagal menyiapkan query pembatalan booking.');
            }

            mysqli_stmt_bind_param($batalkan, 'ii', $id, $pasienId);
            if (!mysqli_stmt_execute($batalkan)) {
                mysqli_stmt_close($batalkan);
                throw new Exception('Gagal memperbarui status booking.');
            }
            $terdampak = mysqli_stmt_affected_rows($batalkan);
            mysqli_stmt_close($batalkan);

            if ($terdampak < 1) {
                throw new Exception('Status booking sudah berubah.');
            }

            if ($jadwalId > 0) {
                $stmtCekJadwalAktif = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS aktif
                     FROM janji_temu
                     WHERE jadwal_id = ?
                       AND status NOT IN ('selesai', 'dibatalkan', 'ditolak', 'tidak_hadir')"
                );
                if ($stmtCekJadwalAktif) {
                    mysqli_stmt_bind_param($stmtCekJadwalAktif, "i", $jadwalId);
                    mysqli_stmt_execute($stmtCekJadwalAktif);
                    $sisaJadwalAktif = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCekJadwalAktif))['aktif'] ?? 0);
                    mysqli_stmt_close($stmtCekJadwalAktif);

                    if ($sisaJadwalAktif === 0) {
                        $stmtPulihkanJadwal = mysqli_prepare(
                            $conn,
                            "UPDATE jadwal_dokter
                             SET status = 'tersedia'
                             WHERE id = ? AND status = 'tidak_tersedia'"
                        );
                        if ($stmtPulihkanJadwal) {
                            mysqli_stmt_bind_param($stmtPulihkanJadwal, "i", $jadwalId);
                            mysqli_stmt_execute($stmtPulihkanJadwal);
                            mysqli_stmt_close($stmtPulihkanJadwal);
                        }
                    }
                }
            }

            mysqli_commit($conn);
            $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
            $_SESSION['swal'] = [
                'title' => 'Booking Dibatalkan',
                'text'  => 'Booking Anda berhasil dibatalkan dan tercatat di Riwayat Pemeriksaan.',
                'icon'  => 'success',
            ];
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $_SESSION['swal'] = [
                'title' => 'Gagal Membatalkan',
                'text'  => 'Terjadi kesalahan saat membatalkan booking.',
                'icon'  => 'error',
            ];
        }

        header('Location: index.php');
        exit;
    }

    // AKSI HAPUS PERMANEN: hanya untuk booking yang sudah dibatalkan atau ditolak
    if (!in_array($statusSaatIni, ['dibatalkan', 'ditolak'], true)) {
        $_SESSION['swal'] = [
            'title' => 'Tidak Dapat Dihapus',
            'text'  => 'Hanya booking yang sudah dibatalkan atau ditolak yang dapat dihapus permanen.',
            'icon'  => 'warning',
        ];
        header('Location: index.php');
        exit;
    }

    mysqli_begin_transaction($conn);

    try {
        $hapus = mysqli_prepare(
            $conn,
            "DELETE FROM janji_temu
             WHERE id = ? AND pasien_id = ? AND status IN ('dibatalkan', 'ditolak')"
        );
        if (!$hapus) {
            throw new Exception('Gagal menyiapkan query hapus booking.');
        }

        mysqli_stmt_bind_param($hapus, 'ii', $id, $pasienId);
        if (!mysqli_stmt_execute($hapus)) {
            mysqli_stmt_close($hapus);
            throw new Exception('Gagal menghapus data booking.');
        }
        $terdampak = mysqli_stmt_affected_rows($hapus);
        mysqli_stmt_close($hapus);

        if ($terdampak < 1) {
            throw new Exception('Data booking tidak dapat dihapus.');
        }

        if ($dokterId > 0) {
            $stmtCekAktif = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS aktif
                 FROM janji_temu
                 WHERE dokter_id = ?
                   AND status IN ('menunggu', 'disetujui')"
            );
            if ($stmtCekAktif) {
                mysqli_stmt_bind_param($stmtCekAktif, 'i', $dokterId);
                mysqli_stmt_execute($stmtCekAktif);
                $sisaAktif = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCekAktif))['aktif'] ?? 0);
                mysqli_stmt_close($stmtCekAktif);

                if ($sisaAktif === 0) {
                    $stmtAktifJadwal = mysqli_prepare(
                        $conn,
                        "UPDATE jadwal_dokter
                         SET status = 'tersedia'
                         WHERE dokter_id = ? AND status = 'tidak_tersedia'"
                    );
                    if ($stmtAktifJadwal) {
                        mysqli_stmt_bind_param($stmtAktifJadwal, 'i', $dokterId);
                        mysqli_stmt_execute($stmtAktifJadwal);
                        mysqli_stmt_close($stmtAktifJadwal);
                    }
                }
            }
        }

        mysqli_commit($conn);
        $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
        $_SESSION['swal'] = [
            'title' => 'Terhapus!',
            'text'  => 'Data booking berhasil dihapus permanen.',
            'icon'  => 'success',
        ];
    } catch (Throwable $e) {
        mysqli_rollback($conn);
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

<!-- MODAL 1: KONFIRMASI BATALKAN BOOKING -->
<div class="modal fade" id="modalBatalBookingPasien" tabindex="-1" aria-labelledby="modalBatalBookingPasienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FFF4E5;color:#D97706;font-size:30px;">
                    <i class="bi bi-x-circle"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalBatalBookingPasienLabel">Batalkan Booking</h5>
                <p class="text-muted small mb-4">
                    Apakah Anda yakin ingin membatalkan booking berikut?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Pasien &amp; Dokter</label>
                    <strong id="batalInfoBooking">-</strong>

                    <hr class="my-2">

                    <label>Jadwal Kunjungan</label>
                    <strong id="batalJadwalBooking">-</strong>
                </div>

                <div class="alert alert-warning text-start small mb-4">
                    <i class="bi bi-info-circle me-1"></i>
                    Status booking akan diubah menjadi <strong>Dibatalkan</strong> dan tetap tercatat di Riwayat Pemeriksaan.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">
                    <input type="hidden" name="aksi" value="batalkan">
                    <input type="hidden" name="id" id="batalIdBooking" value="">

                    <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">
                        Kembali
                    </button>

                    <button type="submit" class="btn btn-warning rounded-3 px-4 py-2 fw-bold text-dark" style="font-size:12px;">
                        <i class="bi bi-x-circle me-1"></i> Ya, Batalkan
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>

<!-- MODAL 2: KONFIRMASI HAPUS PERMANEN BOOKING -->
<div class="modal fade" id="modalHapusBookingPasien" tabindex="-1" aria-labelledby="modalHapusBookingPasienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-body p-4 text-center">

                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                     style="width:68px;height:68px;border-radius:20px;background:#FDE8E8;color:#D95353;font-size:30px;">
                    <i class="bi bi-trash3"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalHapusBookingPasienLabel">Hapus Booking Permanen</h5>
                <p class="text-muted small mb-4">
                    Apakah Anda yakin ingin menghapus data booking berikut secara permanen?
                </p>

                <div class="detail-item text-start mb-3">
                    <label>Pasien &amp; Dokter</label>
                    <strong id="hapusInfoBooking">-</strong>

                    <hr class="my-2">

                    <label>Jadwal Kunjungan</label>
                    <strong id="hapusJadwalBooking">-</strong>
                </div>

                <div class="alert alert-danger text-start small mb-4">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Data yang dihapus permanen tidak dapat dikembalikan. Hanya booking berstatus <strong>Dibatalkan</strong> atau <strong>Ditolak</strong> yang bisa dihapus.
                </div>

                <form action="hapus.php" method="POST" class="d-flex justify-content-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_booking_pasien']); ?>">
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" id="hapusIdBooking" value="">

                    <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn btn-danger rounded-3 px-4 py-2 fw-bold" style="font-size:12px;">
                        <i class="bi bi-trash me-1"></i> Ya, Hapus Permanen
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>
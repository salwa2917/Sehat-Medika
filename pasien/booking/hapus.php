<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

wajibRole('pasien');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$conn = $GLOBALS['conn'];

if (empty($_SESSION['csrf_booking_pasien'])) {
    $_SESSION['csrf_booking_pasien'] = bin2hex(random_bytes(32));
}

$token        = $_POST['csrf_token'] ?? '';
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

$id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$userId = (int) ($_SESSION['user_id'] ?? 0);

$pasienId   = 0;
$stmtPasien = mysqli_prepare($conn, "SELECT id FROM pasien WHERE user_id = ? LIMIT 1");
if ($stmtPasien) {
    mysqli_stmt_bind_param($stmtPasien, "i", $userId);
    mysqli_stmt_execute($stmtPasien);
    $dataPasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPasien));
    $pasienId   = (int) ($dataPasien['id'] ?? 0);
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
    "SELECT id, status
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
if (!in_array($statusSaatIni, ['menunggu', 'disetujui'], true)) {
    $_SESSION['swal'] = [
        'title' => 'Tidak Dapat Dibatalkan',
        'text'  => 'Booking yang sudah masuk pemeriksaan, selesai, ditolak, tidak hadir, atau dibatalkan tidak dapat dibatalkan lagi.',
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
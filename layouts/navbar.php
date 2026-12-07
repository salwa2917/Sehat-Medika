<?php

require_once __DIR__ . '/../config/app.php';

$namaUser = $_SESSION['nama'] ?? 'Pengguna';
$userId = (int) ($_SESSION['user_id'] ?? 0);
$dokterId = (int) ($_SESSION['dokter_id'] ?? 0);
$role = $_SESSION['role'] ?? 'pasien';
$baseUrl = rtrim((string) BASE_URL, '/');

$roleLabel = [
    'admin' => 'Admin',
    'dokter' => 'Dokter',
    'apoteker' => 'Apoteker',
    'pasien' => 'Pasien'
];

$totalNotif = 0;
$fotoNavbarUrl = '';
$conn = $GLOBALS['conn'] ?? null;

if ($conn instanceof mysqli && $userId > 0) {
    $stmtNotif = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total
         FROM notifikasi
         WHERE user_id = ?
         AND status = 'belum_dibaca'"
    );

    if ($stmtNotif) {
        mysqli_stmt_bind_param($stmtNotif, "i", $userId);
        mysqli_stmt_execute($stmtNotif);
        $resultNotif = mysqli_stmt_get_result($stmtNotif);
        $dataNotif = $resultNotif ? mysqli_fetch_assoc($resultNotif) : null;
        $totalNotif = (int) ($dataNotif['total'] ?? 0);
        mysqli_stmt_close($stmtNotif);
    }

    if ($role === 'dokter') {
        $rowDokter = null;
        if ($dokterId > 0) {
            $stmtD = mysqli_prepare($conn, "SELECT foto FROM dokter WHERE id = ? LIMIT 1");
            if ($stmtD) {
                mysqli_stmt_bind_param($stmtD, "i", $dokterId);
                mysqli_stmt_execute($stmtD);
                $resD = mysqli_stmt_get_result($stmtD);
                $rowDokter = $resD ? mysqli_fetch_assoc($resD) : null;
                mysqli_stmt_close($stmtD);
            }
        }
        if (!$rowDokter) {
            $stmtD = mysqli_prepare($conn, "SELECT foto FROM dokter WHERE nama_dokter = ? LIMIT 1");
            if ($stmtD) {
                mysqli_stmt_bind_param($stmtD, "s", $namaUser);
                mysqli_stmt_execute($stmtD);
                $resD = mysqli_stmt_get_result($stmtD);
                $rowDokter = $resD ? mysqli_fetch_assoc($resD) : null;
                mysqli_stmt_close($stmtD);
            }
        }

        $fotoFile = trim((string) ($rowDokter['foto'] ?? ''));
        if ($fotoFile !== '') {
            if (preg_match('#^https?://#i', $fotoFile)) {
                $fotoNavbarUrl = $fotoFile;
            } else {
                $cleanPath = ltrim($fotoFile, '/');
                if (strpos($cleanPath, 'storage/uploads/dokter/') === 0) {
                    $fotoNavbarUrl = $baseUrl . '/' . $cleanPath;
                } else {
                    $fotoNavbarUrl = $baseUrl . '/storage/uploads/dokter/' . rawurlencode(basename($cleanPath));
                }
            }
        }
    }
}

$notificationUrl = [
    'admin' => '/admin/notifikasi/index.php',
    'dokter' => '/dokter/notifikasi.php',
    'apoteker' => '/apoteker/notifikasi.php',
    'pasien' => '/pasien/notifikasi.php'
];

$teksRole = $roleLabel[$role] ?? 'Pengguna';

?>

<header class="topbar">
    <div class="topbar-left">
        <button
            class="mobile-toggle"
            id="menuToggle"
            type="button"
            aria-label="Buka menu navigasi"
        >
            <i class="bi bi-list"></i>
        </button>
    </div>

    <div class="topbar-right position-relative">
        <a
            href="<?= htmlspecialchars($baseUrl . ($notificationUrl[$role] ?? $notificationUrl['pasien'])); ?>"
            class="notification-button"
            title="Notifikasi"
        >
            <i class="bi bi-bell"></i>

            <?php if ($totalNotif > 0): ?>
                <span class="notification-dot"></span>
            <?php endif; ?>
        </a>

        <div
            class="admin-info"
            id="navbarProfileTrigger"
            style="cursor: pointer;"
            title="<?= htmlspecialchars($namaUser . ' (' . $teksRole . ')'); ?>"
        >
            <div class="admin-avatar overflow-hidden d-flex align-items-center justify-content-center">
                <?php if ($fotoNavbarUrl !== ''): ?>
                    <img
                        src="<?= htmlspecialchars($fotoNavbarUrl); ?>"
                        alt="Foto <?= htmlspecialchars($namaUser); ?>"
                        style="width: 100%; height: 100%; object-fit: cover;"
                        onerror="this.style.display='none'; this.nextElementSibling.classList.remove('d-none');"
                    >
                    <i class="bi bi-person-fill d-none"></i>
                <?php else: ?>
                    <i class="bi bi-person-fill"></i>
                <?php endif; ?>
            </div>

            <div class="admin-detail">
                <strong><?= htmlspecialchars($namaUser); ?></strong>
                <span><?= htmlspecialchars($teksRole); ?></span>
            </div>
        </div>

        <div
            id="navbarMobileProfileCard"
            class="d-md-none d-none position-absolute end-0 bg-white border rounded-3 shadow-sm px-3 py-2"
            style="top: calc(100% + 8px); z-index: 1060; min-width: 165px;"
        >
            <div class="fw-bold text-dark" style="font-size: 0.875rem; line-height: 1.25;">
                <?= htmlspecialchars($namaUser); ?>
            </div>
            <div class="text-muted" style="font-size: 0.75rem; line-height: 1.25;">
                <?= htmlspecialchars($teksRole); ?>
            </div>
        </div>
    </div>
</header>
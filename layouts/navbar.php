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

$fotoNavbarUrl = '';
$conn = $GLOBALS['conn'] ?? null;

if ($conn instanceof mysqli && $userId > 0) {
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
    } elseif ($role === 'pasien') {
        $stmtP = mysqli_prepare($conn, "SELECT foto FROM pasien WHERE user_id = ? LIMIT 1");
        if ($stmtP) {
            mysqli_stmt_bind_param($stmtP, "i", $userId);
            mysqli_stmt_execute($stmtP);
            $resP = mysqli_stmt_get_result($stmtP);
            $rowPasien = $resP ? mysqli_fetch_assoc($resP) : null;
            mysqli_stmt_close($stmtP);
        }

        $fotoFile = trim((string) ($rowPasien['foto'] ?? ''));
        if ($fotoFile !== '') {
            if (preg_match('#^https?://#i', $fotoFile)) {
                $fotoNavbarUrl = $fotoFile;
            } else {
                $cleanPath = ltrim($fotoFile, '/');
                if (strpos($cleanPath, 'storage/uploads/pasien/') === 0) {
                    $fotoNavbarUrl = $baseUrl . '/' . $cleanPath;
                } else {
                    $fotoNavbarUrl = $baseUrl . '/storage/uploads/pasien/' . rawurlencode(basename($cleanPath));
                }
            }
        }
    }
}

$profileUrlMap = [
    'pasien' => '/pasien/profil.php',
    'dokter' => '/dokter/profil.php'
];

$bisaKlikProfil = isset($profileUrlMap[$role]);
$profileHref = $bisaKlikProfil ? ($baseUrl . $profileUrlMap[$role]) : '';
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
        <?php if ($bisaKlikProfil): ?>
            <a
                href="<?= htmlspecialchars($profileHref); ?>"
                class="admin-info text-decoration-none"
                id="navbarProfileTrigger"
                style="cursor: pointer;"
                title="<?= htmlspecialchars('Profil ' . $namaUser . ' (' . $teksRole . ')'); ?>"
            >
        <?php else: ?>
            <div
                class="admin-info"
                id="navbarProfileTrigger"
                style="cursor: default;"
                title="<?= htmlspecialchars($namaUser . ' (' . $teksRole . ')'); ?>"
            >
        <?php endif; ?>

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

        <?php if ($bisaKlikProfil): ?>
            </a>
        <?php else: ?>
            </div>
        <?php endif; ?>
    </div>
</header>
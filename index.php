<?php
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

$doctors = [];
$dbError = '';

if (isset($conn) && $conn instanceof mysqli) {
    $queryDoctors = "
        SELECT
            d.id,
            d.nama_dokter,
            d.foto,
            d.deskripsi,
            d.status,
            s.nama_spesialisasi
        FROM dokter d
        LEFT JOIN spesialisasi s
            ON d.spesialisasi_id = s.id
        WHERE LOWER(TRIM(d.status)) = 'aktif'
        ORDER BY d.id ASC
    ";
    $resultDoctors = mysqli_query($conn, $queryDoctors);

    if ($resultDoctors) {
        while ($row = mysqli_fetch_assoc($resultDoctors)) {
            $doctors[] = $row;
        }
        mysqli_free_result($resultDoctors);
    } else {
        $dbError = mysqli_error($conn);
    }
} else {
    $dbError = 'Koneksi database belum terinisialisasi.';
}

$schedulesByDoctor = [];
if (isset($conn) && $conn instanceof mysqli && !empty($doctors)) {
    $querySchedule = "
        SELECT
            dokter_id,
            hari,
            jam_mulai,
            jam_selesai,
            kuota,
            status
        FROM jadwal_dokter
        WHERE LOWER(TRIM(status)) = 'tersedia'
        ORDER BY id ASC
    ";
    $resultSchedule = @mysqli_query($conn, $querySchedule);

    if (!$resultSchedule) {
        $queryScheduleAlt = "
            SELECT
                dokter_id,
                hari,
                jam_mulai,
                jam_selesai,
                kuota,
                status
            FROM jadwal
            WHERE LOWER(TRIM(status)) = 'tersedia'
            ORDER BY id ASC
        ";
        $resultSchedule = @mysqli_query($conn, $queryScheduleAlt);
    }

    if ($resultSchedule) {
        while ($sch = mysqli_fetch_assoc($resultSchedule)) {
            $docId = (int) ($sch['dokter_id'] ?? 0);
            if ($docId <= 0) {
                continue;
            }

            $hari = trim((string) ($sch['hari'] ?? ''));
            $mulai = substr((string) ($sch['jam_mulai'] ?? ''), 0, 5);
            $selesai = substr((string) ($sch['jam_selesai'] ?? ''), 0, 5);

            $jam = '';
            if ($mulai !== '' && $selesai !== '') {
                $jam = $mulai . ' - ' . $selesai;
            } elseif ($mulai !== '') {
                $jam = $mulai;
            }

            $label = trim($hari . ($jam !== '' ? ' (' . $jam . ')' : ''));
            if ($label !== '') {
                $schedulesByDoctor[$docId][] = $label;
            }
        }
        mysqli_free_result($resultSchedule);
    }
}

$baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
$urlPrefix = $baseUrl !== '' ? $baseUrl : '';

// Foto default jika dokter belum punya foto di database atau file tidak ditemukan
$defaultDoctorPhoto = $urlPrefix . '/assets/images/dokter.webp';

function resolveDoctorPhotoSrc(string $fotoRaw, string $urlPrefix, string $defaultDoctorPhoto): string
{
    $clean = trim(str_replace('\\', '/', $fotoRaw));
    if ($clean === '') {
        return $defaultDoctorPhoto;
    }

    if (preg_match('#^https?://#i', $clean)) {
        return $clean;
    }

    $rel = ltrim($clean, '/');
    $fileName = basename($rel);
    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return $defaultDoctorPhoto;
    }

    $candidates = [];
    if (strpos($rel, '/') !== false) {
        $candidates[] = $rel;
    }
    $candidates[] = 'storage/uploads/dokter/' . $fileName;
    $candidates[] = 'assets/uploads/dokter/' . $fileName;
    $candidates[] = 'uploads/dokter/' . $fileName;
    $candidates[] = 'assets/images/dokter/' . $fileName;

    foreach (array_unique($candidates) as $candidateRel) {
        if (is_file(__DIR__ . '/' . $candidateRel)) {
            $encoded = implode('/', array_map('rawurlencode', explode('/', $candidateRel)));
            return $urlPrefix . '/' . $encoded;
        }
    }

    return $defaultDoctorPhoto;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sehat Medika menyediakan layanan kesehatan profesional, konsultasi dokter, dan pemeriksaan kesehatan untuk Anda dan keluarga.">

    <title>Sehat Medika | Klinik Kesehatan</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= $urlPrefix ?>/assets/css/index.css">
</head>

<body>

    <!-- Loader -->
    <div class="page-loader" id="pageLoader">
        <div class="loader-content">
            <div class="loader-icon">
                <img src="assets/images/logo.png" alt="Logo Sehat Medika">
            </div>
            <h4>SEHAT MEDIKA</h4>
            <span>Layanan Kesehatan Terpercaya</span>
            <div class="loader-line"></div>
        </div>
    </div>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg fixed-top" id="mainNavbar">
        <div class="container">

            <a class="navbar-brand" href="#home">
                <div class="brand-icon">
                    <img src="assets/images/logo.png" alt="Logo Sehat Medika">
                </div>

                <div class="brand-text">
                    <strong>Sehat<span>Medika.</span></strong>
                    <small>KLINIK KESEHATAN</small>
                </div>
            </a>

            <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navbarContent">
                <i class="bi bi-list"></i>
            </button>

            <div class="collapse navbar-collapse" id="navbarContent">

                <ul class="navbar-nav mx-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="#home">Beranda</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="#about">Tentang Kami</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="#services">Layanan</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="#doctors">Dokter</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="#contact">Kontak</a>
                    </li>
                </ul>

                <div class="d-flex gap-2">
                    <a href="auth/login.php" class="btn btn-navbar">
                        Login
                    </a>
                    <a href="auth/register.php" class="btn btn-primary-custom">
                        Daftar Akun
                    </a>
                </div>

            </div>
        </div>
    </nav>


    <!-- Hero -->
    <section class="hero-section" id="home">

        <div class="hero-bg-circle circle-one"></div>
        <div class="hero-bg-circle circle-two"></div>
        <div class="hero-grid"></div>

        <div class="container">
            <div class="row align-items-center gy-5">

                <!-- Hero Text -->
                <div class="col-lg-6">

                    <div class="hero-content reveal">
                        <div class="hero-label">
                            <span class="status-dot"></span>
                            Layanan Kesehatan Terpercaya
                        </div>

                        <h1>
                            Kesehatan Anda,
                            <span>Prioritas Kami.</span>
                        </h1>

                        <p class="hero-description">
                            Dapatkan pelayanan kesehatan terbaik bersama
                            tenaga medis profesional. Kami hadir untuk
                            menjaga kesehatan Anda dan keluarga.
                        </p>

                        <div class="hero-actions">
                            <a href="<?= $urlPrefix ?>/auth/login.php" class="btn btn-primary-custom">
                                Buat Janji Sekarang
                                <i class="bi bi-arrow-right"></i>
                            </a>

                            <a href="#services" class="btn btn-outline-custom">
                                Jelajahi Layanan
                            </a>
                        </div>

                    </div>

                </div>

                <!-- Hero Visual -->
                <div class="col-lg-6">

                    <div class="hero-visual reveal">

                        <div class="visual-glow"></div>

                        <div class="visual-ring ring-one"></div>
                        <div class="visual-ring ring-two"></div>

                        <div class="doctor-visual tilt-card">

                            <div class="doctor-image">
                                <img src="<?= $urlPrefix ?>/assets/images/dokter.jpeg" alt="Dokter Sehat Medika">
                            </div>

                            <div class="doctor-overlay"></div>

                            <div class="doctor-info">
                                <span>PROFESSIONAL</span>
                                <h4>Pelayanan Terbaik</h4>
                                <p>Didukung tenaga medis profesional.</p>
                            </div>

                        </div>

                        <div class="floating-card floating-card-top">
                            <div class="floating-icon">
                                <i class="bi bi-heart-pulse"></i>
                            </div>
                            <div>
                                <strong>Health First</strong>
                                <small>Kesehatan nomor satu</small>
                            </div>
                        </div>

                        <div class="floating-card floating-card-bottom">
                            <div class="floating-icon blue-icon">
                                <i class="bi bi-calendar2-check"></i>
                            </div>
                            <div>
                                <strong>Easy Booking</strong>
                                <small>Reservasi lebih mudah</small>
                            </div>
                        </div>

                        <div class="floating-symbol symbol-one">
                            <i class="bi bi-plus-lg"></i>
                        </div>

                        <div class="floating-symbol symbol-two">
                            <i class="bi bi-heart-fill"></i>
                        </div>

                    </div>

                </div>

            </div>
        </div>
    </section>


    <!-- Statistics -->
    <section class="stats-section">
        <div class="container">
            <div class="stats-wrapper reveal">

                <div class="stat-item">
                    <div class="stat-icon">
                        <i class="bi bi-person-badge"></i>
                    </div>
                    <div>
                        <h3>Profesional</h3>
                        <p>Tenaga Medis</p>
                    </div>
                </div>

                <div class="stat-divider"></div>

                <div class="stat-item">
                    <div class="stat-icon">
                        <i class="bi bi-hospital"></i>
                    </div>
                    <div>
                        <h3>Terpercaya</h3>
                        <p>Pelayanan Kesehatan</p>
                    </div>
                </div>

                <div class="stat-divider"></div>

                <div class="stat-item">
                    <div class="stat-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h3>Fleksibel</h3>
                        <p>Jadwal Pemeriksaan</p>
                    </div>
                </div>

            </div>
        </div>
    </section>


    <!-- About -->
    <section class="section-padding about-section" id="about">
        <div class="container">

            <div class="row align-items-center gy-5">

                <div class="col-lg-6">
                    <div class="about-visual reveal">

                        <div class="about-image-main">
                            <img
                                src="<?= $urlPrefix ?>/assets/images/klinik.jpg"
                                alt="Pelayanan kesehatan">
                        </div>

                        <div class="about-image-small">
                            <img
                                src="<?= $urlPrefix ?>/assets/images/dokter1.jpg"
                                alt="Pemeriksaan kesehatan">
                        </div>

                        <div class="experience-card">
                            <i class="bi bi-shield-check"></i>
                            <div>
                                <strong>Peduli Kesehatan</strong>
                                <span>Melayani dengan sepenuh hati</span>
                            </div>
                        </div>

                        <div class="about-decoration"></div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="about-content reveal">

                        <span class="section-label">TENTANG KAMI</span>

                        <h2>
                            Hadir Untuk Menjaga
                            <span>Kesehatan Anda.</span>
                        </h2>

                        <p>
                            Sehat Medika merupakan klinik kesehatan yang
                            berkomitmen memberikan pelayanan medis yang
                            berkualitas, nyaman, dan mudah dijangkau.
                        </p>

                        <p>
                            Kami percaya bahwa setiap orang berhak mendapatkan
                            pelayanan kesehatan yang baik melalui tenaga medis
                            profesional dan fasilitas yang memadai.
                        </p>

                        <div class="about-features">

                            <div class="about-feature">
                                <i class="bi bi-check-circle-fill"></i>
                                Tenaga medis profesional
                            </div>

                            <div class="about-feature">
                                <i class="bi bi-check-circle-fill"></i>
                                Pelayanan ramah dan nyaman
                            </div>

                            <div class="about-feature">
                                <i class="bi bi-check-circle-fill"></i>
                                Pendaftaran lebih mudah
                            </div>

                        </div>

                    </div>
                </div>

            </div>
        </div>
    </section>


    <!-- Services -->
    <section class="section-padding services-section" id="services">
        <div class="container">

            <div class="section-heading text-center reveal">
                <span class="section-label">LAYANAN KAMI</span>
                <h2>Pelayanan Kesehatan <span>Untuk Semua.</span></h2>
                <p>
                    Berbagai layanan kesehatan untuk membantu menjaga
                    kesehatan Anda setiap hari.
                </p>
            </div>

            <div class="row g-4">

                <div class="col-md-6 col-lg-4">
                    <div class="service-card reveal">
                        <div class="service-icon">
                            <i class="bi bi-heart-pulse"></i>
                        </div>
                        <h4>Pemeriksaan Umum</h4>
                        <p>
                            Pemeriksaan kondisi kesehatan untuk mengetahui
                            keadaan tubuh dan membantu penanganan awal.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="service-card reveal">
                        <div class="service-icon icon-purple">
                            <i class="bi bi-clipboard2-pulse"></i>
                        </div>
                        <h4>Konsultasi Dokter</h4>
                        <p>
                            Konsultasikan keluhan kesehatan Anda bersama
                            dokter sesuai bidang keahliannya.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="service-card reveal">
                        <div class="service-icon icon-green">
                            <i class="bi bi-calendar2-check"></i>
                        </div>
                        <h4>Pendaftaran Online</h4>
                        <p>
                            Kemudahan mendaftar kunjungan dan memantau jadwal serta
                            antrean pemeriksaan secara lebih teratur.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="service-card reveal">
                        <div class="service-icon icon-orange">
                            <i class="bi bi-thermometer-half"></i>
                        </div>
                        <h4>Pemeriksaan Kesehatan</h4>
                        <p>
                            Pemeriksaan dasar seperti tekanan darah,
                            suhu tubuh, dan kondisi fisik.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="service-card reveal">
                        <div class="service-icon icon-pink">
                            <i class="bi bi-person-heart"></i>
                        </div>
                        <h4>Konsultasi Kesehatan</h4>
                        <p>
                            Mendapatkan informasi dan arahan kesehatan
                            sesuai kebutuhan pasien.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="service-card reveal">
                        <div class="service-icon icon-cyan">
                            <i class="bi bi-capsule"></i>
                        </div>
                        <h4>Layanan Obat</h4>
                        <p>
                            Pelayanan obat sesuai resep dan ketentuan
                            tenaga medis yang bertugas.
                        </p>
                    </div>
                </div>

            </div>
        </div>
    </section>


    <!-- Doctors -->
    <section class="section-padding doctors-section" id="doctors">
        <div class="container">

            <div class="section-heading text-center reveal">
                <span class="section-label">TIM MEDIS</span>
                <h2>Kenali Dokter <span>Kami.</span></h2>
                <p>
                    Tim medis yang siap membantu kebutuhan kesehatan Anda.
                </p>
            </div>

            <div class="row g-4">
                <?php if (!empty($doctors)): ?>
                    <?php foreach ($doctors as $doc): ?>
                        <?php
                        $docId = (int) ($doc['id'] ?? 0);
                        $namaDokter = (string) ($doc['nama_dokter'] ?? 'Dokter');
                        $spesialisasi = !empty($doc['nama_spesialisasi']) ? (string) $doc['nama_spesialisasi'] : 'Dokter Umum';
                        $deskripsi = trim((string) ($doc['deskripsi'] ?? ''));
                        if ($deskripsi === '') {
                            $deskripsi = 'Tenaga medis profesional Sehat Medika yang siap memberikan pelayanan pemeriksaan dan konsultasi kesehatan terbaik untuk Anda.';
                        }

                        $fotoSrc = resolveDoctorPhotoSrc((string) ($doc['foto'] ?? ''), $urlPrefix, $defaultDoctorPhoto);

                        $jadwalList = $schedulesByDoctor[$docId] ?? [];
                        $teksJadwal = !empty($jadwalList) ? implode(' • ', $jadwalList) : 'Jadwal belum tersedia';
                        $jadwalJson = htmlspecialchars(json_encode($jadwalList, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="doctor-card reveal">
                                <div class="doctor-card-image">
                                    <img
                                        src="<?= htmlspecialchars($fotoSrc); ?>"
                                        alt="<?= htmlspecialchars($namaDokter); ?>"
                                        onerror="this.onerror=null;this.src='<?= htmlspecialchars($defaultDoctorPhoto, ENT_QUOTES, 'UTF-8'); ?>';">
                                    <span class="doctor-specialty"><?= htmlspecialchars($spesialisasi); ?></span>
                                </div>
                                <div class="doctor-card-content">
                                    <h4><?= htmlspecialchars($namaDokter); ?></h4>
                                    <p><?= htmlspecialchars($spesialisasi); ?></p>
                                    <div class="doctor-card-footer">
                                        <span title="<?= htmlspecialchars($teksJadwal, ENT_QUOTES); ?>">
                                            <i class="bi bi-calendar-check"></i> <?= htmlspecialchars($teksJadwal); ?>
                                        </span>
                                        <a href="#doctorDetailModal"
                                           role="button"
                                           data-bs-toggle="modal"
                                           data-bs-target="#doctorDetailModal"
                                           data-nama="<?= htmlspecialchars($namaDokter, ENT_QUOTES); ?>"
                                           data-spesialisasi="<?= htmlspecialchars($spesialisasi, ENT_QUOTES); ?>"
                                           data-foto="<?= htmlspecialchars($fotoSrc, ENT_QUOTES); ?>"
                                           data-deskripsi="<?= htmlspecialchars($deskripsi, ENT_QUOTES); ?>"
                                           data-jadwal="<?= $jadwalJson; ?>"
                                           aria-label="Lihat detail <?= htmlspecialchars($namaDokter, ENT_QUOTES); ?>">
                                            <i class="bi bi-arrow-up-right"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12">
                        <div class="text-center py-4 text-muted">
                            <?= $dbError !== '' ? htmlspecialchars($dbError) : 'Data dokter aktif belum tersedia di database.'; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </section>

    <!-- Contact -->
    <section class="section-padding contact-section" id="contact">
        <div class="container">

            <div class="section-heading text-center reveal">
                <span class="section-label">HUBUNGI KAMI</span>
                <h2>Kami Siap <span>Membantu Anda.</span></h2>
                <p>
                    Jangan ragu untuk menghubungi kami mengenai layanan
                    dan informasi klinik.
                </p>
            </div>

            <div class="row g-4">

                <div class="col-md-4">
                    <div class="contact-card reveal">
                        <div class="contact-icon">
                            <i class="bi bi-geo-alt"></i>
                        </div>
                        <h4>Alamat Klinik</h4>
                        <p>Jl.Taman Pahlawan, Purwakarta, Jawa Barat.</p>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="contact-card reveal">
                        <div class="contact-icon">
                            <i class="bi bi-telephone"></i>
                        </div>
                        <h4>Telepon</h4>
                        <p>(021) 555-0123 atau 0812-3456-7890.</p>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="contact-card reveal">
                        <div class="contact-icon">
                            <i class="bi bi-clock"></i>
                        </div>
                        <h4>Jam Operasional</h4>
                        <p>Senin - Sabtu<br>08.00 - 16.00 WIB</p>
                    </div>
                </div>

            </div>

        </div>
    </section>


    <!-- Footer -->
    <footer class="footer">
        <div class="container">

            <div class="row gy-4">

                <div class="col-lg-5">
                    <a class="navbar-brand footer-brand" href="#home">
                        <div class="brand-icon">
                            <img src="assets/images/logo.png" alt="Logo Sehat Medika">
                        </div>

                        <div class="brand-text">
                            <strong>Sehat<span>Medika.</span></strong>
                            <small>HEALTHCARE CENTER</small>
                        </div>
                    </a>

                    <p class="footer-description">
                        Memberikan pelayanan kesehatan yang berkualitas,
                        nyaman, dan terpercaya untuk Anda dan keluarga.
                    </p>
                </div>

                <div class="col-6 col-lg-3">
                    <h5>Navigasi</h5>
                    <a href="#home">Beranda</a>
                    <a href="#about">Tentang Kami</a>
                    <a href="#services">Layanan</a>
                    <a href="#doctors">Dokter</a>
                </div>

                <div class="col-6 col-lg-4">
                    <h5>Informasi</h5>
                    <a href="<?= $urlPrefix ?>/auth/login.php">Pendaftaran</a>
                    <a href="#contact">Kontak Kami</a>
                    <a href="#contact">Jam Operasional</a>
                </div>

            </div>

            <div class="footer-bottom">
                <p>&copy; <span id="currentYear"></span> Sehat Medika. All rights reserved.</p>

                <a href="#home" class="back-to-top" aria-label="Kembali ke atas">
                    <i class="bi bi-arrow-up"></i>
                </a>
            </div>

        </div>
    </footer>


    <!-- Toast -->
    <div class="custom-toast" id="customToast">
        <i class="bi bi-info-circle-fill"></i>
        <span id="toastMessage">Pesan</span>
    </div>

    <!-- Modal Detail Dokter (File Terpisah) -->
    <?php require __DIR__ . '/modal-dokter.html'; ?>


    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Custom JS -->
    <script src="<?= $urlPrefix ?>/assets/js/index.js"></script>

</body>
</html>
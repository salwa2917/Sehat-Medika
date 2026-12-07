<?php

require_once __DIR__ . '/../config/app.php';

$activeMenu = $activeMenu ?? '';
$role = $_SESSION['role'] ?? 'pasien';
$namaUser = $_SESSION['nama'] ?? 'Pengguna';
$baseUrl = rtrim((string) BASE_URL, '/');

$menus = [
    'admin' => [
        'MENU UTAMA' => [
            [
                'label' => 'Dashboard',
                'icon' => 'bi-grid',
                'url' => '/admin/dashboard.php',
                'key' => 'dashboard'
            ]
        ],
        'MANAJEMEN DATA' => [
            [
                'label' => 'Data Pasien',
                'icon' => 'bi-people',
                'url' => '/admin/pasien/index.php',
                'key' => 'pasien'
            ],
            [
                'label' => 'Data Dokter',
                'icon' => 'bi-person-badge',
                'url' => '/admin/dokter/index.php',
                'key' => 'dokter'
            ],
            [
                'label' => 'Spesialisasi',
                'icon' => 'bi-heart-pulse',
                'url' => '/admin/spesialisasi/index.php',
                'key' => 'spesialisasi'
            ],
            [
                'label' => 'Jadwal Dokter',
                'icon' => 'bi-calendar-week',
                'url' => '/admin/jadwal/index.php',
                'key' => 'jadwal'
            ],
            [
                'label' => 'Janji Temu',
                'icon' => 'bi-calendar-check',
                'url' => '/admin/janji-temu/index.php',
                'key' => 'janji-temu'
            ],
            [
                'label' => 'Pemeriksaan Awal',
                'icon' => 'bi-clipboard2-pulse',
                'url' => '/admin/pemeriksaan-awal/index.php',
                'key' => 'pemeriksaan-awal'
            ],
        ],
        'LAINNYA' => [
            [
                'label' => 'Pembayaran',
                'icon' => 'bi-wallet2',
                'url' => '/admin/pembayaran/index.php',
                'key' => 'pembayaran'
            ],
            [
                'label' => 'Laporan',
                'icon' => 'bi-file-earmark-bar-graph',
                'url' => '/admin/laporan/index.php',
                'key' => 'laporan'
            ],
            [
                'label' => 'Notifikasi',
                'icon' => 'bi-bell',
                'url' => '/admin/notifikasi/index.php',
                'key' => 'notifikasi'
            ]
        ]
    ],
    'dokter' => [
        'MENU UTAMA' => [
            [
                'label' => 'Dashboard',
                'icon' => 'bi-grid',
                'url' => '/dokter/dashboard.php',
                'key' => 'dashboard'
            ]
        ],
        'PELAYANAN' => [
            [
                'label' => 'Jadwal Praktik',
                'icon' => 'bi-calendar-week',
                'url' => '/dokter/jadwal.php',
                'key' => 'jadwal'
            ],
            [
                'label' => 'Pemeriksaan Pasien',
                'icon' => 'bi-clipboard2-pulse',
                'url' => '/dokter/pemeriksaan/index.php',
                'key' => 'pemeriksaan'
            ],
            [
                'label' => 'Riwayat Pemeriksaan',
                'icon' => 'bi-clock-history',
                'url' => '/dokter/riwayat/index.php',
                'key' => 'riwayat'
            ]
        ],
        'LAINNYA' => [
            [
                'label' => 'Profil',
                'icon' => 'bi-person-circle',
                'url' => '/dokter/profil.php',
                'key' => 'profil'
            ]
        ]
    ],
    'apoteker' => [
        'MENU UTAMA' => [
            [
                'label' => 'Dashboard',
                'icon' => 'bi-grid',
                'url' => '/apoteker/dashboard.php',
                'key' => 'dashboard'
            ]
        ],
        'MANAJEMEN OBAT' => [
            [
                'label' => 'Resep Obat',
                'icon' => 'bi-prescription2',
                'url' => '/apoteker/resep/index.php',
                'key' => 'resep-obat'
            ],
            [
                'label' => 'Data Obat',
                'icon' => 'bi-capsule',
                'url' => '/apoteker/obat/index.php',
                'key' => 'obat'
            ]
        ]
    ],
    'pasien' => [
        'MENU UTAMA' => [
            [
                'label' => 'Dashboard',
                'icon' => 'bi-grid',
                'url' => '/pasien/dashboard.php',
                'key' => 'dashboard'
            ]
        ],
        'LAYANAN' => [
            [
                'label' => 'Booking Dokter',
                'icon' => 'bi-calendar-plus',
                'url' => '/pasien/booking/index.php',
                'key' => 'booking'
            ],
            [
                'label' => 'Jadwal Dokter',
                'icon' => 'bi-calendar-week',
                'url' => '/pasien/jadwal-dokter.php',
                'key' => 'jadwal'
            ],
            [
                'label' => 'Riwayat Pemeriksaan',
                'icon' => 'bi-clipboard2-pulse',
                'url' => '/pasien/riwayat-pemeriksaan.php',
                'key' => 'riwayat-pemeriksaan'
            ],
        ],
        'LAINNYA' => [
            [
                'label' => 'Notifikasi',
                'icon' => 'bi-bell',
                'url' => '/pasien/notifikasi.php',
                'key' => 'notifikasi'
            ],
            [
                'label' => 'Profil',
                'icon' => 'bi-person-circle',
                'url' => '/pasien/profil.php',
                'key' => 'profil'
            ]
        ]
    ]
];

$menuUser = $menus[$role] ?? $menus['pasien'];

?>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">
    <img src="<?= htmlspecialchars($baseUrl); ?>/assets/images/logo.png" alt="Logo Sehat Medika">
</div>

        <div>
            <h5>Sehat Medika</h5>
            <span>KLINIK KESEHATAN</span>
        </div>
    </div>

    <div class="sidebar-menu">
        <?php foreach ($menuUser as $group => $items): ?>
            <p class="menu-label">
                <?= htmlspecialchars($group); ?>
            </p>

            <?php foreach ($items as $item): ?>
                <a
                    href="<?= htmlspecialchars($baseUrl . $item['url']); ?>"
                    class="menu-item <?= $activeMenu === $item['key'] ? 'active' : ''; ?>"
                >
                    <i class="bi <?= htmlspecialchars($item['icon']); ?>"></i>
                    <span><?= htmlspecialchars($item['label']); ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>

    <div class="sidebar-bottom">
        <a
            href="<?= htmlspecialchars($baseUrl); ?>/auth/logout.php"
            class="logout-link"
            id="logoutButton"
        >
            <i class="bi bi-box-arrow-left"></i>
            <span>Keluar</span>
        </a>
    </div>
</aside>
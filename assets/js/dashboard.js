document.addEventListener('DOMContentLoaded', function () {
    // ========================================
    // 1. NOTIFIKASI SWEETALERT (LOGIN / FLASH)
    // ========================================
    const flashEl = document.getElementById('dashboardFlash');
    if (flashEl && typeof Swal !== 'undefined') {
        const loginSukses = flashEl.dataset.loginSukses || '';
        const swalRaw = flashEl.dataset.swal || '';

        if (loginSukses !== '') {
            Swal.fire({
                title: 'Login Berhasil!',
                text: loginSukses,
                icon: 'success',
                confirmButtonColor: '#1769AA',
                timer: 1800,
                showConfirmButton: false
            });
        } else if (swalRaw !== '') {
            try {
                const swalData = JSON.parse(swalRaw);
                if (swalData && typeof swalData === 'object' && !Array.isArray(swalData)) {
                    Swal.fire({
                        title: swalData.title || 'Informasi',
                        text: swalData.text || '',
                        icon: swalData.icon || 'info',
                        confirmButtonColor: '#1769AA',
                        confirmButtonText: 'OK'
                    });
                }
            } catch (e) {
                console.error('Gagal memproses data SweetAlert:', e);
            }
        }
    }

    // ========================================
    // 3. SIDEBAR RESPONSIVE & PROFIL MOBILE
    // ========================================
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('overlay');

    function tutupSidebar() {
        if (sidebar) sidebar.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
    }

    function toggleSidebar() {
        if (!sidebar) return;
        sidebar.classList.toggle('show');
        if (overlay) {
            overlay.classList.toggle('show');
        }
    }

    function setMobileProfileVisible(visible) {
        const mobileProfileCard = document.getElementById('navbarMobileProfileCard');
        if (!mobileProfileCard) return;

        if (visible) {
            mobileProfileCard.classList.remove('d-none');
            mobileProfileCard.style.display = 'block';
        } else {
            mobileProfileCard.classList.add('d-none');
            mobileProfileCard.style.display = '';
        }
    }

    if (!document.body.dataset.dashboardNavBound) {
        document.body.dataset.dashboardNavBound = '1';

        document.addEventListener('click', function (e) {
            const toggleBtn = e.target.closest('#menuToggle, .mobile-toggle');
            if (toggleBtn && sidebar) {
                e.preventDefault();
                e.stopPropagation();
                toggleSidebar();
                return;
            }

            if (overlay && (e.target === overlay || overlay.contains(e.target))) {
                tutupSidebar();
                return;
            }

            if (sidebar && window.innerWidth <= 768) {
                const menuLink = e.target.closest('#sidebar a');
                if (menuLink) {
                    tutupSidebar();
                }
            }

            const profileTrigger = document.getElementById('navbarProfileTrigger');
            const mobileProfileCard = document.getElementById('navbarMobileProfileCard');
            if (profileTrigger && mobileProfileCard) {
                if (profileTrigger.contains(e.target)) {
                    if (window.innerWidth < 768) {
                        e.preventDefault();
                        e.stopPropagation();
                        const isHidden =
                            mobileProfileCard.classList.contains('d-none') ||
                            window.getComputedStyle(mobileProfileCard).display === 'none';
                        setMobileProfileVisible(isHidden);
                    }
                } else if (!mobileProfileCard.contains(e.target)) {
                    setMobileProfileVisible(false);
                }
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                tutupSidebar();
            }
            if (window.innerWidth >= 768) {
                setMobileProfileVisible(false);
            }
        });
    }

    // ========================================
    // 4. ANIMASI ANGKA STATISTIK
    // ========================================
    document.querySelectorAll('.stat-number').forEach(function (element) {
        const rawTarget = element.dataset.target ?? element.textContent;
        const target = parseInt(
            String(rawTarget).replace(/\D/g, ''),
            10
        ) || 0;

        const duration = 1200;
        const startTime = performance.now();

        function animateNumber(currentTime) {
            const progress = Math.min((currentTime - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 4);
            const current = Math.floor(target * eased);

            element.textContent = current.toLocaleString('id-ID');

            if (progress < 1) {
                requestAnimationFrame(animateNumber);
            } else {
                element.textContent = target.toLocaleString('id-ID');
            }
        }

        element.textContent = '0';
        requestAnimationFrame(animateNumber);
    });

    // ========================================
    // 5. EFEK 3D KARTU STATISTIK
    // ========================================
    document.querySelectorAll('.stat-card').forEach(function (card) {
        card.addEventListener('mousemove', function (event) {
            if (window.innerWidth <= 768) return;

            const rect = card.getBoundingClientRect();
            const x = event.clientX - rect.left;
            const y = event.clientY - rect.top;
            const centerX = rect.width / 2;
            const centerY = rect.height / 2;
            const rotateX = (centerY - y) / 35;
            const rotateY = (x - centerX) / 35;

            card.style.transform =
                `translateY(-7px) perspective(800px) rotateX(${rotateX}deg) rotateY(${rotateY}deg)`;
        });

        card.addEventListener('mouseleave', function () {
            card.style.transform = '';
        });
    });

    // ========================================
    // 6. GRAFIK JANJI TEMU BULANAN
    // ========================================
    const chartCtor = window['Chart'];
    const appointmentCtx = document.getElementById('appointmentChart');

    if (appointmentCtx && typeof chartCtor === 'function') {
        let labels = [];
        let values = [];

        try {
            labels = JSON.parse(appointmentCtx.dataset.labels || '[]');
            values = JSON.parse(appointmentCtx.dataset.values || '[]');
        } catch (e) {
            console.error('Gagal memproses data grafik bulanan:', e);
        }

        new chartCtor(appointmentCtx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Janji Temu',
                    data: values,
                    borderColor: '#2389D7',
                    backgroundColor: 'rgba(35, 137, 215, 0.10)',
                    fill: true,
                    tension: 0.4,
                    borderWidth: 3,
                    pointRadius: 4,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#2389D7',
                    pointBorderColor: '#FFFFFF',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 1500,
                    easing: 'easeOutQuart'
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#10558E',
                        padding: 12,
                        cornerRadius: 9
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        grid: { color: '#F0F3F7' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    }

    // ========================================
    // 7. GRAFIK STATUS JANJI TEMU
    // ========================================
    const statusCtx = document.getElementById('statusChart');

    if (statusCtx && typeof chartCtor === 'function') {
        let statusValues = [];

        try {
            statusValues = JSON.parse(statusCtx.dataset.values || '[]');
        } catch (e) {
            console.error('Gagal memproses data grafik status:', e);
        }

        new chartCtor(statusCtx, {
            type: 'doughnut',
            data: {
                labels: [
                    'Menunggu',
                    'Disetujui',
                    'Ditolak',
                    'Dibatalkan',
                    'Menunggu Pemeriksaan',
                    'Sedang Diperiksa',
                    'Menunggu Obat',
                    'Menunggu Pembayaran',
                    'Selesai',
                    'Tidak Hadir'
                ],
                datasets: [{
                    data: statusValues,
                    backgroundColor: [
                        '#F2B84B',
                        '#2389D7',
                        '#E76F6F',
                        '#A5AFBC',
                        '#6C9FE8',
                        '#8067D8',
                        '#36B982',
                        '#E9A45A',
                        '#2EAD83',
                        '#8994A5'
                    ],
                    borderWidth: 0,
                    hoverOffset: 8,
                    spacing: 3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                animation: {
                    animateRotate: true,
                    animateScale: true,
                    duration: 1300
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 12,
                            boxWidth: 7,
                            font: { size: 10 }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#10558E',
                        padding: 12,
                        cornerRadius: 9
                    }
                }
            }
        });
    }
});
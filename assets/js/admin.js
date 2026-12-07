document.addEventListener('DOMContentLoaded', function () {

    // TOGGLE SIDEBAR MOBILE
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('overlay');
    const menuToggle = document.getElementById('menuToggle');

    function tutupSidebar() {
        if (sidebar) sidebar.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
    }

    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            sidebar.classList.toggle('show');
            if (overlay) {
                overlay.classList.toggle('show');
            }
        });
    }

    if (overlay) {
        overlay.addEventListener('click', tutupSidebar);
    }

    // Tutup sidebar saat klik link menu di layar mobile
    if (sidebar) {
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 768) {
                    tutupSidebar();
                }
            });
        });
    }

    // Reset tampilan jika layar diperbesar ke desktop
    window.addEventListener('resize', function () {
        if (window.innerWidth > 768) {
            tutupSidebar();
        }
    });


    // ANIMASI ANGKA STATISTIK
    document.querySelectorAll('.stat-number').forEach(function (element) {

        const rawTarget = element.dataset.target ?? element.textContent;
        const target = parseInt(
            String(rawTarget).replace(/\D/g, ''),
            10
        ) || 0;

        const duration = 1200;
        const startTime = performance.now();

        function animateNumber(currentTime) {
            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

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


    // EFEK HOVER CARD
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

});
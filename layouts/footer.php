<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- SweetAlert2 -->
<script src="<?= htmlspecialchars(rtrim((string) BASE_URL, '/')); ?>/assets/vendor/sweetalert2/dist/sweetalert2.all.min.js"></script>

<!-- Dashboard JS -->
<script src="<?= htmlspecialchars(rtrim((string) BASE_URL, '/')); ?>/assets/js/dashboard.js"></script>

<script src="<?= htmlspecialchars(rtrim((string) BASE_URL, '/')); ?>/assets/js/jadwal-booking.js"></script>

<!-- Modal Hapus JS -->
<script src="<?= htmlspecialchars(rtrim((string) BASE_URL, '/')); ?>/assets/js/modal-hapus.js"></script>

<!-- JAVASCRIPT TAMBAHAN -->
<?php if (!empty($extraJs)): ?>
    <?php foreach ((array) $extraJs as $jsItem): ?>
        <?php if (!empty($jsItem)): ?>
            <script src="<?= htmlspecialchars((string) $jsItem); ?>"></script>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<!-- KONFIRMASI LOGOUT -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const logoutBtn = document.getElementById('logoutButton');
    if (!logoutBtn) return;

    logoutBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();

        const logoutUrl = this.href;

        if (typeof Swal === 'undefined') {
            window.location.href = logoutUrl;
            return;
        }

        Swal.fire({
            title: 'Keluar dari akun?',
            text: 'Apakah kamu yakin ingin keluar dari Sehat Medika?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#1769AA',
            cancelButtonColor: '#75869A',
            confirmButtonText: 'Ya, Keluar',
            cancelButtonText: 'Batal',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = logoutUrl;
            }
        });
    }, true);
});
</script>

<!-- NOTIFIKASI GLOBAL SWEETALERT2 -->
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$flashSwal = $_SESSION['swal'] ?? null;
unset($_SESSION['swal']);
?>

<?php if (!empty($flashSwal) && is_array($flashSwal)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Swal === 'undefined') return;

    Swal.fire({
        title: <?= json_encode($flashSwal['title'] ?? 'Informasi', JSON_UNESCAPED_UNICODE); ?>,
        text: <?= json_encode($flashSwal['text'] ?? '', JSON_UNESCAPED_UNICODE); ?>,
        icon: <?= json_encode($flashSwal['icon'] ?? 'info'); ?>,
        confirmButtonColor: '#1769AA',
        confirmButtonText: <?= json_encode($flashSwal['confirmText'] ?? 'OK', JSON_UNESCAPED_UNICODE); ?>,
        <?php if (!empty($flashSwal['timer'])): ?>
        timer: <?= (int) $flashSwal['timer']; ?>,
        showConfirmButton: false
        <?php endif; ?>
    });
});
</script>
<?php endif; ?>

</div>
</body>
</html>
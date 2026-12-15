document.addEventListener('DOMContentLoaded', function () {
    const modalConfigs = [
        {
            modalId: 'modalHapusDokter',
            fields: [
                { targetId: 'hapusIdDokter', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusNamaDokter', attr: 'data-nama', mode: 'text', fallback: '-' },
                { targetId: 'hapusSpesialisasiDokter', attr: 'data-spesialisasi', mode: 'text', fallback: 'Belum ditentukan' }
            ]
        },
        {
            modalId: 'modalHapusJadwal',
            fields: [
                { targetId: 'hapusIdJadwal', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusNamaDokterJadwal', attr: 'data-dokter', mode: 'text', fallback: '-' },
                { targetId: 'hapusWaktuJadwal', attr: 'data-waktu', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusJanji',
            fields: [
                { targetId: 'hapusIdJanji', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusInfoJanji', attr: 'data-info', mode: 'text', fallback: '-' },
                { targetId: 'hapusJadwalJanji', attr: 'data-jadwal', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusPasien',
            fields: [
                { targetId: 'hapusIdPasien', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusNamaPasien', attr: 'data-nama', mode: 'text', fallback: '-' },
                { targetId: 'hapusEmailPasien', attr: 'data-email', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusPembayaran',
            fields: [
                { targetId: 'hapusIdPembayaran', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusInfoPembayaran', attr: 'data-info', mode: 'text', fallback: '-' },
                { targetId: 'hapusJumlahPembayaran', attr: 'data-jumlah', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusPemeriksaan',
            fields: [
                { targetId: 'hapusIdPemeriksaan', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusNamaPasienPemeriksaan', attr: 'data-pasien', mode: 'text', fallback: '-' },
                { targetId: 'hapusVitalPemeriksaan', attr: 'data-vital', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusSpesialisasi',
            fields: [
                { targetId: 'hapusIdSpesialisasi', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusNamaSpesialisasi', attr: 'data-nama', mode: 'text', fallback: '-' },
                { targetId: 'hapusDeskripsiSpesialisasi', attr: 'data-deskripsi', mode: 'text', fallback: 'Belum ada deskripsi' }
            ]
        },
        {
            modalId: 'modalHapusObat',
            fields: [
                { targetId: 'hapusIdObat', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusNamaObat', attr: 'data-nama', mode: 'text', fallback: '-' },
                { targetId: 'hapusStokObat', attr: 'data-stok', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusBooking',
            fields: [
                { targetId: 'hapusIdBooking', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusDokterBooking', attr: 'data-dokter', mode: 'text', fallback: '-' },
                { targetId: 'hapusJadwalBooking', attr: 'data-jadwal', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalBatalBookingPasien',
            fields: [
                { targetId: 'batalIdBooking', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'batalInfoBooking', attr: 'data-info', mode: 'text', fallback: '-' },
                { targetId: 'batalJadwalBooking', attr: 'data-jadwal', mode: 'text', fallback: '-' }
            ]
        },
        {
            modalId: 'modalHapusBookingPasien',
            fields: [
                { targetId: 'hapusIdBooking', attr: 'data-id', mode: 'value', fallback: '' },
                { targetId: 'hapusInfoBooking', attr: 'data-info', mode: 'text', fallback: '-' },
                { targetId: 'hapusJadwalBooking', attr: 'data-jadwal', mode: 'text', fallback: '-' }
            ]
        }
    ];

    modalConfigs.forEach(function (config) {
        const modalEl = document.getElementById(config.modalId);
        if (!modalEl) return;

        modalEl.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            if (!button) return;

            config.fields.forEach(function (field) {
                const targetEl = document.getElementById(field.targetId);
                if (!targetEl) return;

                const attrVal = button.getAttribute(field.attr);
                const finalVal = (attrVal !== null && attrVal !== '') ? attrVal : field.fallback;

                if (field.mode === 'value') {
                    targetEl.value = finalVal;
                } else {
                    targetEl.textContent = finalVal;
                }
            });
        });
    });
});